<?php
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('medico.panel');
header('Content-Type: application/json');

if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión expirada.']);
    exit();
}

require_once '../config/db.php';
require_once '../config/formulas.php';

// Captura de datos generales de la historia
$cita_id = intval($_POST['cita_id'] ?? 0);
$paciente_id = intval($_POST['paciente_id'] ?? 0); // ID de usuarios_clinicas
$motivo_consulta = trim($_POST['motivo_consulta'] ?? '');
$diagnostico_id = intval($_POST['diagnostico_id'] ?? 0); // Tu buscador dinámico de CIE-10
$enfermedad_actual = trim($_POST['enfermedad_actual'] ?? '');

// Signos Vitales
$presion_arterial = trim($_POST['presion_arterial'] ?? '');
$frecuencia_cardiaca = trim($_POST['frecuencia_cardiaca'] ?? '');
$temperatura = trim($_POST['temperatura'] ?? '');
$saturacion_oxigeno = trim($_POST['saturacion_oxigeno'] ?? '');
$peso = !empty($_POST['peso']) ? floatval($_POST['peso']) : null;
$estatura = !empty($_POST['estatura']) ? floatval($_POST['estatura']) : null;
$imc = trim($_POST['imc'] ?? '');
// El formulario envía "examen_physical" (nombre de la columna); se acepta también "examen_fisico"
$examen_fisico = trim($_POST['examen_physical'] ?? $_POST['examen_fisico'] ?? '');

// Captura de Datos de la Receta Médica integrada
$medicamentos = $_POST['med_items'] ?? [];
$observaciones_formula = trim($_POST['observaciones_formula'] ?? '');

// CAPTURA DEL ODONTOGRAMA: Recibe la cadena estructurada JSON generada por JS
$odontograma_raw = $_POST['odontograma_json'] ?? '[]';
// Hallazgos clínicos y plan odontológico: se guardan en la columna "tratamiento"
$tratamiento = trim($_POST['observaciones_odontograma'] ?? '');

if ($cita_id === 0 || $paciente_id === 0 || empty($motivo_consulta) || $diagnostico_id === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Los campos con asterisco (*) son obligatorios, incluyendo el Diagnóstico.']);
    exit();
}

// DATOS DEL RIPS: finalidad, causa, tipo de diagnóstico, relacionados e incapacidad (tablas oficiales)
require_once '../config/rips.php';
$finalidad = trim($_POST['finalidad'] ?? '');
$causa_atencion = trim($_POST['causa_atencion'] ?? '');
$tipo_diagnostico = trim($_POST['tipo_diagnostico'] ?? '');
$incapacidad = ($_POST['incapacidad'] ?? 'NO') === 'SI' ? 'SI' : 'NO';
if (!codigoEnCatalogo($pdo, 'RIPSFinalidadConsultaVersion2', $finalidad)
    || !codigoEnCatalogo($pdo, 'RIPSCausaExternaVersion2', $causa_atencion)
    || !codigoEnCatalogo($pdo, 'RIPSTipoDiagnosticoPrincipalVersion2', $tipo_diagnostico)) {
    echo json_encode(['status' => 'warning', 'message' => 'Seleccione la finalidad de la consulta, la causa de la atención y el tipo de diagnóstico.']);
    exit();
}
$diagnosticosRel = [];
for ($r = 1; $r <= 3; $r++) {
    $diagnosticosRel[$r] = intval($_POST["diagnostico_rel{$r}_id"] ?? 0) ?: null;
}
$idsDiagnosticos = array_values(array_unique(array_filter(array_merge([$diagnostico_id], $diagnosticosRel))));
$stmtDx = $pdo->prepare("SELECT COUNT(*) FROM diagnosticos WHERE estado = 1 AND id IN (" . implode(',', array_fill(0, count($idsDiagnosticos), '?')) . ")");
$stmtDx->execute($idsDiagnosticos);
if ((int) $stmtDx->fetchColumn() !== count($idsDiagnosticos)) {
    echo json_encode(['status' => 'warning', 'message' => 'Alguno de los diagnósticos seleccionados no es válido.']);
    exit();
}

// La cita debe ser del médico en sesión, del paciente indicado y de su sede de trabajo
$stmtCita = $pdo->prepare("SELECT centro_id FROM citas_medicas WHERE id = ? AND medico_id = ? AND paciente_id = ? AND clinica_id = ?");
$stmtCita->execute([$cita_id, intval($_SESSION['id']), $paciente_id, intval($_SESSION['clinica'])]);
$centro_cita = $stmtCita->fetchColumn();
if ($centro_cita === false || !puedeVerSede($centro_cita)) {
    echo json_encode(['status' => 'error', 'message' => 'La cita no corresponde a su agenda en esta sede.']);
    exit();
}

// FORMATO DE HISTORIA: debe ser uno de los formatos disponibles para el médico
require_once '../config/formatos.php';
require_once '../config/odontograma.php';
require_once '../config/antecedentes.php';
$formato_id = intval($_POST['formato_id'] ?? 0);
$idsPermitidos = array_map('intval', array_column(formatosDelMedico($pdo, $_SESSION['id'], $_SESSION['clinica']), 'id'));
if (!in_array($formato_id, $idsPermitidos, true)) {
    echo json_encode(['status' => 'error', 'message' => 'El formato de historia clínica no está asignado a su usuario.']);
    exit();
}
$formato = obtenerFormato($pdo, $formato_id, $_SESSION['clinica']);

// Solo se procesan las secciones activas del formato
if (!formatoTieneSeccion($formato, 'odontograma')) {
    $odontograma_raw = '[]';
    $tratamiento = '';
}
if (!formatoTieneSeccion($formato, 'plan_formula')) {
    $medicamentos = [];
    $_POST['orden_items'] = [];
    $_POST['remitir'] = '';
}
// Fórmula (Decreto 780 de 2016: dosis, vía, frecuencia, duración y cantidad por medicamento), órdenes y remisión
[$medicamentos, $errorFormula] = renglonesFormulaDesdePost((array) $medicamentos);
[$ordenes, $errorOrdenes] = ordenesDesdePost((array) ($_POST['orden_items'] ?? []));
[$remision, $errorRemision] = remisionDesdePost($_POST);
if ($errorFormula || $errorOrdenes || $errorRemision) {
    echo json_encode(['status' => 'warning', 'message' => $errorFormula ?: ($errorOrdenes ?: $errorRemision)]);
    exit();
}
$vigencia_formula = vigenciaFormulaDesdePost($_POST['vigencia_formula'] ?? 30);
$guardar_vision = formatoTieneSeccion($formato, 'vision');

// FÓRMULA: los medicamentos deben ser de la farmacia de la sede de la cita
// (cada sede tiene su propio stock; si no, la fórmula no se podría despachar)
$idsMedicamentos = array_values(array_unique(array_filter(array_map(function ($item) {
    return intval($item['medicamento_id'] ?? 0);
}, (array) $medicamentos))));
if (!empty($idsMedicamentos)) {
    $stmtMedSede = $pdo->prepare("SELECT COUNT(*) FROM medicamentos WHERE centro_id = ? AND clinica_id = ? AND id IN (" . implode(',', $idsMedicamentos) . ")");
    $stmtMedSede->execute([$centro_cita, intval($_SESSION['clinica'])]);
    if ((int) $stmtMedSede->fetchColumn() !== count($idsMedicamentos)) {
        echo json_encode(['status' => 'warning', 'message' => 'La fórmula incluye medicamentos que no pertenecen a la farmacia de esta sede.']);
        exit();
    }
}

// CAMPOS PERSONALIZADOS: obligatorios y tipo de dato
$valoresCampos = [];
$respuestas = (array) ($_POST['campos_formato'] ?? []);
foreach ($formato['campos'] as $campo) {
    $valor = trim((string) ($respuestas[$campo['id']] ?? ''));

    if ($valor === '') {
        if (intval($campo['obligatorio']) === 1) {
            echo json_encode(['status' => 'warning', 'message' => 'El campo "' . $campo['etiqueta'] . '" es obligatorio.']);
            exit();
        }
        continue;
    }

    $valido = true;
    switch ($campo['tipo']) {
        case 'numero': $valido = is_numeric($valor); break;
        case 'fecha':  $valido = (bool) DateTime::createFromFormat('Y-m-d', $valor); break;
        case 'si_no':  $valido = in_array($valor, ['SI', 'NO'], true); break;
        case 'lista':  $valido = in_array($valor, opcionesCampo($campo), true); break;
    }
    if (!$valido) {
        echo json_encode(['status' => 'warning', 'message' => 'El valor del campo "' . $campo['etiqueta'] . '" no es válido.']);
        exit();
    }
    $valoresCampos[] = [$campo['id'], $campo['etiqueta'], $valor];
}

try {
    $pdo->beginTransaction();

    $medico_usuario_id = intval($_SESSION['id']);
    $clinica_id = intval($_SESSION['clinica']);

    // 1. OBTENER RELACIONES INTERNAS DE LLAVES FORÁNEAS
    // A. ID de pacientes_datos desde usuario_id
    $stmtP = $pdo->prepare("SELECT id FROM pacientes_datos WHERE usuario_id = ? LIMIT 1");
    $stmtP->execute([$paciente_id]);
    $paciente_datos = $stmtP->fetch();
    $paciente_datos_id = $paciente_datos ? intval($paciente_datos['id']) : 0;

    // B. ID de datos_medicos desde usuario_id
    $stmtM = $pdo->prepare("SELECT id FROM datos_medicos WHERE usuario_id = ? LIMIT 1");
    $stmtM->execute([$medico_usuario_id]);
    $medico_datos = $stmtM->fetch();
    $medico_datos_id = $medico_datos ? intval($medico_datos['id']) : 0;

    if ($paciente_datos_id === 0 || $medico_datos_id === 0) {
        throw new Exception("Error de consistencia en los perfiles relacionales del médico o paciente.");
    }

    // C. Obtener el código CIE-10 de forma interna para guardarlo en la fórmula tradicional
    $stmtCie = $pdo->prepare("SELECT codigo_cie FROM diagnosticos WHERE id = ? LIMIT 1");
    $stmtCie->execute([$diagnostico_id]);
    $cie_res = $stmtCie->fetch();
    $codigo_cie_string = $cie_res ? $cie_res['codigo_cie'] : 'U00';

    // 2. GUARDAR HISTORIA CLÍNICA
    $sqlHC = "INSERT INTO historias_clinicas (
        cita_id, paciente_id, medico_id, formato_id, motivo_consulta, enfermedad_actual, 
        presion_arterial, frecuencia_cardiaca, temperatura, saturacion_oxigeno, 
        peso, estatura, imc, examen_physical, diagnostico_id, tratamiento,
        finalidad, causa_atencion, tipo_diagnostico, diagnostico_rel1_id, diagnostico_rel2_id, diagnostico_rel3_id, incapacidad
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmtHC = $pdo->prepare($sqlHC);
    $stmtHC->execute([
        $cita_id, $paciente_id, $medico_usuario_id, $formato_id, $motivo_consulta, $enfermedad_actual,
        $presion_arterial, $frecuencia_cardiaca, $temperatura, $saturacion_oxigeno,
        $peso, $estatura, $imc, $examen_fisico, $diagnostico_id, ($tratamiento !== '' ? $tratamiento : null),
        $finalidad, $causa_atencion, $tipo_diagnostico, $diagnosticosRel[1], $diagnosticosRel[2], $diagnosticosRel[3], $incapacidad
    ]);
    
    // CAPTURA RELACIONAL: Extrae el ID asignado a la historia clínica que se acaba de crear
    $historia_clinica_id = $pdo->lastInsertId();

    // Respuestas de los campos personalizados del formato (se guarda la etiqueta por si luego cambia)
    if (!empty($valoresCampos)) {
        $stmtValor = $pdo->prepare("INSERT INTO historia_campos_valores (historia_id, campo_id, etiqueta, valor) VALUES (?, ?, ?, ?)");
        foreach ($valoresCampos as [$campoId, $etiqueta, $valor]) {
            $stmtValor->execute([$historia_clinica_id, $campoId, $etiqueta, $valor]);
        }
    }

    // 3. PROCESAR Y GUARDAR EL ODONTOGRAMA CLÍNICO
    // Antecedentes de la atención (config/antecedentes.php): solo los del catálogo
    guardarAntecedentes($pdo, (int) $historia_clinica_id, (int) $paciente_id, filasAntecedentesDesdePost($_POST['antecedentes'] ?? []));
    // Examen odontológico: solo en las atenciones con odontograma
    if (formatoTieneSeccion($formato, 'odontograma')) {
        guardarAntecedentes($pdo, (int) $historia_clinica_id, (int) $paciente_id, filasAntecedentesDesdePost($_POST['antecedentes'] ?? [], EXAMEN_ODONTOLOGICO_GRUPOS));
    }

    // Solo dientes, caras y convenciones válidas (config/odontograma.php); la atención guarda el odontograma completo
    $filasOdonto = filasOdontogramaDesdeJson($odontograma_raw);
    if ($filasOdonto) {
        $stmtOdon = $pdo->prepare("INSERT INTO historias_odontogramas (historia_clinica_id, numero_diente, cara_diente, estado_diente, observaciones) VALUES (?, ?, ?, ?, NULL)");
        foreach ($filasOdonto as [$numDiente, $caraDiente, $estadoDiente]) {
            $stmtOdon->execute([$historia_clinica_id, $numDiente, $caraDiente, $estadoDiente]);
        }
    }
    // =========================================================================
    // 3.5. PROCESAR Y GUARDAR EL EXAMEN DE LA VISTA / OPTOMETRÍA (NUEVO)
    // =========================================================================
    // Captura de los campos enviados desde la pestaña de Visión
    $av_lejos_od            = trim($_POST['av_lejos_od'] ?? '');
    $av_lejos_oi            = trim($_POST['av_lejos_oi'] ?? '');
    $av_cerca_od            = trim($_POST['av_cerca_od'] ?? '');
    $av_cerca_oi            = trim($_POST['av_cerca_oi'] ?? '');
    
    $ref_esfera_od          = trim($_POST['ref_esfera_od'] ?? '');
    $ref_cilindro_od        = trim($_POST['ref_cilindro_od'] ?? '');
    $ref_eje_od             = trim($_POST['ref_eje_od'] ?? '');
    $ref_adicion_od         = trim($_POST['ref_adicion_od'] ?? '');
    
    $ref_esfera_oi          = trim($_POST['ref_esfera_oi'] ?? '');
    $ref_cilindro_oi        = trim($_POST['ref_cilindro_oi'] ?? '');
    $ref_eje_oi             = trim($_POST['ref_eje_oi'] ?? '');
    $ref_adicion_oi         = trim($_POST['ref_adicion_oi'] ?? '');
    
    $presion_intraocular_od = trim($_POST['presion_intraocular_od'] ?? '');
    $presion_intraocular_oi = trim($_POST['presion_intraocular_oi'] ?? '');
    
    $examen_lente_hendidura = trim($_POST['examen_lente_hendidura'] ?? '');
    $examen_fondo_ojo       = trim($_POST['examen_fondo_ojo'] ?? '');

    // Condición de seguridad: Guardar solo si al menos uno de los campos principales de visión 
    // contiene información (así evitamos insertar filas totalmente vacías cuando atienda un Médico General u Odontólogo)
    if ($guardar_vision && (!empty($av_lejos_od) || !empty($av_lejos_oi) || !empty($ref_esfera_od) || !empty($ref_esfera_oi) || !empty($examen_lente_hendidura))) {
        
        $sqlVision = "INSERT INTO historias_vision (
            historia_clinica_id, av_lejos_od, av_lejos_oi, av_cerca_od, av_cerca_oi, 
            ref_esfera_od, ref_cilindro_od, ref_eje_od, ref_adicion_od, 
            ref_esfera_oi, ref_cilindro_oi, ref_eje_oi, ref_adicion_oi, 
            presion_intraocular_od, presion_intraocular_oi, examen_lente_hendidura, examen_fondo_ojo
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmtVision = $pdo->prepare($sqlVision);
        $stmtVision->execute([
            $historia_clinica_id, // Usamos la variable relacional que ya genera tu archivo automáticamente
            $av_lejos_od, 
            $av_lejos_oi, 
            $av_cerca_od, 
            $av_cerca_oi, 
            $ref_esfera_od, 
            $ref_cilindro_od, 
            $ref_eje_od, 
            $ref_adicion_od, 
            $ref_esfera_oi, 
            $ref_cilindro_oi, 
            $ref_eje_oi, 
            $ref_adicion_oi, 
            $presion_intraocular_od, 
            $presion_intraocular_oi, 
            $examen_lente_hendidura, 
            $examen_fondo_ojo
        ]);
    }

    // 4. GUARDAR FÓRMULA MÉDICA (SOLO SI TIENE FÁRMACOS ASIGNADOS)
    if (!empty($medicamentos)) {
        
        // A. Insertar cabecera de la fórmula médica
        $sqlCabecera = "INSERT INTO formulas_medicas (clinica_id, centro_id, historia_clinica_id, paciente_id, medico_id, diagnostico_cie10, observaciones, vigencia_dias, estado) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'PENDIENTE')";
        $stmtCabecera = $pdo->prepare($sqlCabecera);
        $stmtCabecera->execute([
            $clinica_id, 
            $centro_cita, 
            $historia_clinica_id, 
            $paciente_datos_id, 
            $medico_datos_id, 
            $codigo_cie_string, 
            $observaciones_formula,
            $vigencia_formula
        ]);
        $formula_id = $pdo->lastInsertId();
        guardarRenglonesFormula($pdo, (int) $formula_id, $medicamentos);
    }

    // 4b. ÓRDENES Y REMISIÓN (ligadas a la atención)
    $ordenesIds = guardarOrdenesAtencion($pdo, (int) $clinica_id, (int) $centro_cita, (int) $historia_clinica_id, (int) $paciente_id, (int) $medico_usuario_id, $ordenes, $remision);

    // 5. CAMBIAR EL ESTADO DE LA CITA A FINALIZADA
    $stmtCita = $pdo->prepare("UPDATE citas_medicas SET estado = 'Atendida' WHERE id = ?");
    $stmtCita->execute([$cita_id]);

    $pdo->commit();
    auditar($pdo, 'historia', 'crear', $historia_clinica_id, "Registró la historia clínica #$historia_clinica_id (cita #$cita_id, formato: {$formato['nombre']})", null, [
        'cita_id' => $cita_id, 'paciente_id' => $paciente_id, 'formato_id' => $formato_id, 'diagnostico_id' => $diagnostico_id,
        'motivo_consulta' => $motivo_consulta, 'formula_id' => $formula_id ?? null, 'medicamentos' => $medicamentos,
        'campos_formato' => $valoresCampos, 'ordenes' => $ordenesIds]);
    echo json_encode(['status' => 'success', 'message' => 'Atención guardada correctamente.',
        'documentos_html' => botonesDocumentosHtml(documentosDeAtencion($pdo, (int) $historia_clinica_id), 'btn btn-sm btn-outline-success m-1')]);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
}