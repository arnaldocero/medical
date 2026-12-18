-- 018: Arqueo diario de caja (apertura y cierre por usuario y sede).
-- EJECUTAR ANTES de actualizar el código de HMS. Se puede ejecutar más de una vez.
--
-- * cajas: un turno de caja de un usuario en una sede. "abierta" vale 1 mientras está abierta y NULL al cerrarla:
--   así la clave única impide dos cajas abiertas del mismo usuario en la misma sede.
-- * caja_movimientos: cada entrada o salida de dinero. "valor" lleva signo (devoluciones y salidas en negativo).
-- * Permiso "caja.supervisar": ver y cerrar las cajas de los demás. Lo reciben los roles que ven el historial de facturas.

CREATE TABLE IF NOT EXISTS cajas (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NOT NULL,
  usuario_id INT NOT NULL,
  abierta TINYINT(1) NULL DEFAULT 1,
  fecha_apertura DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  base DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  fecha_cierre DATETIME NULL,
  cerrada_por INT NULL,
  esperado_efectivo DECIMAL(12,2) NULL,
  esperado_tarjeta DECIMAL(12,2) NULL,
  esperado_transferencia DECIMAL(12,2) NULL,
  contado_efectivo DECIMAL(12,2) NULL,
  contado_tarjeta DECIMAL(12,2) NULL,
  contado_transferencia DECIMAL(12,2) NULL,
  observaciones VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_caja_abierta (usuario_id, centro_id, abierta),
  KEY idx_caja_lista (clinica_id, centro_id, fecha_apertura),
  CONSTRAINT fk_caja_clinica FOREIGN KEY (clinica_id) REFERENCES clientes_clinicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS caja_movimientos (
  id INT NOT NULL AUTO_INCREMENT,
  caja_id INT NOT NULL,
  tipo ENUM('cobro','devolucion','entrada','salida') NOT NULL,
  medio ENUM('EFECTIVO','TARJETA','TRANSFERENCIA') NOT NULL,
  valor DECIMAL(12,2) NOT NULL,
  factura_id INT NULL,
  nota_id INT NULL,
  concepto VARCHAR(200) NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cajamov_caja (caja_id),
  KEY idx_cajamov_factura (factura_id),
  CONSTRAINT fk_cajamov_caja FOREIGN KEY (caja_id) REFERENCES cajas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permisos (slug, descripcion, categoria)
SELECT 'caja.supervisar', 'Ver y cerrar las cajas (arqueos) de todos los usuarios', 'Financiero'
WHERE NOT EXISTS (SELECT 1 FROM permisos WHERE slug = 'caja.supervisar');

INSERT IGNORE INTO rol_permisos (rol_id, permiso_id)
SELECT rp.rol_id, p.id
FROM rol_permisos rp
INNER JOIN permisos ph ON ph.id = rp.permiso_id AND ph.slug = 'financiero.historial'
INNER JOIN permisos p ON p.slug = 'caja.supervisar';

-- Clínicas que tienen su propia versión de los permisos de un rol (migración 015)
INSERT IGNORE INTO clinica_rol_permisos (clinica_id, rol_id, permiso_id)
SELECT rp.clinica_id, rp.rol_id, p.id
FROM clinica_rol_permisos rp
INNER JOIN permisos ph ON ph.id = rp.permiso_id AND ph.slug = 'financiero.historial'
INNER JOIN permisos p ON p.slug = 'caja.supervisar';
