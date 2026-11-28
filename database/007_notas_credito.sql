-- =====================================================================
--  Migración 007: Notas crédito (anulación total o parcial de facturas)
--  MariaDB 10.4+ · Se puede ejecutar más de una vez.
--
--  En facturación electrónica una factura NO se borra ni se "anula" directamente: se emite una
--  nota crédito que la referencia (total = anulación, o parcial). Conceptos de corrección DIAN:
--    1 Devolución parcial / no aceptación parcial del servicio
--    2 Anulación de factura electrónica
--    3 Rebaja total aplicada
--    4 Descuento total aplicado
--    5 Rescisión: nulidad por falta de requisitos
--    6 Otros
--  Los campos cufe / estado_dian quedan listos para el proveedor tecnológico (fase siguiente).
-- =====================================================================

CREATE TABLE IF NOT EXISTS notas_credito (
    id              INT(11) NOT NULL AUTO_INCREMENT,
    clinica_id      INT(11) NOT NULL,
    centro_id       INT(11) NOT NULL,
    factura_id      INT(11) NOT NULL,
    numero_nota     VARCHAR(50) NOT NULL,
    consecutivo     INT(11) NOT NULL,
    concepto        TINYINT(1) NOT NULL,
    tipo            ENUM('total','parcial') NOT NULL,
    motivo          VARCHAR(500) NOT NULL,
    subtotal        DECIMAL(12,2) NOT NULL DEFAULT 0,
    total           DECIMAL(12,2) NOT NULL DEFAULT 0,
    usuario_id      INT(11) NULL,
    fecha_emision   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado          VARCHAR(20) NOT NULL DEFAULT 'EMITIDA',
    cufe            VARCHAR(150) NULL,
    estado_dian     VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    PRIMARY KEY (id),
    UNIQUE KEY uq_nota_sede (centro_id, numero_nota),
    KEY idx_factura (factura_id),
    CONSTRAINT fk_nc_factura FOREIGN KEY (factura_id) REFERENCES facturas (id),
    CONSTRAINT fk_nc_centro  FOREIGN KEY (centro_id)  REFERENCES centros_medicos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notas_credito_detalles (
    id                  INT(11) NOT NULL AUTO_INCREMENT,
    nota_id             INT(11) NOT NULL,
    factura_detalle_id  INT(11) NOT NULL,
    servicio_id         INT(11) NOT NULL,
    cantidad            INT(11) NOT NULL DEFAULT 0,
    valor_unitario      DECIMAL(12,2) NOT NULL DEFAULT 0,
    valor_total         DECIMAL(12,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_nota (nota_id),
    KEY idx_detalle (factura_detalle_id),
    CONSTRAINT fk_ncd_nota FOREIGN KEY (nota_id) REFERENCES notas_credito (id) ON DELETE CASCADE,
    CONSTRAINT fk_ncd_detalle FOREIGN KEY (factura_detalle_id) REFERENCES factura_detalles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Facturas: estado electrónico (para el proveedor tecnológico)
ALTER TABLE facturas ADD COLUMN IF NOT EXISTS cufe VARCHAR(150) NULL AFTER estado;
ALTER TABLE facturas ADD COLUMN IF NOT EXISTS estado_dian VARCHAR(20) NOT NULL DEFAULT 'pendiente' AFTER cufe;

-- Permiso para emitir notas crédito; lo reciben los roles que ya ven el historial de facturas
INSERT INTO permisos (slug, descripcion, categoria)
SELECT 'financiero.notas_credito', 'Emitir notas crédito (anulación total o parcial de facturas)', 'Financiero'
WHERE NOT EXISTS (SELECT 1 FROM permisos WHERE slug = 'financiero.notas_credito');

INSERT IGNORE INTO rol_permisos (rol_id, permiso_id)
SELECT rp.rol_id, p.id
FROM rol_permisos rp
INNER JOIN permisos ph ON ph.id = rp.permiso_id AND ph.slug = 'financiero.historial'
INNER JOIN permisos p ON p.slug = 'financiero.notas_credito';
