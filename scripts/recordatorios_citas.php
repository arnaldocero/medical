<?php
/**
 * RECORDATORIOS DE CITAS por correo. Se ejecuta SOLO desde los Cron Jobs de cPanel, una vez por hora durante el día:
 *   0 8-18 * * *  /usr/local/bin/php /home/USUARIO/public_html/HMS/scripts/recordatorios_citas.php
 *
 *  1. Recuerda las citas de mañana en estado Asignada. Cada cita se recuerda una vez por horario; si se le avisó
 *     hoy mismo (la agendó o la cambió), no se le escribe dos veces.
 *  2. Reintenta los avisos de las últimas 24 horas que fallaron, hasta 3 veces.
 *
 * Como máximo 100 correos por ejecución, para no pasar el límite por hora del hosting: el resto sale en la siguiente.
 * Con --simular muestra a cuántos escribiría, sin enviar nada.
 */
// En algunos cPanel el PHP del cron es CGI: no basta con mirar PHP_SAPI, pero una petición web siempre trae REQUEST_METHOD
if (isset($_SERVER['REQUEST_METHOD']) || isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Este script solo se ejecuta desde el servidor (Cron Jobs).');
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/avisos_cita.php';
date_default_timezone_set(env('APP_TIMEZONE', 'America/Bogota'));

const MAXIMO_POR_EJECUCION = 100;
$simular = in_array('--simular', $argv ?? [], true);
$decir = function ($t) { echo '[' . date('Y-m-d H:i:s') . "] $t\n"; };

$candado = fopen(sys_get_temp_dir() . '/hms_recordatorios_' . md5(__DIR__) . '.lock', 'c');
if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) {
    $decir('Ya hay una ejecución en curso.');
    exit(0);
}

try {
    $pdo = conexionBaseDatos();
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    $clinicas = [];   // clínicas al día y con los avisos activos
    $recibe = function (int $id) use ($pdo, &$clinicas) {
        if (!isset($clinicas[$id])) {
            $cfg = cargarConfiguracionClinica($pdo, $id);
            $clinicas[$id] = $cfg['habilitada'] && !in_array('avisos_citas', $cfg['inactivos'], true);
        }
        return $clinicas[$id];
    };
    $cuenta = ['enviados' => 0, 'fallidos' => 0];
    $lleno = fn() => array_sum($cuenta) >= MAXIMO_POR_EJECUCION;

    // 1. Citas de mañana
    $stmt = $pdo->prepare("SELECT cm.id, cm.clinica_id FROM citas_medicas cm INNER JOIN usuarios_clinicas p ON p.id = cm.paciente_id AND p.estado = 1
                           WHERE cm.fecha_cita = CURDATE() + INTERVAL 1 DAY AND cm.estado = 'Asignada' AND p.email <> ''
                             AND NOT EXISTS (SELECT 1 FROM avisos_cita a WHERE a.cita_id = cm.id AND a.fecha_cita = cm.fecha_cita AND a.hora = cm.hora_inicio
                                             AND (a.tipo = 'recordatorio' OR (a.estado = 'enviado' AND a.creado >= CURDATE())))
                           ORDER BY cm.hora_inicio, cm.id");
    $stmt->execute();
    $pendientes = array_filter($stmt->fetchAll(PDO::FETCH_ASSOC), fn($c) => $recibe((int) $c['clinica_id']));
    if ($simular) {
        $decir('Simulación: ' . count($pendientes) . ' recordatorio(s) por enviar. No se envió nada.');
        exit(0);
    }
    foreach ($pendientes as $p) {
        if ($lleno()) {
            break;
        }
        $cita = datosAvisoCita($pdo, (int) $p['id']);
        $ok = $cita && $cita['estado'] === 'Asignada' ? enviarAvisoCita($pdo, $cita, 'recordatorio') : null;
        if ($ok !== null) {
            $cuenta[$ok ? 'enviados' : 'fallidos']++;
        }
    }

    // 2. Reintentos: solo si la cita sigue como estaba cuando se quiso avisar
    $stmt = $pdo->prepare("SELECT a.id, a.cita_id, a.tipo, a.email, cm.clinica_id FROM avisos_cita a INNER JOIN citas_medicas cm ON cm.id = a.cita_id
                           WHERE a.estado <> 'enviado' AND a.intentos < ? AND a.creado BETWEEN NOW() - INTERVAL 24 HOUR AND NOW() - INTERVAL 10 MINUTE
                             AND a.fecha_cita = cm.fecha_cita AND a.hora = cm.hora_inicio AND TIMESTAMP(cm.fecha_cita, cm.hora_inicio) > NOW()
                             AND cm.estado = IF(a.tipo = 'cancelada', 'Cancelada', 'Asignada')
                             AND NOT EXISTS (SELECT 1 FROM avisos_cita b WHERE b.cita_id = a.cita_id AND b.id > a.id)
                           ORDER BY a.id");
    $stmt->execute([AVISO_CITA_INTENTOS]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
        if ($lleno()) {
            break;
        }
        if ($recibe((int) $a['clinica_id'])) {
            $cuenta[intentarAvisoCita($pdo, (int) $a['id'], datosAvisoCita($pdo, (int) $a['cita_id']), $a['tipo'], $a['email']) ? 'enviados' : 'fallidos']++;
        }
    }
    $decir("Avisos enviados: {$cuenta['enviados']}. Fallidos: {$cuenta['fallidos']}." . ($lleno() ? ' Se llegó al máximo; el resto sale en la próxima ejecución.' : ''));
} catch (Throwable $e) {
    $decir('ERROR: ' . $e->getMessage());
    exit(1);
}
