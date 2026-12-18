-- 015: Roles separados por clínica.
-- EJECUTAR ANTES de actualizar el código. Se puede ejecutar más de una vez.
--
-- * roles_clinicas.clinica_id: NULL = rol base del sistema (Admin, Recepción, Médico...), común a todas;
--   con valor = rol creado por esa clínica, que solo ella ve y usa.
-- * Los permisos de los roles base en rol_permisos quedan como plantilla. Cuando una clínica los cambia,
--   su versión se guarda en clinica_roles / clinica_rol_permisos y las demás no se enteran.

ALTER TABLE roles_clinicas ADD COLUMN IF NOT EXISTS clinica_id INT NULL;
ALTER TABLE roles_clinicas ADD INDEX IF NOT EXISTS idx_rol_clinica (clinica_id);

-- Roles base que la clínica personalizó (la marca es necesaria: puede haberlos dejado sin ningún permiso)
CREATE TABLE IF NOT EXISTS clinica_roles (
  clinica_id INT NOT NULL,
  rol_id INT NOT NULL,
  fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (clinica_id, rol_id),
  CONSTRAINT fk_clinrol_clinica FOREIGN KEY (clinica_id) REFERENCES clientes_clinicas (id) ON DELETE CASCADE,
  CONSTRAINT fk_clinrol_rol FOREIGN KEY (rol_id) REFERENCES roles_clinicas (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS clinica_rol_permisos (
  clinica_id INT NOT NULL,
  rol_id INT NOT NULL,
  permiso_id INT NOT NULL,
  PRIMARY KEY (clinica_id, rol_id, permiso_id),
  CONSTRAINT fk_clinrolperm_rol FOREIGN KEY (clinica_id, rol_id) REFERENCES clinica_roles (clinica_id, rol_id) ON DELETE CASCADE,
  CONSTRAINT fk_clinrolperm_permiso FOREIGN KEY (permiso_id) REFERENCES permisos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Los roles que ya se habían creado pasan a la clínica que los usa (sin usuarios: a la primera clínica).
-- Si alguno lo usan varias clínicas se queda como base para no dejar a nadie sin rol.
UPDATE roles_clinicas r
LEFT JOIN (SELECT rol_id, MIN(clinica_id) AS clinica, COUNT(DISTINCT clinica_id) AS clinicas
           FROM usuarios_clinicas GROUP BY rol_id) u ON u.rol_id = r.id
SET r.clinica_id = COALESCE(u.clinica, (SELECT MIN(id) FROM clientes_clinicas))
WHERE r.clinica_id IS NULL AND r.id NOT IN (1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 12) AND COALESCE(u.clinicas, 1) = 1;
