<?php
/**
 * RIPS en JSON como soporte de la factura electrónica de venta en salud (FEV).
 * Norma: Resolución 948 de 2026 del Ministerio de Salud y su Documento Técnico 1 (v002, junio 2026).
 *
 * - Los códigos salen de la tabla rips_catalogos (copias de las tablas de referencia de web.sispro.gov.co).
 * - construirRips() arma el JSON de una factura o de una nota crédito y devuelve la lista de errores
 *   (impiden la descarga) y avisos (conviene revisarlos) con el lugar del sistema donde se corrigen.
 */

// Nombre del objeto que agrupa los servicios dentro de cada usuario. El ejemplo oficial y el validador
// del Ministerio usan "servicios" (la tabla descriptiva del documento lo llama "serviciosTecnologias").
const RIPS_OBJETO_SERVICIOS = 'servicios';

const RIPS_TIPOS_SERVICIO = [
    'consulta' => 'Consulta',
    'procedimiento' => 'Procedimiento',
    'otro' => 'Otro servicio (insumos, traslados, estancias, honorarios...)',
];

/** Catálogo oficial [codigo => nombre] (solo los códigos habilitados, salvo $incluirInhabilitados). */
function catalogoRips(PDO $pdo, string $tabla, bool $incluirInhabilitados = false): array
{
    static $cache = [];
    $clave = $tabla . ($incluirInhabilitados ? '*' : '');
    if (!isset($cache[$clave])) {
        $stmt = $pdo->prepare("SELECT codigo, nombre FROM rips_catalogos WHERE tabla = ?" . ($incluirInhabilitados ? '' : ' AND habilitado = 1') . " ORDER BY codigo");
        $stmt->execute([$tabla]);
        $cache[$clave] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $cache[$clave];
}

function codigoEnCatalogo(PDO $pdo, string $tabla, $codigo): bool
{
    return $codigo !== null && $codigo !== '' && isset(catalogoRips($pdo, $tabla)[(string) $codigo]);
}

/** Dato "extra" de un código (p. ej. grupo de un servicio REPS, departamento de un municipio). */
function extraCatalogoRips(PDO $pdo, string $tabla, $codigo): ?string
{
    $stmt = $pdo->prepare("SELECT extra FROM rips_catalogos WHERE tabla = ? AND codigo = ?");
    $stmt->execute([$tabla, (string) $codigo]);
    $v = $stmt->fetchColumn();
    return $v === false ? null : $v;
}

/** <option> de un catálogo. $conCodigo muestra "código - nombre". */
function opcionesCatalogoRips(PDO $pdo, string $tabla, $seleccionado = null, bool $conCodigo = true, string $vacio = ''): string
{
    $html = $vacio !== '' ? '<option value="">' . htmlspecialchars($vacio) . '</option>' : '';
    foreach (catalogoRips($pdo, $tabla) as $codigo => $nombre) {
        $sel = ((string) $seleccionado === (string) $codigo) ? ' selected' : '';
        $texto = $conCodigo ? "$codigo - $nombre" : $nombre;
        $html .= '<option value="' . htmlspecialchars($codigo) . '"' . $sel . '>' . htmlspecialchars($texto) . '</option>';
    }
    return $html;
}

/** <option> de municipios agrupados por departamento (DIVIPOLA del DANE). */
function opcionesMunicipiosRips(PDO $pdo, $seleccionado = null): string
{
    $rows = $pdo->query("SELECT m.codigo, m.nombre, d.nombre AS departamento
                         FROM rips_catalogos m
                         LEFT JOIN rips_catalogos d ON d.tabla = 'Departamento' AND d.codigo = m.extra
                         WHERE m.tabla = 'Municipio' AND m.habilitado = 1
                         ORDER BY d.nombre, m.nombre")->fetchAll(PDO::FETCH_ASSOC);
    $html = '<option value="">Seleccione el municipio...</option>';
    $grupo = null;
    foreach ($rows as $r) {
        if ($r['departamento'] !== $grupo) {
            $html .= ($grupo !== null ? '</optgroup>' : '') . '<optgroup label="' . htmlspecialchars($r['departamento'] ?? 'Otros') . '">';
            $grupo = $r['departamento'];
        }
        $sel = ((string) $seleccionado === $r['codigo']) ? ' selected' : '';
        $html .= '<option value="' . $r['codigo'] . '"' . $sel . '>' . htmlspecialchars($r['nombre'] . ' (' . $r['departamento'] . ')') . '</option>';
    }
    return $html . ($grupo !== null ? '</optgroup>' : '');
}

/** Número del documento tal como lo identifica la DIAN: prefijo + consecutivo, sin separadores. */
function numeroDocumentoFEV(string $numero): string
{
    return preg_replace('/[^A-Za-z0-9]/', '', $numero);
}

/** NIT sin dígito de verificación ni puntos (p. ej. "900.123.456-7" → "900123456"). */
function nitSinDv(?string $nit): string
{
    $nit = trim((string) $nit);
    if (strpos($nit, '-') !== false) {
        $nit = substr($nit, 0, strpos($nit, '-'));
    }
    return preg_replace('/\D/', '', $nit);
}

function sexoRips(?string $genero): ?string
{
    return ['Masculino' => 'M', 'Femenino' => 'F', 'Otro' => 'I'][$genero] ?? null;
}

/**
 * Arma el RIPS de una factura ($notaId = null) o de una nota crédito.
 * Devuelve ['rips' => array|null, 'errores' => [], 'avisos' => [], 'documento' => 'FAC6', 'factura' => fila]
 */
function construirRips(PDO $pdo, int $facturaId, int $clinicaId, ?int $notaId = null): array
{
    $errores = [];
    $avisos = [];
    $res = ['rips' => null, 'errores' => &$errores, 'avisos' => &$avisos, 'documento' => null, 'factura' => null];

    $stmt = $pdo->prepare("SELECT f.*, c.nombre_centro, c.nit, c.codigo_habilitacion,
                                  u.nombre AS paciente, pd.tipo_documento, pd.documento_identidad, pd.tipo_usuario,
                                  pd.fecha_nacimiento, pd.genero, pd.pais_residencia, pd.municipio_residencia,
                                  pd.zona_residencia, pd.pais_origen
                           FROM facturas f
                           INNER JOIN centros_medicos c ON c.id = f.centro_id
                           INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                           LEFT JOIN pacientes_datos pd ON pd.usuario_id = u.id
                           WHERE f.id = ? AND f.clinica_id = ? AND " . sqlEnSedes('f.centro_id'));
    $stmt->execute([$facturaId, $clinicaId]);
    $f = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$f) {
        $errores[] = 'La factura no existe o no pertenece a sus sedes.';
        return $res;
    }
    $res['factura'] = $f;

    $nota = null;
    if ($notaId) {
        $stmt = $pdo->prepare("SELECT * FROM notas_credito WHERE id = ? AND factura_id = ?");
        $stmt->execute([$notaId, $facturaId]);
        $nota = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$nota) {
            $errores[] = 'La nota crédito no corresponde a la factura.';
            return $res;
        }
    }
    $res['documento'] = numeroDocumentoFEV($nota ? $nota['numero_nota'] : $f['numero_factura']);

    // ---------- Facturador (sede) ----------
    $sede = 'Sede «' . $f['nombre_centro'] . '»';
    $nit = nitSinDv($f['nit']);
    if (strlen($nit) < 4 || strlen($nit) > 12) {
        $errores[] = "$sede: el NIT «{$f['nit']}» no es válido (de 4 a 12 dígitos, sin dígito de verificación). Corríjalo en Infraestructura › Centros médicos.";
    }
    $codPrestador = (string) $f['codigo_habilitacion'];
    if (!preg_match('/^\d{12}$/', $codPrestador)) {
        $errores[] = "$sede: falta el código de habilitación REPS de 12 dígitos. Regístrelo en Infraestructura › Centros médicos.";
    }

    // ---------- Usuario (paciente) ----------
    $pac = 'Paciente «' . $f['paciente'] . '»';
    $corregirPac = ' Corríjalo en Pacientes › Editar.';
    if (!$f['documento_identidad'] && $f['documento_identidad'] !== '0') {
        $errores[] = "$pac: no tiene ficha de datos (documento).$corregirPac";
    }
    if (!codigoEnCatalogo($pdo, 'TipoIdPISIS', $f['tipo_documento'])) {
        $errores[] = "$pac: tipo de documento no válido.$corregirPac";
    }
    $doc = trim((string) $f['documento_identidad']);
    if (strlen($doc) < 4 || strlen($doc) > 20) {
        $errores[] = "$pac: el número de documento debe tener entre 4 y 20 caracteres.$corregirPac";
    }
    $tieneContrato = !empty($f['contrato_id']);
    if ($tieneContrato) {
        $tipoUsuario = $f['tipo_usuario'];
        if (!codigoEnCatalogo($pdo, 'RIPSTipoUsuarioVersion2', $tipoUsuario)) {
            $errores[] = "$pac: falta el tipo de usuario (régimen: contributivo, subsidiado...). La factura es a una EPS.$corregirPac";
        } elseif ($tipoUsuario === '12') {
            $errores[] = "$pac: tiene tipo de usuario «Particular» pero la factura se emitió con contrato de EPS.$corregirPac";
        }
    } else {
        $tipoUsuario = '12'; // Particular (venta directa, sin entidad responsable de pago)
    }
    if (in_array($tipoUsuario, ['10', '14'], true)) {
        $errores[] = "$pac: el tipo de usuario SOAT requiere el registro SIRAS, que el sistema todavía no maneja.";
    }
    $fnac = $f['fecha_nacimiento'];
    if (!$fnac || !DateTime::createFromFormat('Y-m-d', $fnac) || $fnac > date('Y-m-d')) {
        $errores[] = "$pac: fecha de nacimiento no válida.$corregirPac";
    }
    $sexo = sexoRips($f['genero']);
    if (!$sexo) {
        $errores[] = "$pac: falta el sexo.$corregirPac";
    }
    if (!codigoEnCatalogo($pdo, 'Pais', $f['pais_residencia'])) {
        $errores[] = "$pac: país de residencia no válido.$corregirPac";
    }
    $esColombia = $f['pais_residencia'] === '170';
    if ($esColombia && !codigoEnCatalogo($pdo, 'Municipio', $f['municipio_residencia'])) {
        $errores[] = "$pac: falta el municipio de residencia.$corregirPac";
    }
    if ($esColombia && !codigoEnCatalogo($pdo, 'ZonaVersion2', $f['zona_residencia'])) {
        $errores[] = "$pac: falta la zona de residencia (urbana o rural).$corregirPac";
    }
    if (!codigoEnCatalogo($pdo, 'Pais', $f['pais_origen'])) {
        $errores[] = "$pac: país de origen no válido.$corregirPac";
    }

    // ---------- Líneas a reportar ----------
    $sqlLineas = "SELECT fd.id AS detalle_id, fd.cantidad AS cantidad_factura, fd.valor_unitario, fd.valor_total AS valor_factura,
                         fd.cita_id, fd.num_autorizacion, hc.id AS historia_id,
                         s.codigo_cups, s.nombre_servicio, s.tipo_rips, s.grupo_servicios, s.cod_servicio, s.modalidad,
                         s.via_ingreso, s.tipo_os,
                         hc.finalidad, hc.causa_atencion, hc.tipo_diagnostico, hc.incapacidad,
                         cm.paciente_id AS cita_paciente, cm.estado AS cita_estado,
                         d0.codigo_cie AS dx0, d1.codigo_cie AS dx1, d2.codigo_cie AS dx2, d3.codigo_cie AS dx3,
                         cm.fecha_cita, cm.hora_inicio,
                         dm.tipo_documento AS med_tipo_doc, dm.numero_documento AS med_doc, um.nombre AS medico
                  FROM factura_detalles fd
                  INNER JOIN servicios s ON s.id = fd.servicio_id
                  LEFT JOIN citas_medicas cm ON cm.id = fd.cita_id
                  LEFT JOIN historias_clinicas hc ON hc.id = (SELECT MAX(h.id) FROM historias_clinicas h WHERE h.cita_id = fd.cita_id)
                  LEFT JOIN diagnosticos d0 ON d0.id = hc.diagnostico_id
                  LEFT JOIN diagnosticos d1 ON d1.id = hc.diagnostico_rel1_id
                  LEFT JOIN diagnosticos d2 ON d2.id = hc.diagnostico_rel2_id
                  LEFT JOIN diagnosticos d3 ON d3.id = hc.diagnostico_rel3_id
                  LEFT JOIN datos_medicos dm ON dm.usuario_id = hc.medico_id
                  LEFT JOIN usuarios_clinicas um ON um.id = hc.medico_id";
    if ($nota) {
        $stmt = $pdo->prepare("SELECT ncd.cantidad, ncd.valor_total AS valor, l.*
                               FROM notas_credito_detalles ncd
                               INNER JOIN ($sqlLineas) l ON l.detalle_id = ncd.factura_detalle_id
                               WHERE ncd.nota_id = ? AND ncd.valor_total > 0 ORDER BY ncd.id");
        $stmt->execute([$nota['id']]);
    } else {
        $stmt = $pdo->prepare("SELECT fd2.cantidad, fd2.valor_total AS valor, l.*
                               FROM factura_detalles fd2
                               INNER JOIN ($sqlLineas) l ON l.detalle_id = fd2.id
                               WHERE fd2.factura_id = ? ORDER BY fd2.id");
        $stmt->execute([$facturaId]);
    }
    $lineas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$lineas) {
        $errores[] = 'El documento no tiene servicios para reportar.';
    }

    $consultas = $procedimientos = $otros = [];
    $incapacidad = 'NO';
    $recaudoPendiente = !$nota && $f['concepto_recaudo'] !== '05' && (float) $f['valor_recaudo'] > 0;
    $totalReportado = 0.0;

    // Recaudo (copago / cuota moderadora): se informa en el primer servicio. En notas crédito va siempre en 0.
    $recaudo = function () use (&$recaudoPendiente, $f, &$avisos) {
        if ($recaudoPendiente) {
            $recaudoPendiente = false;
            $numDoc = trim((string) $f['num_doc_recaudo']);
            if ($numDoc === '') {
                $avisos[] = 'El pago moderador no tiene número de documento soporte; se informa el número de esta factura.';
                $numDoc = numeroDocumentoFEV($f['numero_factura']);
            }
            return [$f['concepto_recaudo'], (int) round($f['valor_recaudo']), $numDoc];
        }
        return ['05', 0, null];
    };

    foreach ($lineas as $i => $l) {
        $n = $i + 1;
        $etiqueta = "Servicio $n ({$l['codigo_cups']} {$l['nombre_servicio']})";
        $corregirSrv = ' Corríjalo en Financiero › Servicios CUPS.';
        $valor = (float) $l['valor'];
        $cantidad = max(1, (int) $l['cantidad']);
        $totalReportado += $valor;
        $tipo = $l['tipo_rips'];

        if (!isset(RIPS_TIPOS_SERVICIO[$tipo])) {
            $errores[] = "$etiqueta: el servicio no tiene tipo RIPS (consulta, procedimiento u otro).$corregirSrv";
            continue;
        }

        $profTipo = $l['med_tipo_doc'];
        $profDoc = trim((string) $l['med_doc']);
        if ($tipo !== 'otro') {
            if (!$l['cita_id']) {
                $errores[] = "$etiqueta: la línea no está ligada a la cita del paciente (facturas anteriores a este cambio). Para reportarla debe anularse con nota crédito y facturarse de nuevo eligiendo la cita.";
                continue;
            }
            if ((int) $l['cita_paciente'] !== (int) $f['paciente_id']) {
                $errores[] = "$etiqueta: la cita ligada es de otro paciente.";
                continue;
            }
            if (!$l['historia_id']) {
                $errores[] = "$etiqueta: la cita del " . date('d/m/Y', strtotime($l['fecha_cita'])) . " todavía no tiene historia clínica (estado: {$l['cita_estado']}). El RIPS se genera cuando el médico registre la atención.";
                continue;
            }
            if (!codigoEnCatalogo($pdo, 'GrupoServicios', $l['grupo_servicios'])) {
                $errores[] = "$etiqueta: grupo de servicios no válido.$corregirSrv";
            }
            if (!codigoEnCatalogo($pdo, 'Servicios', $l['cod_servicio'])) {
                $errores[] = "$etiqueta: falta el código de servicio REPS (p. ej. 328 Medicina general).$corregirSrv";
            } elseif (extraCatalogoRips($pdo, 'Servicios', $l['cod_servicio']) !== $l['grupo_servicios']) {
                $errores[] = "$etiqueta: el código de servicio REPS {$l['cod_servicio']} no pertenece al grupo {$l['grupo_servicios']}.$corregirSrv";
            }
            if (!codigoEnCatalogo($pdo, 'ModalidadAtencion', $l['modalidad'])) {
                $errores[] = "$etiqueta: modalidad de atención no válida.$corregirSrv";
            }
            if (!codigoEnCatalogo($pdo, 'RIPSFinalidadConsultaVersion2', $l['finalidad'])) {
                $errores[] = "$etiqueta: la historia clínica no tiene la finalidad de la consulta (historias anteriores a este cambio no la registraban).";
            }
            if (!$l['dx0']) {
                $errores[] = "$etiqueta: la historia clínica no tiene diagnóstico principal.";
            }
            if (!codigoEnCatalogo($pdo, 'TipoIdPISIS', $profTipo) || strlen($profDoc) < 4 || strlen($profDoc) > 20) {
                $errores[] = "$etiqueta: falta el documento de identidad del profesional «{$l['medico']}». Regístrelo en Médicos › Editar.";
            }
            if (strlen($l['codigo_cups']) !== 6) {
                $avisos[] = "$etiqueta: el código CUPS debería tener 6 caracteres.";
            }
            if ($l['incapacidad'] === 'SI') {
                $incapacidad = 'SI';
            }
        }
        if ($tieneContrato && !$nota && trim((string) $l['num_autorizacion']) === '') {
            $avisos[] = "$etiqueta: sin número de autorización de la EPS (si la entidad lo exige, el validador lo rechazará).";
        }
        $fecha = $l['fecha_cita'] ? date('Y-m-d H:i', strtotime($l['fecha_cita'] . ' ' . $l['hora_inicio'])) : date('Y-m-d H:i', strtotime($f['fecha_emision']));
        $autorizacion = trim((string) $l['num_autorizacion']) ?: null;

        if ($tipo === 'consulta') {
            if (!codigoEnCatalogo($pdo, 'RIPSCausaExternaVersion2', $l['causa_atencion'])) {
                $errores[] = "$etiqueta: la historia clínica no tiene la causa que motivó la atención.";
            }
            if (!codigoEnCatalogo($pdo, 'RIPSTipoDiagnosticoPrincipalVersion2', $l['tipo_diagnostico'])) {
                $errores[] = "$etiqueta: la historia clínica no tiene el tipo de diagnóstico principal.";
            }
            if ($cantidad !== 1) {
                $errores[] = "$etiqueta: una consulta se factura con cantidad 1 (una línea por atención).";
            }
            [$concepto, $valorMod, $numFev] = $recaudo();
            $consultas[] = [
                'codPrestador' => $codPrestador,
                'fechaInicioAtencion' => $fecha,
                'numAutorizacion' => $autorizacion,
                'codConsulta' => $l['codigo_cups'],
                'modalidadGrupoServicioTecSal' => $l['modalidad'],
                'grupoServicios' => $l['grupo_servicios'],
                'codServicio' => (int) $l['cod_servicio'],
                'finalidadTecnologiaSalud' => $l['finalidad'],
                'causaMotivoAtencion' => $l['causa_atencion'],
                'codDiagnosticoPrincipal' => $l['dx0'],
                'codDiagnosticoPrincipalCIE11' => null,
                'nomCodDiagnosticoPrincipalCIE11' => null,
                'codDiagnosticoRelacionado1' => $l['dx1'] ?: null,
                'codDiagnosticoRelacionado1CIE11' => null,
                'nomCodDiagnosticoRelacionado1CIE11' => null,
                'codDiagnosticoRelacionado2' => $l['dx2'] ?: null,
                'codDiagnosticoRelacionado2CIE11' => null,
                'nomCodDiagnosticoRelacionado2CIE11' => null,
                'codDiagnosticoRelacionado3' => $l['dx3'] ?: null,
                'codDiagnosticoRelacionado3CIE11' => null,
                'nomCodDiagnosticoRelacionado3CIE11' => null,
                'tipoDiagnosticoPrincipal' => $l['tipo_diagnostico'],
                'tipoDocumentoIdentificacion' => $profTipo,
                'numDocumentoIdentificacion' => $profDoc,
                'vrServicio' => (int) round($valor),
                'conceptoRecaudo' => $concepto,
                'valorPagoModerador' => $valorMod,
                'numFEVPagoModerador' => $numFev,
                'consecutivo' => count($consultas) + 1,
                'codigoVIDA' => null,
            ];
        } elseif ($tipo === 'procedimiento') {
            if (!codigoEnCatalogo($pdo, 'ViaIngresoUsuario', $l['via_ingreso'])) {
                $errores[] = "$etiqueta: vía de ingreso no válida.$corregirSrv";
            }
            // El RIPS no tiene cantidad para procedimientos: se informa un registro por cada uno
            $valorUno = floor($valor / $cantidad);
            for ($k = 1; $k <= $cantidad; $k++) {
                $vr = $k < $cantidad ? $valorUno : $valor - $valorUno * ($cantidad - 1);
                [$concepto, $valorMod, $numFev] = $recaudo();
                $procedimientos[] = [
                    'codPrestador' => $codPrestador,
                    'fechaInicioAtencion' => $fecha,
                    'idMIPRES' => null,
                    'numAutorizacion' => $autorizacion,
                    'codProcedimiento' => $l['codigo_cups'],
                    'viaIngresoServicioSalud' => $l['via_ingreso'],
                    'modalidadGrupoServicioTecSal' => $l['modalidad'],
                    'grupoServicios' => $l['grupo_servicios'],
                    'codServicio' => (int) $l['cod_servicio'],
                    'finalidadTecnologiaSalud' => $l['finalidad'],
                    'tipoDocumentoIdentificacion' => $profTipo,
                    'numDocumentoIdentificacion' => $profDoc,
                    'codDiagnosticoPrincipal' => $l['dx0'],
                    'codDiagnosticoPrincipalCIE11' => null,
                    'nomCodDiagnosticoPrincipalCIE11' => null,
                    'codDiagnosticoRelacionado' => $l['dx1'] ?: null,
                    'codDiagnosticoRelacionadoCIE11' => null,
                    'nomCodDiagnosticoRelacionadoCIE11' => null,
                    'codComplicacion' => null,
                    'codComplicacionCIE11' => null,
                    'nomCodComplicacionCIE11' => null,
                    'vrServicio' => (int) round($vr),
                    'conceptoRecaudo' => $concepto,
                    'valorPagoModerador' => $valorMod,
                    'numFEVPagoModerador' => $numFev,
                    'codigoVIDA' => null,
                    'consecutivo' => count($procedimientos) + 1,
                ];
            }
        } else {
            if (!codigoEnCatalogo($pdo, 'TipoOtrosServicios', $l['tipo_os'])) {
                $errores[] = "$etiqueta: falta el tipo de otro servicio (insumos, traslados, estancias...).$corregirSrv";
            }
            [$concepto, $valorMod, $numFev] = $recaudo();
            $conProfesional = codigoEnCatalogo($pdo, 'TipoIdPISIS', $profTipo) && $profDoc !== '';
            $otros[] = [
                'codPrestador' => $codPrestador,
                'numAutorizacion' => $autorizacion,
                'idMIPRES' => null,
                'fechaSuministroTecnologia' => $fecha,
                'tipoOS' => $l['tipo_os'],
                'codTecnologiaSalud' => $l['codigo_cups'],
                'nomTecnologiaSalud' => mb_substr($l['nombre_servicio'], 0, 200),
                'cantidadOS' => $cantidad,
                'tipoDocumentoIdentificacion' => $conProfesional ? $profTipo : null,
                'numDocumentoIdentificacion' => $conProfesional ? $profDoc : null,
                'vrUnitOS' => (int) round($valor / $cantidad),
                'vrDispensacion' => 0,
                'vrServicio' => (int) round($valor),
                'conceptoRecaudo' => $concepto,
                'valorPagoModerador' => $valorMod,
                'numFEVPagoModerador' => $numFev,
                'codigoVIDA' => null,
                'consecutivo' => count($otros) + 1,
            ];
        }
    }

    // El MUV valida el RIPS junto con el XML de la factura ya aceptada por la DIAN
    try {
        $stmtFe = $pdo->prepare("SELECT estado, proveedor, ambiente FROM fe_documentos WHERE factura_id = ? AND nota_id <=> ? ORDER BY id DESC LIMIT 1");
        $stmtFe->execute([$facturaId, $nota ? (int) $nota['id'] : null]);
        $fe = $stmtFe->fetch(PDO::FETCH_ASSOC);
        if (!$fe || $fe['estado'] !== 'aceptado') {
            $avisos[] = ($nota ? 'La nota crédito' : 'La factura') . ' aún no está aceptada por la DIAN (Área financiera › Factura electrónica). El MUV exige el XML validado por la DIAN junto con este RIPS.';
        } elseif ($fe['proveedor'] === 'simulado') {
            $avisos[] = 'La factura electrónica es SIMULADA (sin validez fiscal): sirve para practicar, pero el MUV no aceptará este RIPS sin el XML real de la DIAN.';
        } elseif ($fe['ambiente'] !== 'produccion') {
            $avisos[] = 'La factura electrónica se aceptó en el ambiente de PRUEBAS de la DIAN (sin validez fiscal): no sirve para radicar este RIPS.';
        }
    } catch (PDOException $e) {
        // Sin la migración 009 no hay módulo de facturación electrónica: no se avisa nada
    }

    $totalDocumento = (float) ($nota ? $nota['total'] : $f['total']);
    if ($lineas && abs($totalReportado - $totalDocumento) > 0.5) {
        $avisos[] = 'La suma de los servicios ($' . number_format($totalReportado, 0, ',', '.') . ') no coincide con el total del documento ($' . number_format($totalDocumento, 0, ',', '.') . ').';
    }

    $servicios = [];
    if ($consultas) $servicios['consultas'] = $consultas;
    if ($procedimientos) $servicios['procedimientos'] = $procedimientos;
    if ($otros) $servicios['otrosServicios'] = $otros;

    $res['rips'] = [
        'numDocumentoIdObligado' => $nit,
        'numFactura' => numeroDocumentoFEV($f['numero_factura']),
        'tipoNota' => $nota ? 'NC' : null,
        'numNota' => $nota ? numeroDocumentoFEV($nota['numero_nota']) : null,
        'usuarios' => [[
            'tipoDocumentoIdentificacion' => $f['tipo_documento'],
            'numDocumentoIdentificacion' => $doc,
            'tipoUsuario' => $tipoUsuario,
            'fechaNacimiento' => $fnac,
            'codSexo' => $sexo,
            'codPaisResidencia' => $f['pais_residencia'],
            'codMunicipioResidencia' => $esColombia ? $f['municipio_residencia'] : null,
            'codZonaTerritorialResidencia' => $esColombia ? $f['zona_residencia'] : null,
            'incapacidad' => $incapacidad,
            'consecutivo' => 1,
            'codPaisOrigen' => $f['pais_origen'],
            'registroSIRAS' => null,
            RIPS_OBJETO_SERVICIOS => (object) $servicios,
        ]],
    ];
    return $res;
}

/** JSON final (UTF-8, sin escapar tildes ni barras). */
function ripsComoJson(array $rips): string
{
    return json_encode($rips, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
