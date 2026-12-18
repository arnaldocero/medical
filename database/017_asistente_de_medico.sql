-- 017: Asistente del médico (subusuario de recepción para consultorios pequeños).
-- EJECUTAR ANTES de actualizar el código de HMS. Se puede ejecutar más de una vez.
--
-- usuarios_clinicas.medico_asistido_id: médico para el que trabaja el usuario.
--   NULL = usuario normal. Con valor, solo ve y maneja las citas y cobros de ese médico,
--   no entra a lo clínico y sus permisos son fijos (config/asistente.php), sin importar su rol.
--   Cuenta dentro del límite de usuarios del personal.

ALTER TABLE usuarios_clinicas ADD COLUMN IF NOT EXISTS medico_asistido_id INT NULL AFTER rol_id;
ALTER TABLE usuarios_clinicas ADD INDEX IF NOT EXISTS idx_medico_asistido (medico_asistido_id);
