-- =====================================================================
--  Migración 014: Fórmula médica con el contenido legal, órdenes y remisiones
--  MariaDB 10.4+ · Se puede ejecutar más de una vez.
--
--  1. Fórmula (Decreto 780 de 2016, art. 2.5.3.10.16): cada medicamento con dosis, vía,
--     frecuencia y duración por separado; vigencia de la fórmula; y la fórmula queda ligada
--     a la atención (historia_clinica_id). Las fórmulas anteriores se ligan a su atención
--     por paciente, médico, día y diagnóstico.
--  2. Órdenes médicas (laboratorio, imágenes, procedimientos, otros) y remisiones a otro
--     servicio o especialidad, con sus ítems (CUPS opcional).
-- =====================================================================

-- 1. Fórmula médica
ALTER TABLE formulas_medicas ADD COLUMN IF NOT EXISTS historia_clinica_id INT NULL AFTER centro_id;
ALTER TABLE formulas_medicas ADD COLUMN IF NOT EXISTS vigencia_dias SMALLINT NULL AFTER observaciones;
ALTER TABLE formulas_medicas ADD INDEX IF NOT EXISTS idx_formula_historia (historia_clinica_id);

ALTER TABLE formula_detalles ADD COLUMN IF NOT EXISTS dosis VARCHAR(60) NULL AFTER dosificacion;
ALTER TABLE formula_detalles ADD COLUMN IF NOT EXISTS via_administracion VARCHAR(40) NULL AFTER dosis;
ALTER TABLE formula_detalles ADD COLUMN IF NOT EXISTS frecuencia VARCHAR(60) NULL AFTER via_administracion;
ALTER TABLE formula_detalles ADD COLUMN IF NOT EXISTS duracion VARCHAR(60) NULL AFTER frecuencia;

-- Fórmulas anteriores: ligarlas a su atención (mismo paciente, médico, día y diagnóstico)
UPDATE formulas_medicas f
INNER JOIN pacientes_datos pd ON pd.id = f.paciente_id
INNER JOIN datos_medicos dm ON dm.id = f.medico_id
INNER JOIN historias_clinicas hc ON hc.paciente_id = pd.usuario_id AND hc.medico_id = dm.usuario_id
       AND DATE(hc.fecha_registro) = DATE(f.fecha_prescripcion)
INNER JOIN diagnosticos d ON d.id = hc.diagnostico_id AND d.codigo_cie COLLATE utf8mb4_general_ci = f.diagnostico_cie10 COLLATE utf8mb4_general_ci
SET f.historia_clinica_id = hc.id
WHERE f.historia_clinica_id IS NULL;

-- 2. Órdenes y remisiones (paciente y médico: ids de usuarios_clinicas, como en historias_clinicas)
CREATE TABLE IF NOT EXISTS ordenes_medicas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clinica_id INT NOT NULL,
    centro_id INT NULL,
    historia_clinica_id INT NULL,
    paciente_id INT NOT NULL,
    medico_id INT NOT NULL,
    tipo ENUM('ORDEN', 'REMISION') NOT NULL,
    categoria VARCHAR(20) NOT NULL,
    servicio_destino VARCHAR(150) NULL,
    prioridad ENUM('PRIORITARIA', 'NO PRIORITARIA') NULL,
    motivo TEXT NULL,
    observaciones TEXT NULL,
    fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_orden_historia (historia_clinica_id),
    KEY idx_orden_paciente (paciente_id),
    KEY idx_orden_clinica (clinica_id, fecha_registro),
    CONSTRAINT fk_orden_historia FOREIGN KEY (historia_clinica_id) REFERENCES historias_clinicas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orden_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    codigo_cups VARCHAR(10) NULL,
    descripcion VARCHAR(300) NOT NULL,
    cantidad SMALLINT NOT NULL DEFAULT 1,
    observacion VARCHAR(300) NULL,
    KEY idx_item_orden (orden_id),
    CONSTRAINT fk_item_orden FOREIGN KEY (orden_id) REFERENCES ordenes_medicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
