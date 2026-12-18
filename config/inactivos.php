<?php
/** Personal y médicos desactivados que el usuario de la sesión puede ver y reactivar. */
require_once __DIR__ . '/roles.php';
require_once __DIR__ . '/sede.php';

/** Reactivar suma un usuario activo: en Gestión Usuarios pide el permiso de crear. */
function permisosReactivar(string $tipo): array
{
    return $tipo === 'medicos' ? ['medicos.administrar'] : permisosUsuarios('crear');
}

/**
 * Desactivados de la clínica en las sedes visibles. $tipo: 'medicos' o 'usuarios' (personal que no es médico).
 * Con $id devuelve solo ese (o una lista vacía si no lo puede ver).
 */
function obtenerInactivos(PDO $pdo, string $tipo, int $id = 0): array
{
    $medicos = $tipo === 'medicos';
    $sql = 'SELECT u.id, u.nombre, u.usuario, u.email, u.rol_id, u.medico_asistido_id, r.nombre_rol, ma.nombre AS medico_asistido,
                   ' . ($medicos ? 'd.licencia_medica' : 'NULL') . ' AS licencia_medica
            FROM usuarios_clinicas u
            LEFT JOIN roles_clinicas r ON r.id = u.rol_id
            LEFT JOIN usuarios_clinicas ma ON ma.id = u.medico_asistido_id
            ' . ($medicos ? 'INNER JOIN datos_medicos d ON d.usuario_id = u.id' : '') . '
            WHERE u.clinica_id = ? AND u.estado = 0 AND ' . sqlUsuarioEnSedes('u.id') . '
              AND u.rol_id ' . ($medicos ? 'IN (' . listaSqlRoles(ROLES_MEDICOS) : 'NOT IN (' . listaSqlRoles(array_merge(ROLES_MEDICOS, ROLES_PACIENTES))) . ')'
        . ($id ? ' AND u.id = ' . $id : '') . ' ORDER BY u.nombre';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$_SESSION['clinica']]);
    return array_values(array_filter($stmt->fetchAll(PDO::FETCH_ASSOC), fn($u) => puedeTocarRol($u['rol_id'])));
}
