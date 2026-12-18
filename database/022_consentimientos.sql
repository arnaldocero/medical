-- 022: Consentimientos informados con firma en pantalla o por enlace (correo o WhatsApp).
-- EJECUTAR ANTES de actualizar el código de HMS. Se puede ejecutar más de una vez.
--
-- * consentimiento_plantillas: textos de cada clínica, con variables como {paciente}.
-- * consentimientos: el documento de un paciente. "contenido" es la copia exacta que se firma (no cambia con la plantilla).
--   Del enlace solo se guarda la huella (token_hash).
-- * consentimiento_firmas: firma del paciente (o su representante) y del profesional, con fecha, IP y huella.
--   No se puede modificar ni borrar (triggers), igual que la auditoría.
-- * consentimiento_envios: a dónde y cuándo se envió el enlace.

CREATE TABLE IF NOT EXISTS consentimiento_plantillas (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  nombre VARCHAR(150) NOT NULL,
  contenido TEXT NOT NULL,
  estado TINYINT(1) NOT NULL DEFAULT 1,
  actualizada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_plantilla_nombre (clinica_id, nombre),
  CONSTRAINT fk_plantilla_clinica FOREIGN KEY (clinica_id) REFERENCES clientes_clinicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consentimientos (
  id INT NOT NULL AUTO_INCREMENT,
  clinica_id INT NOT NULL,
  centro_id INT NOT NULL,
  paciente_id INT NOT NULL,
  medico_id INT NOT NULL,
  cita_id INT NULL,
  titulo VARCHAR(200) NOT NULL,
  contenido MEDIUMTEXT NOT NULL,
  estado ENUM('pendiente','firmado','rechazado','revocado','anulado') NOT NULL DEFAULT 'pendiente',
  motivo_cierre VARCHAR(500) NULL COMMENT 'Motivo de la revocatoria o de la anulación',
  fecha_cierre DATETIME NULL,
  token_hash CHAR(64) NULL,
  token_canal ENUM('pantalla','enlace') NULL,
  token_expira DATETIME NULL,
  token_intentos TINYINT NOT NULL DEFAULT 0,
  creado_por INT NOT NULL,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_consentimiento_token (token_hash),
  KEY idx_consentimiento_lista (clinica_id, centro_id, estado),
  KEY idx_consentimiento_paciente (paciente_id),
  CONSTRAINT fk_consentimiento_centro FOREIGN KEY (centro_id) REFERENCES centros_medicos (id),
  CONSTRAINT fk_consentimiento_paciente FOREIGN KEY (paciente_id) REFERENCES usuarios_clinicas (id),
  CONSTRAINT fk_consentimiento_medico FOREIGN KEY (medico_id) REFERENCES usuarios_clinicas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consentimiento_firmas (
  id INT NOT NULL AUTO_INCREMENT,
  consentimiento_id INT NOT NULL,
  parte ENUM('paciente','profesional') NOT NULL,
  decision ENUM('acepta','rechaza') NOT NULL DEFAULT 'acepta',
  firmante_nombre VARCHAR(150) NOT NULL,
  firmante_documento VARCHAR(40) NOT NULL,
  representa VARCHAR(250) NULL COMMENT 'Parentesco y motivo, si firma un representante',
  motivo VARCHAR(500) NULL COMMENT 'Por qué no acepta',
  canal ENUM('pantalla','enlace','sistema') NOT NULL,
  firma MEDIUMTEXT NOT NULL COMMENT 'PNG en base64',
  fecha DATETIME NOT NULL,
  ip VARCHAR(45) NOT NULL,
  navegador VARCHAR(255) NOT NULL,
  huella CHAR(64) NOT NULL COMMENT 'SHA-256 del documento, la firma y estos datos',
  PRIMARY KEY (id),
  UNIQUE KEY uq_firma_parte (consentimiento_id, parte),
  CONSTRAINT fk_firma_consentimiento FOREIGN KEY (consentimiento_id) REFERENCES consentimientos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS consentimiento_envios (
  id INT NOT NULL AUTO_INCREMENT,
  consentimiento_id INT NOT NULL,
  medio ENUM('correo','whatsapp') NOT NULL,
  destino VARCHAR(150) NOT NULL,
  usuario_id INT NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_envio_consentimiento (consentimiento_id),
  CONSTRAINT fk_envio_consentimiento FOREIGN KEY (consentimiento_id) REFERENCES consentimientos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS trg_firmas_no_update BEFORE UPDATE ON consentimiento_firmas
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las firmas no se pueden modificar';

CREATE TRIGGER IF NOT EXISTS trg_firmas_no_delete BEFORE DELETE ON consentimiento_firmas
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las firmas no se pueden borrar';

-- Permiso: los roles que ya manejan el ingreso de las citas (médicos, recepción, enfermería)
INSERT INTO permisos (slug, descripcion, categoria)
SELECT 'consentimientos.gestionar', 'Consentimientos informados: preparar, enviar y firmar', 'Atención Médica'
WHERE NOT EXISTS (SELECT 1 FROM permisos WHERE slug = 'consentimientos.gestionar');

INSERT IGNORE INTO rol_permisos (rol_id, permiso_id)
SELECT rp.rol_id, p.id
FROM rol_permisos rp
INNER JOIN permisos pc ON pc.id = rp.permiso_id AND pc.slug = 'citas.estados'
INNER JOIN permisos p ON p.slug = 'consentimientos.gestionar';

INSERT IGNORE INTO clinica_rol_permisos (clinica_id, rol_id, permiso_id)
SELECT rp.clinica_id, rp.rol_id, p.id
FROM clinica_rol_permisos rp
INNER JOIN permisos pc ON pc.id = rp.permiso_id AND pc.slug = 'citas.estados'
INNER JOIN permisos p ON p.slug = 'consentimientos.gestionar';
