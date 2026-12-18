<?php
/**
 * Clasificación de roles por módulo de gestión.
 *
 * - Médicos   → se crean y editan SOLO en "Gestión Médicos" (medicos.php)
 * - Pacientes → se crean y editan SOLO en "Gestión Pacientes" (pacientes.php)
 * - Personal del sistema (cualquier otro rol: Admin, Recepción, Contador, Enfermera...)
 *             → se crean y editan SOLO en "Gestión Usuarios" (usuarios.php)
 *
 * Estos IDs son roles base del sistema (roles_clinicas.clinica_id NULL), comunes a todas las clínicas.
 * Cada clínica puede tener su propia versión de los permisos de un rol base y crear roles propios.
 * OJO: una migración que agregue un permiso a los roles base (rol_permisos) debe agregarlo también en
 *      clinica_rol_permisos, o no les llegará a las clínicas que personalizaron ese rol.
 * Los roles nuevos que no estén en estas listas se consideran personal del sistema.
 */

define('ROLES_MEDICOS', [2, 6, 7, 12]);   // Medico, Medico Especialista, Medico General, Odontólogo
define('ROLES_PACIENTES', [5, 8, 9]);     // Paciente, Paciente Beneficiario, Paciente Particular

/**
 * Permisos de Gestión Usuarios. "usuarios.administrar" equivale a tenerlos todos.
 * Acciones: ver, crear, editar, eliminar, asignar_sede.
 */
function permisosUsuarios($accion) {
    return ["usuarios.$accion", 'usuarios.administrar'];
}

function puedeUsuarios($accion) {
    foreach (permisosUsuarios($accion) as $slug) {
        if (tienePermiso($slug)) {
            return true;
        }
    }
    return false;
}

/**
 * Solo el Administrador puede crear, editar, desactivar o cambiar sedes de usuarios con rol Admin.
 * Evita que alguien con permisos de usuarios se dé acceso total creando un Admin.
 */
function puedeTocarRol($rolId) {
    return esAdmin() || intval($rolId) !== ROL_ADMIN;
}

/**
 * Lista de IDs para usar dentro de un IN (...) de SQL. Solo enteros, segura para concatenar.
 */
function listaSqlRoles(array $ids) {
    return implode(',', array_map('intval', $ids));
}

function esRolMedico($rolId) {
    return in_array(intval($rolId), ROLES_MEDICOS, true);
}

function esRolPaciente($rolId) {
    return in_array(intval($rolId), ROLES_PACIENTES, true);
}

function esRolPersonal($rolId) {
    return intval($rolId) > 0 && !esRolMedico($rolId) && !esRolPaciente($rolId);
}

/**
 * Condición SQL: roles que puede usar la clínica de la sesión (los base y los suyos).
 */
function sqlRolesDeClinica($columna = 'clinica_id') {
    return "($columna IS NULL OR $columna = " . intval($_SESSION['clinica'] ?? 0) . ')';
}

/** El rol existe y lo puede usar la clínica de la sesión (no es de otra clínica). */
function rolDeClinica($pdo, $rolId) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM roles_clinicas WHERE id = ? AND ' . sqlRolesDeClinica());
    $stmt->execute([intval($rolId)]);
    return $stmt->fetchColumn() > 0;
}

/** La clínica tiene su propia versión de los permisos de este rol base. */
function rolPersonalizado($pdo, $rolId, $clinicaId) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM clinica_roles WHERE clinica_id = ? AND rol_id = ?');
    $stmt->execute([intval($clinicaId), intval($rolId)]);
    return $stmt->fetchColumn() > 0;
}

/** Permisos del rol en esa clínica: [id => slug]. Usa su versión si la tiene; si no, la plantilla. */
function permisosDelRol($pdo, $rolId, $clinicaId) {
    if (rolPersonalizado($pdo, $rolId, $clinicaId)) {
        $stmt = $pdo->prepare('SELECT p.id, p.slug FROM clinica_rol_permisos rp JOIN permisos p ON p.id = rp.permiso_id WHERE rp.clinica_id = ? AND rp.rol_id = ? ORDER BY p.slug');
        $stmt->execute([intval($clinicaId), intval($rolId)]);
    } else {
        $stmt = $pdo->prepare('SELECT p.id, p.slug FROM rol_permisos rp JOIN permisos p ON p.id = rp.permiso_id WHERE rp.rol_id = ? ORDER BY p.slug');
        $stmt->execute([intval($rolId)]);
    }
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/**
 * Roles del personal del sistema (excluye médicos y pacientes), para Gestión Usuarios.
 */
function obtenerRolesPersonal($pdo) {
    $excluir = listaSqlRoles(array_merge(ROLES_MEDICOS, ROLES_PACIENTES));
    return $pdo->query("SELECT id, nombre_rol FROM roles_clinicas WHERE id NOT IN ($excluir) AND " . sqlRolesDeClinica() . " ORDER BY nombre_rol ASC")
               ->fetchAll(PDO::FETCH_ASSOC);
}

function obtenerRolesMedicos($pdo) {
    return $pdo->query("SELECT id, nombre_rol FROM roles_clinicas WHERE id IN (" . listaSqlRoles(ROLES_MEDICOS) . ") ORDER BY nombre_rol ASC")
               ->fetchAll(PDO::FETCH_ASSOC);
}

function obtenerRolesPacientes($pdo) {
    return $pdo->query("SELECT id, nombre_rol FROM roles_clinicas WHERE id IN (" . listaSqlRoles(ROLES_PACIENTES) . ") ORDER BY id ASC")
               ->fetchAll(PDO::FETCH_ASSOC);
}
