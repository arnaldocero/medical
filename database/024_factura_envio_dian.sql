-- ============================================================================
-- 024 · Envío de facturas y notas crédito a la DIAN (software propio) y correo al cliente con XML y PDF
-- Ejecutar en phpMyAdmin ANTES de "Update from Remote". Se puede ejecutar más de una vez.
-- ============================================================================

ALTER TABLE fe_documentos
  ADD COLUMN IF NOT EXISTS archivo VARCHAR(30) NULL COMMENT 'Nombre DIAN sin prefijo: NIT + 000 + año + consecutivo hexadecimal',
  ADD COLUMN IF NOT EXISTS huella CHAR(64) NULL COMMENT 'Datos con que se firmó: si no cambian, se reenvía el mismo XML',
  ADD COLUMN IF NOT EXISTS track_id VARCHAR(100) NULL COMMENT 'Número de atención del set de pruebas',
  ADD COLUMN IF NOT EXISTS respuesta_xml LONGTEXT NULL COMMENT 'ApplicationResponse: validación de la DIAN',
  ADD COLUMN IF NOT EXISTS validado_en DATETIME NULL,
  ADD COLUMN IF NOT EXISTS correo_estado VARCHAR(12) NULL COMMENT 'enviado, fallido o sin_correo',
  ADD COLUMN IF NOT EXISTS correo_para VARCHAR(150) NULL,
  ADD COLUMN IF NOT EXISTS correo_en DATETIME NULL,
  ADD COLUMN IF NOT EXISTS correo_intentos TINYINT NOT NULL DEFAULT 0;

-- Consecutivo anual de archivos por NIT (la DIAN pide reiniciarlo cada 1 de enero)
CREATE TABLE IF NOT EXISTS fe_archivos (
  nit VARCHAR(15) NOT NULL,
  anio SMALLINT NOT NULL,
  ultimo INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (nit, anio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
