-- 021: Cartera de EPS: radicación de facturas, devoluciones y glosas con su respuesta, y pagos.
-- EJECUTAR ANTES de actualizar el código de HMS. Se puede ejecutar más de una vez.
--
-- * radicaciones / radicacion_facturas: cuenta de cobro con las facturas que se envían a una EPS. "activa" vale 1 y
--   pasa a NULL al anularla: la clave única impide que una factura esté en dos cuentas vigentes.
-- * glosas / glosa_items: lo que objeta la EPS (devolución o glosa), por línea, con la respuesta y el resultado.
-- * pagos_eps / pagos_eps_facturas: pagos de la EPS y a qué facturas se aplican.
-- * notas_credito.glosa_id: nota crédito que acredita lo aceptado de una glosa.
-- * eps.codigo_minsalud era único en todo el sistema: dos clínicas no podían tener la misma EPS. Queda único por clínica.

CREATE TABLE IF NOT EXISTS radicaciones (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NOT NULL,
  eps_id INT NOT NULL,
  consecutivo INT NOT NULL,
  estado ENUM('preparada','radicada','anulada') NOT NULL DEFAULT 'preparada',
  numero_radicado VARCHAR(60) NULL,
  fecha_radicacion DATE NULL,
  observaciones VARCHAR(500) NULL,
  usuario_id INT NOT NULL,
  creada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_radicacion (centro_id, consecutivo),
  KEY idx_radicacion_eps (clinica_id, eps_id),
  CONSTRAINT fk_radicacion_centro FOREIGN KEY (centro_id) REFERENCES centros_medicos (id),
  CONSTRAINT fk_radicacion_eps FOREIGN KEY (eps_id) REFERENCES eps (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS radicacion_facturas (
  id INT NOT NULL AUTO_INCREMENT,
  radicacion_id INT NOT NULL,
  factura_id INT NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  activa TINYINT(1) NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_factura_radicada (factura_id, activa),
  KEY idx_radfac_radicacion (radicacion_id),
  CONSTRAINT fk_radfac_radicacion FOREIGN KEY (radicacion_id) REFERENCES radicaciones (id) ON DELETE CASCADE,
  CONSTRAINT fk_radfac_factura FOREIGN KEY (factura_id) REFERENCES facturas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS glosas (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  factura_id INT NOT NULL,
  radicacion_id INT NOT NULL,
  tipo ENUM('devolucion','glosa') NOT NULL,
  numero_registro VARCHAR(60) NULL,
  fecha_recepcion DATE NOT NULL,
  estado ENUM('pendiente','respondida','ratificada','cerrada','anulada') NOT NULL DEFAULT 'pendiente',
  fecha_respuesta DATE NULL,
  fecha_decision DATE NULL,
  fecha_conciliacion DATE NULL,
  acta_conciliacion VARCHAR(500) NULL,
  usuario_id INT NOT NULL,
  creada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_glosa_factura (factura_id),
  KEY idx_glosa_lista (clinica_id, estado),
  CONSTRAINT fk_glosa_factura FOREIGN KEY (factura_id) REFERENCES facturas (id),
  CONSTRAINT fk_glosa_radicacion FOREIGN KEY (radicacion_id) REFERENCES radicaciones (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS glosa_items (
  id INT NOT NULL AUTO_INCREMENT,
  glosa_id INT NOT NULL,
  factura_detalle_id INT NULL,
  codigo CHAR(6) NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  detalle VARCHAR(1000) NULL,
  codigo_respuesta CHAR(6) NULL,
  valor_aceptado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  justificacion VARCHAR(2000) NULL,
  valor_levantado DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  valor_conciliado DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Lo que la clínica acepta en la conciliación',
  PRIMARY KEY (id),
  KEY idx_glosaitem_glosa (glosa_id),
  CONSTRAINT fk_glosaitem_glosa FOREIGN KEY (glosa_id) REFERENCES glosas (id) ON DELETE CASCADE,
  CONSTRAINT fk_glosaitem_detalle FOREIGN KEY (factura_detalle_id) REFERENCES factura_detalles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pagos_eps (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NULL COMMENT 'NULL: pago de varias sedes',
  eps_id INT NOT NULL,
  fecha DATE NOT NULL,
  valor DECIMAL(14,2) NOT NULL COMMENT 'Lo que entró al banco',
  retenciones DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  referencia VARCHAR(80) NOT NULL,
  observaciones VARCHAR(500) NULL,
  anulado TINYINT(1) NOT NULL DEFAULT 0,
  motivo_anulacion VARCHAR(500) NULL,
  usuario_id INT NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pagoeps_lista (clinica_id, eps_id, fecha),
  CONSTRAINT fk_pagoeps_eps FOREIGN KEY (eps_id) REFERENCES eps (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pagos_eps_facturas (
  id INT NOT NULL AUTO_INCREMENT,
  pago_id INT NOT NULL,
  factura_id INT NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_pagofac_pago (pago_id),
  KEY idx_pagofac_factura (factura_id),
  CONSTRAINT fk_pagofac_pago FOREIGN KEY (pago_id) REFERENCES pagos_eps (id) ON DELETE CASCADE,
  CONSTRAINT fk_pagofac_factura FOREIGN KEY (factura_id) REFERENCES facturas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE notas_credito ADD COLUMN IF NOT EXISTS glosa_id INT NULL AFTER factura_id;
ALTER TABLE notas_credito ADD INDEX IF NOT EXISTS idx_nota_glosa (glosa_id);

ALTER TABLE eps DROP INDEX IF EXISTS codigo_minsalud;

INSERT INTO permisos (slug, descripcion, categoria)
SELECT 'financiero.cartera', 'Cartera de EPS: radicar facturas, glosas y pagos', 'Financiero'
WHERE NOT EXISTS (SELECT 1 FROM permisos WHERE slug = 'financiero.cartera');

INSERT IGNORE INTO rol_permisos (rol_id, permiso_id)
SELECT rp.rol_id, p.id
FROM rol_permisos rp
INNER JOIN permisos ph ON ph.id = rp.permiso_id AND ph.slug = 'financiero.historial'
INNER JOIN permisos p ON p.slug = 'financiero.cartera';

-- Clínicas que tienen su propia versión de los permisos de un rol (migración 015)
INSERT IGNORE INTO clinica_rol_permisos (clinica_id, rol_id, permiso_id)
SELECT rp.clinica_id, rp.rol_id, p.id
FROM clinica_rol_permisos rp
INNER JOIN permisos ph ON ph.id = rp.permiso_id AND ph.slug = 'financiero.historial'
INNER JOIN permisos p ON p.slug = 'financiero.cartera';
