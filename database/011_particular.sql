-- =====================================================================
--  Migración 011: Sección Particular (primero se cobra, después se atiende)
--  MariaDB 10.4+ · Se puede ejecutar más de una vez.
--
--  Permiso "particular.admision": cobrar al paciente particular (cita agendada o atención inmediata),
--  emitir su factura y enviarlo a la sala de espera. Lo reciben los roles que ya pueden facturar.
-- =====================================================================

INSERT INTO permisos (slug, descripcion, categoria)
SELECT 'particular.admision', 'Atención particular: cobrar antes de atender y enviar a sala', 'Particular'
WHERE NOT EXISTS (SELECT 1 FROM permisos WHERE slug = 'particular.admision');

INSERT IGNORE INTO rol_permisos (rol_id, permiso_id)
SELECT rp.rol_id, p.id
FROM rol_permisos rp
INNER JOIN permisos pf ON pf.id = rp.permiso_id AND pf.slug = 'financiero.facturar'
INNER JOIN permisos p ON p.slug = 'particular.admision';
