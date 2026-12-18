<?php
/**
 * Envío de correos del sistema (usa la función mail() del servidor).
 * Remitente configurado en .env: MAIL_FROM y MAIL_FROM_NAME.
 * MAIL_MODO=archivo guarda cada correo en logs/correos/ en vez de enviarlo (para probar en local).
 */
require_once __DIR__ . '/app.php';

/**
 * Envía un correo HTML. Devuelve true si el servidor aceptó el envío.
 * $nombre: quién firma el correo (la clínica, en los avisos a pacientes). Por defecto, MAIL_FROM_NAME.
 */
function enviarCorreo($para, $asunto, $contenidoHtml, $nombre = null) {
    $nombre = $nombre ?: MAIL_FROM_NAME;
    $asuntoCodificado = '=?UTF-8?B?' . base64_encode($asunto . ' - ' . $nombre) . '?=';
    $cuerpo = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#333;max-width:560px;">'
            . '<h2 style="color:#007bff;margin-bottom:16px;">' . htmlspecialchars($nombre) . '</h2>'
            . $contenidoHtml
            . '<hr style="border:none;border-top:1px solid #ddd;margin-top:24px;">'
            . '<p style="font-size:12px;color:#888;">Este es un mensaje automático, por favor no lo responda.</p></div>';
    $cabeceras = implode("\r\n", [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: =?UTF-8?B?' . base64_encode($nombre) . '?= <' . MAIL_FROM . '>',
    ]);

    if (env('MAIL_MODO', 'mail') === 'archivo') {
        $carpeta = __DIR__ . '/../logs/correos';
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0750, true);
            file_put_contents(dirname($carpeta) . '/.htaccess', "Require all denied\n");
        }
        $archivo = $carpeta . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.html';
        return file_put_contents($archivo, '<meta charset="utf-8"><!-- Para: ' . htmlspecialchars($para) . ' | Asunto: ' . htmlspecialchars("$asunto - $nombre") . " -->\n$cuerpo") !== false;
    }

    $enviado = @mail($para, $asuntoCodificado, $cuerpo, $cabeceras, '-f' . MAIL_FROM);
    if (!$enviado) {
        error_log("No se pudo enviar el correo \"$asunto\" a $para");
    }
    return $enviado;
}
