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
 * $opciones: 'adjuntos' => [nombre => bytes], 'responder_a' => correo, 'asunto_exacto' => true (no agrega el nombre al asunto).
 */
function enviarCorreo($para, $asunto, $contenidoHtml, $nombre = null, array $opciones = []) {
    $nombre = $nombre ?: MAIL_FROM_NAME;
    $asuntoFinal = empty($opciones['asunto_exacto']) ? "$asunto - $nombre" : $asunto;
    $asuntoCodificado = empty($opciones['asunto_exacto'])
        ? '=?UTF-8?B?' . base64_encode($asuntoFinal) . '?='
        : mb_encode_mimeheader(preg_replace('/[\r\n]+/', ' ', $asuntoFinal), 'UTF-8', 'B', "\r\n", 9);
    $cuerpo = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#333;max-width:560px;">'
            . '<h2 style="color:#007bff;margin-bottom:16px;">' . htmlspecialchars($nombre) . '</h2>'
            . $contenidoHtml
            . '<hr style="border:none;border-top:1px solid #ddd;margin-top:24px;">'
            . '<p style="font-size:12px;color:#888;">Este es un mensaje automático, por favor no lo responda.</p></div>';
    $responderA = filter_var(trim((string) ($opciones['responder_a'] ?? '')), FILTER_VALIDATE_EMAIL);
    if ($responderA) {
        $cuerpo = str_replace('por favor no lo responda.', 'si lo responde, le llegará a la clínica.', $cuerpo);
    }
    $adjuntos = $opciones['adjuntos'] ?? [];
    $mensaje = $cuerpo;
    $tipo = 'text/html; charset=UTF-8';
    if ($adjuntos) {
        $limite = 'hms_' . bin2hex(random_bytes(12));
        $tipo = "multipart/mixed; boundary=\"$limite\"";
        $mensaje = "--$limite\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($cuerpo));
        foreach ($adjuntos as $archivo => $bytes) {
            $archivo = preg_replace('/[^\w.-]/', '_', $archivo);
            $mensaje .= "--$limite\r\nContent-Type: application/octet-stream; name=\"$archivo\"\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-Disposition: attachment; filename=\"$archivo\"\r\n\r\n" . chunk_split(base64_encode($bytes));
        }
        $mensaje .= "--$limite--\r\n";
    }
    $cabeceras = implode("\r\n", array_filter([
        'MIME-Version: 1.0',
        'Content-Type: ' . $tipo,
        'From: =?UTF-8?B?' . base64_encode($nombre) . '?= <' . MAIL_FROM . '>',
        $responderA ? "Reply-To: $responderA" : '',
    ]));

    if (env('MAIL_MODO', 'mail') === 'archivo') {
        $carpeta = __DIR__ . '/../logs/correos';
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0750, true);
            file_put_contents(dirname($carpeta) . '/.htaccess', "Require all denied\n");
        }
        $archivo = $carpeta . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.html';
        foreach ($adjuntos as $n => $bytes) {
            file_put_contents("$archivo." . preg_replace('/[^\w.-]/', '_', $n), $bytes);
        }
        return file_put_contents($archivo, '<meta charset="utf-8"><!-- Para: ' . htmlspecialchars($para) . ' | Asunto: ' . htmlspecialchars($asuntoFinal) . " -->\n$cuerpo") !== false;
    }

    $enviado = @mail($para, $asuntoCodificado, $mensaje, $cabeceras, '-f' . MAIL_FROM);
    if (!$enviado) {
        error_log("No se pudo enviar el correo \"$asunto\" a $para");
    }
    return $enviado;
}
