<?php
/**
 * Orden médica (laboratorio, imágenes, procedimientos, otros) o remisión, para imprimir o guardar como PDF.
 *   imprimir_orden.php?id=ORDEN
 * La remisión lleva el resumen de la atención (motivo, enfermedad actual, signos vitales, examen físico y
 * diagnósticos), como en los formatos de referencia de pacientes.
 */
session_start();
require_once 'config/auth.php';
protegerPagina(['medico.panel', 'pacientes.gestionar']);
require_once 'config/db.php';
require_once 'config/impresion.php';
require_once 'config/formulas.php';
require_once 'config/auditoria.php';

$clinicaId = (int) $_SESSION['clinica'];
$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT o.*, hc.motivo_consulta, hc.enfermedad_actual, hc.presion_arterial, hc.frecuencia_cardiaca, hc.temperatura, hc.saturacion_oxigeno,
                              hc.peso, hc.estatura, hc.examen_physical, hc.tratamiento, hc.diagnostico_id, hc.diagnostico_rel1_id, hc.diagnostico_rel2_id, hc.diagnostico_rel3_id
                       FROM ordenes_medicas o LEFT JOIN historias_clinicas hc ON hc.id = o.historia_clinica_id
                       WHERE o.id = ? AND o.clinica_id = ?");
$stmt->execute([$id, $clinicaId]);
$o = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$o || ($o['centro_id'] && !in_array((int) $o['centro_id'], array_map('intval', $_SESSION['sedes'] ?? []), true))) {
    http_response_code(404);
    exit('No se encontró la orden.');
}
$esRemision = $o['tipo'] === 'REMISION';
$stmt = $pdo->prepare("SELECT * FROM orden_items WHERE orden_id = ? ORDER BY id");
$stmt->execute([$id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
$dx = [];
$stmtDx = $pdo->prepare("SELECT codigo_cie, descripcion FROM diagnosticos WHERE id = ?");
foreach (['diagnostico_id' => 'Principal', 'diagnostico_rel1_id' => 'Relacionado', 'diagnostico_rel2_id' => 'Relacionado', 'diagnostico_rel3_id' => 'Relacionado'] as $col => $tipo) {
    if (!empty($o[$col])) {
        $stmtDx->execute([$o[$col]]);
        if ($r = $stmtDx->fetch(PDO::FETCH_ASSOC)) {
            $dx[] = $r + ['tipo' => $tipo];
        }
    }
}
$sede = sedeImpresion($pdo, $clinicaId, $o['centro_id'] ? (int) $o['centro_id'] : null);
$paciente = pacienteImpresion($pdo, (int) $o['paciente_id'], $o['fecha_registro']);
$medico = medicoImpresion($pdo, (int) $o['medico_id']);
$titulo = $esRemision ? 'REMISIÓN DE PACIENTE' : 'ORDEN MÉDICA';
$subtitulo = ($esRemision ? '' : (CATEGORIAS_ORDEN[$o['categoria']] ?? $o['categoria']) . ' · ') . 'N.º ' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
auditar($pdo, 'orden', 'imprimir', $id, 'Imprimió la ' . ($esRemision ? 'remisión' : 'orden') . " #$id de {$paciente['nombre']}");
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title><?= $esRemision ? 'Remisión' : 'Orden' ?> <?= $id ?> - <?= e_imp($paciente['nombre']) ?></title>
<?= cssImpresion() ?>
</head>
<body>
<div class="barra"><button onclick="window.print()">Imprimir / Guardar como PDF</button></div>
<div class="hoja">
    <?= encabezadoImpresionHtml($clinicaId, $sede, $titulo, $subtitulo, $_SESSION['nombre'] ?? '') ?>

    <table>
        <tr><td><span class="lbl">Lugar:</span> <?= e_imp($sede['ciudad'] ?? '') ?></td>
            <td><span class="lbl">Fecha:</span> <?= date('d/m/Y h:i a', strtotime($o['fecha_registro'])) ?></td>
            <?php if ($esRemision): ?><td><span class="lbl">Prioridad:</span> <?= e_imp($o['prioridad']) ?></td><?php endif; ?></tr>
    </table>

    <?= pacienteImpresionHtml($paciente) ?>

    <?php if ($esRemision): ?>
    <table>
        <tr class="sec"><th colspan="2">Remisión</th></tr>
        <tr><td style="width:28%" class="lbl">Se remite a (servicio / especialidad):</td><td><b><?= e_imp($o['servicio_destino']) ?></b></td></tr>
        <tr><td class="lbl">Motivo de la remisión:</td><td><?= nl2br(e_imp($o['motivo'])) ?></td></tr>
    </table>

    <?php if ($o['historia_clinica_id']): ?>
    <table>
        <tr class="sec"><th colspan="6">Resumen de la atención</th></tr>
        <tr><td class="lbl" style="width:20%">Motivo de consulta:</td><td colspan="5"><?= nl2br(e_imp($o['motivo_consulta'])) ?></td></tr>
        <tr><td class="lbl">Enfermedad actual:</td><td colspan="5"><?= nl2br(e_imp($o['enfermedad_actual'])) ?></td></tr>
        <?php if ($o['presion_arterial'] || $o['frecuencia_cardiaca'] || $o['temperatura'] || $o['peso']): ?>
        <tr><td class="lbl">Signos vitales:</td>
            <td>PA <?= e_imp($o['presion_arterial']) ?></td><td>FC <?= e_imp($o['frecuencia_cardiaca']) ?></td><td>T° <?= e_imp($o['temperatura']) ?></td>
            <td>SatO₂ <?= e_imp($o['saturacion_oxigeno']) ?></td><td>Peso <?= e_imp($o['peso']) ?> kg · Talla <?= e_imp($o['estatura']) ?> m</td></tr>
        <?php endif; ?>
        <?php if ($o['examen_physical']): ?><tr><td class="lbl">Examen físico:</td><td colspan="5"><?= nl2br(e_imp($o['examen_physical'])) ?></td></tr><?php endif; ?>
        <?php if ($o['tratamiento']): ?><tr><td class="lbl">Manejo realizado / plan:</td><td colspan="5"><?= nl2br(e_imp($o['tratamiento'])) ?></td></tr><?php endif; ?>
    </table>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($dx): ?>
    <table>
        <tr class="sec"><th colspan="3">Diagnósticos</th></tr>
        <?php foreach ($dx as $d): ?><tr><td style="width:14%"><?= e_imp($d['codigo_cie']) ?></td><td><?= e_imp($d['descripcion']) ?></td><td style="width:14%"><?= $d['tipo'] ?></td></tr><?php endforeach; ?>
    </table>
    <?php endif; ?>

    <?php if (!$esRemision): ?>
    <table>
        <tr class="sec"><th colspan="4">Servicios ordenados</th></tr>
        <tr><td class="lbl" style="width:14%">Código CUPS</td><td class="lbl">Descripción</td><td class="lbl" style="width:10%">Cantidad</td><td class="lbl" style="width:30%">Observación</td></tr>
        <?php foreach ($items as $it): ?>
        <tr><td><?= e_imp($it['codigo_cups']) ?></td><td><?= e_imp($it['descripcion']) ?></td><td class="text-center"><?= (int) $it['cantidad'] ?></td><td><?= e_imp($it['observacion']) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

    <?php if (trim((string) $o['observaciones']) !== ''): ?>
    <table><tr class="sec"><th>Observaciones</th></tr><tr><td><?= nl2br(e_imp($o['observaciones'])) ?></td></tr></table>
    <?php endif; ?>

    <?= firmaImpresionHtml($medico, $esRemision ? 'Profesional que remite' : 'Profesional que ordena') ?>
</div>
<?= scriptImprimirHtml() ?>
</body>
</html>
