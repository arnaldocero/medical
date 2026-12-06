-- =====================================================================
--  Migración 009: Facturación electrónica (DIAN) por proveedor tecnológico
--  MariaDB 10.4+ · Se puede ejecutar más de una vez.
--
--  El sistema arma la factura con los campos de la DIAN y los del sector salud
--  (Documento Técnico 2, Res. 948 de 2026) y la entrega a un "conector" del proveedor
--  tecnológico que tenga contratado cada sede. El proveedor genera el XML, lo firma,
--  lo transmite y devuelve el CUFE. Mientras no haya proveedor se puede usar el modo
--  SIMULADO (calcula el CUFE con la fórmula de la DIAN, sin validez fiscal).
--
--  1. Tablas oficiales SISPRO: modalidadPago, coberturaPlan, facturaSinContrato.
--  2. Contrato: modalidad de pago, cobertura o plan de beneficios y número de póliza.
--  3. EPS: NIT (adquiriente de la factura).
--  4. Factura: campos de salud fijados al emitirla.
--  5. fe_configuracion (proveedor por sede) y fe_documentos (cada envío y su respuesta).
--  6. Permiso financiero.facturacion_electronica.
-- =====================================================================

-- Contrato con la EPS: datos de salud que exige la factura electrónica
ALTER TABLE contratos ADD COLUMN IF NOT EXISTS modalidad_pago VARCHAR(2) NOT NULL DEFAULT '04' AFTER porcentaje_cobertura;
ALTER TABLE contratos ADD COLUMN IF NOT EXISTS cobertura_plan VARCHAR(2) NOT NULL DEFAULT '01' AFTER modalidad_pago;
ALTER TABLE contratos ADD COLUMN IF NOT EXISTS numero_poliza VARCHAR(50) NULL AFTER cobertura_plan;

-- EPS: NIT con dígito de verificación (adquiriente de la factura)
ALTER TABLE eps ADD COLUMN IF NOT EXISTS nit VARCHAR(20) NULL AFTER codigo_minsalud;

-- Factura: campos de salud fijados al emitirla (no cambian si después se edita el contrato)
ALTER TABLE facturas ADD COLUMN IF NOT EXISTS modalidad_pago VARCHAR(2) NULL AFTER num_doc_recaudo;
ALTER TABLE facturas ADD COLUMN IF NOT EXISTS cobertura_plan VARCHAR(2) NULL AFTER modalidad_pago;
ALTER TABLE facturas ADD COLUMN IF NOT EXISTS factura_sin_contrato VARCHAR(2) NULL AFTER cobertura_plan;

-- Proveedor tecnológico de cada sede (las credenciales se guardan cifradas con FE_CLAVE_CIFRADO del .env)
CREATE TABLE IF NOT EXISTS fe_configuracion (
    id                  INT(11) NOT NULL AUTO_INCREMENT,
    clinica_id          INT(11) NOT NULL,
    centro_id           INT(11) NOT NULL,
    proveedor           VARCHAR(30) NOT NULL DEFAULT 'ninguno',
    ambiente            VARCHAR(12) NOT NULL DEFAULT 'pruebas',
    api_url             VARCHAR(255) NULL,
    usuario             VARCHAR(150) NULL,
    credencial_cifrada  TEXT NULL,
    test_set_id         VARCHAR(100) NULL,
    envio_automatico    TINYINT(1) NOT NULL DEFAULT 1,
    actualizado_por     INT(11) NULL,
    actualizado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_fe_config_centro (centro_id),
    CONSTRAINT fk_fe_config_centro FOREIGN KEY (centro_id) REFERENCES centros_medicos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cada envío a la DIAN (por medio del proveedor) y su respuesta
CREATE TABLE IF NOT EXISTS fe_documentos (
    id               INT(11) NOT NULL AUTO_INCREMENT,
    clinica_id       INT(11) NOT NULL,
    centro_id        INT(11) NOT NULL,
    factura_id       INT(11) NOT NULL,
    nota_id          INT(11) NULL,
    tipo             VARCHAR(15) NOT NULL,
    numero           VARCHAR(50) NOT NULL,
    proveedor        VARCHAR(30) NOT NULL,
    ambiente         VARCHAR(12) NOT NULL,
    estado           VARCHAR(15) NOT NULL DEFAULT 'pendiente',
    cufe             VARCHAR(150) NULL,
    qr_url           VARCHAR(400) NULL,
    documento        LONGTEXT NULL,
    respuesta        LONGTEXT NULL,
    mensaje          VARCHAR(1000) NULL,
    intentos         INT(11) NOT NULL DEFAULT 0,
    usuario_id       INT(11) NULL,
    fecha_envio      DATETIME NULL,
    fecha_respuesta  DATETIME NULL,
    creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_fe_doc (factura_id, nota_id),   -- un registro por documento: lo garantiza el código (nota_id NULL no cuenta en un UNIQUE)
    KEY idx_fe_estado (estado),
    CONSTRAINT fk_fe_doc_factura FOREIGN KEY (factura_id) REFERENCES facturas (id),
    CONSTRAINT fk_fe_doc_nota FOREIGN KEY (nota_id) REFERENCES notas_credito (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Permiso: configurar el proveedor y enviar documentos a la DIAN
INSERT INTO permisos (slug, descripcion, categoria)
SELECT 'financiero.facturacion_electronica', 'Facturación electrónica DIAN (proveedor tecnológico y envíos)', 'Financiero'
WHERE NOT EXISTS (SELECT 1 FROM permisos WHERE slug = 'financiero.facturacion_electronica');

INSERT IGNORE INTO rol_permisos (rol_id, permiso_id)
SELECT rp.rol_id, p.id
FROM rol_permisos rp
INNER JOIN permisos pd ON pd.id = rp.permiso_id AND pd.slug = 'financiero.dian'
INNER JOIN permisos p ON p.slug = 'financiero.facturacion_electronica';

-- ---------------------------------------------------------------------
-- Catálogos oficiales SISPRO (descargados de web.sispro.gov.co el 2026-12-06)
-- ---------------------------------------------------------------------

-- modalidadPago (5)
INSERT INTO rips_catalogos (tabla, codigo, nombre, extra, habilitado) VALUES
('modalidadPago', '01', 'Pago individual por caso / Conjunto integral de atenciones / Paquete / Canasta', NULL, 1),
('modalidadPago', '02', 'Pago global prospectivo', NULL, 1),
('modalidadPago', '03', 'Pago por capitacion', NULL, 1),
('modalidadPago', '04', 'Pago por evento', NULL, 1),
('modalidadPago', '05', 'Otra modalidad (especifica)', NULL, 0)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), extra = VALUES(extra), habilitado = VALUES(habilitado);

-- coberturaPlan (20)
INSERT INTO rips_catalogos (tabla, codigo, nombre, extra, habilitado) VALUES
('coberturaPlan', '01', 'Plan de beneficios en salud financiado con UPC', NULL, 1),
('coberturaPlan', '02', 'Presupuesto maximo', NULL, 1),
('coberturaPlan', '03', 'Prima EPS / EOC, no asegurados SOAT', NULL, 1),
('coberturaPlan', '04', 'Cobertura Poliza SOAT', NULL, 1),
('coberturaPlan', '05', 'Cobertura ARL', NULL, 1),
('coberturaPlan', '06', 'Cobertura ADRES', NULL, 1),
('coberturaPlan', '07', 'Cobertura Salud Publica', NULL, 1),
('coberturaPlan', '08', 'Cobertura entidad territorial, recursos de oferta', NULL, 1),
('coberturaPlan', '09', 'Urgencias poblacion migrante', NULL, 1),
('coberturaPlan', '10', 'Plan complementario en salud', NULL, 1),
('coberturaPlan', '11', 'Plan medicina prepagada', NULL, 1),
('coberturaPlan', '12', 'Otras polizas en salud', NULL, 1),
('coberturaPlan', '13', 'Cobertura Regimen Especial o Excepcion', NULL, 1),
('coberturaPlan', '14', 'Cobertura Fondo Nacional de Salud de las Personas Privadas de la Libertad', NULL, 1),
('coberturaPlan', '15', 'Particular', NULL, 1),
('coberturaPlan', '16', 'Plan de beneficios en salud financiado con UPC Contributivo', NULL, 1),
('coberturaPlan', '17', 'Plan de beneficios en salud financiado con UPC Subsidiado', NULL, 1),
('coberturaPlan', '18', 'Atencion por plan de choque Afiliado Regimen Contributivo', NULL, 1),
('coberturaPlan', '19', 'Atencion por plan de choque Afiliado Regimen subsidiado', NULL, 1),
('coberturaPlan', '20', 'Atencion por plan de choque - Presupuestos Maximos', NULL, 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), extra = VALUES(extra), habilitado = VALUES(habilitado);

-- facturaSinContrato (9)
INSERT INTO rips_catalogos (tabla, codigo, nombre, extra, habilitado) VALUES
('facturaSinContrato', '01', 'ATENCION DE URGENCIAS', NULL, 1),
('facturaSinContrato', '02', 'ATENCION A CARGO DE ADRES O DE ASEGURADORA SOAT, PLANES VOLUNTARIOS DE SALUD', NULL, 1),
('facturaSinContrato', '03', 'ATENCION EN SALUD POR FALLOS DE TUTELA/ORDENES JUDICIALES', NULL, 1),
('facturaSinContrato', '04', 'ATENCION EN SALUD POR PORTABILIDAD O EN LOS CASOS DE ASIGNACION MASIVA DE AFILIADOS - ARTICULO 2.5.3.4.7.9 DEL DECRETO 780/2016', NULL, 1),
('facturaSinContrato', '05', 'ATENCION EN SALUD EN CASOS EXCEPCIONALES POR COTIZACIONES O AUTORIZACIONES SIN CONTRATO ATENCIONES ADICIONALES EXCEPCIONALES', NULL, 1),
('facturaSinContrato', '06', 'GESTION RECUPERACION DE ORGANOS PARA TRASPLANTE EN CUMPLIMIENTO LEY ESTATUTARIA 1751 DE 2015', NULL, 1),
('facturaSinContrato', '07', 'ATENCION A PACIENTES PARTICULARES', NULL, 1),
('facturaSinContrato', '08', 'ATENCIONES PAI VACUNACION ATENCION EN EL MARCO DEL PLAN AMPLIADO DE INMUNIZACIONES', NULL, 1),
('facturaSinContrato', '09', 'ATENCIONES POR PLAN DE CHOQUE ATENCIONES EN EL MARCO DE LA RESOLUCION 2445 DE 2026', NULL, 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), extra = VALUES(extra), habilitado = VALUES(habilitado);
