<?php
/**
 * Conector "Software propio": la sede factura con su registro en la DIAN, sin proveedor tecnológico.
 * Genera el XML oficial, lo firma con el certificado de la sede y lo envía al servicio web de la DIAN.
 *
 * Regla de oro: un documento que la DIAN pudo haber recibido ("enviado") se CONSULTA antes de volver a enviarlo,
 * y mientras no cambien sus datos se reenvía el mismo XML firmado (mismo CUFE).
 */
require_once __DIR__ . '/fe_xml.php';
require_once __DIR__ . '/fe_ws.php';

/** Lo que falta en la configuración de la sede para generar y firmar documentos. */
function feFaltantesDian(array $config): array
{
    $faltan = [];
    foreach (['razon_social' => 'la razón social del RUT', 'municipio' => 'el municipio', 'software_id' => 'el ID del software',
              'software_pin_cifrado' => 'el PIN del software', 'certificado_cifrado' => 'el certificado digital'] as $campo => $texto) {
        if (empty($config[$campo])) {
            $faltan[] = $texto;
        }
    }
    return $faltan;
}

class ConectorFEDian implements ConectorFacturaElectronica
{
    /** Segundos de espera por la respuesta de la DIAN. */
    public static int $espera = 60;

    private function error(string $mensaje): array
    {
        return ['estado' => 'error', 'cufe' => null, 'qr_url' => null, 'mensaje' => $mensaje, 'respuesta' => []];
    }

    private function certificado(array $config): array
    {
        $certificado = json_decode((string) feDescifrar($config['certificado_cifrado'] ?? null), true);
        if (!$certificado) {
            throw new FEFirmaException('No se pudo leer el certificado guardado. Súbalo de nuevo en Área financiera › Factura electrónica.');
        }
        return $certificado;
    }

    public function enviar(array $documento, array $config, array $registro = []): array
    {
        $faltan = feFaltantesDian($config);
        if ($faltan) {
            return $this->error('Falta ' . implode(', ', $faltan) . '. Complételo en Área financiera › Factura electrónica.');
        }
        $pin = feDescifrar($config['software_pin_cifrado']);
        if ($pin === null) {
            return $this->error('No se pudo leer el PIN guardado. Escríbalo de nuevo en Área financiera › Factura electrónica.');
        }
        try {
            $certificado = $this->certificado($config);
            $huella = hash('sha256', json_encode([$documento, $config['ambiente'], $config['software_id'], $pin, $certificado['cert']]));
            if (!empty($registro['xml']) && $registro['huella'] === $huella && in_array($registro['estado'], ['firmado', 'enviado'], true)) {
                // Nada cambió: se reenvía exactamente el mismo documento
                $r = ['cufe' => $registro['cufe'], 'qr_url' => $registro['qr_url'], 'xml' => $registro['xml'], 'documento' => json_decode($registro['documento'], true)];
            } else {
                $documento = $this->fechaDeFirma($documento);
                $errores = $this->revisar($documento);
                if ($errores) {
                    return $this->error(implode(' | ', $errores));
                }
                $ambiente = $config['ambiente'] === 'produccion' ? '1' : '2';
                $codigo = feCodigoUnico($documento, $documento['tipo'] === 'factura' ? $documento['clave_tecnica'] : $pin, $ambiente);
                $qr = feUrlConsulta($codigo, $config['ambiente']);
                $xml = feFirmarXml(feXmlDocumento($documento, ['id' => $config['software_id'], 'pin' => $pin], $ambiente, $codigo, $qr), $certificado);
                if (strlen($xml) > 500 * 1024) {
                    return $this->error('El XML pesa más de 500 KB, el máximo que recibe la DIAN. Divida la factura.');
                }
                $r = ['cufe' => $codigo, 'qr_url' => $qr, 'xml' => $xml, 'documento' => $documento];
            }
        } catch (FEFirmaException $e) {
            return $this->error($e->getMessage());
        }
        $r['huella'] = $huella;

        $base = $registro['archivo'] ?? $documento['numero'];
        $zip = base64_encode(feZip([($documento['tipo'] === 'factura' ? 'fv' : 'nc') . "$base.xml" => $r['xml']]));
        $campos = ['fileName' => "z$base.zip", 'contentFile' => $zip];
        $setPruebas = $config['ambiente'] === 'pruebas' && !empty($config['test_set_id']);
        $w = $setPruebas
            ? feWsLlamar('SendTestSetAsync', $campos + ['testSetId' => $config['test_set_id']], $certificado, $config['ambiente'], self::$espera)
            : feWsLlamar('SendBillSync', $campos, $certificado, $config['ambiente'], self::$espera);

        if ($w['tipo'] === 'no_entregado' || $w['tipo'] === 'falla') {
            return $r + ['estado' => 'firmado', 'mensaje' => $w['mensaje'] . ' El documento quedó firmado y pendiente de envío: todavía no tiene validez fiscal.', 'respuesta' => ['dian' => $w['tipo']]];
        }
        if ($w['tipo'] === 'incierto') {
            return $r + ['estado' => 'enviado', 'mensaje' => $w['mensaje'] . ' Se consultará su estado antes de volver a enviarlo.', 'respuesta' => ['dian' => 'incierto']];
        }
        if ($setPruebas) {
            return $r + $this->recibidoSetDePruebas($w['nodo'], $config, $certificado);
        }
        return $r + $this->interpretar(feWsRespuesta($w['nodo']), $r['cufe'], $config['ambiente'], $certificado);
    }

    public function consultar(array $registro, array $config): ?array
    {
        try {
            $certificado = $this->certificado($config);
        } catch (FEFirmaException $e) {
            return ['estado' => 'enviado', 'mensaje' => $e->getMessage(), 'respuesta' => []];
        }
        $r = $this->estado($registro['track_id'], $registro['cufe'], $registro['ambiente'], $certificado);
        if ($r === null && $registro['track_id'] && strtotime((string) $registro['firmado_en']) > time() - 1800) {
            // Recién enviado al set de pruebas: puede tardar en aparecer y reenviarlo contaría dos veces
            return ['estado' => 'enviado', 'track_id' => $registro['track_id'], 'mensaje' => 'La DIAN todavía no muestra el resultado del set de pruebas. Consulte en unos minutos.', 'respuesta' => []];
        }
        return $r;
    }

    /** Estado en la DIAN por número de atención (set de pruebas) o por CUFE. null: la DIAN no lo tiene. */
    private function estado(?string $trackId, string $cufe, string $ambiente, array $certificado): ?array
    {
        $w = feWsLlamar($trackId ? 'GetStatusZip' : 'GetStatus', ['trackId' => $trackId ?: $cufe], $certificado, $ambiente, self::$espera);
        if ($w['tipo'] !== 'respuesta') {
            return ['estado' => 'enviado', 'mensaje' => $w['mensaje'] . ' Falta confirmar si la DIAN aceptó el documento.', 'respuesta' => ['dian' => $w['tipo']], 'track_id' => $trackId];
        }
        $d = feWsRespuesta($w['nodo']);
        if (!$d['valido'] && in_array($d['codigo'], ['66', '90'], true)) {
            return null;
        }
        return ['track_id' => $trackId] + $this->interpretar($d, $cufe, $ambiente, $certificado, true);
    }

    /** Respuesta de la DIAN → estado del documento. $esConsulta evita consultar dos veces. */
    private function interpretar(array $d, string $cufe, string $ambiente, array $certificado, bool $esConsulta = false): array
    {
        $respuesta = ['codigo' => $d['codigo'], 'mensaje' => $d['mensaje'], 'reglas' => $d['reglas']];
        if ($d['valido']) {
            if ($d['clave'] !== '' && $d['clave'] !== strtolower($cufe)) {
                return ['estado' => 'enviado', 'mensaje' => 'La DIAN respondió sobre otro documento. Vuelva a consultar.', 'respuesta' => $respuesta];
            }
            $avisos = $d['reglas'] ? ' Observaciones: ' . implode(' | ', $d['reglas']) : '';
            return ['estado' => 'aceptado', 'mensaje' => ($d['mensaje'] ?: 'Documento validado por la DIAN.') . $avisos, 'respuesta' => $respuesta, 'respuesta_xml' => $d['xml']];
        }
        // Regla 90: ya lo había recibido antes; lo que vale es la respuesta que dio esa vez
        if (!$esConsulta && preg_grep('/Regla:\s*90\b|procesado anteriormente/iu', $d['reglas'])) {
            return $this->estado(null, $cufe, $ambiente, $certificado)
                ?? ['estado' => 'rechazado', 'mensaje' => 'La DIAN ya tiene un documento con este número y otro contenido: ' . implode(' | ', $d['reglas']), 'respuesta' => $respuesta];
        }
        if ($d['codigo'] === '99' || $d['reglas']) {
            $rechazos = preg_grep('/Notificaci[oó]n/iu', $d['reglas'], PREG_GREP_INVERT) ?: $d['reglas'];
            return ['estado' => 'rechazado', 'mensaje' => 'Corrija y vuelva a enviar: ' . (implode(' | ', $rechazos) ?: $d['mensaje']), 'respuesta' => $respuesta, 'respuesta_xml' => $d['xml']];
        }
        return ['estado' => 'enviado', 'mensaje' => 'La DIAN todavía está validando el documento. ' . $d['mensaje'], 'respuesta' => $respuesta];
    }

    private function recibidoSetDePruebas(DOMElement $nodo, array $config, array $certificado): array
    {
        $xp = new DOMXPath($nodo->ownerDocument);
        $clave = trim($xp->evaluate('string(.//*[local-name()="ZipKey"])', $nodo));
        $errores = [];
        foreach ($xp->query('.//*[translate(local-name(), "P", "p")="processedMessage"]', $nodo) as $m) {
            $errores[] = trim($m->textContent);
        }
        if ($clave === '') {
            $texto = implode(' | ', array_filter($errores)) ?: 'sin detalle';
            $ayuda = stripos($texto, 'aceptado') !== false ? ' Si el set de pruebas ya fue aprobado, borre el TestSetId en la configuración.' : '';
            return ['estado' => 'rechazado', 'mensaje' => "La DIAN no recibió el documento del set de pruebas: " . rtrim($texto, ". ") . ".$ayuda", 'respuesta' => ['errores' => $errores]];
        }
        return ['estado' => 'enviado', 'track_id' => $clave, 'respuesta' => ['zip' => $clave],
            'mensaje' => 'La DIAN recibió el documento para el set de pruebas. La validación tarda unos segundos: use «Consultar».'];
    }

    /**
     * La DIAN exige que la fecha del documento sea la misma de la firma (reglas FAD09e y CAD09e).
     * Si se firma otro día, el documento electrónico lleva la fecha de hoy.
     */
    private function fechaDeFirma(array $d): array
    {
        if ($d['fecha'] !== date('Y-m-d')) {
            $plazo = max(0, (int) round((strtotime($d['fecha_vencimiento']) - strtotime($d['fecha'])) / 86400));
            $d['fecha'] = date('Y-m-d');
            $d['hora'] = date('H:i:sP');
            $d['fecha_vencimiento'] = date('Y-m-d', strtotime("+$plazo days"));
        }
        return $d;
    }

    /** Reglas de la DIAN que rechazarían el documento. */
    private function revisar(array $d): array
    {
        $errores = [];
        $a = $d['adquiriente'];
        if (!isset(FE_TIPOS_DOCUMENTO[$a['tipo_documento']])) {
            $errores[] = "El tipo de documento «{$a['tipo_documento']}» de «{$a['nombre']}» no identifica a la persona ante la DIAN. Corríjalo en Pacientes.";
        }
        if ($a['tipo_persona'] === 'juridica' && !filter_var((string) $a['email'], FILTER_VALIDATE_EMAIL)) {
            $errores[] = "«{$a['nombre']}» no tiene correo para recibir la factura. Regístrelo en Área financiera › Gestión EPS.";
        }
        if ((float) $d['totales']['total'] <= 0) {
            $errores[] = 'El valor total debe ser mayor que cero.';
        }
        if ($d['tipo'] === 'factura') {
            $r = $d['resolucion'];
            if (!$d['clave_tecnica']) {
                $errores[] = "La resolución {$r['numero']} no tiene clave técnica. Escríbala en Área financiera › Resoluciones DIAN.";
            }
            $consecutivo = substr($d['numero'], strlen(numeroDocumentoFEV((string) $r['prefijo'])));
            if (!ctype_digit($consecutivo) || (int) $consecutivo < $r['desde'] || (int) $consecutivo > $r['hasta']) {
                $errores[] = "El número {$d['numero']} está fuera del rango autorizado ({$r['desde']} a {$r['hasta']}).";
            }
            if ($d['fecha'] < $r['fecha_inicio'] || $d['fecha'] > $r['fecha_fin']) {
                $errores[] = "La fecha de la factura está fuera de la vigencia de la resolución {$r['numero']}.";
            }
        }
        return $errores;
    }
}
