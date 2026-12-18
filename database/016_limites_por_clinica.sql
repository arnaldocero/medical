-- 016: Límites de médicos y de usuarios del personal por clínica.
-- EJECUTAR ANTES de actualizar el código de HMS y de HMSadmin. Se puede ejecutar más de una vez.
--
-- * planes.max_medicos: médicos activos que permite el plan (NULL = sin límite).
-- * planes.max_usuarios (ya existía) pasa a contar solo el personal que NO es médico
--   (Admin, Recepción, Contador...). Los pacientes nunca cuentan.
-- * clientes_clinicas.limite_*: excepción de esa clínica. NULL = el de su plan; 0 = sin límite.

ALTER TABLE planes ADD COLUMN IF NOT EXISTS max_medicos INT NULL AFTER precio_mensual;
ALTER TABLE clientes_clinicas ADD COLUMN IF NOT EXISTS limite_medicos INT NULL AFTER modulos_inactivos;
ALTER TABLE clientes_clinicas ADD COLUMN IF NOT EXISTS limite_usuarios INT NULL AFTER limite_medicos;
