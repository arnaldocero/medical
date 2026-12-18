<?php
/**
 * Entrega de la factura o nota crédito ACEPTADA por la DIAN (anexo técnico 1.9, numerales 6.4 y 9.1):
 * un ZIP con el contenedor electrónico (AttachedDocument: documento firmado + validación de la DIAN) y el PDF.
 */
require_once __DIR__ . '/fe_dian.php';
require_once __DIR__ . '/pdf_simple.php';
require_once __DIR__ . '/correo.php';

const FE_CORREO_INTENTOS = 3;
const FE_FORMAS_PAGO = ['1' => 'Contado', '2' => 'Crédito'];
const FE_NOMBRES_MEDIO = ['10' => 'Efectivo', '48' => 'Tarjeta', '47' => 'Transferencia', 'ZZZ' => 'Acuerdo mutuo'];

/** Registro completo (con los XML) de un documento. */
function feRegistroCompleto(PDO $pdo, int $registroId): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM fe_documentos WHERE id = ?");
    $stmt->execute([$registroId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Fecha, hora y código de la validación, leídos del ApplicationResponse. */
function feDatosValidacion(string $respuestaXml): array
{
    $xp = new DOMXPath(feAbrirXml($respuestaXml));
    $t = fn(string $ruta) => trim($xp->evaluate("string($ruta)"));
    return [
        'fecha' => $t('/*/*[local-name()="IssueDate"]'),
        'hora' => $t('/*/*[local-name()="IssueTime"]'),
        'codigo' => $t('/*/*[local-name()="DocumentResponse"]/*[local-name()="Response"]/*[local-name()="ResponseCode"]') ?: '02',
    ];
}

/** Contenedor electrónico (AttachedDocument) sin firmar. */
function feXmlContenedor(array $registro): string
{
    $d = json_decode($registro['documento'], true);
    $val = feDatosValidacion($registro['respuesta_xml']);
    $cdata = fn(string $x) => '<cbc:Description><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $x) . ']]></cbc:Description>';
    $adjunto = fn(string $x) => '<cac:Attachment><cac:ExternalReference><cbc:MimeCode>text/xml</cbc:MimeCode><cbc:EncodingCode>UTF-8</cbc:EncodingCode>'
        . $cdata($x) . '</cac:ExternalReference></cac:Attachment>';
    $parte = function (string $etiqueta, array $p) {
        $tipo = FE_TIPOS_DOCUMENTO[$p['tipo_documento']] ?? '13';
        $tributo = $p['tributo'] ?? 'ZZ';
        return feTag($etiqueta, [feTag('cac:PartyTaxScheme', [
            feTag('cbc:RegistrationName', $p['nombre']),
            feTag('cbc:CompanyID', $p['numero'], FE_AGENCIA + ($tipo === '31' ? ['schemeID' => $p['dv']] : []) + ['schemeName' => $tipo]),
            feTag('cbc:TaxLevelCode', $p['responsabilidades'] ?? 'R-99-PN'),
            feTag('cac:TaxScheme', [feTag('cbc:ID', $tributo), feTag('cbc:Name', FE_TRIBUTOS[$tributo])]),
        ])]);
    };
    $ns = 'urn:oasis:names:specification:ubl:schema:xsd:';
    return '<?xml version="1.0" encoding="UTF-8" standalone="no"?>' . "\n"
        . '<AttachedDocument xmlns="' . $ns . 'AttachedDocument-2" xmlns:ds="' . FE_NS_DS . '" xmlns:cac="' . $ns . 'CommonAggregateComponents-2"'
        . ' xmlns:cbc="' . $ns . 'CommonBasicComponents-2" xmlns:ext="' . $ns . 'CommonExtensionComponents-2" xmlns:xades="' . FE_NS_XADES . '" xmlns:xades141="http://uri.etsi.org/01903/v1.4.1#">'
        . '<ext:UBLExtensions><ext:UBLExtension><ext:ExtensionContent>' . FE_MARCA_FIRMA . '</ext:ExtensionContent></ext:UBLExtension></ext:UBLExtensions>'
        . feTag('cbc:UBLVersionID', 'UBL 2.1')
        . feTag('cbc:CustomizationID', 'Documentos adjuntos')
        . feTag('cbc:ProfileID', 'Factura Electrónica de Venta')
        . feTag('cbc:ProfileExecutionID', $registro['ambiente'] === 'produccion' ? '1' : '2')
        . feTag('cbc:ID', $registro['id'])
        . feTag('cbc:IssueDate', date('Y-m-d'))
        . feTag('cbc:IssueTime', date('H:i:sP'))
        . feTag('cbc:DocumentType', 'Contenedor de Factura Electrónica')
        . feTag('cbc:ParentDocumentID', $d['numero'])
        . $parte('cac:SenderParty', ['tipo_documento' => 'NI', 'numero' => $d['emisor']['nit'], 'nombre' => $d['emisor']['razon_social']] + $d['emisor'])
        . $parte('cac:ReceiverParty', $d['adquiriente'])
        . $adjunto($registro['xml'])
        . '<cac:ParentDocumentLineReference>' . feTag('cbc:LineID', '1') . '<cac:DocumentReference>'
        . feTag('cbc:ID', $d['numero'])
        . feTag('cbc:UUID', $registro['cufe'], ['schemeName' => $registro['nota_id'] ? 'CUDE-SHA384' : 'CUFE-SHA384'])
        . feTag('cbc:IssueDate', $val['fecha'])
        . feTag('cbc:DocumentType', 'ApplicationResponse')
        . $adjunto($registro['respuesta_xml'])
        . feTag('cac:ResultOfVerification', [
            feTag('cbc:ValidatorID', 'Unidad Especial Dirección de Impuestos y Aduanas Nacionales'),
            feTag('cbc:ValidationResultCode', $val['codigo']),
            feTag('cbc:ValidationDate', $val['fecha']),
            feTag('cbc:ValidationTime', $val['hora']),
        ])
        . '</cac:DocumentReference></cac:ParentDocumentLineReference></AttachedDocument>';
}

/** Representación gráfica en PDF. No lleva los datos del paciente cuando el cliente es la EPS: esos van en el RIPS. */
function fePdfDocumento(array $registro, ?string $logo = null): string
{
    $d = json_decode($registro['documento'], true);
    $val = feDatosValidacion($registro['respuesta_xml']);
    $esNota = (bool) $registro['nota_id'];
    $e = $d['emisor'];
    $a = $d['adquiriente'];
    $s = $d['salud'];
    $azul = [0.12, 0.22, 0.36];
    $gris = [0.45, 0.45, 0.45];
    $fecha = fn($f) => date('d/m/Y', strtotime($f));
    $pesos = fn($v) => '$' . number_format((float) $v, 2, ',', '.');
    $pdf = new PdfSimple();
    [$izq, $der] = [40, PdfSimple::ANCHO - 40];

    // ---------- Encabezado ----------
    $y = 46;
    if ($logo && $pdf->logo($logo, $izq, 32, 150, 46)) {
        $y = 94;
    }
    $yi = $pdf->parrafo($izq, $y, 290, $e['razon_social'], 13, true, $azul);
    if ($e['nombre_comercial'] && $e['nombre_comercial'] !== $e['razon_social']) {
        $yi = $pdf->parrafo($izq, $yi, 290, $e['nombre_comercial'], 9);
    }
    $yi = $pdf->parrafo($izq, $yi, 290, "NIT {$e['nit']}-{$e['dv']}", 9);
    $yi = $pdf->parrafo($izq, $yi, 290, trim($e['direccion'] . ' ' . ($e['municipio']['nombre'] ?? $e['ciudad'])) . ($e['telefono'] ? ' · Tel. ' . $e['telefono'] : ''), 9);
    $yi = $pdf->parrafo($izq, $yi, 290, 'Código de habilitación ' . $s['codigo_prestador'], 9);

    $pdf->texto($der, 46, $esNota ? 'NOTA CRÉDITO DE FACTURA' : 'FACTURA ELECTRÓNICA', 12, true, 'D', $azul);
    $pdf->texto($der, 61, $esNota ? 'ELECTRÓNICA DE VENTA' : 'DE VENTA', 12, true, 'D', $azul);
    $pdf->texto($der, 78, 'N.º ' . $d['numero'], 12, true, 'D');
    $yd = 93;
    foreach (array_filter([
        'Generación: ' . $fecha($d['fecha']) . ' ' . substr($d['hora'], 0, 8),
        'Validación DIAN: ' . $fecha($val['fecha']) . ' ' . substr($val['hora'], 0, 8),
        $esNota ? null : 'Vencimiento: ' . $fecha($d['fecha_vencimiento']),
    ]) as $linea) {
        $pdf->texto($der, $yd, $linea, 8.5, false, 'D');
        $yd += 12;
    }
    $y = max($yi, $yd) + 6;

    if ($registro['ambiente'] !== 'produccion') {
        $pdf->rectangulo($izq, $y, $der - $izq, 18, [0.86, 0.2, 0.27]);
        $pdf->texto(PdfSimple::ANCHO / 2, $y + 12.5, 'AMBIENTE DE PRUEBAS DE LA DIAN · SIN VALIDEZ FISCAL', 10, true, 'C', [1, 1, 1]);
        $y += 28;
    }

    // ---------- Cliente y datos del documento ----------
    $pdf->linea($izq, $y, $der, $y);
    $y += 14;
    $medio = 320;
    $pdf->texto($izq, $y, 'CLIENTE', 8, true, 'I', $gris);
    $pdf->texto($medio, $y, $esNota ? 'CORRECCIÓN' : 'CONDICIONES', 8, true, 'I', $gris);
    $yi = $pdf->parrafo($izq, $y + 13, $medio - $izq - 15, $a['nombre'], 10, true);
    $yi = $pdf->parrafo($izq, $yi, $medio - $izq - 15, ($a['tipo_documento'] === 'NI' ? 'NIT' : $a['tipo_documento']) . ' ' . $a['numero'] . ($a['dv'] !== null && $a['dv'] !== '' ? '-' . $a['dv'] : ''), 9);
    $lugar = trim((string) $a['direccion'] . ' ' . ($a['municipio']['nombre'] ?? ''));
    if ($lugar !== '') {
        $yi = $pdf->parrafo($izq, $yi, $medio - $izq - 15, $lugar, 9);
    }
    if ($a['email']) {
        $yi = $pdf->parrafo($izq, $yi, $medio - $izq - 15, $a['email'], 9);
    }
    $datos = $esNota
        ? ["Factura {$d['referencia']['numero_factura']} del " . $fecha($d['referencia']['fecha_factura']), 'Motivo: ' . $d['referencia']['descripcion'], 'CUFE de la factura: ' . $d['referencia']['cufe']]
        : ['Forma de pago: ' . (FE_FORMAS_PAGO[$d['forma_pago']] ?? '') . ' · ' . (FE_NOMBRES_MEDIO[$d['medio_pago']] ?? '')];
    $datos[] = 'Servicios prestados del ' . $fecha($d['periodo']['inicio']) . ' al ' . $fecha($d['periodo']['fin']);
    $datos[] = 'Modalidad de pago: ' . $s['modalidad_pago_nombre'];
    $datos[] = 'Cobertura: ' . $s['cobertura_plan_nombre'];
    if ($s['numero_contrato']) {
        $datos[] = 'Contrato: ' . $s['numero_contrato'];
    }
    $yd = $y + 13;
    foreach ($datos as $linea) {
        $yd = $pdf->parrafo($medio, $yd, $der - $medio, $linea, 8.5);
    }
    $y = max($yi, $yd) + 8;

    // ---------- Servicios ----------
    $titulos = function (float $y) use ($pdf, $izq, $der, $azul) {
        $pdf->rectangulo($izq, $y, $der - $izq, 17, $azul);
        foreach ([[$izq + 5, 'CUPS', 'I'], [$izq + 62, 'SERVICIO', 'I'], [400, 'CANT.', 'D'], [482, 'VALOR UNITARIO', 'D'], [$der - 5, 'TOTAL', 'D']] as [$x, $t, $al]) {
            $pdf->texto($x, $y + 11.5, $t, 7.5, true, $al, [1, 1, 1]);
        }
        return $y + 29;
    };
    $y = $titulos($y);
    foreach ($d['lineas'] as $l) {
        $renglones = $pdf->renglones($l['descripcion'], 255, 8.5);
        if ($y + count($renglones) * 11 > PdfSimple::ALTO - 60) {
            $pdf->nuevaPagina();
            $y = $titulos(40);
        }
        $pdf->texto($izq + 5, $y, $l['codigo'], 8.5);
        $pdf->texto(400, $y, (string) $l['cantidad'], 8.5, false, 'D');
        $pdf->texto(482, $y, $pesos($l['valor_unitario']), 8.5, false, 'D');
        $pdf->texto($der - 5, $y, $pesos($l['total']), 8.5, false, 'D');
        foreach ($renglones as $r) {
            $pdf->texto($izq + 62, $y, $r, 8.5);
            $y += 11;
        }
        $pdf->linea($izq, $y - 5, $der, $y - 5, [0.9, 0.9, 0.9]);
        $y += 6;
    }

    // ---------- Totales, CUFE y QR (siempre juntos) ----------
    if ($y > PdfSimple::ALTO - 250) {
        $pdf->nuevaPagina();
        $y = 50;
    }
    $y += 6;
    foreach (['copago' => 'Copago', 'cuota_moderadora' => 'Cuota moderadora', 'pagos_compartidos' => 'Pagos compartidos'] as $campo => $nombre) {
        if ((float) $s[$campo] > 0) {
            $pdf->texto($der - 5, $y, "$nombre recibida del usuario (informativo): " . $pesos($s[$campo]), 8.5, false, 'D', $gris);
            $y += 13;
        }
    }
    $pdf->texto(482, $y, 'Servicios de salud excluidos de IVA', 8.5, false, 'D', $gris);
    $pdf->texto($der - 5, $y, '$0,00', 8.5, false, 'D', $gris);
    $y += 17;
    $pdf->texto(482, $y, $esNota ? 'TOTAL NOTA CRÉDITO' : 'TOTAL', 11, true, 'D');
    $pdf->texto($der - 5, $y, $pesos($d['totales']['a_pagar']), 11, true, 'D');
    $y += 22;

    $pdf->linea($izq, $y, $der, $y);
    $pdf->qr($izq, $y + 12, 108, $registro['qr_url'] ?: $registro['cufe']);
    $x = $izq + 122;
    $yt = $pdf->parrafo($x, $y + 20, $der - $x, $esNota ? 'CUDE' : 'CUFE', 8, true);
    $yt = $pdf->parrafo($x, $yt, $der - $x, $registro['cufe'], 7.5) + 4;
    if (!$esNota) {
        $r = $d['resolucion'];
        $yt = $pdf->parrafo($x, $yt, $der - $x, "Autorización de numeración DIAN {$r['numero']} del " . $fecha($r['fecha_inicio'])
            . ", prefijo {$r['prefijo']} del {$r['desde']} al {$r['hasta']}, vigente hasta " . $fecha($r['fecha_fin']) . '.', 8) + 4;
    }
    $yt = $pdf->parrafo($x, $yt, $der - $x, "Software propio de {$e['razon_social']}, NIT {$e['nit']}-{$e['dv']}.", 8);
    $pdf->parrafo($x, $yt + 4, $der - $x, 'Documento validado por la DIAN. Representación gráfica; el archivo XML adjunto es el documento original.', 8, true);
    return $pdf->salida(($esNota ? 'Nota crédito ' : 'Factura ') . $d['numero']);
}

/** Archivos de la entrega: ['nombre' => ..., 'zip' => bytes]. */
function fePaquete(PDO $pdo, array $registro): array
{
    if ($registro['estado'] !== 'aceptado' || $registro['proveedor'] !== 'dian' || !$registro['xml'] || !$registro['respuesta_xml']) {
        throw new FEFirmaException('Solo se puede entregar un documento aceptado por la DIAN.');
    }
    $config = feConfiguracion($pdo, (int) $registro['centro_id']);
    $certificado = json_decode((string) feDescifrar($config['certificado_cifrado']), true);
    if (!$certificado) {
        throw new FEFirmaException('Falta el certificado digital de la sede para firmar el contenedor.');
    }
    require_once __DIR__ . '/clinica.php';
    $logo = logoClinica((int) $registro['clinica_id']);
    $base = $registro['archivo'] ?: numeroDocumentoFEV($registro['numero']);
    $zip = feZip([
        "ad$base.xml" => feFirmarXml(feXmlContenedor($registro), $certificado),
        numeroDocumentoFEV($registro['numero']) . '.pdf' => fePdfDocumento($registro, $logo ? __DIR__ . '/../' . strtok($logo, '?') : null),
    ]);
    return ['nombre' => "ad$base.zip", 'zip' => $zip];
}

/**
 * Envía el ZIP al cliente. $para: otro correo (por defecto, el del cliente en la factura).
 * En el ambiente de pruebas solo se envía si se indica el correo: nunca al cliente real por su cuenta.
 * Devuelve ['ok' => bool, 'mensaje' => texto].
 */
function feEnviarCorreo(PDO $pdo, int $registroId, ?string $para = null): array
{
    $registro = feRegistroCompleto($pdo, $registroId);
    $d = $registro ? json_decode((string) $registro['documento'], true) : null;
    if (!$d) {
        return ['ok' => false, 'mensaje' => 'El documento no existe.'];
    }
    $pruebas = $registro['ambiente'] !== 'produccion';
    $destino = trim((string) ($para ?? ($pruebas ? '' : $d['adquiriente']['email'])));
    $guardar = function (string $estado, bool $intento) use ($pdo, $registroId, $destino) {
        $pdo->prepare("UPDATE fe_documentos SET correo_estado = ?, correo_para = ?, correo_en = NOW(), correo_intentos = correo_intentos + ? WHERE id = ?")
            ->execute([$estado, $destino ? mb_substr($destino, 0, 150) : null, $intento ? 1 : 0, $registroId]);
    };
    if ($destino === '') {
        if (!$pruebas) {
            $guardar('sin_correo', false);
        }
        return ['ok' => false, 'mensaje' => 'El cliente no tiene correo: entregue la factura impresa.'];
    }
    if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'mensaje' => 'El correo no es válido.'];
    }
    $paquete = fePaquete($pdo, $registro);
    if (strlen($paquete['zip']) > 2 * 1024 * 1024) {
        return ['ok' => false, 'mensaje' => 'Los archivos pesan más de 2 MB, el máximo que permite la DIAN por correo.'];
    }

    // Asunto exigido por la DIAN: NIT;Nombre;Número;Código del tipo de documento;Nombre comercial
    $limpio = fn($t) => trim(preg_replace('/[;\s]+/u', ' ', (string) $t));
    $asunto = implode(';', [$d['emisor']['nit'], $limpio($d['emisor']['razon_social']), $d['numero'], $registro['nota_id'] ? '91' : '01', $limpio($d['emisor']['nombre_comercial'])]);
    $h = fn($t) => htmlspecialchars((string) $t);
    $tipo = $registro['nota_id'] ? 'nota crédito' : 'factura electrónica';
    $html = ($pruebas ? '<p style="color:#dc3545;"><strong>Ambiente de pruebas de la DIAN: documento sin validez fiscal.</strong></p>' : '')
        . '<p>Señores <strong>' . $h($d['adquiriente']['nombre']) . '</strong>:</p>'
        . "<p>Adjuntamos la $tipo <strong>" . $h($d['numero']) . '</strong> del ' . date('d/m/Y', strtotime($d['fecha'])) . ' por <strong>$' . number_format((float) $d['totales']['a_pagar'], 2, ',', '.') . '</strong>, validada por la DIAN.</p>'
        . '<p>El archivo ZIP contiene el documento electrónico (XML) y su representación en PDF.</p>'
        . ($registro['qr_url'] ? '<p><a href="' . $h($registro['qr_url']) . '">Consultar el documento en la DIAN</a></p>' : '');
    $ok = enviarCorreo($destino, $asunto, $html, $d['emisor']['nombre_comercial'], [
        'asunto_exacto' => true, 'responder_a' => $d['emisor']['email'], 'adjuntos' => [$paquete['nombre'] => $paquete['zip']],
    ]);
    $guardar($ok ? 'enviado' : 'fallido', true);
    auditar($pdo, 'factura_electronica', 'correo', $registroId, ($ok ? 'Envió por correo ' : 'No pudo enviar por correo ') . ($registro['nota_id'] ? 'la nota crédito ' : 'la factura ') . "{$registro['numero']} a $destino");
    return ['ok' => $ok, 'mensaje' => $ok ? "Enviada por correo a $destino." : 'El servidor de correo no aceptó el envío. Intente de nuevo más tarde.'];
}
