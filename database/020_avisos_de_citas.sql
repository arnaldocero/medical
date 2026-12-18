-- 020: Avisos de citas por correo (agendada, reprogramada, cancelada y recordatorio del día anterior).
-- EJECUTAR ANTES de actualizar el código de HMS. Se puede ejecutar más de una vez.
--
-- Una fila por correo. fecha_cita y hora son las que tenía la cita al avisar: si cambia, se vuelve a recordar.

CREATE TABLE IF NOT EXISTS avisos_cita (
  id INT NOT NULL AUTO_INCREMENT,
  cita_id INT NOT NULL,
  tipo ENUM('agendada','reprogramada','cancelada','recordatorio') NOT NULL,
  email VARCHAR(100) NOT NULL,
  fecha_cita DATE NOT NULL,
  hora TIME NOT NULL,
  estado ENUM('pendiente','enviado','fallido') NOT NULL DEFAULT 'pendiente',
  intentos TINYINT NOT NULL DEFAULT 0,
  creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviado DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_avisocita_cita (cita_id),
  KEY idx_avisocita_estado (estado, creado),
  CONSTRAINT fk_avisocita_cita FOREIGN KEY (cita_id) REFERENCES citas_medicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
