<?php
/** Consentimiento informado para imprimir o guardar como PDF: consentimiento_pdf.php?id= */
session_start();
require_once 'config/auth.php';
protegerPagina(array_merge(['consentimientos.gestionar'], permisosVerHistoria()));
require_once 'config/db.php';
require_once 'config/consentimientos.php';

$c = consentimientoVisible($pdo, intval($_GET['id'] ?? 0));
if (!$c) {
    http_response_code(404);
    exit('No se encontró el consentimiento.');
}
$firmas = firmasConsentimiento($pdo, $c);
$numero = 'N.º ' . str_pad((string) $c['id'], 6, '0', STR_PAD_LEFT) . ($c['estado'] === 'anulado' ? ' · ANULADO' : '');
auditar($pdo, 'consentimiento', 'imprimir', (int) $c['id'], "Abrió el consentimiento de {$c['paciente']} para imprimir");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Consentimiento <?= (int) $c['id'] ?> - <?= e_imp($c['paciente']) ?></title>
    <?= cssImpresion() ?>
    <style>h2 { font-size: 14px; text-align: center; margin: 12px 0; } h3 { font-size: 12px; margin: 10px 0 2px; } p { margin: 4px 0; line-height: 1.45; overflow-wrap: anywhere; } .firmas td { border: 0; vertical-align: bottom; }</style>
</head>
<body>
    <div class="barra"><button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button></div>
    <div class="hoja">
        <?= encabezadoImpresionHtml((int) $c['clinica_id'], sedeImpresion($pdo, (int) $c['clinica_id'], (int) $c['centro_id']), 'CONSENTIMIENTO INFORMADO', $numero, $_SESSION['nombre'] ?? '') ?>
        <?= pacienteImpresionHtml(pacienteImpresion($pdo, (int) $c['paciente_id'], $c['creado'])) ?>
        <h2><?= e_imp($c['titulo']) ?></h2>
        <?= textoConsentimientoHtml($c['contenido']) ?>
        <?= firmasConsentimientoHtml($c, $firmas) ?>
    </div>
    <?= scriptImprimirHtml() ?>
</body>
</html>
