<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
require_once 'config/caja.php';
protegerPagina(array_merge(PERMISOS_USAR_CAJA, ['caja.supervisar', 'medico.panel']));
require_once 'config/db.php';

$caja = cajaActiva() ? cajaVisible($pdo, intval($_GET['id'] ?? 0)) : null;
if (!$caja) {
    die('Caja no encontrada.');
}
$totales = totalesCaja($pdo, $caja);
$movimientos = array_reverse(movimientosCaja($pdo, (int) $caja['id']));
$cerrada = !$caja['abierta'];
$dif = function ($v) {
    $v = round($v);
    return $v == 0 ? 'Cuadra' : ($v > 0 ? 'Sobran ' : 'Faltan ') . pesosCaja(abs($v));
};
$filas = ['cobro' => 'Cobros', 'devolucion' => 'Devoluciones a pacientes', 'entrada' => 'Otras entradas', 'salida' => 'Salidas'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Arqueo_de_caja_<?= $caja['id'] ?></title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #333; line-height: 1.4; padding: 20px; font-size: 13px; }
        .box { max-width: 800px; margin: auto; }
        .cab { display: flex; justify-content: space-between; border-bottom: 2px solid #28a745; padding-bottom: 10px; margin-bottom: 15px; }
        h1 { font-size: 22px; margin: 0 0 4px; } h2 { font-size: 15px; margin: 20px 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; } th { background: #f1f3f5; }
        .d { text-align: right; white-space: nowrap; } .t td { font-weight: bold; border-top: 2px solid #999; }
        .firmas { display: flex; justify-content: space-between; margin-top: 60px; } .firmas div { width: 42%; border-top: 1px solid #333; padding-top: 5px; text-align: center; }
        .btn-print { display: inline-block; padding: 10px 20px; background: #007bff; color: #fff; text-decoration: none; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        @media print { body { padding: 0; } .btn-print { display: none; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
    <div style="text-align: center;"><a href="#" onclick="window.print(); return false;" class="btn-print">Imprimir / Guardar como PDF</a></div>
    <div class="box">
        <div class="cab">
            <div><h1>Arqueo de caja</h1><?= htmlspecialchars($caja['sede']) ?> · NIT <?= htmlspecialchars($caja['nit'] ?? '') ?><br><?= htmlspecialchars(trim($caja['direccion'] . ' ' . $caja['ciudad'])) ?></div>
            <div class="d"><strong>N.º <?= $caja['id'] ?></strong><br>Cajero: <strong><?= htmlspecialchars($caja['usuario']) ?></strong><br>
                Apertura: <?= date('d/m/Y h:i A', strtotime($caja['fecha_apertura'])) ?><br>
                <?= $cerrada ? 'Cierre: ' . date('d/m/Y h:i A', strtotime($caja['fecha_cierre'])) : '<strong>CAJA ABIERTA (informe parcial)</strong>' ?></div>
        </div>
        <table>
            <thead><tr><th></th><?php foreach (MEDIOS_CAJA as $n): ?><th class="d"><?= $n ?></th><?php endforeach; ?></tr></thead>
            <tbody>
                <tr><td>Base inicial</td><td class="d"><?= pesosCaja($caja['base']) ?></td><td class="d">$0</td><td class="d">$0</td></tr>
                <?php foreach ($filas as $k => $n): ?>
                    <tr><td><?= $n ?></td><?php foreach (MEDIOS_CAJA as $m => $x): ?><td class="d"><?= pesosCaja($totales[$k][$m]) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                <tr class="t"><td>Debe haber</td><?php foreach (MEDIOS_CAJA as $m => $x): ?><td class="d"><?= pesosCaja($totales['esperado'][$m]) ?></td><?php endforeach; ?></tr>
                <?php if ($cerrada): ?>
                    <tr><td>Contado</td><?php foreach (MEDIOS_CAJA as $m => $x): ?><td class="d"><?= pesosCaja($caja['contado_' . strtolower($m)]) ?></td><?php endforeach; ?></tr>
                    <tr class="t"><td>Diferencia</td><?php foreach (MEDIOS_CAJA as $m => $x): ?><td class="d"><?= $dif($caja['contado_' . strtolower($m)] - $caja['esperado_' . strtolower($m)]) ?></td><?php endforeach; ?></tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php if ($cerrada): ?>
            <p><strong>Efectivo a entregar sin la base:</strong> <?= pesosCaja($caja['contado_efectivo'] - $caja['base']) ?>
            <?php if (intval($caja['cerrada_por']) !== intval($caja['usuario_id'])): ?><br><strong>Cerrada por:</strong> <?= htmlspecialchars($caja['cerrada_por_nombre'] ?? '') ?><?php endif; ?>
            <?php if ($caja['observaciones']): ?><br><strong>Observaciones:</strong> <?= htmlspecialchars($caja['observaciones']) ?><?php endif; ?></p>
        <?php endif; ?>
        <h2>Movimientos</h2>
        <table>
            <thead><tr><th>Hora</th><th>Detalle</th><th>Medio</th><th class="d">Valor</th></tr></thead>
            <tbody>
                <?php if (!$movimientos): ?><tr><td colspan="4">Sin movimientos.</td></tr><?php endif; ?>
                <?php foreach ($movimientos as $m): ?>
                    <tr><td class="d" style="text-align:left"><?= date('d/m h:i A', strtotime($m['fecha'])) ?></td><td><?= htmlspecialchars($m['concepto'] . ($m['paciente'] ? ' · ' . $m['paciente'] : '')) ?></td>
                        <td><?= MEDIOS_CAJA[$m['medio']] ?></td><td class="d"><?= pesosCaja($m['valor']) ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="firmas"><div>Entrega: <?= htmlspecialchars($caja['usuario']) ?></div><div>Recibe</div></div>
    </div>
</body>
</html>
