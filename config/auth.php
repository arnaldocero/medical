<?php
/**
 * Utilidades de autenticación: inicio de sesión, "Recordarme" y cierre de sesión.
 * Requiere que $pdo (config/db.php) y config/security.php estén cargados.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

define('REMEMBER_COOKIE', 'c_remember');
define('REMEMBER_DIAS', 30);

/**
 * Indica si la petición actual llega por HTTPS (para marcar la cookie como Secure).
 */
function esConexionSegura() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/**
 * Crea o borra la cookie de "Recordarme" con parámetros seguros.
 */
function escribirCookieRecordarme($valor, $expira) {
    setcookie(REMEMBER_COOKIE, $valor, [
        'expires'  => $expira,
        'path'     => '/',
        'secure'   => esConexionSegura(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Registra al usuario en la sesión y carga sus permisos.
 */
function iniciarSesionUsuario($pdo, array $usuario) {
    // Nuevo ID de sesión para evitar fijación de sesión
    session_regenerate_id(true);

    $_SESSION['id'] = $usuario['id'];
    $_SESSION['nombre'] = $usuario['nombre'];
    $_SESSION['rol'] = $usuario['rol_id'];
    $_SESSION['clinica'] = $usuario['clinica_id'];
    $_SESSION['huella_clave'] = huellaClave($usuario['password']);
    unset($_SESSION['medico_asistido']);
    if (!empty($usuario['medico_asistido_id'])) {
        $_SESSION['medico_asistido'] = intval($usuario['medico_asistido_id']);
    }

    cargarPermisosUsuario($pdo, $usuario['rol_id']);
    try {
        cargarConfiguracionClinica($pdo, $usuario['clinica_id']);
    } catch (PDOException $e) {
        // Sin la migración 012: configuración por defecto (todo activo, facturación mixta)
    }

    // La sede se elige después de iniciar sesión (o se asigna sola si solo tiene una)
    olvidarSede();
}

/**
 * Lo que se guarda en la base por cada "Recordarme". Incluye la contraseña: al cambiarla, desde donde sea, deja de servir.
 */
function hashRecordarme($token, $hashClave) {
    return hash('sha256', $token . '|' . $hashClave);
}

/**
 * Genera un token nuevo, guarda su hash en BD y lo envía en la cookie "Recordarme".
 */
function crearTokenRecordarme($pdo, $usuarioId) {
    $token = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare('SELECT password FROM usuarios_clinicas WHERE id = ?');
    $stmt->execute([$usuarioId]);
    $pdo->prepare("UPDATE usuarios_clinicas SET remember_token = ? WHERE id = ?")
        ->execute([hashRecordarme($token, $stmt->fetchColumn()), $usuarioId]);

    escribirCookieRecordarme($usuarioId . ':' . $token, time() + REMEMBER_DIAS * 24 * 60 * 60);
}

/**
 * Invalida el token "Recordarme" del usuario y borra la cookie del navegador.
 */
function borrarTokenRecordarme($pdo, $usuarioId = null) {
    if ($usuarioId) {
        $pdo->prepare("UPDATE usuarios_clinicas SET remember_token = NULL WHERE id = ?")
            ->execute([$usuarioId]);
    }
    escribirCookieRecordarme('', time() - 3600);
    unset($_COOKIE[REMEMBER_COOKIE]);
}

/**
 * Si no hay sesión activa pero existe una cookie "Recordarme" válida, restaura la sesión.
 * El token se rota en cada uso.
 *
 * @return bool True si el usuario quedó autenticado.
 */
function restaurarSesionDesdeCookie($pdo) {
    if (isset($_SESSION['id'])) {
        return true;
    }

    $cookie = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (strpos($cookie, ':') === false) {
        return false;
    }

    list($usuarioId, $token) = explode(':', $cookie, 2);
    $usuarioId = intval($usuarioId);

    if ($usuarioId <= 0 || $token === '') {
        borrarTokenRecordarme($pdo);
        return false;
    }

    $stmt = $pdo->prepare("SELECT * FROM usuarios_clinicas WHERE id = ? AND estado = 1 LIMIT 1");
    $stmt->execute([$usuarioId]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario || esRolPaciente($usuario['rol_id']) || empty($usuario['remember_token'])
        || !hash_equals($usuario['remember_token'], hashRecordarme($token, $usuario['password']))) {
        borrarTokenRecordarme($pdo);
        return false;
    }

    if (!empty($usuario['medico_asistido_id']) && !asistenteVigente($pdo, $usuarioId, intval($usuario['medico_asistido_id']))) {
        borrarTokenRecordarme($pdo, $usuarioId);
        return false;
    }

    iniciarSesionUsuario($pdo, $usuario);
    crearTokenRecordarme($pdo, $usuario['id']);
    return true;
}

/**
 * Protege una pantalla (vista PHP). Llamar al inicio de la página, justo después de session_start().
 *
 * 1. Si no hay sesión pero existe una cookie "Recordarme" válida, la restaura.
 * 2. Sin sesión: redirige al login.
 * 3. Sin el permiso: redirige al inicio con un aviso de acceso denegado.
 *
 * @param string|array $permisos Slug requerido, o lista de slugs (basta con tener uno).
 *                               Lista vacía = solo exige sesión.
 */
function protegerPagina($permisos = []) {
    global $pdo;

    if (!isset($_SESSION['id'])) {
        restaurarSesionDesdeCookie($pdo);
    }

    if (!isset($_SESSION['id'], $_SESSION['clinica'])) {
        header("Location: login.php");
        exit();
    }

    // Clínica suspendida o con la suscripción vencida: se cierra la sesión
    try {
        refrescarConfiguracionClinica($pdo);
    } catch (PDOException $e) {
        // Sin la migración 012 se sigue con la configuración por defecto
    }
    if (empty(configuracionClinica()['habilitada'])) {
        $_SESSION = [];
        session_destroy();
        header("Location: login.php?suspendida=1");
        exit();
    }

    // Sede de trabajo: se asigna sola si el usuario tiene una; si no, debe elegirla
    if (!autoseleccionarSede($pdo)) {
        header("Location: seleccionar_sede.php");
        exit();
    }

    $permisos = (array) $permisos;
    if (empty($permisos)) {
        return;
    }

    foreach ($permisos as $slug) {
        if (tienePermiso($slug)) {
            return;
        }
    }

    $_SESSION['security_error'] = "Acceso denegado: no cuenta con permiso para ver esa pantalla.";
    header("Location: index.php");
    exit();
}
