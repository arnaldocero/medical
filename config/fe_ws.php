<?php
/**
 * Servicio web de la DIAN (WcfDianCustomerServices): SOAP 1.2 con WS-Security.
 * Se autentica con el certificado de la sede, firmando la cabecera "To" como indica el anexo técnico 1.9 (numeral 15.6).
 */
require_once __DIR__ . '/fe_firma.php';

const FE_WS_ACCION = 'http://wcf.dian.colombia/IWcfDianCustomerServices/';
const FE_WS_TIPO_TOKEN = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-x509-token-profile-1.0#X509v3';

function feWsUrl(string $ambiente): string
{
    return 'https://' . ($ambiente === 'produccion' ? 'vpfe' : 'vpfe-hab') . '.dian.gov.co/WcfDianCustomerServices.svc';
}

/** Archivo ZIP en memoria. $archivos: nombre => contenido. No necesita la extensión zip del servidor. */
function feZip(array $archivos): string
{
    [$hora, $dia] = [(int) date('H') << 11 | (int) date('i') << 5 | (int) date('s') >> 1, ((int) date('Y') - 1980) << 9 | (int) date('n') << 5 | (int) date('j')];
    $datos = $directorio = '';
    foreach ($archivos as $nombre => $contenido) {
        $comprimido = gzdeflate($contenido, 9);
        // 0x0800: nombre en UTF-8; método 8: deflate
        $cabecera = pack('vvvvvVVVvv', 20, 0x0800, 8, $hora, $dia, crc32($contenido), strlen($comprimido), strlen($contenido), strlen($nombre), 0);
        $directorio .= "PK\x01\x02" . pack('v', 20) . $cabecera . pack('vvvVV', 0, 0, 0, 0, strlen($datos)) . $nombre;
        $datos .= "PK\x03\x04" . $cabecera . $nombre . $comprimido;
    }
    $n = count($archivos);
    return $datos . $directorio . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($directorio), strlen($datos), 0);
}

/** Mensaje SOAP firmado. $campos va en el orden del contrato del servicio (contentFile, ya en base64). */
function feWsSobre(string $operacion, array $campos, array $certificado, string $url): string
{
    $wss = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-';
    $e = fn($t) => htmlspecialchars((string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $id = strtoupper(bin2hex(random_bytes(12)));
    $excl = 'http://www.w3.org/2001/10/xml-exc-c14n#';
    $prefijos = fn($lista) => '<ec:InclusiveNamespaces xmlns:ec="' . $excl . '" PrefixList="' . $lista . '"></ec:InclusiveNamespaces>';

    $cuerpo = '';
    foreach ($campos as $campo => $valor) {
        $cuerpo .= "<wcf:$campo>" . $e($valor) . "</wcf:$campo>";
    }
    $xml = '<soap:Envelope xmlns:soap="http://www.w3.org/2003/05/soap-envelope" xmlns:wcf="http://wcf.dian.colombia">'
        . '<soap:Header xmlns:wsa="http://www.w3.org/2005/08/addressing">'
        . '<wsse:Security xmlns:wsse="' . $wss . 'wssecurity-secext-1.0.xsd" xmlns:wsu="' . $wss . 'wssecurity-utility-1.0.xsd">'
        . '<wsu:Timestamp wsu:Id="TS-' . $id . '"><wsu:Created>' . gmdate('Y-m-d\TH:i:s.000\Z') . '</wsu:Created><wsu:Expires>' . gmdate('Y-m-d\TH:i:s.000\Z', time() + 300) . '</wsu:Expires></wsu:Timestamp>'
        . '<wsse:BinarySecurityToken EncodingType="' . $wss . 'soap-message-security-1.0#Base64Binary" ValueType="' . FE_WS_TIPO_TOKEN . '" wsu:Id="X509-' . $id . '">'
        . base64_encode(fePemADer($certificado['cert'])) . '</wsse:BinarySecurityToken>'
        . '<ds:Signature xmlns:ds="' . FE_NS_DS . '" Id="SIG-' . $id . '"><ds:SignedInfo>'
        . '<ds:CanonicalizationMethod Algorithm="' . $excl . '">' . $prefijos('wsa soap wcf') . '</ds:CanonicalizationMethod>'
        . '<ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"></ds:SignatureMethod>'
        . '<ds:Reference URI="#ID-' . $id . '"><ds:Transforms><ds:Transform Algorithm="' . $excl . '">' . $prefijos('soap wcf') . '</ds:Transform></ds:Transforms>'
        . '<ds:DigestMethod Algorithm="' . FE_ALG_SHA256 . '"></ds:DigestMethod><ds:DigestValue>@HUELLA@</ds:DigestValue></ds:Reference></ds:SignedInfo>'
        . '<ds:SignatureValue>@FIRMA@</ds:SignatureValue><ds:KeyInfo Id="KI-' . $id . '"><wsse:SecurityTokenReference wsu:Id="STR-' . $id . '">'
        . '<wsse:Reference URI="#X509-' . $id . '" ValueType="' . FE_WS_TIPO_TOKEN . '"></wsse:Reference></wsse:SecurityTokenReference></ds:KeyInfo></ds:Signature>'
        . '</wsse:Security>'
        . '<wsa:Action>' . FE_WS_ACCION . $operacion . '</wsa:Action>'
        . '<wsa:To xmlns:wsu="' . $wss . 'wssecurity-utility-1.0.xsd" wsu:Id="ID-' . $id . '">' . $e($url) . '</wsa:To>'
        . '</soap:Header><soap:Body><wcf:' . $operacion . '>' . $cuerpo . '</wcf:' . $operacion . '></soap:Body></soap:Envelope>';

    $nodo = fn(string $x, string $ruta) => feXPath(feAbrirXml($x))->query($ruta)->item(0);
    $xml = str_replace('@HUELLA@', feHuellaB64($nodo($xml, '/*/*[1]/*[local-name()="To"]')->C14N(true, false, null, ['soap', 'wcf'])), $xml);
    $info = $nodo($xml, '//ds:SignedInfo')->C14N(true, false, null, ['wsa', 'soap', 'wcf']);
    if (!openssl_sign($info, $firma, $certificado['clave'], OPENSSL_ALGO_SHA256)) {
        throw new FEFirmaException('No se pudo firmar la conexión con la llave del certificado.');
    }
    return str_replace('@FIRMA@', base64_encode($firma), $xml);
}

/**
 * Llama al servicio. Devuelve ['tipo' => ..., 'mensaje' => ..., 'nodo' => DOMElement|null]:
 *   respuesta    la DIAN contestó (en 'nodo', el <…Result>)
 *   falla        la DIAN no aceptó el mensaje (certificado, formato): no procesó nada
 *   no_entregado no hubo conexión: se puede reintentar sin riesgo
 *   incierto     se cortó después de enviar: hay que consultar antes de reenviar
 */
function feWsLlamar(string $operacion, array $campos, array $certificado, string $ambiente, int $espera = 60): array
{
    $url = feWsUrl($ambiente);
    $sobre = feWsSobre($operacion, $campos, $certificado, $url);
    // FE_DIAN_URL: solo para probar contra un servidor de imitación en el mismo equipo; cualquier otra dirección se ignora
    $local = (string) env('FE_DIAN_URL', '');
    $destino = preg_match('~^http://127\.0\.0\.1:\d+/~', $local) ? $local : $url;
    $ch = curl_init($destino);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $sobre, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $espera, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Content-Type: application/soap+xml; charset=utf-8; action="' . FE_WS_ACCION . $operacion . '"', 'Expect:'],
    ]);
    $cuerpo = curl_exec($ch);
    $codigoHttp = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $conecto = curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME) > 0;
    $errorCurl = curl_error($ch);
    curl_close($ch);

    if ($cuerpo === false) {
        error_log("DIAN $operacion: $errorCurl");
        return $conecto
            ? ['tipo' => 'incierto', 'mensaje' => 'La DIAN recibió el documento pero no contestó a tiempo.', 'nodo' => null]
            : ['tipo' => 'no_entregado', 'mensaje' => 'No hubo conexión con la DIAN.', 'nodo' => null];
    }
    try {
        $xp = new DOMXPath(feAbrirXml($cuerpo));
    } catch (FEFirmaException $e) {
        error_log("DIAN $operacion: HTTP $codigoHttp sin XML: " . substr(strip_tags($cuerpo), 0, 300));
        return ['tipo' => 'incierto', 'mensaje' => "El servicio de la DIAN no está disponible en este momento (código $codigoHttp).", 'nodo' => null];
    }
    $falla = $xp->query('//*[local-name()="Fault"]')->item(0);
    if ($falla) {
        $texto = trim($xp->evaluate('string(.//*[local-name()="Text"])', $falla)) ?: 'sin detalle';
        error_log("DIAN $operacion: $texto");
        $seguridad = stripos($texto, 'security') !== false || stripos($falla->textContent, 'Security') !== false;
        return ['tipo' => 'falla', 'mensaje' => ($seguridad
            ? 'La DIAN no aceptó la identificación del certificado. Revise que sea de una entidad autorizada, que esté vigente y que la hora del servidor sea correcta.'
            : 'La DIAN no aceptó el mensaje.') . ' Detalle: ' . mb_substr($texto, 0, 300), 'nodo' => null];
    }
    $nodo = $xp->query('//*[local-name()="' . $operacion . 'Result"]')->item(0);
    return $nodo
        ? ['tipo' => 'respuesta', 'mensaje' => '', 'nodo' => $nodo]
        : ['tipo' => 'incierto', 'mensaje' => "La DIAN contestó algo que no se entiende (código $codigoHttp).", 'nodo' => null];
}

/** Lee un DianResponse: ['valido', 'codigo', 'mensaje', 'reglas' => [], 'clave' => CUFE/CUDE, 'xml' => ApplicationResponse|null]. */
function feWsRespuesta(DOMElement $nodo): array
{
    $xp = new DOMXPath($nodo->ownerDocument);
    $t = fn(string $n) => trim($xp->evaluate('string(.//*[local-name()="' . $n . '"][1])', $nodo));
    $reglas = [];
    foreach ($xp->query('.//*[local-name()="ErrorMessage"]/*[local-name()="string"]', $nodo) as $s) {
        $reglas[] = trim(preg_replace('/\s+/', ' ', $s->textContent));
    }
    $xml = base64_decode($t('XmlBase64Bytes'), true);
    return [
        'valido' => strtolower($t('IsValid')) === 'true',
        'codigo' => $t('StatusCode'),
        'mensaje' => $t('StatusMessage') ?: $t('StatusDescription'),
        'reglas' => array_values(array_filter($reglas)),
        'clave' => strtolower($t('XmlDocumentKey') ?: $t('xmlDocumentKey')),
        'xml' => $xml && strpos($xml, 'ApplicationResponse') !== false ? $xml : null,
    ];
}
