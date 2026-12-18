<?php
require_once __DIR__ . '/sede.php';

/**
 * En cada petición con base de datos (config/db.php) la sesión se pone al día con el usuario:
 *  - Desactivado, pasado a otra clínica o convertido en paciente: la sesión termina. El asistente también la pierde si desactivan a su médico.
 *  - Contraseña cambiada (por él desde otro equipo, por el administrador o con el enlace del correo): la sesión termina.
 *  - Rol o permisos cambiados: se aplican en esta misma petición.
 *  - Sede de trabajo quitada (o desactivada): no se atiende la petición y se le avisa, con otra sede si la tiene.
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

    $_SESSION['rol'] = intval($u['rol_id']);
    $_SESSION['nombre'] = $u['nombre'];
    cargarPermisosUsuario($pdo, $u['rol_id']);
    // Vuelve a elegir la misma sede: así también se actualiza la lista de sedes permitidas
    if (sedeSeleccionada() && !seleccionarSede($pdo, $_SESSION['centro'])) {
        perderSede($pdo);
    }
}

/**
 * Ya no puede trabajar en su sede. Nunca se sigue con la petición: lo que estaba llenando para esa sede
 * quedaría guardado en otra. Las pantallas van al inicio (o a elegir sede); las peticiones AJAX responden 401.
 */
function perderSede(PDO $pdo): void
{
    $mensaje = 'Ya no tiene acceso a ' . ($_SESSION['centro'] ? 'la sede ' . $_SESSION['centro_nombre'] : 'todas las sedes') . '.';
    olvidarSede();
    if (autoseleccionarSede($pdo)) {
        $mensaje .= ' Ahora está trabajando en ' . $_SESSION['centro_nombre'] . '.';
    }
    if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['logout.php', 'seleccionar_sede.php'], true)) {
        return;
    }
    $_SESSION['security_error'] = $mensaje;
    responderYSalir('index.php', $mensaje);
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
    responderYSalir($destino, $mensaje);
}

/** Pantalla: redirige. AJAX: 401 con el destino, al que va layout/footer.php. */
function responderYSalir(string $destino, string $mensaje): void
{
    if (basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'ajax') {
        header('Content-Type: application/json', true, 401);
        echo json_encode(['status' => 'error', 'message' => $mensaje, 'login' => $destino], JSON_UNESCAPED_UNICODE);
    } else {
        header("Location: $destino");
    }
    exit();
}
