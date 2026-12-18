<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina(['financiero.notas_credito', 'financiero.historial']);
require_once 'config/db.php';

const CONCEPTOS_NC = [
    1 => 'Devolución parcial / no aceptación parcial del servicio',
    2 => 'Anulación de factura electrónica',
    3 => 'Rebaja total aplicada',
    4 => 'Descuento total aplicado',
    5 => 'Rescisión: nulidad por falta de requisitos',
    6 => 'Otros',
];

$stmt = $pdo->prepare("SELECT n.*, f.numero_factura, f.fecha_emision AS fecha_factura, f.total AS total_factura,
                              u.nombre AS paciente, pd.documento_identidad, c.nombre_centro, c.nit, c.direccion, c.ciudad,
                              emi.nombre AS emitida_por
                       FROM notas_credito n
                       INNER JOIN facturas f ON f.id = n.factura_id
                       INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                       LEFT JOIN pacientes_datos pd ON pd.usuario_id = u.id
                       INNER JOIN centros_medicos c ON c.id = n.centro_id
                       LEFT JOIN usuarios_clinicas emi ON emi.id = n.usuario_id
                       WHERE n.id = ? AND n.clinica_id = ? AND " . sqlEnSedes('n.centro_id'));
$stmt->execute([intval($_GET['id'] ?? 0), intval($_SESSION['clinica'])]);
$nota = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$nota) {
    die('Nota crédito no encontrada.');
}
$stmtD = $pdo->prepare("SELECT d.*, s.codigo_cups, s.nombre_servicio FROM notas_credito_detalles d INNER JOIN servicios s ON s.id = d.servicio_id WHERE d.nota_id = ?");
$stmtD->execute([$nota['id']]);
$detalles = $stmtD->fetchAll(PDO::FETCH_ASSOC);

require_once 'config/facturacion_electronica.php';
$feNota = feRegistro($pdo, (int) $nota['factura_id'], (int) $nota['id']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Nota_credito_<?= htmlspecialchars($nota['numero_nota']) ?></title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #333; line-height: 1.4; padding: 20px; }
        .box { max-width: 800px; margin: auto; padding: 10px; border: 1px solid #eee; box-shadow: 0 0 10px rgba(0,0,0,.15); }
        .header { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .header td { padding: 5px; vertical-align: top; }
        .title { font-size: 24px; color: #856404; text-transform: uppercase; font-weight: bold; }
        .info { width: 100%; border-collapse: collapse; margin-bottom: 20px; background: #f8f9fa; }
        .info td { padding: 10px; font-size: 14px; border: 1px solid #dee2e6; }
        .items { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .items th { background: #856404; color: #fff; padding: 8px; font-size: 13px; text-transform: uppercase; text-align: left; }
        .items td { padding: 8px; border-bottom: 1px solid #eee; font-size: 13px; }
        .btn-print { display: inline-block; padding: 10px 20px; background: #007bff; color: #fff; text-decoration: none; border-radius: 4px; margin-bottom: 15px; font-weight: bold; }
        @media print { body { padding: 0; } .box { border: none; box-shadow: none; } .btn-print { display: none; } }
    </style>
</head>
<body>
    <div style="text-align: center;"><a href="#" onclick="window.print(); return false;" class="btn-print">Imprimir / Guardar como PDF</a></div>
    <div class="box">
        <table class="header">
            <tr>
                <td>
                    <span class="title">Nota crédito</span><br>
                    <?= htmlspecialchars($nota['nombre_centro']) ?> · NIT <?= htmlspecialchars($nota['nit']) ?><br>
                    <?= htmlspecialchars(trim($nota['direccion'] . ' ' . $nota['ciudad'])) ?>
                </td>
                <td style="text-align: right;">
                    <strong style="font-size: 18px;">N.º <?= htmlspecialchars($nota['numero_nota']) ?></strong><br>
                    <strong>Fecha:</strong> <?= date('d/m/Y h:i A', strtotime($nota['fecha_emision'])) ?><br>
                    <strong>Factura afectada:</strong> <?= htmlspecialchars($nota['numero_factura']) ?> (<?= date('d/m/Y', strtotime($nota['fecha_factura'])) ?>)
                </td>
            </tr>
        </table>
        <table class="info">
            <tr>
                <td><strong>Paciente:</strong> <?= htmlspecialchars($nota['paciente']) ?><br>
                    <strong>Identificación:</strong> <?= htmlspecialchars($nota['documento_identidad'] ?: 'No registrada') ?></td>
                <td><strong>Concepto:</strong> <?= (int) $nota['concepto'] ?>. <?= htmlspecialchars(CONCEPTOS_NC[$nota['concepto']] ?? '') ?><br>
                    <strong>Tipo:</strong> <?= $nota['tipo'] === 'total' ? 'Total' : 'Parcial' ?></td>
            </tr>
            <tr><td colspan="2"><strong>Motivo:</strong> <?= htmlspecialchars($nota['motivo']) ?></td></tr>
        </table>
        <table class="items">
            <thead><tr><th>Código CUPS</th><th>Servicio</th><th style="text-align:center;">Cant.</th><th style="text-align:right;">Valor acreditado</th></tr></thead>
            <tbody>
            <?php foreach ($detalles as $d): ?>
                <tr><td><code><?= htmlspecialchars($d['codigo_cups']) ?></code></td><td><?= htmlspecialchars($d['nombre_servicio']) ?></td>
                    <td style="text-align:center;"><?= (int) $d['cantidad'] ?></td><td style="text-align:right;">$<?= number_format($d['valor_total'], 2, ',', '.') ?></td></tr>
            <?php endforeach; ?>
                <tr><td colspan="3" style="text-align:right; font-weight:bold;">TOTAL NOTA CRÉDITO:</td>
                    <td style="text-align:right; font-weight:bold; font-size:16px; color:#856404;">$<?= number_format($nota['total'], 2, ',', '.') ?></td></tr>
            </tbody>
        </table>
        <div style="font-size: 12px; color: #555;">
            Emitida por: <?= htmlspecialchars($nota['emitida_por'] ?? '') ?> · Estado ante la DIAN: <?= htmlspecialchars(FE_ESTADOS[$nota['estado_dian']][0] ?? $nota['estado_dian']) ?>
            <?= $nota['cufe'] ? '<br>CUDE: <span style="word-break: break-all;">' . htmlspecialchars($nota['cufe']) . '</span>' : '' ?>
            <?php if ($feNota && $feNota['estado'] === 'aceptado' && $feNota['proveedor'] !== 'simulado' && $feNota['ambiente'] !== 'produccion'): ?>
                <br><strong style="color: #dc3545;">AMBIENTE DE PRUEBAS DE LA DIAN · SIN VALIDEZ FISCAL</strong>
            <?php endif; ?>
            <?php if ($feNota && $feNota['proveedor'] === 'simulado'): ?>
                <br><strong style="color: #dc3545;">DOCUMENTO SIMULADO · SIN VALIDEZ FISCAL (no fue transmitido a la DIAN)</strong>
            <?php endif; ?>
        </div>
        <div style="margin-top: 40px; font-size: 11px; text-align: center; color: #777;">
            Representación impresa de la nota crédito registrada en el sistema. El estado ante la DIAN es el que se indica arriba.
        </div>
    </div>
</body>
</html>
