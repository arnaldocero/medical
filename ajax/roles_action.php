<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
session_start();

if (!isset($_SESSION['id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión expirada o no válida.']);
    exit();
}

require_once '../config/db.php';
require_once '../config/security.php';
requerirSesionAJAX(); // sesión, sede y token CSRF

// Comprobación de seguridad
if ((!isset($_SESSION['rol']) || $_SESSION['rol'] != 1) && !tienePermiso('roles.administrar')) {
    echo json_encode(['status' => 'error', 'message' => 'No posee permisos administrativos para esta acción.']);
    exit();
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if (ob_get_length()) ob_clean();

try {
    // Cada clínica ve los roles base y los suyos. Al cambiar un rol base se guarda su propia versión de los permisos.
    $clinica = intval($_SESSION['clinica']);
    $obtenerRol = function ($id) use ($pdo) {
        $stmt = $pdo->prepare("SELECT id, nombre_rol, descripcion, clinica_id FROM roles_clinicas WHERE id = ? AND " . sqlRolesDeClinica());
        $stmt->execute([$id]);
        $rol = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$rol) {
            echo json_encode(['status' => 'error', 'message' => 'El rol no existe.']);
            exit();
        }
        return $rol;
    };

    // 1. LISTAR ROLES CON CONTEO DE USUARIOS (de esta clínica) Y PERMISOS
    if ($action === 'listar') {
        $stmt = $pdo->prepare("SELECT r.id, r.nombre_rol, r.descripcion, (r.clinica_id IS NULL) AS es_base, (cr.rol_id IS NOT NULL) AS personalizado,
                    (SELECT COUNT(*) FROM usuarios_clinicas u WHERE u.rol_id = r.id AND u.clinica_id = ? AND u.estado = 1) AS total_usuarios,
                    IF(cr.rol_id IS NULL,
                       (SELECT COUNT(*) FROM rol_permisos rp WHERE rp.rol_id = r.id),
                       (SELECT COUNT(*) FROM clinica_rol_permisos cp WHERE cp.rol_id = r.id AND cp.clinica_id = cr.clinica_id)) AS total_permisos
                FROM roles_clinicas r
                LEFT JOIN clinica_roles cr ON cr.rol_id = r.id AND cr.clinica_id = ?
                WHERE " . sqlRolesDeClinica('r.clinica_id') . "
                ORDER BY r.id ASC");
        $stmt->execute([$clinica, $clinica]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 2. OBTENER UN ROL Y SUS PERMISOS EN ESTA CLÍNICA
    if ($action === 'obtener') {
        $rol = $obtenerRol(intval($_POST['id'] ?? 0));
        $rol['es_base'] = $rol['clinica_id'] === null;
        unset($rol['clinica_id']);
        echo json_encode([
            'status' => 'success',
            'rol' => $rol,
            'permisos' => array_map('intval', array_keys(permisosDelRol($pdo, $rol['id'], $clinica)))
        ], JSON_UNESCAPED_UNICODE);
        exit();
    }

    // 3. GUARDAR (CREAR O EDITAR) ROL Y SINCRONIZAR PERMISOS
    if ($action === 'guardar') {
        $idRol = !empty($_POST['idRol']) ? intval($_POST['idRol']) : null;
        $rol = $idRol ? $obtenerRol($idRol) : null;
        $esBase = $rol && $rol['clinica_id'] === null;
        if ($idRol === ROL_ADMIN) {
            echo json_encode(['status' => 'warning', 'message' => 'El rol Admin siempre tiene todos los permisos: no se puede cambiar.']);
            exit();
        }
        // El nombre y la descripción de un rol base son comunes a todas las clínicas: no se cambian
        $nombre_rol = $esBase ? $rol['nombre_rol'] : trim($_POST['nombre_rol'] ?? '');
        $descripcion = $esBase ? $rol['descripcion'] : trim($_POST['descripcion'] ?? '');
        $permisos = isset($_POST['permisos']) && is_array($_POST['permisos']) ? array_unique(array_filter(array_map('intval', $_POST['permisos']), fn($p) => $p > 0)) : [];

        if ($nombre_rol === '') {
            echo json_encode(['status' => 'warning', 'message' => 'El nombre del rol es obligatorio.']);
            exit();
        }

        $antesAud = $rol ? ['nombre_rol' => $rol['nombre_rol'], 'descripcion' => $rol['descripcion'], 'permisos' => array_values(permisosDelRol($pdo, $idRol, $clinica))] : null;

        // El nombre no se repite entre los roles que ve la clínica (otra clínica sí puede usar el mismo)
        if (!$esBase) {
            $stmtCheck = $pdo->prepare("SELECT id FROM roles_clinicas WHERE nombre_rol = ? AND id != ? AND " . sqlRolesDeClinica());
            $stmtCheck->execute([$nombre_rol, $idRol ?? 0]);
            if ($stmtCheck->fetch()) {
                echo json_encode(['status' => 'warning', 'message' => 'Ya existe un rol con ese nombre.']);
                exit();
            }
        }

        $pdo->beginTransaction();
        if ($esBase) {
            $targetId = $idRol;
            $pdo->prepare("INSERT IGNORE INTO clinica_roles (clinica_id, rol_id) VALUES (?, ?)")->execute([$clinica, $idRol]);
            $pdo->prepare("DELETE FROM clinica_rol_permisos WHERE clinica_id = ? AND rol_id = ?")->execute([$clinica, $idRol]);
            $stmtInsPerm = $pdo->prepare("INSERT INTO clinica_rol_permisos (clinica_id, rol_id, permiso_id) VALUES ($clinica, ?, ?)");
            $msg = 'Permisos actualizados solo para su clínica. Los usuarios con este rol los verán al volver a iniciar sesión.';
        } else {
            if ($idRol) {
                $pdo->prepare("UPDATE roles_clinicas SET nombre_rol = ?, descripcion = ? WHERE id = ? AND clinica_id = ?")->execute([$nombre_rol, $descripcion, $idRol, $clinica]);
                $targetId = $idRol;
                $msg = 'Rol actualizado exitosamente.';
            } else {
                $pdo->prepare("INSERT INTO roles_clinicas (nombre_rol, descripcion, clinica_id) VALUES (?, ?, ?)")->execute([$nombre_rol, $descripcion, $clinica]);
                $targetId = intval($pdo->lastInsertId());
                $msg = 'Rol creado exitosamente.';
            }
            $pdo->prepare("DELETE FROM rol_permisos WHERE rol_id = ?")->execute([$targetId]);
            $stmtInsPerm = $pdo->prepare("INSERT INTO rol_permisos (rol_id, permiso_id) VALUES (?, ?)");
        }
        foreach ($permisos as $permisoId) {
            $stmtInsPerm->execute([$targetId, $permisoId]);
        }
        $pdo->commit();

        auditar($pdo, 'rol', $idRol ? 'editar' : 'crear', $targetId, ($idRol ? 'Editó' : 'Creó') . " el rol $nombre_rol y sus permisos", $antesAud,
            ['nombre_rol' => $nombre_rol, 'descripcion' => $descripcion, 'permisos' => array_values(permisosDelRol($pdo, $targetId, $clinica))]);
        echo json_encode(['status' => 'success', 'message' => $msg]);
        exit();
    }

    // 4. VOLVER A LOS PERMISOS ORIGINALES DE UN ROL BASE
    if ($action === 'restablecer') {
        $rol = $obtenerRol(intval($_POST['id'] ?? 0));
        if (!rolPersonalizado($pdo, $rol['id'], $clinica)) {
            echo json_encode(['status' => 'warning', 'message' => 'Este rol ya tiene los permisos originales.']);
            exit();
        }
        $antesAud = ['permisos' => array_values(permisosDelRol($pdo, $rol['id'], $clinica))];
        $pdo->prepare("DELETE FROM clinica_roles WHERE clinica_id = ? AND rol_id = ?")->execute([$clinica, $rol['id']]);
        auditar($pdo, 'rol', 'restablecer', $rol['id'], "Devolvió el rol {$rol['nombre_rol']} a los permisos originales", $antesAud,
            ['permisos' => array_values(permisosDelRol($pdo, $rol['id'], $clinica))]);
        echo json_encode(['status' => 'success', 'message' => 'El rol volvió a los permisos originales.']);
        exit();
    }

    // 5. ELIMINAR UN ROL PROPIO DE LA CLÍNICA
    if ($action === 'eliminar') {
        $rol = $obtenerRol(intval($_POST['id'] ?? 0));
        if ($rol['clinica_id'] === null) {
            echo json_encode(['status' => 'warning', 'message' => 'Los roles base del sistema no se pueden eliminar.']);
            exit();
        }

        $stmtCheckUsers = $pdo->prepare("SELECT COUNT(*) FROM usuarios_clinicas WHERE rol_id = ?");
        $stmtCheckUsers->execute([$rol['id']]);
        $totalUsuarios = intval($stmtCheckUsers->fetchColumn());
        if ($totalUsuarios > 0) {
            echo json_encode([
                'status' => 'warning',
                'message' => "No se puede eliminar el rol porque tiene {$totalUsuarios} usuario(s) asignado(s). Reasigne a los usuarios antes de continuar."
            ]);
            exit();
        }

        $antesAud = ['nombre_rol' => $rol['nombre_rol'], 'permisos' => array_values(permisosDelRol($pdo, $rol['id'], $clinica))];
        // Sus permisos se borran en cascada
        $pdo->prepare("DELETE FROM roles_clinicas WHERE id = ? AND clinica_id = ?")->execute([$rol['id'], $clinica]);
        auditar($pdo, 'rol', 'eliminar', $rol['id'], "Eliminó el rol {$rol['nombre_rol']}", $antesAud);
        echo json_encode(['status' => 'success', 'message' => 'Rol eliminado exitosamente.']);
        exit();
    }

    echo json_encode(['status' => 'error', 'message' => 'Acción no reconocida.']);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
    exit();
}