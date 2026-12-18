-- 019: Cancelar y reprogramar citas, con motivo e historial.
-- EJECUTAR ANTES de actualizar el código de HMS. Se puede ejecutar más de una vez.
--
-- Cada cancelación o cambio de fecha, hora o médico deja una fila. La cita conserva su número, su factura y su servicio.

CREATE TABLE IF NOT EXISTS citas_cambios (
  id INT NOT NULL AUTO_INCREMENT,
  cita_id INT NOT NULL,
  tipo ENUM('cancelada','reprogramada') NOT NULL,
  solicitado_por ENUM('paciente','clinica') NOT NULL,
  motivo VARCHAR(300) NOT NULL,
  fecha_anterior DATE NOT NULL,
  hora_anterior TIME NOT NULL,
  medico_anterior INT NOT NULL,
  fecha_nueva DATE NULL,
  hora_nueva TIME NULL,
  medico_nuevo INT NULL,
  usuario_id INT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_citacambio_cita (cita_id),
  CONSTRAINT fk_citacambio_cita FOREIGN KEY (cita_id) REFERENCES citas_medicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
