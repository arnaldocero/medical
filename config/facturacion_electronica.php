<?php
/**
 * Facturación electrónica DIAN: con software propio (config/fe_dian.php) o por medio de un proveedor tecnológico.
 *
 * El sistema arma un "documento normalizado" con todo lo que exige la DIAN (Anexo técnico de factura
 * electrónica) y el sector salud (Documento Técnico 2, Res. 948 de 2026 del Ministerio de Salud) y lo
 * entrega al CONECTOR que tenga cada sede. El conector lo convierte en XML UBL, lo firma, lo transmite
 * a la DIAN y devuelve el CUFE (factura) o CUDE (nota crédito).
 *
 * Agregar un proveedor = escribir una clase que implemente ConectorFacturaElectronica y registrarla en
 * FE_CONECTORES; recibe la dirección, el usuario y la clave (feDescifrar) que la sede guarda en la pantalla.
 * El resto del sistema (pantallas, envío automático, reintentos, PDF, RIPS) no cambia.
 */

require_once __DIR__ . '/rips.php';

/** Proveedores disponibles: clave => [nombre visible, clase del conector] */
const FE_CONECTORES = [
    'ninguno'  => ['Sin facturación electrónica', null],
    'simulado' => ['Simulado (pruebas y demostraciones, sin validez fiscal)', 'ConectorFESimulado'],
    'dian'     => ['Software propio (registro de la clínica en la DIAN)', 'ConectorFEDian'],
];

const FE_AMBIENTES = ['pruebas' => 'Pruebas (habilitación DIAN)', 'produccion' => 'Producción'];

const FE_ESTADOS = [
    'pendiente' => ['Pendiente', 'secondary'],
    'firmado'   => ['Firmada, pendiente de envío', 'primary'],
    'enviado'   => ['Enviada, esperando DIAN', 'info'],
    'aceptado'  => ['Aceptada por la DIAN', 'success'],
    'rechazado' => ['Rechazada por la DIAN', 'danger'],
    'error'     => ['No enviada (revisar datos)', 'warning'],
];

const FE_DIAS_CREDITO = 30;   // vencimiento que se informa en las facturas a crédito (EPS)

// Conceptos de corrección de la nota crédito: los códigos de la DIAN coinciden con los del sistema (1 a 6)
const FE_MEDIOS_PAGO = ['EFECTIVO' => '10', 'TARJETA' => '48', 'TRANSFERENCIA' => '47', 'CREDITO_EPS' => 'ZZZ'];

/** Error de configuración con un mensaje que sí se puede mostrar al usuario. */
class FEConfiguracionException extends Exception {}

/** Cifrado de credenciales del proveedor (AES-256-GCM con FE_CLAVE_CIFRADO del .env). */
function feClaveCifrado(): string
{
    $clave = (string) env('FE_CLAVE_CIFRADO', '');
    if (strlen($clave) < 32) {
        throw new FEConfiguracionException('Falta FE_CLAVE_CIFRADO en el archivo .env (mínimo 32 caracteres). Pídala al administrador del sistema.');
    }
    return hash('sha256', $clave, true);
}

function feCifrar(string $texto): string
{
    $iv = random_bytes(12);
    $cifrado = openssl_encrypt($texto, 'aes-256-gcm', feClaveCifrado(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $cifrado);
}

function feDescifrar(?string $guardado): ?string
{
    if (!$guardado) {
        return null;
    }
    $raw = base64_decode($guardado, true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $texto = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', feClaveCifrado(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $texto === false ? null : $texto;
}

/** Configuración de la sede (o la de "sin facturación electrónica" si no existe). */
function feConfiguracion(PDO $pdo, int $centroId): array
{
    $stmt = $pdo->prepare("SELECT * FROM fe_configuracion WHERE centro_id = ?");
    $stmt->execute([$centroId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['centro_id' => $centroId, 'proveedor' => 'ninguno', 'ambiente' => 'pruebas', 'envio_automatico' => 1,
        'api_url' => null, 'usuario' => null, 'credencial_cifrada' => null, 'test_set_id' => null,
        'razon_social' => null, 'tipo_persona' => 1, 'responsabilidades' => 'R-99-PN', 'tributo' => 'ZZ', 'municipio' => null, 'software_id' => null,
        'software_pin_cifrado' => null, 'certificado_cifrado' => null, 'certificado_info' => null, 'certificado_vence' => null];
}

function feActivo(array $config): bool
{
    return ($config['proveedor'] ?? 'ninguno') !== 'ninguno' && isset(FE_CONECTORES[$config['proveedor']]);
}

/** Dígito de verificación del NIT (algoritmo DIAN, módulo 11). */
function feDigitoVerificacion(string $nit): string
{
    $primos = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];
    $digitos = strrev(preg_replace('/\D/', '', $nit));
    $suma = 0;
    for ($i = 0; $i < strlen($digitos) && $i < count($primos); $i++) {
        $suma += intval($digitos[$i]) * $primos[$i];
    }
    $r = $suma % 11;
    return (string) ($r > 1 ? 11 - $r : $r);
}

/** Separa "900123456-7" en ['900123456', '7'] (calcula el DV si no viene). */
function feNitYDv(?string $nit): array
{
    $base = nitSinDv($nit);
    $dv = (strpos((string) $nit, '-') !== false) ? preg_replace('/\D/', '', substr($nit, strpos($nit, '-') + 1)) : '';
    return [$base, $dv !== '' ? $dv : ($base !== '' ? feDigitoVerificacion($base) : '')];
}

function feMonto($v): string
{
    return number_format((float) $v, 2, '.', '');
}

/** Municipio del DANE: ['codigo', 'nombre', 'departamento' => código] o null. */
function feMunicipio(PDO $pdo, ?string $codigo): ?array
{
    $nombre = $codigo ? (catalogoRips($pdo, 'Municipio', true)[$codigo] ?? null) : null;
    return $nombre ? ['codigo' => $codigo, 'nombre' => $nombre, 'departamento' => substr($codigo, 0, 2)] : null;
}

/** Lo simulado y lo aceptado en pruebas dejan de contar cuando la sede pasa a facturar de verdad. */
function feVigente(array $registro, array $config): bool
{
    if ($registro['proveedor'] === 'simulado') {
        return $config['proveedor'] === 'simulado' || !feActivo($config);
    }
    return $registro['ambiente'] === 'produccion' || $config['ambiente'] !== 'produccion' || !feActivo($config);
}

/**
 * Documento normalizado de una factura ($notaId = null) o nota crédito, listo para el conector.
 * Devuelve ['documento' => array|null, 'errores' => [], 'factura' => fila]
 */
function feConstruirDocumento(PDO $pdo, int $facturaId, int $clinicaId, ?int $notaId = null): array
{
    $errores = [];
    $stmt = $pdo->prepare("SELECT f.*, c.nombre_centro, c.nit AS nit_sede, c.codigo_habilitacion, c.direccion AS dir_sede, c.ciudad AS ciudad_sede,
                                  c.email AS email_sede, c.telefono AS tel_sede,
                                  r.numero_resolucion, r.prefijo, r.numero_inicial, r.numero_final, r.fecha_resolucion, r.fecha_vencimiento, r.clave_tecnica,
                                  u.nombre AS paciente, u.email AS email_paciente, pd.tipo_documento, pd.documento_identidad, pd.direccion AS dir_paciente,
                                  pd.telefono_contacto, pd.municipio_residencia,
                                  ct.numero_contrato, ct.numero_poliza, e.nombre AS eps, e.nit AS nit_eps,
                                  e.email AS email_eps, e.direccion AS dir_eps, e.municipio AS mun_eps
                           FROM facturas f
                           INNER JOIN centros_medicos c ON c.id = f.centro_id
                           LEFT JOIN dian_resoluciones r ON r.id = f.dian_resolucion_id
                           INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                           LEFT JOIN pacientes_datos pd ON pd.usuario_id = u.id
                           LEFT JOIN contratos ct ON ct.id = f.contrato_id
                           LEFT JOIN eps e ON e.id = ct.eps_id
                           WHERE f.id = ? AND f.clinica_id = ? AND " . sqlEnSedes('f.centro_id'));
    $stmt->execute([$facturaId, $clinicaId]);
    $f = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$f) {
        return ['documento' => null, 'errores' => ['La factura no existe o no pertenece a sus sedes.'], 'factura' => null];
    }

    $nota = null;
    if ($notaId) {
        $stmt = $pdo->prepare("SELECT * FROM notas_credito WHERE id = ? AND factura_id = ?");
        $stmt->execute([$notaId, $facturaId]);
        $nota = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$nota) {
            return ['documento' => null, 'errores' => ['La nota crédito no corresponde a la factura.'], 'factura' => $f];
        }
    }

    $config = feConfiguracion($pdo, (int) $f['centro_id']);

    // ---------- Emisor (la sede) ----------
    $sede = 'Sede «' . $f['nombre_centro'] . '»';
    [$nitEmisor, $dvEmisor] = feNitYDv($f['nit_sede']);
    if (strlen($nitEmisor) < 6) {
        $errores[] = "$sede: NIT no válido. Corríjalo en Infraestructura › Centros médicos.";
    }
    if (!preg_match('/^\d{12}$/', (string) $f['codigo_habilitacion'])) {
        $errores[] = "$sede: falta el código de habilitación REPS (campo CODIGO_PRESTADOR de la factura de salud).";
    }

    // ---------- Adquiriente: la EPS si hay contrato; si no, el paciente ----------
    if ($f['contrato_id']) {
        [$nitEps, $dvEps] = feNitYDv($f['nit_eps']);
        if (strlen($nitEps) < 6) {
            $errores[] = "EPS «{$f['eps']}»: falta el NIT. Regístrelo en Área financiera › Gestión EPS.";
        }
        $adquiriente = ['tipo_persona' => 'juridica', 'tipo_documento' => 'NI', 'numero' => $nitEps, 'dv' => $dvEps,
            'nombre' => $f['eps'], 'email' => $f['email_eps'], 'telefono' => null, 'direccion' => $f['dir_eps'], 'municipio' => feMunicipio($pdo, $f['mun_eps'])];
    } else {
        $docPaciente = preg_replace('/[^A-Za-z0-9]/', '', (string) $f['documento_identidad']);
        if ($docPaciente === '') {
            $errores[] = "Paciente «{$f['paciente']}»: falta el documento de identidad.";
        }
        $adquiriente = ['tipo_persona' => 'natural', 'tipo_documento' => $f['tipo_documento'] ?: 'CC', 'numero' => $docPaciente, 'dv' => null,
            'nombre' => $f['paciente'], 'email' => $f['email_paciente'], 'telefono' => $f['telefono_contacto'], 'direccion' => $f['dir_paciente'],
            'municipio' => feMunicipio($pdo, $f['municipio_residencia'])];
    }

    // ---------- Campos del sector salud (Documento Técnico 2) ----------
    foreach (['modalidad_pago' => 'modalidadPago', 'cobertura_plan' => 'coberturaPlan'] as $campo => $tabla) {
        if (!codigoEnCatalogo($pdo, $tabla, $f[$campo])) {
            $errores[] = "La factura no tiene " . ($campo === 'modalidad_pago' ? 'la modalidad de pago' : 'la cobertura o plan de beneficios')
                . " (facturas anteriores a este cambio no la guardaban). Revise el contrato de la EPS en Área financiera › Gestión contratos.";
        }
    }
    $recaudo = $nota ? 0.0 : (float) $f['valor_recaudo'];
    $salud = [
        // SS-SinAporte: sin pagos moderadores. SS-Reporte: informa copago/cuota moderadora sin descontarlo del total
        'tipo_operacion' => $recaudo > 0 ? 'SS-Reporte' : 'SS-SinAporte',
        'codigo_prestador' => $f['codigo_habilitacion'],
        'modalidad_pago' => $f['modalidad_pago'],
        'modalidad_pago_nombre' => catalogoRips($pdo, 'modalidadPago')[$f['modalidad_pago']] ?? null,
        'cobertura_plan' => $f['cobertura_plan'],
        'cobertura_plan_nombre' => catalogoRips($pdo, 'coberturaPlan')[$f['cobertura_plan']] ?? null,
        'numero_contrato' => $f['numero_contrato'],
        'numero_poliza' => $f['numero_poliza'],
        'factura_sin_contrato' => $f['factura_sin_contrato'],
        'factura_sin_contrato_nombre' => catalogoRips($pdo, 'facturaSinContrato')[$f['factura_sin_contrato']] ?? null,
        'copago' => feMonto($f['concepto_recaudo'] === '01' ? $recaudo : 0),
        'cuota_moderadora' => feMonto($f['concepto_recaudo'] === '02' ? $recaudo : 0),
        'pagos_compartidos' => feMonto($f['concepto_recaudo'] === '03' ? $recaudo : 0),
        'anticipo' => feMonto(0),
        'documento_recaudo' => $recaudo > 0 ? $f['num_doc_recaudo'] : null,
        'usuarios' => [['tipo_documento' => $f['tipo_documento'] ?: 'CC', 'numero' => $f['documento_identidad'], 'nombre' => $f['paciente']]],
    ];

    // ---------- Líneas (los servicios de salud están excluidos de IVA) ----------
    if ($nota) {
        $stmt = $pdo->prepare("SELECT s.codigo_cups, s.nombre_servicio, ncd.cantidad, ncd.valor_unitario, ncd.valor_total
                               FROM notas_credito_detalles ncd INNER JOIN servicios s ON s.id = ncd.servicio_id
                               WHERE ncd.nota_id = ? AND ncd.valor_total > 0 ORDER BY ncd.id");
        $stmt->execute([$nota['id']]);
    } else {
        $stmt = $pdo->prepare("SELECT s.codigo_cups, s.nombre_servicio, fd.cantidad, fd.valor_unitario, fd.valor_total
                               FROM factura_detalles fd INNER JOIN servicios s ON s.id = fd.servicio_id WHERE fd.factura_id = ? ORDER BY fd.id");
        $stmt->execute([$facturaId]);
    }
    $lineas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $i => $l) {
        $cantidad = max(1, (int) $l['cantidad']);
        $lineas[] = ['numero' => $i + 1, 'codigo' => $l['codigo_cups'], 'estandar_codigo' => 'CUPS', 'descripcion' => $l['nombre_servicio'],
            'cantidad' => $cantidad, 'unidad' => '94', 'valor_unitario' => feMonto($l['valor_total'] / $cantidad), 'total' => feMonto($l['valor_total']),
            'impuestos' => [], 'excluido_iva' => true];
    }
    if (!$lineas) {
        $errores[] = 'El documento no tiene servicios.';
    }
    $total = (float) ($nota ? $nota['total'] : $f['total']);

    // Periodo de la prestación: de la primera a la última cita facturada (sin citas, el día de la factura)
    $stmt = $pdo->prepare("SELECT MIN(cm.fecha_cita) AS inicio, MAX(cm.fecha_cita) AS fin
                           FROM factura_detalles fd INNER JOIN citas_medicas cm ON cm.id = fd.cita_id WHERE fd.factura_id = ?");
    $stmt->execute([$facturaId]);
    $citas = $stmt->fetch(PDO::FETCH_ASSOC);
    $diaFactura = date('Y-m-d', strtotime($f['fecha_emision']));
    $periodo = ['inicio' => $citas['inicio'] ?: $diaFactura, 'fin' => $citas['fin'] ?: $diaFactura];

    $fechaEmision = strtotime($nota ? $nota['fecha_emision'] : $f['fecha_emision']);
    $documento = [
        'tipo' => $nota ? 'nota_credito' : 'factura',
        'numero' => numeroDocumentoFEV($nota ? $nota['numero_nota'] : $f['numero_factura']),
        'numero_sistema' => $nota ? $nota['numero_nota'] : $f['numero_factura'],
        'fecha' => date('Y-m-d', $fechaEmision),
        'hora' => date('H:i:sP', $fechaEmision),
        'moneda' => 'COP',
        'forma_pago' => $f['metodo_pago'] === 'CREDITO_EPS' ? '2' : '1',
        'medio_pago' => FE_MEDIOS_PAGO[$f['metodo_pago']] ?? 'ZZZ',
        'fecha_vencimiento' => date('Y-m-d', $f['metodo_pago'] === 'CREDITO_EPS' ? strtotime('+' . FE_DIAS_CREDITO . ' days', $fechaEmision) : $fechaEmision),
        'periodo' => $periodo,
        'emisor' => ['nit' => $nitEmisor, 'dv' => $dvEmisor, 'razon_social' => $config['razon_social'] ?: $f['nombre_centro'], 'nombre_comercial' => $f['nombre_centro'],
            'tipo_persona' => (int) $config['tipo_persona'] === 2 ? 'natural' : 'juridica', 'responsabilidades' => $config['responsabilidades'],
            'tributo' => $config['tributo'], 'direccion' => $f['dir_sede'], 'municipio' => feMunicipio($pdo, $config['municipio']),
            'ciudad' => $f['ciudad_sede'], 'email' => $f['email_sede'], 'telefono' => $f['tel_sede']],
        'adquiriente' => $adquiriente,
        'salud' => $salud,
        'lineas' => $lineas,
        'totales' => ['bruto' => feMonto($total), 'base_gravable' => feMonto(0), 'impuestos' => feMonto(0), 'total' => feMonto($total),
            'anticipos' => feMonto(0), 'a_pagar' => feMonto($total)],
    ];

    if ($nota) {
        // La nota crédito referencia el CUFE de la factura aceptada por la DIAN
        $reg = feRegistro($pdo, $facturaId);
        $sirve = $reg && feVigente($reg, $config) && $reg['estado'] === 'aceptado';
        $cufeFactura = $sirve ? $reg['cufe'] : null;
        if (!$cufeFactura) {
            $errores[] = "La factura {$f['numero_factura']} todavía no está aceptada por la DIAN: envíela primero; la nota crédito debe referenciar su CUFE.";
        }
        $documento['referencia'] = ['numero_factura' => numeroDocumentoFEV($f['numero_factura']), 'cufe' => $cufeFactura ?: null,
            'fecha_factura' => ($sirve ? json_decode((string) $reg['documento'], true)['fecha'] ?? null : null) ?: date('Y-m-d', strtotime($f['fecha_emision'])), 'concepto_correccion' => (string) $nota['concepto'],
            'descripcion' => $nota['motivo']];
    } else {
        if (!$f['numero_resolucion']) {
            $errores[] = 'La factura no tiene resolución de numeración DIAN.';
        }
        $documento['resolucion'] = ['numero' => $f['numero_resolucion'], 'prefijo' => $f['prefijo'], 'desde' => (int) $f['numero_inicial'],
            'hasta' => (int) $f['numero_final'], 'fecha_inicio' => $f['fecha_resolucion'], 'fecha_fin' => $f['fecha_vencimiento']];
        $documento['clave_tecnica'] = $f['clave_tecnica'];
    }

    return ['documento' => $errores ? null : $documento, 'errores' => $errores, 'factura' => $f, 'nota' => $nota];
}

/** Contrato de un conector: recibe el documento normalizado y la configuración de la sede. */
interface ConectorFacturaElectronica
{
    /**
     * @param array $registro fila de fe_documentos (vacía si el conector no la necesita)
     * @return array ['estado' => aceptado|rechazado|enviado|firmado|error, 'cufe' => ?string, 'qr_url' => ?string,
     *                'mensaje' => string, 'respuesta' => array, 'xml' => ?string (XML firmado, si el conector lo entrega)]
     */
    public function enviar(array $documento, array $config, array $registro = []): array;

    /**
     * Estado de un documento que quedó 'enviado' (sin respuesta definitiva). Se llama antes de volver a enviarlo.
     * @return array|null lo mismo que enviar(), sin 'cufe' ni 'xml'; null si la entidad no tiene el documento
     */
    public function consultar(array $registro, array $config): ?array;
}

/**
 * Conector SIMULADO: valida el documento como lo haría el proveedor y calcula el CUFE/CUDE con la fórmula
 * de la DIAN (SHA-384), pero NO transmite nada. Sirve para pruebas y demostraciones; no tiene validez fiscal.
 */
class ConectorFESimulado implements ConectorFacturaElectronica
{
    public function consultar(array $registro, array $config): ?array
    {
        return null;   // responde siempre de una vez
    }

    public function enviar(array $documento, array $config, array $registro = []): array
    {
        $ambiente = ($config['ambiente'] ?? 'pruebas') === 'produccion' ? '1' : '2';
        $total = $documento['totales']['total'];
        if ((float) $total <= 0) {
            return ['estado' => 'rechazado', 'cufe' => null, 'qr_url' => null, 'mensaje' => 'SIMULADO: el valor total debe ser mayor que cero.', 'respuesta' => []];
        }
        // CUFE = SHA384(NumFac + FecFac + HorFac + ValFac + 01 + ValImp1 + 04 + ValImp2 + 03 + ValImp3 + ValTot + NitOFE + NumAdq + ClTec|PIN + TipoAmbiente)
        $clave = $documento['tipo'] === 'factura' ? ($documento['clave_tecnica'] ?: 'CLAVE-TECNICA-SIMULADA') : 'PIN-SOFTWARE-SIMULADO';
        $cadena = $documento['numero'] . $documento['fecha'] . $documento['hora'] . $documento['totales']['bruto']
            . '01' . '0.00' . '04' . '0.00' . '03' . '0.00' . $total
            . $documento['emisor']['nit'] . $documento['adquiriente']['numero'] . $clave . $ambiente;
        $codigo = hash('sha384', $cadena);
        return [
            'estado' => 'aceptado',
            'cufe' => $codigo,
            'qr_url' => null,
            'mensaje' => 'SIMULADO: documento validado localmente; no se transmitió a la DIAN y no tiene validez fiscal.',
            'respuesta' => ['simulado' => true, 'tipo_operacion' => $documento['salud']['tipo_operacion'], 'cadena_cufe' => $cadena],
        ];
    }
}

function feConector(string $proveedor): ?ConectorFacturaElectronica
{
    $clase = FE_CONECTORES[$proveedor][1] ?? null;
    return $clase ? new $clase() : null;
}

/** URL pública de consulta de la DIAN (no aplica al modo simulado). */
function feUrlConsulta(string $cufe, string $ambiente): string
{
    $host = $ambiente === 'produccion' ? 'catalogo-vpfe.dian.gov.co' : 'catalogo-vpfe-hab.dian.gov.co';
    return "https://$host/document/searchqr?documentkey=$cufe";
}

/** Registro del envío de un documento (o null si nunca se ha enviado). El XML firmado se pide aparte porque pesa. */
function feRegistro(PDO $pdo, int $facturaId, ?int $notaId = null): ?array
{
    $stmt = $pdo->prepare("SELECT id, proveedor, ambiente, estado, cufe, qr_url, documento, mensaje, intentos, fecha_envio, fecha_respuesta, firmado_en, numero,
                                  track_id, validado_en, correo_estado, correo_para, correo_en,
                                  xml IS NOT NULL AS tiene_xml
                           FROM fe_documentos WHERE factura_id = ? AND nota_id <=> ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$facturaId, $notaId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Envía una factura o nota crédito a la DIAN (con el conector de su sede) y guarda el resultado.
 * Si había quedado sin respuesta, primero consulta. Nunca lanza excepciones:
 * devuelve ['ok' => bool, 'estado' => ..., 'mensaje' => ..., 'cufe' => ...].
 */
function feEnviar(PDO $pdo, int $facturaId, int $clinicaId, ?int $notaId = null, ?int $usuarioId = null): array
{
    $bloqueo = "fe_doc_{$facturaId}_" . ($notaId ?: 0);
    if (!(int) $pdo->query("SELECT GET_LOCK(" . $pdo->quote($bloqueo) . ", 10)")->fetchColumn()) {
        return ['ok' => false, 'estado' => 'pendiente', 'mensaje' => 'El documento se está enviando en este momento. Intente de nuevo en unos segundos.', 'cufe' => null];
    }
    try {
        // Primero: la factura debe ser de la clínica y de las sedes del usuario
        $stmt = $pdo->prepare("SELECT centro_id FROM facturas WHERE id = ? AND clinica_id = ? AND " . sqlEnSedes('centro_id'));
        $stmt->execute([$facturaId, $clinicaId]);
        $centroId = (int) $stmt->fetchColumn();
        if (!$centroId) {
            return ['ok' => false, 'estado' => 'error', 'mensaje' => 'La factura no existe o no pertenece a sus sedes.', 'cufe' => null];
        }

        $config = feConfiguracion($pdo, $centroId);
        $previo = feRegistro($pdo, $facturaId, $notaId);
        if ($previo && $previo['estado'] === 'aceptado' && feVigente($previo, $config)) {
            return ['ok' => true, 'estado' => 'aceptado', 'mensaje' => 'El documento ya estaba aceptado por la DIAN.', 'cufe' => $previo['cufe']];
        }

        $conector = feConector($config['proveedor']);
        $completo = $previo ? feRegistroCompleto($pdo, (int) $previo['id']) : [];
        $actor = ['factura' => $facturaId, 'nota' => $notaId, 'usuario' => $usuarioId];

        // La DIAN pudo haberlo recibido: se consulta con los datos de ese envío antes de mandar otro
        if ($previo && $previo['estado'] === 'enviado' && $conector && $previo['proveedor'] === $config['proveedor']) {
            $consulta = $conector->consultar($completo, $config);
            if ($consulta !== null) {
                return feGuardarResultado($pdo, $completo, $consulta + ['cufe' => $previo['cufe'], 'qr_url' => $previo['qr_url'], 'conservar' => true], $actor);
            }
        }

        $r = feConstruirDocumento($pdo, $facturaId, $clinicaId, $notaId);
        if (!$r['factura']) {
            return ['ok' => false, 'estado' => 'error', 'mensaje' => implode(' ', $r['errores']), 'cufe' => null];
        }
        if (!$conector) {
            return ['ok' => false, 'estado' => 'error', 'mensaje' => 'La sede no tiene configurada la facturación electrónica (Área financiera › Factura electrónica).', 'cufe' => null];
        }

        if (!$previo) {
            $pdo->prepare("INSERT INTO fe_documentos (clinica_id, centro_id, factura_id, nota_id, tipo, numero, proveedor, ambiente, estado, usuario_id)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', ?)")
                ->execute([$clinicaId, $centroId, $facturaId, $notaId, $notaId ? 'nota_credito' : 'factura', $notaId ? $r['nota']['numero_nota'] : $r['factura']['numero_factura'],
                    $config['proveedor'], $config['ambiente'], $usuarioId]);
            $completo = feRegistroCompleto($pdo, (int) $pdo->lastInsertId());
        }

        if ($r['errores']) {
            $resultado = ['estado' => 'error', 'mensaje' => implode(' | ', $r['errores'])];
        } else {
            if ($config['proveedor'] === 'dian' && !$completo['archivo']) {
                $completo['archivo'] = feSiguienteArchivo($pdo, $r['documento']['emisor']['nit']);
                $pdo->prepare("UPDATE fe_documentos SET archivo = ? WHERE id = ?")->execute([$completo['archivo'], $completo['id']]);
            }
            try {
                $resultado = $conector->enviar($r['documento'], $config, $completo);
            } catch (Throwable $e) {
                error_log('Facturación electrónica: ' . $e->getMessage());
                $resultado = ['estado' => 'error', 'mensaje' => 'No hubo comunicación con el servicio de facturación. Reintente más tarde.'];
            }
        }
        if ($previo && in_array($previo['estado'], ['firmado', 'enviado'], true) && $previo['tiene_xml'] && $resultado['estado'] === 'error' && $config['proveedor'] === 'dian') {
            // No se pudo rehacer: se conserva el documento firmado que ya había
            return ['ok' => false, 'estado' => 'error', 'mensaje' => $resultado['mensaje'] . ' Se conserva el XML firmado anterior.', 'cufe' => $previo['cufe']];
        }
        if ($resultado['estado'] === 'aceptado' && !empty($resultado['cufe']) && empty($resultado['qr_url']) && $config['proveedor'] !== 'simulado') {
            $resultado['qr_url'] = feUrlConsulta($resultado['cufe'], $config['ambiente']);
        }
        $completo = ['proveedor' => $config['proveedor'], 'ambiente' => $config['ambiente']] + $completo;
        return feGuardarResultado($pdo, $completo, $resultado + ['documento' => $r['documento']], $actor);
    } catch (Throwable $e) {
        error_log('Facturación electrónica: ' . $e->getMessage());
        return ['ok' => false, 'estado' => 'error', 'mensaje' => 'No se pudo registrar el envío a la DIAN.', 'cufe' => null];
    } finally {
        $pdo->query("SELECT RELEASE_LOCK(" . $pdo->quote($bloqueo) . ")");
    }
}

/** Nombre de archivo DIAN sin prefijo (numeral 6.5.7): NIT a 10 dígitos + 000 (software propio) + año + consecutivo hexadecimal del año. */
function feSiguienteArchivo(PDO $pdo, string $nit): string
{
    $pdo->prepare("INSERT INTO fe_archivos (nit, anio, ultimo) VALUES (?, ?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE ultimo = LAST_INSERT_ID(ultimo + 1)")
        ->execute([$nit, (int) date('Y')]);
    return sprintf('%010s000%s%08X', $nit, date('y'), (int) $pdo->query("SELECT LAST_INSERT_ID()")->fetchColumn());
}

/** Guarda la respuesta del conector en el registro y en la factura o nota. Si quedó aceptada en producción, la envía al cliente. */
function feGuardarResultado(PDO $pdo, array $registro, array $resultado, array $actor): array
{
    $resultado += ['cufe' => null, 'qr_url' => null, 'respuesta' => [], 'track_id' => null, 'respuesta_xml' => null];
    $campos = [
        'proveedor' => $registro['proveedor'], 'ambiente' => $registro['ambiente'], 'estado' => $resultado['estado'], 'cufe' => $resultado['cufe'], 'qr_url' => $resultado['qr_url'],
        'respuesta' => json_encode($resultado['respuesta'], JSON_UNESCAPED_UNICODE), 'mensaje' => mb_substr($resultado['mensaje'], 0, 1000),
        'track_id' => $resultado['track_id'], 'respuesta_xml' => $resultado['respuesta_xml'], 'validado_en' => $resultado['estado'] === 'aceptado' ? date('Y-m-d H:i:s') : null,
    ];
    if (empty($resultado['conservar'])) {
        $xml = $resultado['xml'] ?? null;
        $campos += [
            'documento' => !empty($resultado['documento']) ? json_encode($resultado['documento'], JSON_UNESCAPED_UNICODE) : null,
            'xml' => $xml, 'huella' => $resultado['huella'] ?? null,
            'firmado_en' => $xml ? ($xml === $registro['xml'] ? $registro['firmado_en'] : date('Y-m-d H:i:s')) : null,
        ];
    }
    $pdo->prepare("UPDATE fe_documentos SET " . implode(' = ?, ', array_keys($campos)) . " = ?, intentos = intentos + 1, usuario_id = COALESCE(?, usuario_id),
                          fecha_envio = NOW(), fecha_respuesta = NOW() WHERE id = ?")
        ->execute([...array_values($campos), $actor['usuario'], $registro['id']]);

    // El estado y el CUFE quedan también en la factura / nota (campos preparados en la migración 007)
    $tabla = $actor['nota'] ? 'notas_credito' : 'facturas';
    $pdo->prepare("UPDATE $tabla SET cufe = ?, estado_dian = ? WHERE id = ?")->execute([$resultado['cufe'], $resultado['estado'], $actor['nota'] ?: $actor['factura']]);

    auditar($pdo, 'factura_electronica', 'enviar', $registro['id'], (empty($resultado['conservar']) ? 'Envió a la DIAN ' : 'Consultó en la DIAN ')
        . ($actor['nota'] ? 'la nota crédito ' : 'la factura ') . "{$registro['numero']}: {$resultado['estado']}",
        null, ['proveedor' => $registro['proveedor'], 'ambiente' => $registro['ambiente'], 'estado' => $resultado['estado'], 'cufe' => $resultado['cufe']],
        $actor['usuario'] ? [] : ['clinica' => $registro['clinica_id']]);

    $mensaje = $resultado['mensaje'];
    if ($resultado['estado'] === 'aceptado' && $registro['proveedor'] === 'dian' && $registro['ambiente'] === 'produccion') {
        try {
            $mensaje = rtrim($mensaje) . ' ' . feEnviarCorreo($pdo, (int) $registro['id'])['mensaje'];
        } catch (Throwable $e) {
            error_log('Correo de factura electrónica: ' . $e->getMessage());
            $pdo->prepare("UPDATE fe_documentos SET correo_estado = 'fallido', correo_en = NOW(), correo_intentos = correo_intentos + 1 WHERE id = ?")->execute([$registro['id']]);
            $mensaje .= ' No se pudo enviar por correo al cliente.';
        }
    }
    return ['ok' => $resultado['estado'] === 'aceptado', 'estado' => $resultado['estado'], 'mensaje' => $mensaje, 'cufe' => $resultado['cufe']];
}

/** Envío automático tras emitir (si la sede lo tiene activo). Devuelve un texto para el mensaje al usuario, o ''. */
function feEnvioAutomatico(PDO $pdo, int $facturaId, int $clinicaId, ?int $notaId, ?int $usuarioId): string
{
    try {
        $stmt = $pdo->prepare("SELECT centro_id FROM facturas WHERE id = ?");
        $stmt->execute([$facturaId]);
        $config = feConfiguracion($pdo, (int) $stmt->fetchColumn());
        if (!feActivo($config) || !(int) $config['envio_automatico']) {
            return '';
        }
        ConectorFEDian::$espera = 25;   // quien factura está esperando; lo que falte lo termina la tarea programada
        $r = feEnviar($pdo, $facturaId, $clinicaId, $notaId, $usuarioId);
        $estado = FE_ESTADOS[$r['estado']][0] ?? $r['estado'];
        return $r['ok'] ? ' Factura electrónica: aceptada.' . ($config['proveedor'] === 'dian' ? ' ' . $r['mensaje'] : '') : " Factura electrónica: $estado — {$r['mensaje']}";
    } catch (Throwable $e) {
        error_log('Facturación electrónica (envío automático): ' . $e->getMessage());
        return ' Factura electrónica: no se pudo enviar; reintente desde Área financiera › Factura electrónica.';
    }
}

require_once __DIR__ . '/fe_dian.php';
require_once __DIR__ . '/fe_correo.php';
