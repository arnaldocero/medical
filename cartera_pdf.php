<?php
/**
 * Impresos de la cartera: ?tipo=cuenta (cuenta de cobro), glosa (respuesta a la glosa o devolución),
 * estado (estado de cuenta de una EPS) y csv (toda la cartera con saldo, para Excel).
 */
session_start();
require_once 'config/auth.php';
protegerPagina('financiero.cartera');
require_once 'config/db.php';
require_once 'config/cartera.php';
require_once 'config/impresion.php';

$clinica = intval($_SESSION['clinica']);
$tipo = (string) ($_GET['tipo'] ?? '');
$id = intval($_GET['id'] ?? 0);
$celda = fn($t, $der = false) => '<td' . ($der ? ' class="der"' : '') . '>' . e_imp($t) . '</td>';

if ($tipo === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cartera_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // para que Excel lea las tildes
    $seguro = fn($t) => preg_match('/^[=+\-@\t\r]/', (string) $t) ? "'" . $t : $t;   // Excel no debe leerlo como fórmula
    fputcsv($out, ['EPS', 'Sede', 'Factura', 'Fecha factura', 'Paciente', 'Radicado', 'Fecha radicado', 'Días', 'Estado', 'Total factura', 'Vale para la EPS', 'Pagado', 'Saldo', 'En glosa'], ';', '"', '');
    foreach (facturasCartera($pdo, ['con_saldo' => true]) as $f) {
        $num = fn($v) => number_format($v, 2, ',', '');
        fputcsv($out, array_merge(array_map($seguro, [$f['eps'], $f['sede'], $f['numero_factura'], substr($f['fecha_emision'], 0, 10), $f['paciente'], $f['numero_radicado'], $f['fecha_radicacion']]),
            [$f['dias'], $f['estado_texto'], $num($f['total']), $num($f['neto']), $num($f['pagado']), $num($f['saldo']), $num($f['en_glosa'])]), ';', '"', '');
    }
    exit();
}

$eps = function (int $epsId) use ($pdo, $clinica) {
    $stmt = $pdo->prepare('SELECT nombre, nit, codigo_minsalud FROM eps WHERE id = ? AND clinica_id = ?');
    $stmt->execute([$epsId, $clinica]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
};
$bloqueEps = fn($e) => '<table><tr class="sec"><th colspan="3">Entidad responsable del pago</th></tr><tr><td><span class="lbl">Nombre:</span> ' . e_imp($e['nombre']) . '</td><td><span class="lbl">NIT:</span> '
    . e_imp($e['nit']) . '</td><td><span class="lbl">Código:</span> ' . e_imp($e['codigo_minsalud']) . '</td></tr></table>';
$firmas = '<table style="margin-top:45px"><tr><td style="border:0;width:45%"><div style="border-top:1px solid #111;padding-top:3px">Por el prestador<br>' . e_imp($_SESSION['nombre'] ?? '') . '</div></td><td style="border:0"></td>'
    . '<td style="border:0;width:45%"><div style="border-top:1px solid #111;padding-top:3px">Recibido por la entidad<br>Nombre, fecha y sello</div></td></tr></table>';

if ($tipo === 'cuenta') {
    $r = radicacionesCartera($pdo, 'r.id = ?', [$id])[0] ?? null;
    if (!$r) {
        die('Cuenta de cobro no encontrada.');
    }
    $sede = sedeImpresion($pdo, $clinica, (int) $r['centro_id']);
    $titulo = 'Cuenta de cobro N.º ' . $r['consecutivo'];
    $sub = $r['estado'] === 'anulada' ? 'ANULADA' : 'Relación de facturas radicadas';
    $stmt = $pdo->prepare('SELECT f.numero_factura, f.fecha_emision, f.total, f.valor_recaudo, f.cufe, rf.valor, u.nombre, pd.tipo_documento, pd.documento_identidad,
                                  (SELECT rg.cuv FROM rips_generados rg WHERE rg.factura_id = f.id AND rg.nota_id IS NULL AND rg.cuv IS NOT NULL ORDER BY rg.id DESC LIMIT 1) AS cuv
                           FROM radicacion_facturas rf INNER JOIN facturas f ON f.id = rf.factura_id INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                           LEFT JOIN pacientes_datos pd ON pd.usuario_id = u.id WHERE rf.radicacion_id = ? ORDER BY f.id');
    $stmt->execute([$id]);
    $cuerpo = $bloqueEps($eps((int) $r['eps_id']))
        . '<table><tr><td><span class="lbl">Fecha de la cuenta:</span> ' . fechaCorta($r['creada']) . '</td><td><span class="lbl">Número de radicado:</span> ' . e_imp($r['numero_radicado'] ?: '________________')
        . '</td><td><span class="lbl">Fecha de radicación:</span> ' . (fechaCorta($r['fecha_radicacion']) ?: '____/____/________') . '</td></tr></table>'
        . '<table><tr class="sec"><th>Factura</th><th>Fecha</th><th>Paciente</th><th>Documento</th><th class="der">Total</th><th class="der">Pagó el paciente</th><th class="der">A cobrar</th></tr>';
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $cuerpo .= '<tr><td>' . e_imp($f['numero_factura']) . ($f['cuv'] ? '<div class="nota" style="word-break:break-all;max-width:150px">CUV ' . e_imp($f['cuv']) . '</div>' : '') . '</td>' . $celda(fechaCorta($f['fecha_emision']))
            . $celda($f['nombre']) . $celda($f['tipo_documento'] . ' ' . $f['documento_identidad']) . $celda(pesosCartera($f['total']), true) . $celda(pesosCartera($f['valor_recaudo']), true) . $celda(pesosCartera($f['valor']), true) . '</tr>';
    }
    $cuerpo .= '<tr><td colspan="6"><b>Total: ' . $r['facturas'] . ' factura(s)</b></td><td class="der"><b>' . pesosCartera($r['valor']) . '</b></td></tr></table>'
        . ($r['observaciones'] ? '<p><span class="lbl">Observaciones:</span> ' . e_imp($r['observaciones']) . '</p>' : '') . $firmas;

} elseif ($tipo === 'glosa') {
    $g = glosasCartera($pdo, "g.id = ? AND g.estado <> 'anulada'", [$id])[0] ?? null;
    if (!$g || !$g['fecha_respuesta']) {
        die('La glosa no existe o todavía no tiene respuesta.');
    }
    $sede = sedeImpresion($pdo, $clinica, (int) $g['centro_id']);
    $titulo = $g['tipo'] === 'glosa' ? 'Respuesta a glosa' : 'Respuesta a devolución';
    $sub = 'Factura ' . $g['numero_factura'];
    $cuerpo = $bloqueEps($eps((int) $g['eps_id'])) . pacienteImpresionHtml(pacienteImpresion($pdo, (int) $g['paciente_id']) ?: ['nombre' => $g['paciente'], 'edad' => null])
        . '<table><tr><td><span class="lbl">Radicado de la factura:</span> ' . e_imp($g['numero_radicado']) . ' del ' . fechaCorta($g['fecha_radicacion']) . '</td><td><span class="lbl">'
        . ($g['tipo'] === 'glosa' ? 'Glosa' : 'Devolución') . ' recibida:</span> ' . fechaCorta($g['fecha_recepcion']) . ($g['numero_registro'] ? ' · N.º ' . e_imp($g['numero_registro']) : '')
        . '</td><td><span class="lbl">Fecha de la respuesta:</span> ' . fechaCorta($g['fecha_respuesta']) . '</td></tr></table>'
        . '<table><tr class="sec"><th style="width:32%">Objeción de la entidad</th><th>Respuesta del prestador</th><th class="der">Objetado</th><th class="der">Aceptado</th><th class="der">No aceptado</th></tr>';
    foreach (itemsGlosa($pdo, (int) $g['id']) as $i) {
        $cuerpo .= '<tr><td><b>' . e_imp($i['codigo']) . '</b> ' . e_imp($i['descripcion']) . ($i['nombre_servicio'] ? '<br>' . e_imp($i['codigo_cups'] . ' ' . $i['nombre_servicio']) : '')
            . ($i['detalle'] ? '<div class="nota">' . e_imp($i['detalle']) . '</div>' : '') . '</td><td><b>' . e_imp($i['codigo_respuesta']) . '</b> ' . e_imp($i['respuesta']) . '<br>' . nl2br(e_imp($i['justificacion'])) . '</td>'
            . $celda(pesosCartera($i['valor']), true) . $celda(pesosCartera($i['valor_aceptado']), true) . $celda(pesosCartera($i['valor'] - $i['valor_aceptado']), true) . '</tr>';
    }
    $cuerpo .= '<tr><td colspan="2"><b>Total</b></td><td class="der"><b>' . pesosCartera($g['valor']) . '</b></td><td class="der"><b>' . pesosCartera($g['aceptado']) . '</b></td><td class="der"><b>'
        . pesosCartera($g['valor'] - $g['aceptado']) . '</b></td></tr></table><p class="nota">Códigos del Anexo Técnico 3 de la Resolución 2284 de 2023. La entidad tiene hasta el '
        . fechaCorta(sumarDiasHabiles($g['fecha_respuesta'], PLAZO_EPS_DECIDE[$g['tipo']])) . ' para decidir (Ley 1438 de 2011, art. 57, y Resolución 2284 de 2023, art. 6).</p>' . $firmas;

} elseif ($tipo === 'estado') {
    $e = $eps($id);
    if (!$e) {
        die('EPS no encontrada.');
    }
    $sede = sedeImpresion($pdo, $clinica, sedeActual());
    $titulo = 'Estado de cuenta';
    $sub = 'Corte al ' . date('d/m/Y') . (sedeActual() === null ? ' · todas las sedes' : '');
    $filas = array_filter(facturasCartera($pdo, ['eps_id' => $id, 'con_saldo' => true]), fn($f) => $f['estado_radicacion'] === 'radicada');
    $cuerpo = $bloqueEps($e) . '<table><tr class="sec"><th>Factura</th><th>Fecha</th><th>Radicado</th><th class="der">Días</th><th class="der">Cobrado</th><th class="der">Pagado</th><th class="der">En glosa</th><th class="der">Saldo</th></tr>';
    foreach ($filas as $f) {
        $cuerpo .= '<tr>' . $celda($f['numero_factura']) . $celda(fechaCorta($f['fecha_emision'])) . $celda($f['numero_radicado'] . ' · ' . fechaCorta($f['fecha_radicacion'])) . $celda($f['dias'], true)
            . $celda(pesosCartera($f['neto']), true) . $celda(pesosCartera($f['pagado']), true) . $celda(pesosCartera($f['en_glosa']), true) . $celda(pesosCartera($f['saldo']), true) . '</tr>';
    }
    $suma = fn($k) => pesosCartera(array_sum(array_column($filas, $k)));
    $cuerpo .= $filas ? '<tr><td colspan="4"><b>Total: ' . count($filas) . ' factura(s)</b></td><td class="der"><b>' . $suma('neto') . '</b></td><td class="der"><b>' . $suma('pagado') . '</b></td><td class="der"><b>' . $suma('en_glosa')
        . '</b></td><td class="der"><b>' . $suma('saldo') . '</b></td></tr>' : '<tr><td colspan="8">No hay facturas radicadas con saldo.</td></tr>';
    $sinAplicar = array_sum(array_column(pagosCartera($pdo, 'p.eps_id = ? AND p.anulado = 0', [$id]), 'sin_aplicar'));
    $cuerpo .= '</table>' . ($sinAplicar > 0 ? '<p><span class="lbl">Pagos recibidos sin detalle de facturas:</span> ' . pesosCartera($sinAplicar) . '. Por favor envíe la relación de las facturas que pagó.</p>' : '')
        . '<p class="nota">Solo incluye facturas radicadas. Los días se cuentan desde la radicación.</p>' . $firmas;
} else {
    die('Impreso no válido.');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?= e_imp($titulo . ' ' . $sub) ?></title>
    <?= cssImpresion() ?>
    <style>.der { text-align: right; white-space: nowrap; } .enc .der { white-space: normal; }</style>
</head>
<body>
    <div class="barra"><button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button></div>
    <div class="hoja">
        <?= encabezadoImpresionHtml($clinica, $sede, $titulo, $sub, $_SESSION['nombre'] ?? '') ?>
        <?= $cuerpo ?>
    </div>
    <?= scriptImprimirHtml() ?>
</body>
</html>
