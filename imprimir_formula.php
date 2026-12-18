<?php
/**
 * Fórmula médica para imprimir o guardar como PDF — contenido mínimo del Decreto 780 de 2016, art. 2.5.3.10.16.
 *   imprimir_formula.php?id=FORMULA
 */
session_start();
require_once 'config/auth.php';
protegerPagina(['medico.panel', 'pacientes.gestionar', 'farmacia.crear_formula', 'farmacia.despachar']);
require_once 'config/db.php';
require_once 'config/impresion.php';
require_once 'config/formulas.php';
require_once 'config/auditoria.php';

$clinicaId = (int) $_SESSION['clinica'];
$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT f.*, pd.usuario_id AS paciente_usuario_id, dm.usuario_id AS medico_usuario_id, d.descripcion AS diagnostico_nombre
                       FROM formulas_medicas f
                       JOIN pacientes_datos pd ON pd.id = f.paciente_id
                       JOIN datos_medicos dm ON dm.id = f.medico_id
                       LEFT JOIN diagnosticos d ON d.codigo_cie = f.diagnostico_cie10 COLLATE utf8mb4_unicode_ci
                       WHERE f.id = ? AND f.clinica_id = ?");
$stmt->execute([$id, $clinicaId]);
$f = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$f || ($f['centro_id'] && !in_array((int) $f['centro_id'], array_map('intval', $_SESSION['sedes'] ?? []), true))) {   // solo sedes del usuario
    http_response_code(404);
    exit('No se encontró la fórmula médica.');
}
$stmt = $pdo->prepare("SELECT fd.*, m.nombre_generico, m.presentacion FROM formula_detalles fd JOIN medicamentos m ON m.id = fd.medicamento_id WHERE fd.formula_id = ? ORDER BY fd.id");
$stmt->execute([$id]);
$renglones = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sede = sedeImpresion($pdo, $clinicaId, $f['centro_id'] ? (int) $f['centro_id'] : null);
$paciente = pacienteImpresion($pdo, (int) $f['paciente_usuario_id'], $f['fecha_prescripcion']);
$medico = medicoImpresion($pdo, (int) $f['medico_usuario_id']);
$fecha = strtotime($f['fecha_prescripcion']);
$vigencia = (int) ($f['vigencia_dias'] ?: 30);
auditar($pdo, 'formula', 'imprimir', $id, "Imprimió la fórmula médica #$id de {$paciente['nombre']}");
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Fórmula médica <?= $id ?> - <?= e_imp($paciente['nombre']) ?></title>
<?= cssImpresion() ?>
</head>
<body>
<div class="barra"><button onclick="window.print()">Imprimir / Guardar como PDF</button></div>
<div class="hoja">
    <?= encabezadoImpresionHtml($clinicaId, $sede, 'FÓRMULA MÉDICA', 'N.º ' . str_pad((string) $id, 6, '0', STR_PAD_LEFT), $_SESSION['nombre'] ?? '') ?>

    <table>
        <tr><td><span class="lbl">Lugar:</span> <?= e_imp($sede['ciudad'] ?? '') ?></td>
            <td><span class="lbl">Fecha de prescripción:</span> <?= date('d/m/Y h:i a', $fecha) ?></td>
            <td><span class="lbl">Vigencia:</span> <?= $vigencia ?> días (hasta el <?= date('d/m/Y', strtotime("+$vigencia days", $fecha)) ?>)</td></tr>
    </table>

    <?= pacienteImpresionHtml($paciente) ?>

    <table>
        <tr class="sec"><th colspan="2">Diagnóstico</th></tr>
        <tr><td style="width:14%"><?= e_imp($f['diagnostico_cie10']) ?></td><td><?= e_imp($f['diagnostico_nombre']) ?></td></tr>
    </table>

    <table>
        <tr class="sec"><th colspan="5">Medicamentos prescritos</th></tr>
        <tr><td class="lbl" style="width:4%">#</td><td class="lbl" style="width:30%">Medicamento (denominación común internacional), concentración y forma farmacéutica</td>
            <td class="lbl">Vía · dosis · frecuencia · duración del tratamiento</td><td class="lbl" style="width:22%">Cantidad total (números y letras)</td></tr>
        <?php foreach ($renglones as $i => $r): ?>
        <tr>
            <td class="text-center"><?= $i + 1 ?></td>
            <td><b><?= e_imp($r['nombre_generico']) ?></b><br><?= e_imp($r['presentacion']) ?></td>
            <td>
                <?php if ($r['via_administracion']): ?>
                    <span class="lbl">Vía:</span> <?= e_imp($r['via_administracion']) ?> · <span class="lbl">Dosis:</span> <?= e_imp($r['dosis']) ?><br>
                    <span class="lbl">Frecuencia:</span> <?= e_imp($r['frecuencia']) ?> · <span class="lbl">Duración:</span> <?= e_imp($r['duracion']) ?>
                    <?php $extra = trim(preg_replace('/^' . preg_quote(dosificacionTexto($r['dosis'], $r['via_administracion'], $r['frecuencia'], $r['duracion']), '/') . '\.?/u', '', $r['dosificacion'])); ?>
                    <?php if ($extra !== ''): ?><br><span class="lbl">Indicaciones:</span> <?= e_imp($extra) ?><?php endif; ?>
                <?php else: ?>
                    <?= nl2br(e_imp($r['dosificacion'])) ?>
                <?php endif; ?>
            </td>
            <td><b><?= (int) $r['cantidad_solicitada'] ?></b> (<?= e_imp(numeroEnLetras((int) $r['cantidad_solicitada'])) ?>)</td>
        </tr>
        <?php endforeach; ?>
    </table>

    <?php if (trim((string) $f['observaciones']) !== ''): ?>
    <table>
        <tr class="sec"><th>Indicaciones y recomendaciones</th></tr>
        <tr><td><?= nl2br(e_imp($f['observaciones'])) ?></td></tr>
    </table>
    <?php endif; ?>

    <?= firmaImpresionHtml($medico, 'Profesional que prescribe') ?>

    <p class="nota">Prescripción elaborada en medio computarizado conforme al Decreto 780 de 2016 (arts. 2.5.3.10.15 y 2.5.3.10.16). Medicamentos en denominación común internacional.
        Los medicamentos de control especial requieren el recetario oficial.</p>
</div>
<?= scriptImprimirHtml() ?>
</body>
</html>
