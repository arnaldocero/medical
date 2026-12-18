<?php
require_once __DIR__ . '/sede.php';

/**
 * En cada petición con base de datos (config/db.php) la sesión se pone al día con el usuario:
 *  - Desactivado, pasado a otra clínica o convertido en paciente: la sesión termina. El asistente también la pierde si desactivan a su médico.
 *  - Contraseña cambiada (por él desde otro equipo, por el administrador o con el enlace del correo): la sesión termina.
 *  - Rol o permisos cambiados: se aplican en esta misma petición.
 */
function verificarSesionActiva(PDO $pdo): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['id'])) {
        return;
    }
    $stmt = $pdo->prepare('SELECT estado, rol_id, clinica_id, nombre, password FROM usuarios_clinicas WHERE id = ?');
    $stmt->execute([intval($_SESSION['id'])]);
    $u = $stmt->fetch(PDO::FETCH_ASSOC);
    require_once __DIR__ . '/security.php';
    if (!$u || intval($u['estado']) !== 1 || intval($u['clinica_id']) !== intval($_SESSION['clinica'] ?? 0) || esRolPaciente($u['rol_id'])) {
        cerrarSesionDesactivada('login.php?desactivado=1', 'Su usuario fue desactivado. Consulte con el administrador de la clínica.');
    }
    // Las sesiones abiertas antes de existir esta huella adoptan la contraseña actual
    $_SESSION['huella_clave'] = $_SESSION['huella_clave'] ?? huellaClave($u['password']);
    if (!hash_equals($_SESSION['huella_clave'], huellaClave($u['password']))) {
        cerrarSesionDesactivada('login.php?clave=1', 'La contraseña de su usuario cambió. Inicie sesión con la nueva.');
    }
    if (esAsistente() && !asistenteVigente($pdo, intval($_SESSION['id']), medicoAsistidoId())) {
        cerrarSesionDesactivada('login.php?asistente=1', 'Su acceso como asistente fue desactivado. Consulte con su médico.');
    }

    $eraAdmin = esAdmin();
    $_SESSION['rol'] = intval($u['rol_id']);
    $_SESSION['nombre'] = $u['nombre'];
    cargarPermisosUsuario($pdo, $u['rol_id']);
    // El Admin ve todas las sedes; al dejar de serlo solo conserva las que tenga asignadas
    if ($eraAdmin !== esAdmin() && sedeSeleccionada()) {
        $centro = $_SESSION['centro'];
        olvidarSede();
        if (!seleccionarSede($pdo, $centro)) {
            autoseleccionarSede($pdo);
        }
    }
}

/** Resumen de la contraseña guardada, para notar que cambió sin dejar su hash en la sesión. */
function huellaClave(string $hash): string
{
    return hash('sha256', 'sesion|' . $hash);
}

/** Quien cambia su propia contraseña sigue trabajando en este equipo; sus otras sesiones se cierran. */
function conservarSesionPropia(int $usuarioId, string $hashNuevo): void
{
    if ($usuarioId === intval($_SESSION['id'] ?? 0)) {
        $_SESSION['huella_clave'] = huellaClave($hashNuevo);
    }
}

/** Borra la sesión y sale: las pantallas van al login; las peticiones AJAX responden 401 y layout/footer.php lleva al login. */
function cerrarSesionDesactivada(string $destino, string $mensaje): void
{
    $_SESSION = [];
    session_destroy();
    if (basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'ajax') {
        header('Content-Type: application/json', true, 401);
        echo json_encode(['status' => 'error', 'message' => $mensaje, 'login' => $destino], JSON_UNESCAPED_UNICODE);
    } else {
        header("Location: $destino");
    }
    exit();
}
