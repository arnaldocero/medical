<?php
require_once __DIR__ . '/sede.php';

/**
 * En cada petición con base de datos (config/db.php): si desactivaron al usuario, su sesión termina de inmediato.
 * El asistente de un médico también la pierde si desactivan a su médico.
 */
function verificarSesionActiva(PDO $pdo): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['id'])) {
        return;
    }
    $stmt = $pdo->prepare('SELECT estado FROM usuarios_clinicas WHERE id = ?');
    $stmt->execute([intval($_SESSION['id'])]);
    if (intval($stmt->fetchColumn()) !== 1) {
        cerrarSesionDesactivada('login.php?desactivado=1', 'Su usuario fue desactivado. Consulte con el administrador de la clínica.');
    }
    if (esAsistente() && !asistenteVigente($pdo, intval($_SESSION['id']), medicoAsistidoId())) {
        cerrarSesionDesactivada('login.php?asistente=1', 'Su acceso como asistente fue desactivado. Consulte con su médico.');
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
