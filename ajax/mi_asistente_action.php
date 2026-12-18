<?php
/** "Mi asistente": el médico crea, edita, desactiva o reactiva a su propio asistente de recepción. */
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');
session_start();
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('medico.panel');
require_once '../config/db.php';

$responder = function (string $status, string $message) {
    echo json_encode(['status' => $status, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit();
};
if (!esRolMedico($_SESSION['rol'] ?? 0)) {
    $responder('error', 'Solo los médicos tienen asistente propio.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $responder('error', 'Método no permitido.');
}

$medicoId = intval($_SESSION['id']);
$clinicaId = intval($_SESSION['clinica']);
$action = $_POST['action'] ?? '';
$id = intval($_POST['id'] ?? 0);
$sqlAud = 'SELECT u.nombre, u.usuario, u.email, u.estado, u.medico_asistido_id, p.tipo_documento, p.documento_identidad, p.telefono FROM usuarios_clinicas u LEFT JOIN perfiles_usuarios p ON p.usuario_id = u.id WHERE u.id = ?';

try {
    $pdo->beginTransaction();
    // Bloquea la clínica: dos registros a la vez no pasan del límite ni crean dos asistentes
    $cupo = cupoClinica($pdo, 'usuarios', true);

    $antes = null;
    if ($id) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuarios_clinicas WHERE id = ? AND clinica_id = ? AND medico_asistido_id = ?');
        $stmt->execute([$id, $clinicaId, $medicoId]);
        if (!$stmt->fetchColumn()) {
            throw new Exception('Ese usuario no es su asistente.');
        }
        $antes = filaAuditoria($pdo, $sqlAud, [$id]);
    }

    // Al crear o reactivar: uno activo por médico y cupo en el límite de usuarios de la clínica
    $validarNuevoActivo = function () use ($pdo, $medicoId, $cupo) {
        $stmt = $pdo->prepare('SELECT nombre FROM usuarios_clinicas WHERE medico_asistido_id = ? AND estado = 1 LIMIT 1');
        $stmt->execute([$medicoId]);
        if ($actual = $stmt->fetchColumn()) {
            throw new Exception("Ya tiene un asistente activo ($actual). Desactívelo para poner otro.");
        }
        if (cupoLleno($cupo)) {
            throw new Exception(mensajeCupoLleno($cupo, 'usuarios'));
        }
    };

    if ($action === 'guardar') {
        $nombre = mb_substr(trim($_POST['nombre'] ?? ''), 0, 150);
        $usuario = mb_substr(trim($_POST['usuario'] ?? ''), 0, 50);
        $email = trim($_POST['email'] ?? '');
        $clave = (string) ($_POST['password'] ?? '');
        $tipoDoc = $_POST['tipo_doc'] ?? 'CC';
        $documento = mb_substr(trim($_POST['documento'] ?? ''), 0, 20);
        $telefono = mb_substr(trim($_POST['telefono'] ?? ''), 0, 20) ?: null;

        if ($nombre === '' || $usuario === '' || $documento === '' || !in_array($tipoDoc, ['CC', 'CE', 'Pasaporte'], true)) {
            throw new Exception('Complete el nombre, el documento y el usuario.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            throw new Exception('Escriba un correo válido: sirve para recuperar la contraseña.');
        }
        if ((!$id || $clave !== '') && strlen($clave) < 8) {
            throw new Exception('La contraseña debe tener al menos 8 caracteres.');
        }
        // El login acepta usuario o correo: ninguno puede coincidir con los de otra persona
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuarios_clinicas WHERE (usuario IN (?, ?) OR email IN (?, ?)) AND id <> ?');
        $stmt->execute([$usuario, $email, $usuario, $email, $id]);
        if ($stmt->fetchColumn()) {
            throw new Exception('Ese usuario o correo ya está en uso. Elija otro.');
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM perfiles_usuarios WHERE documento_identidad = ? AND usuario_id <> ?');
        $stmt->execute([$documento, $id]);
        if ($stmt->fetchColumn()) {
            throw new Exception('Ese documento ya está registrado en otro usuario del sistema.');
        }

        if ($id) {
            $pdo->prepare('UPDATE usuarios_clinicas SET nombre = ?, usuario = ?, email = ? WHERE id = ?')->execute([$nombre, $usuario, $email, $id]);
            if ($clave !== '') {
                // Cambiar la contraseña también desbloquea la cuenta y cierra los "Recordarme"
                $pdo->prepare('UPDATE usuarios_clinicas SET password = ?, remember_token = NULL, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?')
                    ->execute([password_hash($clave, PASSWORD_DEFAULT), $id]);
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM perfiles_usuarios WHERE usuario_id = ?');
            $stmt->execute([$id]);
            $hayPerfil = $stmt->fetchColumn() > 0;
        } else {
            $validarNuevoActivo();
            $pdo->prepare('INSERT INTO usuarios_clinicas (clinica_id, rol_id, medico_asistido_id, nombre, usuario, email, password, estado, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())')
                ->execute([$clinicaId, ROL_ASISTENTE, $medicoId, $nombre, $usuario, $email, password_hash($clave, PASSWORD_DEFAULT)]);
            $id = intval($pdo->lastInsertId());
            copiarSedesAsistente($pdo, $medicoId);
            $hayPerfil = false;
        }
        $pdo->prepare($hayPerfil
            ? 'UPDATE perfiles_usuarios SET tipo_documento = ?, documento_identidad = ?, telefono = ? WHERE usuario_id = ?'
            : "INSERT INTO perfiles_usuarios (tipo_documento, documento_identidad, telefono, usuario_id, cargo) VALUES (?, ?, ?, ?, 'ASISTENTE DE CONSULTORIO')")
            ->execute([$tipoDoc, $documento, $telefono, $id]);
        [$accionAud, $verbo, $mensaje] = $antes
            ? ['editar', 'Editó', 'Datos del asistente actualizados.']
            : ['crear', 'Creó', "Asistente creado. Ya puede entrar con el usuario $usuario."];
    } elseif ($action === 'reactivar' && $antes) {
        if (intval($antes['estado']) !== 1) {
            $validarNuevoActivo();
        }
        $pdo->prepare('UPDATE usuarios_clinicas SET estado = 1 WHERE id = ?')->execute([$id]);
        copiarSedesAsistente($pdo, $medicoId);
        [$accionAud, $verbo, $mensaje] = ['reactivar', 'Reactivó', 'Asistente reactivado.'];
    } elseif ($action === 'desactivar' && $antes) {
        $pdo->prepare('UPDATE usuarios_clinicas SET estado = 0, remember_token = NULL WHERE id = ?')->execute([$id]);
        [$accionAud, $verbo, $mensaje] = ['desactivar', 'Desactivó', 'Asistente desactivado. Ya no puede entrar al sistema.'];
    } else {
        throw new Exception('Acción no válida.');
    }

    $pdo->commit();
    $despues = filaAuditoria($pdo, $sqlAud, [$id]);
    if ($action === 'guardar' && $antes && $clave !== '') {
        $despues['cambio_de_contrasena'] = 'sí';
    }
    auditar($pdo, 'usuario', $accionAud, $id, "$verbo a su asistente '{$despues['usuario']}' ({$despues['nombre']})", $antes, $despues);
    $responder('success', $mensaje);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $responder('error', mensajeErrorInterno($e));
}
