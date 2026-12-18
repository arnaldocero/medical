<?php
/**
 * XML oficial de la DIAN (UBL 2.1, Anexo Técnico 1.9, Res. 165 de 2023) de una factura de venta o una nota crédito,
 * con la extensión del sector salud (Documento Técnico 2 v001 de julio de 2026, Res. 948 de 2026 del Ministerio de Salud).
 *
 * Entrada: el documento normalizado de feConstruirDocumento(). Salida: el XML con la marca donde va la firma.
 */
require_once __DIR__ . '/fe_firma.php';

const FE_AGENCIA = ['schemeAgencyID' => '195', 'schemeAgencyName' => 'CO, DIAN (Dirección de Impuestos y Aduanas Nacionales)'];
const FE_NIT_DIAN = ['800197268', '4'];

const FE_TRIBUTOS = ['ZZ' => 'No aplica', '01' => 'IVA', '04' => 'INC', 'ZA' => 'IVA e INC'];
const FE_RESPONSABILIDADES = [
    'O-13' => 'Gran contribuyente', 'O-15' => 'Autorretenedor', 'O-23' => 'Agente de retención IVA', 'O-47' => 'Régimen simple de tributación',
    'O-48' => 'Impuesto sobre las ventas', 'O-49' => 'No responsable de IVA', 'R-99-PN' => 'No aplica – Otros',
];

// Tipo de documento del sistema (tabla TipoIdPISIS) → código de la DIAN (tabla 13.2.1)
const FE_TIPOS_DOCUMENTO = ['NI' => '31', 'CC' => '13', 'CE' => '22', 'TI' => '12', 'RC' => '11', 'CN' => '10', 'NV' => '10', 'PA' => '41',
    'PE' => '47', 'PT' => '48', 'DE' => '42', 'CD' => '42', 'SC' => '42', 'PC' => '42'];

// Departamentos con el nombre que usa la DIAN (tabla 13.4.2)
const FE_DEPARTAMENTOS = [
    '05' => 'Antioquia', '08' => 'Atlántico', '11' => 'Bogotá', '13' => 'Bolívar', '15' => 'Boyacá', '17' => 'Caldas', '18' => 'Caquetá', '19' => 'Cauca',
    '20' => 'Cesar', '23' => 'Córdoba', '25' => 'Cundinamarca', '27' => 'Chocó', '41' => 'Huila', '44' => 'La Guajira', '47' => 'Magdalena', '50' => 'Meta',
    '52' => 'Nariño', '54' => 'Norte de Santander', '63' => 'Quindío', '66' => 'Risaralda', '68' => 'Santander', '70' => 'Sucre', '73' => 'Tolima',
    '76' => 'Valle del Cauca', '81' => 'Arauca', '85' => 'Casanare', '86' => 'Putumayo', '88' => 'San Andrés y Providencia', '91' => 'Amazonas',
    '94' => 'Guainía', '95' => 'Guaviare', '97' => 'Vaupés', '99' => 'Vichada',
];

/** CUFE (factura, con la clave técnica) o CUDE (nota, con el PIN del software): SHA-384, numerales 11.2 y 11.4. */
function feCodigoUnico(array $documento, string $clave, string $ambiente): string
{
    return hash('sha384', $documento['numero'] . $documento['fecha'] . $documento['hora'] . $documento['totales']['bruto']
        . '01' . '0.00' . '04' . '0.00' . '03' . '0.00' . $documento['totales']['total']
        . $documento['emisor']['nit'] . $documento['adquiriente']['numero'] . $clave . $ambiente);
}

/** Etiqueta XML. $contenido: texto (se escapa) o arreglo de etiquetas ya armadas; sin contenido se omite la etiqueta. */
function feTag(string $nombre, $contenido, array $atributos = []): string
{
    $interior = is_array($contenido) ? implode('', $contenido) : feTexto((string) $contenido);
    if ($interior === '') {
        return '';
    }
    $attrs = '';
    foreach ($atributos as $k => $v) {
        $attrs .= ' ' . $k . '="' . htmlspecialchars((string) $v, ENT_XML1 | ENT_COMPAT, 'UTF-8') . '"';
    }
    return "<$nombre$attrs>$interior</$nombre>";
}

/** Texto en una línea, sin caracteres que XML no admite. */
function feTexto(string $t): string
{
    $t = preg_replace('/[^\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+/u', ' ', $t) ?? '';
    return htmlspecialchars(trim(preg_replace('/ {2,}/', ' ', $t)), ENT_XML1 | ENT_NOQUOTES, 'UTF-8');
}

function feValor(string $etiqueta, $monto): string
{
    return feTag($etiqueta, number_format((float) $monto, 2, '.', ''), ['currencyID' => 'COP']);
}

/** Dirección, o '' si no se conoce el municipio (obligatorio dentro del grupo). */
function feDireccionXml(string $etiqueta, array $parte): string
{
    $municipio = $parte['municipio'] ?? null;
    if (!$municipio) {
        return '';
    }
    return feTag($etiqueta, [
        feTag('cbc:ID', $municipio['codigo']),
        feTag('cbc:CityName', $municipio['nombre']),
        feTag('cbc:CountrySubentity', FE_DEPARTAMENTOS[$municipio['departamento']] ?? ''),
        feTag('cbc:CountrySubentityCode', $municipio['departamento']),
        feTag('cac:AddressLine', [feTag('cbc:Line', mb_substr(trim((string) $parte['direccion']) ?: 'Sin dirección', 0, 300))]),
        feTag('cac:Country', [feTag('cbc:IdentificationCode', 'CO'), feTag('cbc:Name', 'Colombia', ['languageID' => 'es'])]),
    ]);
}

/** Emisor o adquiriente. */
function feParteXml(string $etiqueta, array $p, ?string $prefijo = null): string
{
    $tipoDoc = FE_TIPOS_DOCUMENTO[$p['tipo_documento']] ?? '';
    $id = FE_AGENCIA + ($tipoDoc === '31' ? ['schemeID' => $p['dv']] : []) + ['schemeName' => $tipoDoc];
    $tributo = $p['tributo'] ?? 'ZZ';
    return feTag($etiqueta, [
        feTag('cbc:AdditionalAccountID', $p['tipo_persona'] === 'juridica' ? '1' : '2'),
        feTag('cac:Party', [
            feTag('cac:PartyName', [feTag('cbc:Name', $p['nombre_comercial'] ?? $p['nombre'])]),
            feTag('cac:PhysicalLocation', [feDireccionXml('cac:Address', $p)]),
            feTag('cac:PartyTaxScheme', [
                feTag('cbc:RegistrationName', $p['nombre']),
                feTag('cbc:CompanyID', $p['numero'], $id),
                feTag('cbc:TaxLevelCode', $p['responsabilidades'] ?? 'R-99-PN'),
                feDireccionXml('cac:RegistrationAddress', $p),
                feTag('cac:TaxScheme', [feTag('cbc:ID', $tributo), feTag('cbc:Name', FE_TRIBUTOS[$tributo])]),
            ]),
            feTag('cac:PartyLegalEntity', [
                feTag('cbc:RegistrationName', $p['nombre']),
                feTag('cbc:CompanyID', $p['numero'], $id),
                feTag('cac:CorporateRegistrationScheme', [feTag('cbc:ID', $prefijo)]),
            ]),
            feTag('cac:Contact', [
                feTag('cbc:Name', $p['nombre']), feTag('cbc:Telephone', $p['telefono'] ?? ''), feTag('cbc:ElectronicMail', $p['email'] ?? ''),
            ]),
        ]),
    ]);
}

/** Extensión del sector salud. El grupo se llama "Usuario" en la norma, pero lleva los datos del contrato y no los del paciente. */
function feSaludXml(array $s): string
{
    $dato = function (string $nombre, $valor, string $tabla = '', $codigo = '') {
        $attrs = $tabla !== '' ? ' schemeName="' . $tabla . '" schemeID="' . feTexto((string) $codigo) . '"' : '';
        return "<AdditionalInformation><Name>$nombre</Name><Value$attrs>" . feTexto((string) $valor) . '</Value></AdditionalInformation>';
    };
    $contrato = trim((string) $s['numero_contrato']);
    return '<ext:UBLExtension><ext:ExtensionContent><CustomTagGeneral>'
        . '<Name>Responsable</Name><Value>https://www.sispro.gov.co/central-financiamiento/Pages/facturacion-electronica.aspx</Value>'
        . '<Name>Tipo, identificador:año del acto administrativo</Name><Value>Resolución 948:2026</Value>'
        . '<Interoperabilidad><Group schemeName="Sector Salud"><Collection schemeName="Usuario">'
        . $dato('CODIGO_PRESTADOR', substr((string) $s['codigo_prestador'], 0, 10))
        . $dato('MODALIDAD_PAGO', $s['modalidad_pago_nombre'], 'salud_modalidad_pago.gc', $s['modalidad_pago'])
        . $dato('COBERTURA_PLAN_BENEFICIOS', $s['cobertura_plan_nombre'], 'salud_cobertura.gc', $s['cobertura_plan'])
        . $dato('NUMERO_CONTRATO', $contrato)
        // Con número de contrato no se informa la póliza
        . $dato('NUMERO_POLIZA', $contrato === '' ? $s['numero_poliza'] : '')
        . ($contrato === '' ? $dato('FACTURA_SIN_CONTRATO', $s['factura_sin_contrato_nombre'], 'salud_facturaSinContrato.gc', $s['factura_sin_contrato']) : '')
        . '</Collection></Group></Interoperabilidad></CustomTagGeneral></ext:ExtensionContent></ext:UBLExtension>';
}

/**
 * XML sin firmar. $software: ['id' => ..., 'pin' => ...]; $ambiente: '1' producción, '2' pruebas.
 */
function feXmlDocumento(array $d, array $software, string $ambiente, string $codigoUnico, string $qr): string
{
    $esNota = $d['tipo'] === 'nota_credito';
    $raiz = $esNota ? 'CreditNote' : 'Invoice';
    $emisor = ['tipo_documento' => 'NI', 'numero' => $d['emisor']['nit'], 'nombre' => $d['emisor']['razon_social']] + $d['emisor'];
    $salud = $d['salud'];
    $lista = ['listAgencyID' => '6', 'listAgencyName' => 'United Nations Economic Commission for Europe'];

    // ---------- Datos de control de la DIAN ----------
    $control = '';
    if (!$esNota) {
        $r = $d['resolucion'];
        $control = feTag('sts:InvoiceControl', [
            feTag('sts:InvoiceAuthorization', $r['numero']),
            feTag('sts:AuthorizationPeriod', [feTag('cbc:StartDate', $r['fecha_inicio']), feTag('cbc:EndDate', $r['fecha_fin'])]),
            feTag('sts:AuthorizedInvoices', [feTag('sts:Prefix', $r['prefijo']), feTag('sts:From', $r['desde']), feTag('sts:To', $r['hasta'])]),
        ]);
    }
    $cuerpo = '<ext:UBLExtensions>'
        . feTag('ext:UBLExtension', [feTag('ext:ExtensionContent', [feTag('sts:DianExtensions', [
            $control,
            feTag('sts:InvoiceSource', [feTag('cbc:IdentificationCode', 'CO', $lista + ['listSchemeURI' => 'urn:oasis:names:specification:ubl:codelist:gc:CountryIdentificationCode-2.1'])]),
            feTag('sts:SoftwareProvider', [
                feTag('sts:ProviderID', $emisor['nit'], FE_AGENCIA + ['schemeID' => $emisor['dv'], 'schemeName' => '31']),
                feTag('sts:SoftwareID', $software['id'], FE_AGENCIA),
            ]),
            feTag('sts:SoftwareSecurityCode', hash('sha384', $software['id'] . $software['pin'] . $d['numero']), FE_AGENCIA),
            feTag('sts:AuthorizationProvider', [feTag('sts:AuthorizationProviderID', FE_NIT_DIAN[0], FE_AGENCIA + ['schemeID' => FE_NIT_DIAN[1], 'schemeName' => '31'])]),
            feTag('sts:QRCode', $qr),
        ])])])
        . feSaludXml($salud)
        . '<ext:UBLExtension><ext:ExtensionContent>' . FE_MARCA_FIRMA . '</ext:ExtensionContent></ext:UBLExtension></ext:UBLExtensions>';

    // ---------- Encabezado ----------
    $cuerpo .= feTag('cbc:UBLVersionID', 'UBL 2.1')
        . feTag('cbc:CustomizationID', $esNota ? '20' : $salud['tipo_operacion'])
        . feTag('cbc:ProfileID', $esNota ? 'DIAN 2.1: Nota Crédito de Factura Electrónica de Venta' : 'DIAN 2.1: Factura Electrónica de Venta')
        . feTag('cbc:ProfileExecutionID', $ambiente)
        . feTag('cbc:ID', $d['numero'])
        . feTag('cbc:UUID', $codigoUnico, ['schemeID' => $ambiente, 'schemeName' => $esNota ? 'CUDE-SHA384' : 'CUFE-SHA384'])
        . feTag('cbc:IssueDate', $d['fecha'])
        . feTag('cbc:IssueTime', $d['hora'])
        . ($esNota ? feTag('cbc:CreditNoteTypeCode', '91') : feTag('cbc:DueDate', $d['fecha_vencimiento']) . feTag('cbc:InvoiceTypeCode', '01'))
        . feTag('cbc:DocumentCurrencyCode', 'COP', $lista + ['listID' => 'ISO 4217 Alpha'])
        . feTag('cbc:LineCountNumeric', count($d['lineas']))
        . feTag('cac:InvoicePeriod', [feTag('cbc:StartDate', $d['periodo']['inicio']), feTag('cbc:EndDate', $d['periodo']['fin'])]);
    if ($esNota) {
        $ref = $d['referencia'];
        $cuerpo .= feTag('cac:DiscrepancyResponse', [
                feTag('cbc:ReferenceID', $ref['numero_factura']), feTag('cbc:ResponseCode', $ref['concepto_correccion']), feTag('cbc:Description', $ref['descripcion']),
            ])
            . feTag('cac:BillingReference', [feTag('cac:InvoiceDocumentReference', [
                feTag('cbc:ID', $ref['numero_factura']), feTag('cbc:UUID', $ref['cufe'], ['schemeName' => 'CUFE-SHA384']), feTag('cbc:IssueDate', $ref['fecha_factura']),
            ])]);
    }

    // ---------- Partes y pago ----------
    $cuerpo .= feParteXml('cac:AccountingSupplierParty', $emisor, $esNota ? null : $d['resolucion']['prefijo'])
        . feParteXml('cac:AccountingCustomerParty', $d['adquiriente'])
        . feTag('cac:PaymentMeans', [
            feTag('cbc:ID', $d['forma_pago']), feTag('cbc:PaymentMeansCode', $d['medio_pago']), feTag('cbc:PaymentDueDate', $d['fecha_vencimiento']),
        ]);

    // ---------- Pagos moderadores (SS-Reporte: se informan, pero no se restan del total) ----------
    $prepago = 0.0;
    if (!$esNota) {
        $n = 0;
        foreach (['01' => 'copago', '02' => 'cuota_moderadora', '03' => 'pagos_compartidos', '04' => 'anticipo'] as $concepto => $campo) {
            if ((float) $salud[$campo] > 0) {
                $cuerpo .= feTag('cac:PrepaidPayment', [
                    feTag('cbc:ID', ++$n, ['schemeID' => $concepto]), feValor('cbc:PaidAmount', $salud[$campo]), feTag('cbc:ReceivedDate', $d['fecha']),
                ]);
                $prepago += (float) $salud[$campo];
            }
        }
    }

    // ---------- Totales y líneas. Los servicios de salud están excluidos de IVA: la DIAN pide no informar el impuesto ----------
    $t = $d['totales'];
    $cuerpo .= feTag('cac:LegalMonetaryTotal', [
        feValor('cbc:LineExtensionAmount', $t['bruto']),
        feValor('cbc:TaxExclusiveAmount', $t['base_gravable']),
        feValor('cbc:TaxInclusiveAmount', $t['total']),
        $prepago > 0 ? feValor('cbc:PrepaidAmount', $prepago) : '',
        feValor('cbc:PayableAmount', $t['a_pagar']),
    ]);
    foreach ($d['lineas'] as $l) {
        $cuerpo .= feTag($esNota ? 'cac:CreditNoteLine' : 'cac:InvoiceLine', [
            feTag('cbc:ID', $l['numero']),
            feTag($esNota ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity', number_format($l['cantidad'], 2, '.', ''), ['unitCode' => $l['unidad']]),
            feValor('cbc:LineExtensionAmount', $l['total']),
            feTag('cac:Item', [
                feTag('cbc:Description', mb_substr($l['descripcion'], 0, 300)),
                // 999 = código adoptado por el facturador (aquí, el CUPS)
                feTag('cac:StandardItemIdentification', [feTag('cbc:ID', $l['codigo'], ['schemeID' => '999', 'schemeName' => $l['estandar_codigo']])]),
            ]),
            feTag('cac:Price', [feValor('cbc:PriceAmount', $l['valor_unitario']), feTag('cbc:BaseQuantity', '1.00', ['unitCode' => $l['unidad']])]),
        ]);
    }

    $ns = 'urn:oasis:names:specification:ubl:schema:xsd:';
    return '<?xml version="1.0" encoding="UTF-8" standalone="no"?>' . "\n"
        . '<' . $raiz . ' xmlns="' . $ns . $raiz . '-2" xmlns:cac="' . $ns . 'CommonAggregateComponents-2" xmlns:cbc="' . $ns . 'CommonBasicComponents-2"'
        . ' xmlns:ds="' . FE_NS_DS . '" xmlns:ext="' . $ns . 'CommonExtensionComponents-2" xmlns:sts="dian:gov:co:facturaelectronica:Structures-2-1"'
        . ' xmlns:xades="' . FE_NS_XADES . '" xmlns:xades141="http://uri.etsi.org/01903/v1.4.1#" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
        . ' xsi:schemaLocation="' . $ns . $raiz . '-2 http://docs.oasis-open.org/ubl/os-UBL-2.1/xsd/maindoc/UBL-' . $raiz . '-2.1.xsd">'
        . $cuerpo . '</' . $raiz . '>';
}
