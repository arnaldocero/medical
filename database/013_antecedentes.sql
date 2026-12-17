-- =====================================================================
--  Migración 013: Antecedentes en la historia clínica
--  MariaDB 10.4+ · Se puede ejecutar más de una vez.
--
--  Una fila por antecedente registrado en una atención: grupo (patologicos, quirurgicos,
--  traumatologicos, transfusionales, alergicos, farmacologicos, familiares, hospitalarios),
--  ítem (p. ej. diabetes; "general" en los grupos de texto), si lo presenta (SI / NO) y el detalle.
--  Cada atención guarda los antecedentes completos; la siguiente atención parte de ellos.
--  Catálogo de grupos e ítems: config/antecedentes.php
-- =====================================================================

CREATE TABLE IF NOT EXISTS historias_antecedentes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    historia_clinica_id INT NOT NULL,
    paciente_id INT NOT NULL,
    grupo VARCHAR(20) NOT NULL,
    item VARCHAR(30) NOT NULL,
    presente CHAR(2) NULL,
    detalle VARCHAR(1000) NULL,
    KEY idx_antecedentes_historia (historia_clinica_id),
    KEY idx_antecedentes_paciente (paciente_id, grupo, item),
    CONSTRAINT fk_antecedentes_historia FOREIGN KEY (historia_clinica_id) REFERENCES historias_clinicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
