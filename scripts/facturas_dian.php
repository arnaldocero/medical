<?php
/**
 * FACTURAS PENDIENTES ANTE LA DIAN (software propio). Se ejecuta SOLO desde los Cron Jobs de cPanel, cada 10 minutos:
 *   0,10,20,30,40,50 * * * *  /usr/local/bin/php /home/USUARIO/public_html/HMS/scripts/facturas_dian.php
 *
 *  1. Consulta los documentos que quedaron sin respuesta y envía los que quedaron firmados por falta de conexión
 *     (solo en las sedes con envío automático y durante 7 días; después quedan para revisión manual).
 *  2. Reintenta, hasta 3 veces, los correos al cliente que el servidor no aceptó.
 *
 * Con --simular muestra cuántos documentos atendería, sin enviar nada.
 */
if (isset($_SERVER['REQUEST_METHOD']) || isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Este script solo se ejecuta desde el servidor (Cron Jobs).');
}

require_once __DIR__ . '/../config/env.php';
date_default_timezone_set(env('APP_TIMEZONE', 'America/Bogota'));
require_once __DIR__ . '/../config/sede.php';
require_once __DIR__ . '/../config/auditoria.php';
require_once __DIR__ . '/../config/clinica.php';
require_once __DIR__ . '/../config/facturacion_electronica.php';

const MAXIMO_POR_EJECUCION = 40;
$simular = in_array('--simular', $argv ?? [], true);
$decir = function ($t) { echo '[' . date('Y-m-d H:i:s') . "] $t\n"; };

$candado = fopen(sys_get_temp_dir() . '/hms_facturas_dian_' . md5(__DIR__) . '.lock', 'c');
if (!$candado || !flock($candado, LOCK_EX | LOCK_NB)) {
    $decir('Ya hay una ejecución en curso.');
    exit(0);
}

try {
    $pdo = conexionBaseDatos();
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    $clinicas = [];
    $habilitada = function (int $id) use ($pdo, &$clinicas) {
        return $clinicas[$id] ??= (bool) cargarConfiguracionClinica($pdo, $id)['habilitada'];
    };

    // 1. Sin respuesta o sin enviar. Cada intento espera un poco más que el anterior (máximo 2 horas)
    $documentos = $pdo->query("SELECT d.id, d.factura_id, d.nota_id, d.clinica_id, d.centro_id, d.numero
                               FROM fe_documentos d INNER JOIN fe_configuracion c ON c.centro_id = d.centro_id AND c.proveedor = 'dian' AND c.ambiente = d.ambiente
                               WHERE d.proveedor = 'dian' AND d.xml IS NOT NULL AND d.creado_en > NOW() - INTERVAL 7 DAY
                                 AND (d.estado = 'enviado' OR (d.estado = 'firmado' AND c.envio_automatico = 1))
                                 AND d.fecha_envio < NOW() - INTERVAL LEAST(d.intentos * 3, 120) MINUTE
                               ORDER BY d.nota_id IS NOT NULL, d.fecha_envio LIMIT " . MAXIMO_POR_EJECUCION)->fetchAll(PDO::FETCH_ASSOC);
    $documentos = array_filter($documentos, fn($d) => $habilitada((int) $d['clinica_id']));

    // 2. Correos que fallaron
    $correos = $pdo->query("SELECT id, clinica_id, centro_id, numero, correo_para FROM fe_documentos
                            WHERE estado = 'aceptado' AND proveedor = 'dian' AND ambiente = 'produccion' AND correo_estado = 'fallido'
                              AND correo_intentos < " . FE_CORREO_INTENTOS . " AND correo_en < NOW() - INTERVAL 10 MINUTE AND validado_en > NOW() - INTERVAL 7 DAY
                            ORDER BY correo_en LIMIT " . MAXIMO_POR_EJECUCION)->fetchAll(PDO::FETCH_ASSOC);
    $correos = array_filter($correos, fn($d) => $habilitada((int) $d['clinica_id']));

    if ($simular) {
        $decir('Simulación: ' . count($documentos) . ' documento(s) y ' . count($correos) . ' correo(s) por atender. No se envió nada.');
        exit(0);
    }
    $cuenta = [];
    foreach ($documentos as $d) {
        // El módulo filtra por las sedes de la sesión: aquí, la sede del documento
        $_SESSION = ['clinica' => (int) $d['clinica_id'], 'centro' => (int) $d['centro_id'], 'sedes' => [(int) $d['centro_id']]];
        $r = feEnviar($pdo, (int) $d['factura_id'], (int) $d['clinica_id'], $d['nota_id'] ? (int) $d['nota_id'] : null);
        $cuenta[$r['estado']] = ($cuenta[$r['estado']] ?? 0) + 1;
        $decir("{$d['numero']}: {$r['estado']}");
    }
    $enviados = 0;
    foreach ($correos as $d) {
        $_SESSION = ['clinica' => (int) $d['clinica_id'], 'centro' => (int) $d['centro_id'], 'sedes' => [(int) $d['centro_id']]];
        try {
            $enviados += (int) feEnviarCorreo($pdo, (int) $d['id'], $d['correo_para'] ?: null)['ok'];
        } catch (Throwable $e) {
            $pdo->prepare("UPDATE fe_documentos SET correo_en = NOW(), correo_intentos = correo_intentos + 1 WHERE id = ?")->execute([$d['id']]);
            $decir("{$d['numero']}: correo sin enviar: " . $e->getMessage());
        }
    }
    $decir('Documentos: ' . (array_sum($cuenta) ?: 'ninguno') . ($cuenta ? ' (' . implode(', ', array_map(fn($k, $v) => "$k $v", array_keys($cuenta), $cuenta)) . ')' : '') . ". Correos reenviados: $enviados de " . count($correos) . '.');
} catch (Throwable $e) {
    $decir('ERROR: ' . $e->getMessage());
    exit(1);
}
