<?php
/** Reactiva a un usuario del personal o a un médico desactivado (botón "Inactivos"). Respeta el límite de la clínica. */
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');
session_start();
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/inactivos.php';
$tipo = ($_POST['tipo'] ?? '') === 'medicos' ? 'medicos' : 'usuarios';
requerirPermisoAJAX(permisosReactivar($tipo));
require_once '../config/db.php';

$responder = function (string $status, string $message) {
    echo json_encode(['status' => $status, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit();
};

try {
    $pdo->beginTransaction();
    // Bloquea la clínica: dos reactivaciones a la vez no pasan del límite
    $cupo = cupoClinica($pdo, $tipo, true);
    $id = intval($_POST['id'] ?? 0);
    $u = $id > 0 ? (obtenerInactivos($pdo, $tipo, $id)[0] ?? null) : null;
    if (!$u) {
        throw new Exception('Ese usuario no está en la lista de inactivos. Recargue la página.');
    }
    if (cupoLleno($cupo)) {
        throw new Exception(mensajeCupoLleno($cupo, $tipo));
    }

    // Cuentas repetidas de antes de la validación: el inicio de sesión no sabría cuál es
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios_clinicas WHERE id <> ? AND estado = 1 AND rol_id NOT IN (" . listaSqlRoles(ROLES_PACIENTES) . ")
                           AND (usuario = ? OR email = ? OR (? <> '' AND (usuario = ? OR email = ?)))");
    $stmt->execute([$id, $u['usuario'], $u['usuario'], (string) $u['email'], (string) $u['email'], (string) $u['email']]);
    if ($stmt->fetchColumn()) {
        throw new Exception("Otra cuenta activa ya usa su usuario ({$u['usuario']}) o su correo. Cámbielo primero en esa cuenta.");
    }

    if ($u['medico_asistido_id']) {
        $stmt = $pdo->prepare('SELECT estado FROM usuarios_clinicas WHERE id = ?');
        $stmt->execute([$u['medico_asistido_id']]);
        if (intval($stmt->fetchColumn()) !== 1) {
            throw new Exception("Es el asistente de {$u['medico_asistido']}, que está desactivado. Reactive primero al médico.");
        }
        $stmt = $pdo->prepare('SELECT nombre FROM usuarios_clinicas WHERE medico_asistido_id = ? AND estado = 1 LIMIT 1');
        $stmt->execute([$u['medico_asistido_id']]);
        if ($otro = $stmt->fetchColumn()) {
            throw new Exception("{$u['medico_asistido']} ya tiene un asistente activo ($otro).");
        }
    }

    // Vuelve con su contraseña de antes, pero sin bloqueos, "Recordarme" ni enlaces de recuperación viejos
    $pdo->prepare('UPDATE usuarios_clinicas SET estado = 1, remember_token = NULL, token_recuperacion = NULL, expira_recuperacion = NULL, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?')->execute([$id]);
    $nota = 'Entra con su usuario y contraseña de antes; si no la recuerda, cámbiela con el botón Editar.';
    if ($tipo === 'medicos') {
        $pdo->prepare('UPDATE datos_medicos SET estado_medico = 1 WHERE usuario_id = ?')->execute([$id]);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuarios_clinicas WHERE medico_asistido_id = ? AND estado = 0');
        $stmt->execute([$id]);
        if ($stmt->fetchColumn()) {
            $nota .= ' Su asistente sigue desactivado: puede reactivarlo desde "Mi asistente".';
        }
    }
    if ($u['medico_asistido_id']) {
        copiarSedesAsistente($pdo, intval($u['medico_asistido_id']));
    }
    $pdo->commit();

    auditar($pdo, $tipo === 'medicos' ? 'medico' : 'usuario', 'reactivar', $id, ($tipo === 'medicos' ? 'Reactivó al médico ' : 'Reactivó al usuario ') . "'{$u['usuario']}' ({$u['nombre']})", ['estado' => 0], ['estado' => 1]);
    $responder('success', "{$u['nombre']} quedó activo de nuevo. $nota");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $responder('error', mensajeErrorInterno($e));
}
