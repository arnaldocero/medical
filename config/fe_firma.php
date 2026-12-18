<?php
/**
 * Firma digital de documentos electrónicos: XAdES-EPES dentro del XML, con la política de firma v2 de la DIAN
 * (Anexo Técnico 1.9, Res. 165 de 2023, numerales 8.7 y 10).
 *
 * Solo usa las extensiones openssl y dom. El certificado llega como ['cert' => PEM, 'clave' => PEM, 'cadena' => [PEM...]].
 */

const FE_POLITICA_URL = 'https://facturaelectronica.dian.gov.co/politicadefirma/v2/politicadefirmav2.pdf';
// Huella SHA-256 de la política. Es la que traen los XML de ejemplo de la caja de herramientas v1.9 de la DIAN
// (la del PDF publicado hoy es distinta). Si la DIAN la cambia, se actualiza aquí.
const FE_POLITICA_HUELLA = 'dMoMvtcG5aIzgYo0tIsSQeVJBDnUnfSOfBpxXrmor0Y=';

const FE_NS_DS = 'http://www.w3.org/2000/09/xmldsig#';
const FE_NS_XADES = 'http://uri.etsi.org/01903/v1.3.2#';
const FE_ALG_SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';
const FE_ALG_C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

/** Problema con el certificado o la firma, con un mensaje que sí se puede mostrar al usuario. */
class FEFirmaException extends Exception {}

// ---------------------------------------------------------------- Certificado

/** Bytes DER de un certificado PEM. */
function fePemADer(string $pem): string
{
    return (string) base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', $pem));
}

/**
 * Lee un elemento DER en $pos. Devuelve [etiqueta, inicio del contenido, longitud, posición siguiente].
 */
function feDerLeer(string $der, int $pos): array
{
    $etiqueta = ord($der[$pos]);
    $largo = ord($der[$pos + 1]);
    $inicio = $pos + 2;
    if ($largo & 0x80) {
        $n = $largo & 0x7F;
        $largo = 0;
        for ($i = 0; $i < $n; $i++) {
            $largo = ($largo << 8) | ord($der[$inicio + $i]);
        }
        $inicio += $n;
    }
    return [$etiqueta, $inicio, $largo, $inicio + $largo];
}

/** OID DER → texto con puntos. */
function feDerOid(string $bytes): string
{
    $partes = [intdiv(ord($bytes[0]), 40), ord($bytes[0]) % 40];
    $v = 0;
    for ($i = 1; $i < strlen($bytes); $i++) {
        $b = ord($bytes[$i]);
        $v = ($v << 7) | ($b & 0x7F);
        if (!($b & 0x80)) {
            $partes[] = $v;
            $v = 0;
        }
    }
    return implode('.', $partes);
}

/**
 * Emisor (texto RFC 2253, como lo escribe la DIAN en X509IssuerName) y número de serie en decimal.
 * Se lee del DER porque openssl_x509_parse no conserva el orden ni los tipos de los atributos repetidos.
 */
function feEmisorYSerie(string $pem): array
{
    $der = fePemADer($pem);
    [, $p] = feDerLeer($der, 0);          // Certificate
    [, $p] = feDerLeer($der, $p);         // tbsCertificate
    [$et, , , $sig] = feDerLeer($der, $p);
    if ($et === 0xA0) {                   // [0] versión
        $p = $sig;
    }
    [, $ini, $largo, $p] = feDerLeer($der, $p);
    $serie = feHexADecimal(bin2hex(substr($der, $ini, $largo)));
    [, , , $p] = feDerLeer($der, $p);     // algoritmo
    [, $ini, $largo] = feDerLeer($der, $p);

    $cortos = ['2.5.4.3' => 'CN', '2.5.4.7' => 'L', '2.5.4.8' => 'ST', '2.5.4.10' => 'O', '2.5.4.11' => 'OU', '2.5.4.6' => 'C',
        '2.5.4.9' => 'STREET', '0.9.2342.19200300.100.1.25' => 'DC', '0.9.2342.19200300.100.1.1' => 'UID'];
    $rdns = [];
    for ($q = $ini; $q < $ini + $largo; $q = $fin) {
        [, $iSet, $lSet, $fin] = feDerLeer($der, $q);
        $atributos = [];
        for ($r = $iSet; $r < $iSet + $lSet; $r = $finSeq) {
            [, $iSeq, , $finSeq] = feDerLeer($der, $r);
            [, $iOid, $lOid, $iVal] = feDerLeer($der, $iSeq);
            $oid = feDerOid(substr($der, $iOid, $lOid));
            [$tipo, $iTxt, $lTxt, $fTxt] = feDerLeer($der, $iVal);
            if (isset($cortos[$oid])) {
                $texto = substr($der, $iTxt, $lTxt);
                if ($tipo === 0x1E) {                                   // BMPString
                    $texto = mb_convert_encoding($texto, 'UTF-8', 'UTF-16BE');
                } elseif ($tipo === 0x14) {                             // T61String
                    $texto = mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
                }
                $texto = preg_replace('/([,+"\\\\<>;])/', '\\\\$1', $texto);
                $texto = preg_replace('/^([ #])|( )$/', '\\\\$1$2', $texto);
                $atributos[] = $cortos[$oid] . '=' . $texto;
            } else {
                $atributos[] = $oid . '=#' . bin2hex(substr($der, $iVal, $fTxt - $iVal));
            }
        }
        $rdns[] = implode('+', $atributos);
    }
    return ['emisor' => implode(',', array_reverse($rdns)), 'serie' => $serie];
}

/** Hexadecimal → decimal sin límite de tamaño (los números de serie no caben en un entero). */
function feHexADecimal(string $hex): string
{
    $digitos = [0];
    foreach (str_split(ltrim($hex, '0') ?: '0') as $h) {
        $acarreo = hexdec($h);
        foreach ($digitos as $i => $d) {
            $v = $d * 16 + $acarreo;
            $digitos[$i] = $v % 10;
            $acarreo = intdiv($v, 10);
        }
        while ($acarreo) {
            $digitos[] = $acarreo % 10;
            $acarreo = intdiv($acarreo, 10);
        }
    }
    return strrev(implode('', $digitos));
}

/** Abre un archivo .p12 / .pfx. La contraseña solo se usa aquí: no se guarda. */
function feLeerCertificado(string $bytes, string $contrasena): array
{
    while (openssl_error_string()) {
        // vacía errores anteriores para leer solo los de esta operación
    }
    if (!openssl_pkcs12_read($bytes, $p12, $contrasena)) {
        $errores = '';
        while ($e = openssl_error_string()) {
            $errores .= $e . ' ';
        }
        if (stripos($errores, 'unsupported') !== false) {
            throw new FEFirmaException('El certificado está protegido con un cifrado antiguo que este servidor no abre. Pida a la entidad certificadora el archivo con cifrado AES-256.');
        }
        if (stripos($errores, 'mac verify') !== false) {
            throw new FEFirmaException('La contraseña del certificado no es correcta.');
        }
        throw new FEFirmaException('El archivo no es un certificado .p12 o .pfx válido.');
    }
    if (empty($p12['cert']) || empty($p12['pkey'])) {
        throw new FEFirmaException('El archivo no contiene el certificado con su llave privada.');
    }
    $datos = ['cert' => $p12['cert'], 'clave' => $p12['pkey'], 'cadena' => feOrdenarCadena($p12['cert'], $p12['extracerts'] ?? [])];
    $llave = openssl_pkey_get_private($datos['clave']);
    $detalle = $llave ? openssl_pkey_get_details($llave) : false;
    if (!$detalle || $detalle['type'] !== OPENSSL_KEYTYPE_RSA || $detalle['bits'] < 2048) {
        throw new FEFirmaException('La DIAN exige un certificado con llave RSA de 2048 bits o más.');
    }
    if (!openssl_x509_check_private_key($datos['cert'], $llave)) {
        throw new FEFirmaException('La llave privada no corresponde al certificado.');
    }
    $info = feInfoCertificado($datos['cert']);
    if ($info['vence'] < date('Y-m-d H:i:s')) {
        throw new FEFirmaException('El certificado venció el ' . date('d/m/Y', strtotime($info['vence'])) . '.');
    }
    if (!$info['firma_permitida']) {
        throw new FEFirmaException('Este certificado no sirve para firmar documentos. Pida uno de facturación electrónica.');
    }
    return $datos;
}

/** Ordena los certificados intermedios y el raíz: cada uno es el emisor del anterior. */
function feOrdenarCadena(string $cert, array $extras): array
{
    $cadena = [];
    $actual = openssl_x509_parse($cert);
    while ($actual && $actual['issuer'] != $actual['subject']) {
        $siguiente = null;
        foreach ($extras as $i => $pem) {
            $c = openssl_x509_parse($pem);
            if ($c && $c['subject'] == $actual['issuer']) {
                $siguiente = $c;
                $cadena[] = $pem;
                unset($extras[$i]);
                break;
            }
        }
        $actual = $siguiente;
    }
    return $cadena;
}

/** Datos visibles del certificado (sin la llave). */
function feInfoCertificado(string $pem): array
{
    $c = openssl_x509_parse($pem);
    if (!$c) {
        throw new FEFirmaException('No se pudo leer el certificado.');
    }
    $texto = fn($v) => is_array($v) ? implode(' / ', $v) : (string) $v;
    $uso = $c['extensions']['keyUsage'] ?? '';
    $sujeto = implode(' ', array_map($texto, $c['subject'])) . ' ' . ($c['extensions']['subjectAltName'] ?? '');
    preg_match_all('/\d{8,11}/', str_replace(['.', '-'], '', $sujeto), $m);
    return [
        'titular' => $texto($c['subject']['CN'] ?? $c['subject']['O'] ?? 'Sin nombre'),
        'organizacion' => $texto($c['subject']['O'] ?? ''),
        'emisor' => $texto($c['issuer']['CN'] ?? $c['issuer']['O'] ?? ''),
        'serie' => feEmisorYSerie($pem)['serie'],
        'desde' => date('Y-m-d H:i:s', $c['validFrom_time_t']),
        'vence' => date('Y-m-d H:i:s', $c['validTo_time_t']),
        'numeros' => array_values(array_unique($m[0])),
        'autofirmado' => $c['issuer'] == $c['subject'],
        'firma_permitida' => $uso === '' || stripos($uso, 'Digital Signature') !== false || stripos($uso, 'Non Repudiation') !== false,
    ];
}

// ---------------------------------------------------------------- Firma

function feHuellaB64(string $datos): string
{
    return base64_encode(hash('sha256', $datos, true));
}

/** Abre el XML sin red ni entidades y conservando los espacios (cambiarlos rompe la firma). */
function feAbrirXml(string $xml): DOMDocument
{
    $doc = new DOMDocument();
    $doc->preserveWhiteSpace = true;
    $previo = libxml_use_internal_errors(true);
    $ok = $doc->loadXML($xml, LIBXML_NONET);
    $error = libxml_get_last_error();
    libxml_clear_errors();
    libxml_use_internal_errors($previo);
    if (!$ok) {
        throw new FEFirmaException('El XML no está bien formado: ' . trim($error->message ?? ''));
    }
    return $doc;
}

function feXPath(DOMDocument $doc): DOMXPath
{
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('ds', FE_NS_DS);
    $xp->registerNamespace('xades', FE_NS_XADES);
    $xp->registerNamespace('ext', 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2');
    return $xp;
}

const FE_MARCA_FIRMA = '<!--FIRMA-->';

/**
 * Firma el XML. $xml debe traer la marca FE_MARCA_FIRMA en el lugar de la firma y declarar ds y xades en la raíz.
 * Devuelve el texto final: no se debe volver a formatear ni guardar con otra codificación.
 */
function feFirmarXml(string $xml, array $certificado, ?DateTimeInterface $momento = null): string
{
    if (substr_count($xml, FE_MARCA_FIRMA) !== 1) {
        throw new FEFirmaException('El XML no tiene el lugar de la firma.');
    }
    $info = feInfoCertificado($certificado['cert']);
    $ahora = date('Y-m-d H:i:s');
    if ($info['vence'] < $ahora) {
        throw new FEFirmaException('El certificado digital venció el ' . date('d/m/Y', strtotime($info['vence'])) . '. Suba el nuevo en Factura electrónica.');
    }
    if ($info['desde'] > $ahora) {
        throw new FEFirmaException('El certificado digital empieza a regir el ' . date('d/m/Y', strtotime($info['desde'])) . '.');
    }
    $e = fn($t) => htmlspecialchars($t, ENT_XML1 | ENT_NOQUOTES, 'UTF-8');
    $id = 'xmldsig-' . feUuid();
    $idClave = 'xmldsig-' . feUuid() . '-keyinfo';
    $metodo = '<ds:DigestMethod Algorithm="' . FE_ALG_SHA256 . '"></ds:DigestMethod>';

    // 1. Huella del documento completo, sin la firma (transformación "enveloped")
    $huellaDoc = feHuellaB64(feAbrirXml(str_replace(FE_MARCA_FIRMA, '', $xml))->C14N());

    // 2. Firma con las huellas todavía por calcular
    $certs = '';
    foreach (array_merge([$certificado['cert']], $certificado['cadena'] ?? []) as $pem) {
        $es = feEmisorYSerie($pem);
        $certs .= '<xades:Cert><xades:CertDigest>' . $metodo . '<ds:DigestValue>' . feHuellaB64(fePemADer($pem)) . '</ds:DigestValue></xades:CertDigest>'
            . '<xades:IssuerSerial><ds:X509IssuerName>' . $e($es['emisor']) . '</ds:X509IssuerName><ds:X509SerialNumber>' . $es['serie']
            . '</ds:X509SerialNumber></xades:IssuerSerial></xades:Cert>';
    }
    $firma = '<ds:Signature Id="' . $id . '"><ds:SignedInfo>'
        . '<ds:CanonicalizationMethod Algorithm="' . FE_ALG_C14N . '"></ds:CanonicalizationMethod>'
        . '<ds:SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"></ds:SignatureMethod>'
        . '<ds:Reference Id="' . $id . '-ref0" URI=""><ds:Transforms><ds:Transform Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"></ds:Transform></ds:Transforms>'
        . $metodo . '<ds:DigestValue>' . $huellaDoc . '</ds:DigestValue></ds:Reference>'
        . '<ds:Reference URI="#' . $idClave . '">' . $metodo . '<ds:DigestValue>@CLAVE@</ds:DigestValue></ds:Reference>'
        . '<ds:Reference Type="http://uri.etsi.org/01903#SignedProperties" URI="#' . $id . '-signedprops">' . $metodo . '<ds:DigestValue>@PROPS@</ds:DigestValue></ds:Reference>'
        . '</ds:SignedInfo><ds:SignatureValue Id="' . $id . '-sigvalue">@FIRMA@</ds:SignatureValue>'
        . '<ds:KeyInfo Id="' . $idClave . '"><ds:X509Data><ds:X509Certificate>' . base64_encode(fePemADer($certificado['cert'])) . '</ds:X509Certificate></ds:X509Data></ds:KeyInfo>'
        . '<ds:Object><xades:QualifyingProperties Target="#' . $id . '"><xades:SignedProperties Id="' . $id . '-signedprops"><xades:SignedSignatureProperties>'
        . '<xades:SigningTime>' . ($momento ?? new DateTime())->format('Y-m-d\TH:i:s.vP') . '</xades:SigningTime>'
        . '<xades:SigningCertificate>' . $certs . '</xades:SigningCertificate>'
        . '<xades:SignaturePolicyIdentifier><xades:SignaturePolicyId><xades:SigPolicyId><xades:Identifier>' . FE_POLITICA_URL . '</xades:Identifier></xades:SigPolicyId>'
        . '<xades:SigPolicyHash>' . $metodo . '<ds:DigestValue>' . FE_POLITICA_HUELLA . '</ds:DigestValue></xades:SigPolicyHash></xades:SignaturePolicyId></xades:SignaturePolicyIdentifier>'
        // "supplier": firma el propio facturador (con proveedor tecnológico sería "third party")
        . '<xades:SignerRole><xades:ClaimedRoles><xades:ClaimedRole>supplier</xades:ClaimedRole></xades:ClaimedRoles></xades:SignerRole>'
        . '</xades:SignedSignatureProperties></xades:SignedProperties></xades:QualifyingProperties></ds:Object></ds:Signature>';

    // 3. Huellas de la llave y de las propiedades firmadas, ya dentro del documento (heredan sus espacios de nombres)
    $xml = str_replace(FE_MARCA_FIRMA, $firma, $xml);
    $xp = feXPath(feAbrirXml($xml));
    $xml = str_replace('@CLAVE@', feHuellaB64($xp->query('//ds:Signature/ds:KeyInfo')->item(0)->C14N()), $xml);
    $xml = str_replace('@PROPS@', feHuellaB64($xp->query('//xades:SignedProperties')->item(0)->C14N()), $xml);

    // 4. Firma de SignedInfo
    $signedInfo = feXPath(feAbrirXml($xml))->query('//ds:Signature/ds:SignedInfo')->item(0)->C14N();
    if (!openssl_sign($signedInfo, $valor, $certificado['clave'], OPENSSL_ALGO_SHA256)) {
        throw new FEFirmaException('No se pudo firmar con la llave del certificado.');
    }
    $xml = str_replace('@FIRMA@', base64_encode($valor), $xml);

    $errores = feVerificarFirma($xml);
    if ($errores) {
        throw new FEFirmaException('La firma no pasó la comprobación: ' . implode(' ', $errores));
    }
    return $xml;
}

/** Comprueba las tres huellas y la firma de un XML. Devuelve los errores ([] = firma correcta). */
function feVerificarFirma(string $xml): array
{
    $doc = feAbrirXml($xml);
    $xp = feXPath($doc);
    $firmas = $xp->query('//ds:Signature');
    if ($firmas->length !== 1) {
        return ['El documento no tiene una firma.'];
    }
    $firma = $firmas->item(0);
    $errores = [];
    $signedInfo = $xp->query('ds:SignedInfo', $firma)->item(0);
    $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(preg_replace('/\s+/', '', $xp->evaluate('string(.//ds:X509Certificate)', $firma)), 64, "\n") . "-----END CERTIFICATE-----\n";
    $publica = openssl_pkey_get_public($pem);
    $valor = (string) base64_decode(preg_replace('/\s+/', '', $xp->evaluate('string(ds:SignatureValue)', $firma)));
    if (!$publica || openssl_verify($signedInfo->C14N(), $valor, $publica, OPENSSL_ALGO_SHA256) !== 1) {
        $errores[] = 'La firma no corresponde al certificado.';
    }
    foreach ($xp->query('ds:Reference[@URI != ""]', $signedInfo) as $ref) {
        $id = substr($ref->getAttribute('URI'), 1);
        $nodo = $xp->query('//*[@Id="' . preg_replace('/[^\w.-]/', '', $id) . '"]')->item(0);
        if (!$nodo || feHuellaB64($nodo->C14N()) !== trim($xp->evaluate('string(ds:DigestValue)', $ref))) {
            $errores[] = "Cambió la parte firmada «{$id}».";
        }
    }
    $esperada = trim($xp->evaluate('string(ds:Reference[@URI = ""]/ds:DigestValue)', $signedInfo));
    $firma->parentNode->removeChild($firma);
    if (feHuellaB64($doc->C14N()) !== $esperada) {
        $errores[] = 'El documento cambió después de firmarse.';
    }
    return $errores;
}

function feUuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0F) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3F) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}
