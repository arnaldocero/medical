<?php
/**
 * COPIA DE SEGURIDAD AUTOMÁTICA de la base de datos (y de los adjuntos, una vez por semana).
 *
 * Se ejecuta SOLO por línea de comandos (Cron Jobs de cPanel), nunca desde el navegador:
 *   /usr/local/bin/php /home/USUARIO/public_html/HMS/scripts/backup.php
 *
 * Qué hace:
 *  1. Exporta toda la base (tablas, datos y triggers) con mysqldump o, si no está disponible, en PHP puro.
 *  2. Comprime (.sql.gz), verifica que el archivo esté completo y calcula su huella SHA-256.
 *  3. Los domingos (o según BACKUP_ARCHIVOS) guarda también la carpeta uploads/ (.tar.gz).
 *  4. Borra las copias antiguas: conserva BACKUP_DIAS diarias y BACKUP_SEMANAS semanales.
 *  5. Deja un registro (backup.log y un manifiesto .json por copia) y envía un correo si algo falla.
 *
 * Configuración opcional en el .env (ver .env.example): BACKUP_DIR, BACKUP_DIAS, BACKUP_SEMANAS,
 * BACKUP_ARCHIVOS, BACKUP_EMAIL_ALERTAS, BACKUP_METODO, MYSQLDUMP_PATH.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde el servidor (Cron Jobs).');
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/backup.php';   // rutas y lectura de copias
require_once __DIR__ . '/../config/correo.php';
date_default_timezone_set(env('APP_TIMEZONE', 'America/Bogota'));

@set_time_limit(0);
ini_set('memory_limit', '512M');

$dir = directorioBackups();
$inicio = microtime(true);
$semanal = (int) date('N') === 7;                                  // domingo
$modoArchivos = strtolower((string) env('BACKUP_ARCHIVOS', 'semanal'));   // semanal | diario | nunca
$base = 'hms_' . date('Y-m-d_His') . ($semanal ? '_semanal' : '');

function logBackup($dir, $texto) {
    $linea = '[' . date('Y-m-d H:i:s') . "] $texto\n";
    file_put_contents($dir . '/backup.log', $linea, FILE_APPEND);
    echo $linea;
}

function alertarFallo($dir, $mensaje) {
    logBackup($dir, "ERROR: $mensaje");
    $para = env('BACKUP_EMAIL_ALERTAS', '');
    if ($para) {
        enviarCorreo($para, 'ALERTA: falló la copia de seguridad',
            '<p>La copia de seguridad automática de la base de datos <strong>falló</strong>.</p>'
            . '<p><strong>Detalle:</strong> ' . htmlspecialchars($mensaje) . '</p>'
            . '<p>Servidor: ' . htmlspecialchars(gethostname() ?: '') . ' · ' . date('d/m/Y h:i A') . '</p>'
            . '<p>Revise el archivo backup.log en la carpeta de copias.</p>');
    }
    exit(1);
}

// Evitar dos copias al mismo tiempo
$lock = fopen($dir . '/.backup.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    logBackup($dir, 'Ya hay una copia en curso; se omite esta ejecución.');
    exit(0);
}

// Conexión propia (no config/db.php): si la base no responde hay que ALERTAR y salir con error,
// para que el fallo no pase desapercibido en el cron.
try {
    $pdo = new PDO('mysql:host=' . env('DB_HOST') . ';dbname=' . env('DB_NAME') . ';charset=' . env('DB_CHARSET', 'utf8mb4'),
                   env('DB_USER'), env('DB_PASS', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 30]);
} catch (PDOException $e) {
    alertarFallo($dir, 'No se pudo conectar con la base de datos: ' . $e->getMessage());
}

try {
    $bd = $pdo->query('SELECT DATABASE()')->fetchColumn();
    $tablas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    if (empty($tablas)) {
        alertarFallo($dir, "La base '$bd' no tiene tablas o no se pudo leer.");
    }

    // ---------------------------------------------------------------- 1. Exportar
    $archivoSql = "$dir/$base.sql.gz";
    $metodo = strtolower((string) env('BACKUP_METODO', 'auto'));
    $mysqldump = $metodo === 'php' ? null : buscarMysqldump();
    if ($mysqldump) {
        exportarConMysqldump($mysqldump, $archivoSql);
        $metodoUsado = 'mysqldump';
    } else {
        exportarConPhp($pdo, $bd, $tablas, $archivoSql);
        $metodoUsado = 'php';
    }

    // ---------------------------------------------------------------- 2. Verificar
    $verif = verificarDump($archivoSql);
    if ($verif['tablas'] < count($tablas) || !$verif['completo']) {
        @unlink($archivoSql);
        alertarFallo($dir, "La copia quedó incompleta ({$verif['tablas']} de " . count($tablas) . " tablas, final correcto: " . ($verif['completo'] ? 'sí' : 'no') . ").");
    }

    // ---------------------------------------------------------------- 3. Adjuntos
    // Un fallo con los adjuntos NO invalida la copia de la base de datos: se registra y se avisa
    $archivoUploads = null;
    if ($modoArchivos === 'diario' || ($modoArchivos === 'semanal' && $semanal)) {
        try {
            $archivoUploads = respaldarUploads($dir, $base);
        } catch (Throwable $e) {
            logBackup($dir, 'AVISO: no se pudo respaldar uploads/: ' . $e->getMessage());
            if ($para = env('BACKUP_EMAIL_ALERTAS', '')) {
                enviarCorreo($para, 'AVISO: copia de adjuntos incompleta',
                    '<p>La copia de la base de datos se hizo bien, pero <strong>no se pudo respaldar la carpeta de adjuntos</strong> (uploads/).</p>'
                    . '<p><strong>Detalle:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>');
            }
        }
    }

    // ---------------------------------------------------------------- 4. Manifiesto y rotación
    $manifiesto = [
        'fecha'      => date('Y-m-d H:i:s'),
        'base'       => $bd,
        'archivo'    => basename($archivoSql),
        'bytes'      => filesize($archivoSql),
        'sha256'     => hash_file('sha256', $archivoSql),
        'tablas'     => count($tablas),
        'filas'      => contarFilas($pdo, $tablas),
        'triggers'   => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()")->fetchColumn(),
        'metodo'     => $metodoUsado,
        'semanal'    => $semanal,
        'adjuntos'   => $archivoUploads ? basename($archivoUploads) : null,
        'adjuntos_bytes' => $archivoUploads ? filesize($archivoUploads) : null,
        'segundos'   => round(microtime(true) - $inicio, 1),
    ];
    file_put_contents("$dir/$base.json", json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    $borradas = rotarBackups($dir, (int) env('BACKUP_DIAS', 14), (int) env('BACKUP_SEMANAS', 8));

    logBackup($dir, sprintf('OK %s (%s, %d tablas, %s filas, %s) en %ss%s. Copias antiguas borradas: %d',
        basename($archivoSql), formatoBytes($manifiesto['bytes']), $manifiesto['tablas'], number_format($manifiesto['filas'], 0, ',', '.'),
        $metodoUsado, $manifiesto['segundos'], $archivoUploads ? ' + adjuntos ' . formatoBytes($manifiesto['adjuntos_bytes']) : '', $borradas));

} catch (Throwable $e) {
    alertarFallo($dir, get_class($e) . ': ' . $e->getMessage());
}

/* =====================================================================
 * Funciones
 * ===================================================================== */

/** Ruta de mysqldump: .env, PATH del sistema o ubicaciones habituales. null si no hay. */
function buscarMysqldump() {
    $candidatos = array_filter([env('MYSQLDUMP_PATH', ''), '/usr/bin/mysqldump', '/usr/local/bin/mysqldump',
                                'C:/xampp/mysql/bin/mysqldump.exe']);
    if (function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
        foreach ($candidatos as $c) {
            if (@is_file($c)) return $c;
        }
        @exec(stripos(PHP_OS, 'WIN') === 0 ? 'where mysqldump 2>NUL' : 'command -v mysqldump 2>/dev/null', $out, $rc);
        if ($rc === 0 && !empty($out[0])) return trim($out[0]);
    }
    return null;
}

/** Exporta con mysqldump. La contraseña va en un archivo temporal (no en la línea de comandos). */
function exportarConMysqldump($mysqldump, $destinoGz) {
    $cnf = tempnam(sys_get_temp_dir(), 'bkp');
    file_put_contents($cnf, "[client]\nuser=\"" . addslashes(env('DB_USER')) . "\"\npassword=\"" . addslashes(env('DB_PASS', '')) . "\"\nhost=\"" . addslashes(env('DB_HOST')) . "\"\n");
    @chmod($cnf, 0600);
    $tmpSql = $destinoGz . '.tmp.sql';
    $cmd = escapeshellarg($mysqldump) . ' --defaults-extra-file=' . escapeshellarg($cnf)
         . ' --single-transaction --quick --routines --triggers --hex-blob --no-tablespaces --default-character-set=utf8mb4 '
         . escapeshellarg(env('DB_NAME')) . ' > ' . escapeshellarg($tmpSql) . ' 2>&1';
    exec($cmd, $salida, $rc);
    @unlink($cnf);
    if ($rc !== 0 || !is_file($tmpSql) || filesize($tmpSql) < 100) {
        $detalle = is_file($tmpSql) ? substr(file_get_contents($tmpSql, false, null, 0, 500), 0, 500) : '';
        @unlink($tmpSql);
        throw new RuntimeException("mysqldump terminó con código $rc. $detalle");
    }
    comprimirArchivo($tmpSql, $destinoGz);
    @unlink($tmpSql);
}

/** Plan B sin mysqldump: genera el SQL con PHP (tablas, datos por lotes y triggers al final). */
function exportarConPhp(PDO $pdo, $bd, array $tablas, $destinoGz) {
    $gz = gzopen($destinoGz, 'wb6');
    $w = function ($s) use ($gz) { gzwrite($gz, $s); };
    $w("-- Copia de seguridad de '$bd' generada por scripts/backup.php (PHP) el " . date('Y-m-d H:i:s') . "\n");
    $w("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\n\n");
    $pdo->exec("SET time_zone = '+00:00'");
    foreach ($tablas as $t) {
        $q = '`' . str_replace('`', '``', $t) . '`';
        $create = $pdo->query("SHOW CREATE TABLE $q")->fetch(PDO::FETCH_NUM)[1];
        $w("--\n-- Tabla $q\n--\nDROP TABLE IF EXISTS $q;\n$create;\n\n");
        $stmt = $pdo->query("SELECT * FROM $q", PDO::FETCH_NUM);
        $lote = [];
        while ($fila = $stmt->fetch()) {
            $lote[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote($v), $fila)) . ')';
            if (count($lote) >= 300) { $w("INSERT INTO $q VALUES\n" . implode(",\n", $lote) . ";\n"); $lote = []; }
        }
        if ($lote) $w("INSERT INTO $q VALUES\n" . implode(",\n", $lote) . ";\n");
        $w("\n");
    }
    // Triggers al final (después de los datos), como hace mysqldump
    foreach ($pdo->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_COLUMN) as $tr) {
        $sql = $pdo->query("SHOW CREATE TRIGGER `$tr`")->fetch(PDO::FETCH_ASSOC)['SQL Original Statement'];
        $sql = preg_replace('/^CREATE\s+DEFINER\s*=\s*\S+\s+/i', 'CREATE ', $sql);   // sin DEFINER: se restaura con cualquier usuario
        $w("DROP TRIGGER IF EXISTS `$tr`;\n$sql;\n");
    }
    $w("\nSET FOREIGN_KEY_CHECKS = 1;\n-- Fin de la copia\n");
    gzclose($gz);
}

function comprimirArchivo($origen, $destinoGz) {
    $in = fopen($origen, 'rb');
    $out = gzopen($destinoGz, 'wb6');
    while (!feof($in)) gzwrite($out, fread($in, 1048576));
    fclose($in);
    gzclose($out);
}

/** Lee el .sql.gz completo: cuenta tablas y comprueba que el archivo terminó bien. */
function verificarDump($archivoGz) {
    $gz = gzopen($archivoGz, 'rb');
    $tablas = 0; $ultimo = '';
    while (!gzeof($gz)) {
        $linea = gzgets($gz, 1048576);
        if ($linea === false) break;
        if (stripos($linea, 'CREATE TABLE') === 0) $tablas++;
        if (trim($linea) !== '') $ultimo = trim($linea);
    }
    gzclose($gz);
    $completo = stripos($ultimo, 'Dump completed') !== false || stripos($ultimo, 'Fin de la copia') !== false;
    return ['tablas' => $tablas, 'completo' => $completo];
}

function contarFilas(PDO $pdo, array $tablas) {
    $total = 0;
    foreach ($tablas as $t) $total += (int) $pdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $t) . '`')->fetchColumn();
    return $total;
}

/** Empaqueta la carpeta uploads/ (adjuntos de pacientes) en .tar.gz */
function respaldarUploads($dir, $base) {
    $origen = realpath(__DIR__ . '/../uploads');
    if (!$origen) return null;
    $tar = "$dir/{$base}_adjuntos.tar";
    $tarData = new PharData($tar);
    $tarData->buildFromDirectory($origen);
    $tarData->compress(Phar::GZ);
    unset($tarData);
    @unlink($tar);
    return "$tar.gz";
}

/** Borra copias diarias de más de $dias días y semanales de más de $semanas semanas. */
function rotarBackups($dir, $dias, $semanas) {
    $borradas = 0;
    foreach (glob("$dir/hms_*.json") as $json) {
        $edadDias = (time() - filemtime($json)) / 86400;
        $esSemanal = strpos($json, '_semanal') !== false;
        if (($esSemanal && $edadDias > $semanas * 7) || (!$esSemanal && $edadDias > $dias)) {
            $prefijo = substr($json, 0, -5);
            foreach (glob($prefijo . '*') as $f) @unlink($f);
            $borradas++;
        }
    }
    return $borradas;
}
