<?php
/**
 * Historia clínica para imprimir o guardar como PDF (estilo de formato institucional).
 *   imprimir_historia.php?hc=ID         → una atención
 *   imprimir_historia.php?paciente=ID   → todas las atenciones del paciente (pacientes_datos.id), una tras otra
 * Encabezado con logo (uploads/logos/clinica_<id>.png|jpg si existe), NIT y código de habilitación de la sede,
 * secciones en tablas con títulos en gris y "Página X de Y".
 */
session_start();
require_once 'config/auth.php';
protegerPagina(['pacientes.gestionar', 'medico.panel']);
require_once 'config/db.php';
require_once 'config/rips.php';
require_once 'config/odontograma.php';
require_once 'config/antecedentes.php';
require_once 'config/auditoria.php';
require_once 'config/clinica.php';
require_once 'config/formulas.php';

$clinicaId = (int) $_SESSION['clinica'];
$hcId = (int) ($_GET['hc'] ?? 0);
$pacienteDatosId = (int) ($_GET['paciente'] ?? 0);

$sql = "SELECT p.*, p.id AS paciente_datos_id, hc.*, u.nombre AS nombre_medico, d.codigo_cie, d.descripcion AS descripcion_cie, fh.nombre AS nombre_formato, fh.secciones,
               c.centro_id, c.fecha_cita, c.hora_inicio, pu.nombre AS paciente_nombre, pu.email AS paciente_email,
               dm.licencia_medica, dm.tipo_documento AS medico_tipo_doc, dm.numero_documento AS medico_documento, es.nombre AS especialidad_nombre,
               cm.nombre_centro, cm.nit AS nit_sede, cm.codigo_habilitacion, cm.direccion AS dir_sede, cm.ciudad AS ciudad_sede, cm.telefono AS tel_sede,
               e.nombre AS eps_nombre, cc.nombre_clinica
        FROM historias_clinicas hc
        JOIN usuarios_clinicas pu ON pu.id = hc.paciente_id
        JOIN pacientes_datos p ON p.usuario_id = hc.paciente_id
        JOIN usuarios_clinicas u ON u.id = hc.medico_id
        JOIN clientes_clinicas cc ON cc.id = pu.clinica_id
        LEFT JOIN citas_medicas c ON c.id = hc.cita_id
        LEFT JOIN centros_medicos cm ON cm.id = c.centro_id
        LEFT JOIN diagnosticos d ON d.id = hc.diagnostico_id
        LEFT JOIN formatos_historia fh ON fh.id = hc.formato_id
        LEFT JOIN datos_medicos dm ON dm.usuario_id = hc.medico_id
        LEFT JOIN especialidades es ON es.id = dm.especialidad
        LEFT JOIN eps e ON e.id = p.eps_id
        WHERE pu.clinica_id = ? AND " . ($hcId ? 'hc.id = ?' : 'p.id = ?') . "
        ORDER BY hc.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute([$clinicaId, $hcId ?: $pacienteDatosId]);
$historias = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (!$historias) {
    http_response_code(404);
    exit('No se encontró la historia clínica.');
}
auditar($pdo, 'historia', 'imprimir', $hcId ?: $historias[0]['paciente_id'],
    $hcId ? "Imprimió la historia clínica #$hcId" : 'Imprimió el historial completo de ' . $historias[0]['paciente_nombre'] . ' (' . count($historias) . ' atenciones)');

$e = fn($t) => htmlspecialchars((string) ($t ?? ''), ENT_QUOTES);
$cat = fn($tabla, $codigo) => $codigo !== null && $codigo !== '' ? (catalogoRips($pdo, $tabla, true)[(string) $codigo] ?? $codigo) : '';
$dx = $pdo->prepare("SELECT codigo_cie, descripcion FROM diagnosticos WHERE id = ?");
$municipio = function ($codigo) use ($pdo) {
    if (!$codigo) return '';
    $s = $pdo->prepare("SELECT m.nombre, d.nombre FROM rips_catalogos m LEFT JOIN rips_catalogos d ON d.tabla = 'Departamento' AND d.codigo = m.extra WHERE m.tabla = 'Municipio' AND m.codigo = ?");
    $s->execute([$codigo]);
    $r = $s->fetch(PDO::FETCH_NUM);
    return $r ? $r[0] . ($r[1] ? ' (' . $r[1] . ')' : '') : $codigo;
};
$logo = logoClinica($clinicaId);
$ahora = date('d/m/Y h:i a');
$titulo = 'Historia Clínica - ' . $historias[0]['paciente_nombre'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title><?= $e($titulo) ?></title>
<style>
    @page { size: letter; margin: 12mm 10mm 14mm 10mm;
        @bottom-center { content: "Página " counter(page) " de " counter(pages); font: 9px Arial, sans-serif; color: #666; } }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; font-size: 10.5px; color: #111; margin: 0; }
    .barra { position: sticky; top: 0; background: #f4f6f9; border-bottom: 1px solid #ccc; padding: 8px 12px; text-align: right; z-index: 5; }
    .barra button { background: #0b7a75; color: #fff; border: 0; padding: 7px 14px; border-radius: 4px; font-size: 13px; cursor: pointer; }
    .hoja { max-width: 820px; margin: 0 auto; padding: 10px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    th, td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; text-align: left; }
    .sec > th, tr.sec th, .table-active > th, .table-active th { background: #d9d9d9; font-weight: bold; text-transform: uppercase; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .enc td { border: 0; vertical-align: middle; }
    .enc .titulo { text-align: center; font-size: 17px; font-weight: bold; }
    .enc .der { text-align: right; font-weight: bold; font-size: 11px; }
    .enc img { max-height: 55px; max-width: 170px; }
    .enc .clinica { font-weight: bold; font-size: 13px; }
    .lbl { font-weight: bold; }
    .atencion { page-break-after: always; }
    .atencion:last-child { page-break-after: auto; }
    .atencion > thead { display: table-header-group; }
    .atencion > thead td, .atencion > tbody > tr > td.marco { border: 0; padding: 0; }
    .meta { display: flex; justify-content: space-between; font-size: 9px; color: #666; margin-bottom: 4px; }
    .badge { display: inline-block; padding: 1px 5px; border: 1px solid #333; border-radius: 3px; font-size: 9px; font-weight: bold; }
    .badge-danger { background: #f8d7da; border-color: #a33; color: #a33; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .text-muted { color: #777; }
    .text-center { text-align: center; }
    .small { font-size: inherit; }
    .od-svg { max-width: 100% !important; }
    .od-indices th, .od-indices td { text-align: center; font-size: 9.5px; }
    .od-leyenda { display: flex; flex-wrap: wrap; gap: 2px 12px; font-size: 9px; }
    .od-leyenda span { display: inline-flex; align-items: center; gap: 3px; }
    svg { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    tr, .firma { page-break-inside: avoid; }
    .firma { margin-top: 28px; width: 260px; }
    .firma .linea { border-top: 1px solid #111; padding-top: 3px; }
    @media print { .barra { display: none; } .hoja { max-width: none; padding: 0; } }
</style>
</head>
<body>
<div class="barra"><button onclick="window.print()">Imprimir / Guardar como PDF</button></div>
<div class="hoja">
<?php foreach ($historias as $hc):
    $secciones = json_decode($hc['secciones'] ?? '[]', true) ?: [];
    $esOdonto = in_array('odontograma', $secciones, true);
    $edad = $hc['fecha_nacimiento'] ? (new DateTime($hc['fecha_nacimiento']))->diff(new DateTime($hc['fecha_registro']))->y : null;
    $antecedentes = antecedentesDeHistoria($pdo, (int) $hc['id']);
    $stmtO = $pdo->prepare("SELECT numero_diente, cara_diente, estado_diente FROM historias_odontogramas WHERE historia_clinica_id = ?");
    $stmtO->execute([$hc['id']]);
    $odonto = $stmtO->fetchAll(PDO::FETCH_ASSOC);
    $stmtC = $pdo->prepare("SELECT etiqueta, valor FROM historia_campos_valores WHERE historia_id = ? ORDER BY id");
    $stmtC->execute([$hc['id']]);
    $campos = $stmtC->fetchAll(PDO::FETCH_ASSOC);
    $stmtV = $pdo->prepare("SELECT * FROM historias_vision WHERE historia_clinica_id = ? LIMIT 1");
    $stmtV->execute([$hc['id']]);
    $vision = $stmtV->fetch(PDO::FETCH_ASSOC);
    // Fórmula, órdenes y remisión de esta atención
    $docs = documentosDeAtencion($pdo, (int) $hc['id']);
    $formula = false;
    if ($docs['formula']) {
        $stmtF = $pdo->prepare("SELECT id, observaciones, vigencia_dias FROM formulas_medicas WHERE id = ?");
        $stmtF->execute([$docs['formula']]);
        $formula = $stmtF->fetch(PDO::FETCH_ASSOC);
    }
    $stmtOI = $pdo->prepare("SELECT o.tipo, o.categoria, o.servicio_destino, o.prioridad, o.motivo, GROUP_CONCAT(CONCAT_WS(' ', NULLIF(i.codigo_cups, ''), i.descripcion, CONCAT('x', i.cantidad)) SEPARATOR '; ') AS items
                             FROM ordenes_medicas o LEFT JOIN orden_items i ON i.orden_id = o.id WHERE o.historia_clinica_id = ? GROUP BY o.id ORDER BY o.tipo, o.id");
    $stmtOI->execute([$hc['id']]);
    $ordenesHc = $stmtOI->fetchAll(PDO::FETCH_ASSOC);
    $medicamentos = [];
    if ($formula) {
        $s = $pdo->prepare("SELECT m.nombre_generico, m.presentacion, fd.cantidad_solicitada, fd.dosificacion FROM formula_detalles fd LEFT JOIN medicamentos m ON m.id = fd.medicamento_id WHERE fd.formula_id = ?");
        $s->execute([$formula['id']]);
        $medicamentos = $s->fetchAll(PDO::FETCH_ASSOC);
    }
    $stmtA = $pdo->prepare("SELECT nombre_personalizado, tipo_archivo, fecha_registro FROM pacientes_adjuntos WHERE historia_id = ?");
    $stmtA->execute([$hc['id']]);
    $anexos = $stmtA->fetchAll(PDO::FETCH_ASSOC);
    $relacionados = [];
    foreach (['diagnostico_rel1_id', 'diagnostico_rel2_id', 'diagnostico_rel3_id'] as $col) {
        if (!empty($hc[$col])) {
            $dx->execute([$hc[$col]]);
            if ($r = $dx->fetch(PDO::FETCH_ASSOC)) {
                $relacionados[] = $r;
            }
        }
    }
?>
<table class="atencion">
    <thead><tr><td>
        <div class="meta"><span>Impreso: <?= $ahora ?> · <?= $e($_SESSION['nombre'] ?? '') ?></span><span><?= $e($hc['paciente_nombre']) ?> · <?= $e($hc['tipo_documento']) ?> <?= $e($hc['documento_identidad']) ?></span></div>
        <table class="enc"><tr>
            <td style="width:30%"><?= $logo ? '<img src="' . $e($logo) . '" alt="Logo">' : '<span class="clinica">' . $e($hc['nombre_clinica']) . '</span>' ?></td>
            <td class="titulo">HISTORIA CLÍNICA</td>
            <td class="der" style="width:30%">NIT: <?= $e($hc['nit_sede']) ?><br>Código de habilitación: <?= $e($hc['codigo_habilitacion']) ?></td>
        </tr></table>
    </td></tr></thead>
    <tbody><tr><td class="marco">

    <table>
        <tr class="sec"><th colspan="6">Datos del paciente</th></tr>
        <tr><td colspan="3"><span class="lbl">Nombre:</span> <?= $e($hc['paciente_nombre']) ?></td><td colspan="2"><span class="lbl">Identificación:</span> <?= $e($hc['tipo_documento'] . ' ' . $hc['documento_identidad']) ?></td>
            <td><span class="lbl">Fecha nacimiento:</span> <?= $hc['fecha_nacimiento'] ? date('d/m/Y', strtotime($hc['fecha_nacimiento'])) : '' ?></td></tr>
        <tr><td colspan="3"><span class="lbl">Dirección:</span> <?= $e($hc['direccion']) ?></td><td colspan="2"><span class="lbl">Teléfono:</span> <?= $e($hc['telefono_contacto']) ?></td>
            <td><span class="lbl">Correo:</span> <?= $e($hc['paciente_email']) ?></td></tr>
        <tr><td colspan="2"><span class="lbl">Edad:</span> <?= $edad !== null ? $edad . ' años' : '' ?></td><td><span class="lbl">Sexo:</span> <?= $e($hc['genero']) ?></td>
            <td colspan="2"><span class="lbl">Grupo sanguíneo:</span> <?= $e($hc['tipo_sangre']) ?></td><td><span class="lbl">Zona:</span> <?= $e($cat('ZonaVersion2', $hc['zona_residencia'])) ?></td></tr>
        <tr><td colspan="3"><span class="lbl">Lugar de residencia:</span> <?= $e($municipio($hc['municipio_residencia'])) ?></td>
            <td colspan="3"><span class="lbl">Tipo de usuario (régimen):</span> <?= $e($cat('RIPSTipoUsuarioVersion2', $hc['tipo_usuario'])) ?></td></tr>
        <tr><td colspan="3"><span class="lbl">EPS:</span> <?= $e($hc['eps_nombre'] ?: 'PARTICULAR') ?></td>
            <td colspan="3"><span class="lbl">Contacto de emergencia:</span> <?= $e(trim(($hc['contacto_emergencia_nombre'] ?? '') . ' ' . ($hc['contacto_emergencia_telefono'] ?? ''))) ?></td></tr>
    </table>

    <table>
        <tr class="sec"><th>Profesional que atendió</th><th>Registro médico</th><th>Especialidad</th></tr>
        <tr><td><?= $e($hc['nombre_medico']) ?></td><td><?= $e($hc['licencia_medica']) ?></td><td><?= $e($hc['especialidad_nombre']) ?></td></tr>
        <tr class="sec"><th>Fecha de atención</th><th>Formato</th><th>Fecha de impresión</th></tr>
        <tr><td><?= date('d/m/Y h:i a', strtotime($hc['fecha_registro'])) ?></td><td><?= $e($hc['nombre_formato']) ?> (atención #<?= (int) $hc['id'] ?>)</td><td><?= $ahora ?></td></tr>
        <tr><td colspan="3"><span class="lbl">Sede:</span> <?= $e($hc['nombre_centro']) ?><?= $hc['dir_sede'] ? ' · ' . $e($hc['dir_sede'] . ', ' . $hc['ciudad_sede']) : '' ?></td></tr>
    </table>

    <table>
        <tr class="sec"><th colspan="2">Motivo de consulta</th></tr>
        <tr><td style="width:22%" class="lbl">Motivo de consulta:</td><td><?= nl2br($e($hc['motivo_consulta'])) ?></td></tr>
        <tr><td class="lbl">Enfermedad actual:</td><td><?= nl2br($e($hc['enfermedad_actual'])) ?></td></tr>
    </table>

    <?php $ant = antecedentesSoloLecturaHtml($antecedentes); if ($ant !== ''): ?>
    <table><tr class="sec"><th>Antecedentes</th></tr></table>
    <?= $ant ?>
    <?php endif; ?>

    <?php if ($hc['presion_arterial'] || $hc['frecuencia_cardiaca'] || $hc['temperatura'] || $hc['peso'] || $hc['examen_physical']): ?>
    <table>
        <tr class="sec"><th colspan="6">Signos vitales y examen físico</th></tr>
        <tr><td class="lbl">Presión arterial</td><td class="lbl">Frec. cardíaca</td><td class="lbl">Temperatura</td><td class="lbl">Saturación O₂</td><td class="lbl">Peso / talla</td><td class="lbl">IMC</td></tr>
        <tr><td><?= $e($hc['presion_arterial']) ?></td><td><?= $hc['frecuencia_cardiaca'] ? $e($hc['frecuencia_cardiaca']) . ' lpm' : '' ?></td><td><?= $hc['temperatura'] ? $e($hc['temperatura']) . ' °C' : '' ?></td>
            <td><?= $hc['saturacion_oxigeno'] ? $e($hc['saturacion_oxigeno']) . ' %' : '' ?></td><td><?= $hc['peso'] ? $e($hc['peso']) . ' kg / ' . $e($hc['estatura']) . ' m' : '' ?></td><td><?= $e($hc['imc']) ?></td></tr>
        <?php if ($hc['examen_physical']): ?><tr><td class="lbl">Examen físico</td><td colspan="5"><?= nl2br($e($hc['examen_physical'])) ?></td></tr><?php endif; ?>
    </table>
    <?php endif; ?>

    <?php if ($campos): ?>
    <table>
        <tr class="sec"><th colspan="2"><?= $e($hc['nombre_formato']) ?></th></tr>
        <?php foreach ($campos as $c): ?><tr><td style="width:35%" class="lbl"><?= $e($c['etiqueta']) ?></td><td><?= nl2br($e($c['valor'])) ?></td></tr><?php endforeach; ?>
    </table>
    <?php endif; ?>

    <?php $exa = antecedentesSoloLecturaHtml($antecedentes, EXAMEN_ODONTOLOGICO_GRUPOS); if ($exa !== ''): ?>
    <table><tr class="sec"><th>Examen odontológico</th></tr></table>
    <?= $exa ?>
    <?php endif; ?>

    <?php if ($odonto): $estOd = estadoOdontograma($odonto); ?>
    <table>
        <tr class="sec"><th>Odontograma · <?= ['permanente' => 'Dentición permanente', 'temporal' => 'Dentición temporal', 'mixta' => 'Dentición mixta'][$estOd['denticion']] ?></th></tr>
        <tr><td style="text-align:center"><?= odontogramaSvg($estOd) ?></td></tr>
    </table>
    <?= indicesOdontogramaHtml(indicesOdontograma($estOd)) ?>
    <table><tr><td><span class="lbl">Convenciones:</span> <?= leyendaOdontogramaHtml() ?></td></tr></table>
    <?php endif; ?>

    <?php if ($vision): ?>
    <table>
        <tr class="sec"><th colspan="7">Examen de la vista</th></tr>
        <tr><td></td><td class="lbl">AV lejos</td><td class="lbl">AV cerca</td><td class="lbl">Esfera</td><td class="lbl">Cilindro</td><td class="lbl">Eje</td><td class="lbl">Adición</td></tr>
        <?php foreach (['od' => 'OD', 'oi' => 'OI'] as $o => $t): ?>
        <tr><td class="lbl"><?= $t ?></td><td><?= $e($vision["av_lejos_$o"]) ?></td><td><?= $e($vision["av_cerca_$o"]) ?></td><td><?= $e($vision["ref_esfera_$o"]) ?></td>
            <td><?= $e($vision["ref_cilindro_$o"]) ?></td><td><?= $e($vision["ref_eje_$o"]) ?></td><td><?= $e($vision["ref_adicion_$o"]) ?></td></tr>
        <?php endforeach; ?>
        <tr><td class="lbl">PIO</td><td colspan="6">OD <?= $e($vision['presion_intraocular_od']) ?> · OI <?= $e($vision['presion_intraocular_oi']) ?></td></tr>
        <?php if ($vision['examen_lente_hendidura']): ?><tr><td class="lbl">Lámpara de hendidura</td><td colspan="6"><?= nl2br($e($vision['examen_lente_hendidura'])) ?></td></tr><?php endif; ?>
        <?php if ($vision['examen_fondo_ojo']): ?><tr><td class="lbl">Fondo de ojo</td><td colspan="6"><?= nl2br($e($vision['examen_fondo_ojo'])) ?></td></tr><?php endif; ?>
    </table>
    <?php endif; ?>

    <table>
        <tr class="sec"><th colspan="4">Impresión diagnóstica</th></tr>
        <tr><td class="lbl" style="width:14%">¿Principal?</td><td class="lbl" style="width:12%">Código</td><td class="lbl" colspan="2">Descripción</td></tr>
        <tr><td>SÍ</td><td><?= $e($hc['codigo_cie']) ?></td><td colspan="2"><?= $e($hc['descripcion_cie']) ?></td></tr>
        <?php foreach ($relacionados as $r): ?><tr><td>NO</td><td><?= $e($r['codigo_cie']) ?></td><td colspan="2"><?= $e($r['descripcion']) ?></td></tr><?php endforeach; ?>
        <tr><td colspan="2" class="lbl">Tipo de diagnóstico principal:</td><td colspan="2"><?= $e($cat('RIPSTipoDiagnosticoPrincipalVersion2', $hc['tipo_diagnostico'])) ?></td></tr>
        <tr><td colspan="2" class="lbl">Finalidad de la consulta:</td><td colspan="2"><?= $e($cat('RIPSFinalidadConsultaVersion2', $hc['finalidad'])) ?></td></tr>
        <tr><td colspan="2" class="lbl">Causa externa:</td><td colspan="2"><?= $e($cat('RIPSCausaExternaVersion2', $hc['causa_atencion'])) ?></td></tr>
        <tr><td colspan="2" class="lbl">Incapacidad:</td><td colspan="2"><?= $e($hc['incapacidad']) ?></td></tr>
    </table>

    <?php if ($hc['tratamiento']): ?>
    <table>
        <tr class="sec"><th><?= $esOdonto ? 'Hallazgos y plan odontológico' : 'Análisis y plan de manejo' ?></th></tr>
        <tr><td><?= nl2br($e($hc['tratamiento'])) ?></td></tr>
    </table>
    <?php endif; ?>

    <?php if ($medicamentos): ?>
    <table>
        <tr class="sec"><th colspan="3">Fórmula médica</th></tr>
        <tr><td class="lbl">Medicamento (denominación común y presentación)</td><td class="lbl" style="width:10%">Cantidad</td><td class="lbl">Dosis, vía, frecuencia y duración</td></tr>
        <?php foreach ($medicamentos as $m): ?><tr><td><?= $e($m['nombre_generico'] . ' ' . $m['presentacion']) ?></td><td class="text-center"><?= (int) $m['cantidad_solicitada'] ?></td><td><?= $e($m['dosificacion']) ?></td></tr><?php endforeach; ?>
        <?php if (!empty($formula['observaciones'])): ?><tr><td colspan="3"><span class="lbl">Indicaciones:</span> <?= nl2br($e($formula['observaciones'])) ?></td></tr><?php endif; ?>
    </table>
    <?php endif; ?>

    <?php if ($ordenesHc): ?>
    <table>
        <tr class="sec"><th colspan="2">Órdenes y remisiones</th></tr>
        <?php foreach ($ordenesHc as $oh): ?>
        <tr><td style="width:25%" class="lbl"><?= $oh['tipo'] === 'REMISION' ? 'Remisión (' . $e(mb_strtolower($oh['prioridad'])) . ')' : $e(CATEGORIAS_ORDEN[$oh['categoria']] ?? $oh['categoria']) ?></td>
            <td><?= $oh['tipo'] === 'REMISION' ? 'A ' . $e($oh['servicio_destino']) . ': ' . nl2br($e($oh['motivo'])) : $e($oh['items']) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

    <?php if ($anexos): ?>
    <table>
        <tr class="sec"><th colspan="2">Anexos</th></tr>
        <?php foreach ($anexos as $a): ?><tr><td><?= $e($a['nombre_personalizado']) ?></td><td style="width:30%"><?= $e($a['tipo_archivo']) ?> · <?= date('d/m/Y', strtotime($a['fecha_registro'])) ?></td></tr><?php endforeach; ?>
    </table>
    <?php endif; ?>

    <div class="firma"><div class="linea"><span class="lbl"><?= $e($hc['nombre_medico']) ?></span><br>
        <?= $e(trim(($hc['medico_tipo_doc'] ?? '') . ' ' . ($hc['medico_documento'] ?? ''))) ?><?= $hc['licencia_medica'] ? ' · Registro ' . $e($hc['licencia_medica']) : '' ?><br><?= $e($hc['especialidad_nombre']) ?></div></div>

    </td></tr></tbody>
</table>
<?php endforeach; ?>
</div>
<?php if (empty($_GET['ver'])): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });</script><?php endif; ?>
</body>
</html>
