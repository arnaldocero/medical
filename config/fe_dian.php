<?php
/**
 * Conector "Software propio": la sede factura con su registro en la DIAN, sin proveedor tecnológico.
 * Genera el XML oficial y lo firma con el certificado de la sede. La transmisión a la DIAN todavía no está hecha:
 * el documento queda "Firmado, sin enviar" y nunca se muestra como aceptado.
 */
require_once __DIR__ . '/fe_xml.php';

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
    public function enviar(array $documento, array $config): array
    {
        $error = fn(string $m) => ['estado' => 'error', 'cufe' => null, 'qr_url' => null, 'mensaje' => $m, 'respuesta' => []];

        $faltan = feFaltantesDian($config);
        if ($faltan) {
            return $error('Falta ' . implode(', ', $faltan) . '. Complételo en Área financiera › Factura electrónica.');
        }
        $errores = $this->revisar($documento);
        if ($errores) {
            return $error(implode(' | ', $errores));
        }
        $pin = feDescifrar($config['software_pin_cifrado']);
        $certificado = json_decode((string) feDescifrar($config['certificado_cifrado']), true);
        if ($pin === null || !$certificado) {
            return $error('No se pudieron leer el PIN o el certificado guardados. Escríbalos de nuevo en Área financiera › Factura electrónica.');
        }

        $ambiente = $config['ambiente'] === 'produccion' ? '1' : '2';
        $codigo = feCodigoUnico($documento, $documento['tipo'] === 'factura' ? $documento['clave_tecnica'] : $pin, $ambiente);
        $qr = feUrlConsulta($codigo, $config['ambiente']);
        try {
            $xml = feFirmarXml(feXmlDocumento($documento, ['id' => $config['software_id'], 'pin' => $pin], $ambiente, $codigo, $qr), $certificado);
        } catch (FEFirmaException $e) {
            return $error($e->getMessage());
        }
        if (strlen($xml) > 500 * 1024) {
            return $error('El XML pesa más de 500 KB, el máximo que recibe la DIAN. Divida la factura.');
        }
        return [
            'estado' => 'firmado', 'cufe' => $codigo, 'qr_url' => $qr, 'xml' => $xml,
            'mensaje' => 'XML generado y firmado. Todavía no se ha enviado a la DIAN: no tiene validez fiscal hasta que la DIAN lo acepte.',
            'respuesta' => ['firmado' => true, 'certificado' => feInfoCertificado($certificado['cert'])['serie']],
        ];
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
