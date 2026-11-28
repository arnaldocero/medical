<?php
/**
 * Utilidades de copias de seguridad (usadas por scripts/backup.php y la pantalla copias_seguridad.php).
 *
 * Las copias se guardan FUERA de la carpeta web para que no se puedan descargar por internet:
 *   por defecto, dos niveles arriba de la aplicación:  /home/USUARIO/backups_hms
 *   (en local: C:\xampp\backups_hms). Se puede cambiar con BACKUP_DIR en el .env.
 */
require_once __DIR__ . '/env.php';

// Horas sin una copia nueva a partir de las cuales se muestra la alerta
define('BACKUP_HORAS_ALERTA', 26);

function directorioBackups() {
    $dir = rtrim((string) env('BACKUP_DIR', ''), '/\\');
    if ($dir === '') {
        $dir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'backups_hms';
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    // Protección extra por si la carpeta quedara dentro de la web
    if (is_dir($dir) && !is_file("$dir/.htaccess")) {
        @file_put_contents("$dir/.htaccess", "Require all denied\nDeny from all\n");
        @file_put_contents("$dir/index.html", '');
    }
    return $dir;
}

/**
 * Copias existentes (más recientes primero), leídas de sus manifiestos .json.
 */
function listarBackups($limite = 60) {
    $dir = directorioBackups();
    $lista = [];
    foreach (glob("$dir/hms_*.json") ?: [] as $json) {
        $m = json_decode((string) @file_get_contents($json), true);
        if (!is_array($m)) continue;
        $m['existe'] = is_file("$dir/" . ($m['archivo'] ?? ''));
        $m['integro'] = $m['existe'] && isset($m['sha256']) && filesize("$dir/{$m['archivo']}") === (int) $m['bytes'];
        $lista[] = $m;
    }
    usort($lista, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
    return array_slice($lista, 0, $limite);
}

/** Horas desde la última copia correcta (null si no hay ninguna). */
function horasDesdeUltimoBackup() {
    $ultimo = listarBackups(1)[0] ?? null;
    return $ultimo ? (time() - strtotime($ultimo['fecha'])) / 3600 : null;
}

/** Últimas líneas del registro backup.log */
function ultimasLineasLogBackup($n = 15) {
    $f = directorioBackups() . '/backup.log';
    if (!is_file($f)) return [];
    $lineas = file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    return array_slice($lineas, -$n);
}

function formatoBytes($b) {
    $b = (float) $b;
    foreach (['B', 'KB', 'MB', 'GB'] as $u) {
        if ($b < 1024 || $u === 'GB') return round($b, $u === 'B' ? 0 : 1) . " $u";
        $b /= 1024;
    }
}
