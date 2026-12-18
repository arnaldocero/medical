<?php
/**
 * Cartera de EPS (cartera.php). Las consultas van por GET; todo lo que guarda, por POST (con CSRF).
 *  resumen, facturas, factura, por_radicar, radicaciones, glosas, glosa, pagos, pago
 *  crear_radicacion, registrar_radicado, anular_radicacion
 *  registrar_glosa, responder_glosa, decidir_glosa, conciliar_glosa, anular_glosa
 *  registrar_pago, aplicar_pago, anular_pago
 */
session_start();
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('financiero.cartera');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/cartera.php';
header('Content-Type: application/json; charset=utf-8');

const CONSULTAS_CARTERA = ['resumen', 'facturas', 'factura', 'por_radicar', 'radicaciones', 'glosas', 'glosa', 'pagos', 'pago'];

$clinica = intval($_SESSION['clinica']);
$yo = intval($_SESSION['id']);
$esPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = (string) ($esPost ? ($_POST['action'] ?? '') : ($_GET['action'] ?? ''));

function responderCartera(array $d): void
{
    echo json_encode(['status' => 'success'] + $d, JSON_UNESCAPED_UNICODE);
    exit();
}

function textoPost(string $campo, int $max): string
{
    $v = $_POST[$campo] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function listaPost(string $campo): array
{
    return is_array($_POST[$campo] ?? null) ? $_POST[$campo] : [];
}

function motivoPost(): string
{
    $motivo = textoPost('motivo', 300);
    if (mb_strlen($motivo) < 5) {
        throw new Exception('Escriba el motivo (mínimo 5 caracteres).');
    }
    return $motivo;
}

/** Fecha Y-m-d válida, no futura y no anterior a $min. */
function fechaPost(string $campo, string $nombre, ?string $min = null, string $queMin = ''): string
{
    $valor = textoPost($campo, 10);
    $f = DateTime::createFromFormat('!Y-m-d', $valor);
    if (!$f || $f->format('Y-m-d') !== $valor) {
        throw new Exception("Indique la $nombre.");
    }
    if ($valor > date('Y-m-d')) {
        throw new Exception("La $nombre no puede ser futura.");
    }
    if ($min && $valor < substr($min, 0, 10)) {
        throw new Exception("La $nombre no puede ser anterior a $queMin (" . fechaCorta($min) . ').');
    }
    return $valor;
}

function dineroCartera($v): float
{
    $v = is_numeric($v) ? round((float) $v, 2) : 0.0;
    if ($v < 0) {
        throw new Exception('Los valores no pueden ser negativos.');
    }
    return $v;
}

/** Glosa visible y bloqueada, en uno de los estados indicados. Dentro de una transacción. */
function glosaParaCambiar(PDO $pdo, array $estados, string $siNo): array
{
    $id = intval($_POST['id'] ?? 0);
    $pdo->prepare('SELECT id FROM glosas WHERE id = ? FOR UPDATE')->execute([$id]);
    $g = glosasCartera($pdo, 'g.id = ?', [$id])[0] ?? null;
    if (!$g) {
        throw new Exception('Glosa no encontrada.');
    }
    if (!in_array($g['estado'], $estados, true)) {
        throw new Exception($siNo);
    }
    return $g;
}

/** Cuenta de cobro visible, bloqueada, vigente y sin glosas. Dentro de una transacción. */
function radicacionParaCambiar(PDO $pdo): array
{
    $id = intval($_POST['id'] ?? 0);
    $pdo->prepare('SELECT id FROM radicaciones WHERE id = ? FOR UPDATE')->execute([$id]);
    $r = radicacionesCartera($pdo, 'r.id = ?', [$id])[0] ?? null;
    if (!$r || $r['estado'] === 'anulada') {
        throw new Exception('Cuenta de cobro no encontrada o ya anulada.');
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM glosas WHERE radicacion_id = ? AND estado <> 'anulada'");
    $stmt->execute([$id]);
    if ($stmt->fetchColumn()) {
        throw new Exception('Esta cuenta ya tiene devoluciones o glosas registradas: no se puede cambiar ni anular.');
    }
    return $r;
}

/** Pago visible y bloqueado. Dentro de una transacción. */
function pagoParaCambiar(PDO $pdo): array
{
    $id = intval($_POST['id'] ?? 0);
    $pdo->prepare('SELECT id FROM pagos_eps WHERE id = ? FOR UPDATE')->execute([$id]);
    $p = pagosCartera($pdo, 'p.id = ?', [$id])[0] ?? null;
    if (!$p || $p['anulado']) {
        throw new Exception('Pago no encontrado o ya anulado.');
    }
    return $p;
}

/** Guarda a qué facturas se aplica un pago ($_POST['facturas'][id] = valor). Devuelve [factura => valor]. */
function aplicarPagoFacturas(PDO $pdo, int $pagoId, int $epsId, float $disponible): array
{
    $aplicar = array_filter(array_map('dineroCartera', listaPost('facturas')));
    $total = round(array_sum($aplicar), 2);
    if ($total > $disponible) {
        throw new Exception('Está aplicando ' . pesosCartera($total) . ' y el pago solo tiene ' . pesosCartera($disponible) . ' disponibles.');
    }
    $facturas = bloquearFacturasCartera($pdo, array_keys($aplicar));
    $stmt = $pdo->prepare('INSERT INTO pagos_eps_facturas (pago_id, factura_id, valor) VALUES (?, ?, ?)');
    $hecho = [];
    foreach ($aplicar as $id => $valor) {
        $f = $facturas[$id] ?? null;
        if (!$f || intval($f['eps_id']) !== $epsId) {
            throw new Exception('Una de las facturas no es de esa EPS o no está en su sede de trabajo.');
        }
        if ($f['estado_radicacion'] !== 'radicada') {
            throw new Exception("La factura {$f['numero_factura']} no está radicada. Registre primero el radicado.");
        }
        if ($valor > $f['saldo']) {
            throw new Exception("La factura {$f['numero_factura']} solo debe " . pesosCartera(max(0, $f['saldo'])) . '.');
        }
        $stmt->execute([$pagoId, $id, $valor]);
        $hecho[$f['numero_factura']] = $valor;
    }
    return $hecho;
}

try {
    if (in_array($action, CONSULTAS_CARTERA, true) === $esPost) {
        throw new Exception('Acción no válida.');
    }
    if ($esPost) {
        $pdo->beginTransaction();
    }
    switch ($action) {

        case 'resumen':
            $facturas = facturasCartera($pdo, ['con_saldo' => true]);
            $pronto = sumarDiasHabiles(date('Y-m-d'), 5);
            $porRadicar = array_filter($facturas, fn($f) => $f['limite'] !== null);
            $glosas = glosasCartera($pdo, "g.estado <> 'anulada'");
            $mias = array_filter($glosas, fn($g) => $g['turno'] === 'clinica');
            responderCartera(['eps' => resumenCartera($pdo, $facturas), 'avisos' => [
                'radicar_vencidas' => count(array_filter($porRadicar, fn($f) => $f['limite_vencido'])),
                'radicar_pronto'   => count(array_filter($porRadicar, fn($f) => !$f['limite_vencido'] && $f['limite'] <= $pronto)),
                'glosas_vencidas'  => count(array_filter($mias, fn($g) => $g['faltan'] < 0)),
                'glosas_pronto'    => count(array_filter($mias, fn($g) => $g['faltan'] >= 0 && $g['faltan'] <= DIAS_AVISO_GLOSA)),
                'eps_vencidas'     => count(array_filter($glosas, fn($g) => $g['turno'] === 'eps' && $g['faltan'] < 0)),
                'sin_nota'         => count(array_filter($glosas, fn($g) => $g['falta_nota'] > 0)),
            ]]);

        case 'facturas':
            $tope = 500;
            $filas = facturasCartera($pdo, ['eps_id' => intval($_GET['eps_id'] ?? 0), 'texto' => trim((string) ($_GET['texto'] ?? '')), 'con_saldo' => empty($_GET['todas'])], $tope + 1);
            responderCartera(['data' => array_slice($filas, 0, $tope), 'hay_mas' => count($filas) > $tope]);

        case 'factura':
            $f = facturasCartera($pdo, ['ids' => [$_GET['id'] ?? 0]])[0] ?? null;
            if (!$f) {
                throw new Exception('Factura no encontrada.');
            }
            $stmt = $pdo->prepare('SELECT pf.valor, p.fecha, p.referencia FROM pagos_eps_facturas pf INNER JOIN pagos_eps p ON p.id = pf.pago_id AND p.anulado = 0
                                   WHERE pf.factura_id = ? ORDER BY p.fecha, p.id');
            $stmt->execute([$f['id']]);
            $pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt = $pdo->prepare('SELECT numero_nota, total, DATE(fecha_emision) AS fecha FROM notas_credito WHERE factura_id = ? ORDER BY id');
            $stmt->execute([$f['id']]);
            responderCartera(['factura' => $f, 'lineas' => lineasFacturaCartera($pdo, (int) $f['id']), 'pagos' => $pagos, 'notas' => $stmt->fetchAll(PDO::FETCH_ASSOC),
                'glosas' => glosasCartera($pdo, "g.factura_id = ? AND g.estado <> 'anulada'", [$f['id']])]);

        case 'por_radicar':
            $filas = facturasCartera($pdo, ['eps_id' => intval($_GET['eps_id'] ?? 0) ?: -1, 'sin_radicar' => true]);
            if ($filas) {
                $ids = implode(',', array_map('intval', array_column($filas, 'id')));
                $cuv = $pdo->query("SELECT DISTINCT factura_id FROM rips_generados WHERE nota_id IS NULL AND cuv IS NOT NULL AND factura_id IN ($ids)")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($filas as $k => $f) {
                    $filas[$k]['cuv'] = in_array($f['id'], $cuv);
                }
            }
            responderCartera(['data' => $filas]);

        case 'radicaciones':
            responderCartera(['data' => radicacionesCartera($pdo)]);

        case 'glosas':
            $todas = glosasCartera($pdo, "g.estado <> 'anulada'");
            // "Abiertas" incluye las cerradas a las que les falta la nota crédito
            $cual = $_GET['cual'] ?? 'abiertas';
            responderCartera(['data' => array_values(array_filter($todas, fn($g) => $cual === 'todas' || ($g['turno'] || $g['falta_nota'] > 0)))]);

        case 'glosa':
            $g = glosasCartera($pdo, 'g.id = ?', [intval($_GET['id'] ?? 0)])[0] ?? null;
            if (!$g) {
                throw new Exception('Glosa no encontrada.');
            }
            responderCartera(['glosa' => $g, 'items' => itemsGlosa($pdo, (int) $g['id'])]);

        case 'pagos':
            responderCartera(['data' => pagosCartera($pdo)]);

        case 'pago':
            $p = pagosCartera($pdo, 'p.id = ?', [intval($_GET['id'] ?? 0)])[0] ?? null;
            if (!$p) {
                throw new Exception('Pago no encontrado.');
            }
            $stmt = $pdo->prepare('SELECT f.numero_factura, u.nombre AS paciente, pf.valor FROM pagos_eps_facturas pf INNER JOIN facturas f ON f.id = pf.factura_id
                                   INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id WHERE pf.pago_id = ? AND ' . sqlEnSedes('f.centro_id') . ' ORDER BY pf.id');
            $stmt->execute([$p['id']]);
            responderCartera(['pago' => $p, 'facturas' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

        /* ---------------------------------------------------------- Radicación */

        case 'crear_radicacion':
            $centro = sedeParaRegistrarAJAX();
            $epsId = intval($_POST['eps_id'] ?? 0);
            $ids = array_unique(array_filter(array_map('intval', listaPost('facturas'))));
            if (!$ids) {
                throw new Exception('Elija al menos una factura.');
            }
            $pdo->prepare('SELECT id FROM centros_medicos WHERE id = ? FOR UPDATE')->execute([$centro]);   // consecutivo sin repetir
            $facturas = bloquearFacturasCartera($pdo, $ids);
            foreach ($ids as $id) {
                $f = $facturas[$id] ?? null;
                if (!$f || intval($f['eps_id']) !== $epsId || intval($f['centro_id']) !== $centro) {
                    throw new Exception('Una de las facturas no es de esa EPS o de su sede de trabajo.');
                }
                if ($f['radicacion_id'] || $f['neto'] <= 0) {
                    throw new Exception("La factura {$f['numero_factura']} ya está en otra cuenta o no tiene valor por cobrar. Actualice la lista.");
                }
            }
            $radicado = textoPost('numero_radicado', 60);
            $fecha = $radicado !== '' ? fechaPost('fecha_radicacion', 'fecha de radicación', max(array_column($facturas, 'fecha_emision')), 'la última factura') : null;
            $stmt = $pdo->prepare('SELECT COALESCE(MAX(consecutivo), 0) + 1 FROM radicaciones WHERE centro_id = ?');
            $stmt->execute([$centro]);
            $n = (int) $stmt->fetchColumn();
            $pdo->prepare('INSERT INTO radicaciones (clinica_id, centro_id, eps_id, consecutivo, estado, numero_radicado, fecha_radicacion, observaciones, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$clinica, $centro, $epsId, $n, $fecha ? 'radicada' : 'preparada', $radicado ?: null, $fecha, textoPost('observaciones', 500) ?: null, $yo]);
            $id = (int) $pdo->lastInsertId();
            $stmt = $pdo->prepare('INSERT INTO radicacion_facturas (radicacion_id, factura_id, valor) VALUES (?, ?, ?)');
            foreach ($facturas as $f) {
                $stmt->execute([$id, $f['id'], $f['neto']]);
            }
            $pdo->commit();
            $total = array_sum(array_column($facturas, 'neto'));
            auditar($pdo, 'cartera', 'radicar', $id, "Creó la cuenta de cobro $n con " . count($facturas) . ' factura(s) por ' . pesosCartera($total), null,
                ['facturas' => array_column($facturas, 'numero_factura'), 'total' => $total, 'numero_radicado' => $radicado, 'fecha_radicacion' => $fecha]);
            responderCartera(['id' => $id, 'message' => "Cuenta de cobro $n: " . count($facturas) . ' factura(s) por ' . pesosCartera($total) . '.'
                . ($fecha ? '' : ' Cuando la EPS la reciba, registre el número de radicado: desde esa fecha corren los plazos.')]);

        case 'registrar_radicado':
            $r = radicacionParaCambiar($pdo);
            $numero = textoPost('numero_radicado', 60);
            if ($numero === '') {
                throw new Exception('Escriba el número de radicado que dio la EPS.');
            }
            $stmt = $pdo->prepare('SELECT MAX(f.fecha_emision) FROM radicacion_facturas rf INNER JOIN facturas f ON f.id = rf.factura_id WHERE rf.radicacion_id = ?');
            $stmt->execute([$r['id']]);
            $fecha = fechaPost('fecha_radicacion', 'fecha de radicación', $stmt->fetchColumn(), 'la última factura');
            $pdo->prepare("UPDATE radicaciones SET estado = 'radicada', numero_radicado = ?, fecha_radicacion = ? WHERE id = ?")->execute([$numero, $fecha, $r['id']]);
            $pdo->commit();
            auditar($pdo, 'cartera', 'radicado', (int) $r['id'], "Registró el radicado $numero de la cuenta de cobro {$r['consecutivo']}",
                ['numero' => $r['numero_radicado'], 'fecha' => $r['fecha_radicacion']], ['numero' => $numero, 'fecha' => $fecha]);
            responderCartera(['message' => 'Radicado guardado. La EPS tiene hasta el ' . fechaCorta(sumarDiasHabiles($fecha, PLAZO_EPS_OBJETA['glosa'])) . ' para glosar.']);

        case 'anular_radicacion':
            $r = radicacionParaCambiar($pdo);
            $motivo = motivoPost();
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM radicacion_facturas rf INNER JOIN pagos_eps_facturas pf ON pf.factura_id = rf.factura_id
                                   INNER JOIN pagos_eps p ON p.id = pf.pago_id AND p.anulado = 0 WHERE rf.radicacion_id = ?');
            $stmt->execute([$r['id']]);
            if ($stmt->fetchColumn()) {
                throw new Exception('Alguna de sus facturas ya tiene pagos: anule primero el pago.');
            }
            $pdo->prepare("UPDATE radicaciones SET estado = 'anulada', observaciones = ? WHERE id = ?")->execute([mb_substr(trim("Anulada: $motivo. {$r['observaciones']}"), 0, 500), $r['id']]);
            $pdo->prepare('UPDATE radicacion_facturas SET activa = NULL WHERE radicacion_id = ?')->execute([$r['id']]);
            $pdo->commit();
            auditar($pdo, 'cartera', 'anular_radicacion', (int) $r['id'], "Anuló la cuenta de cobro {$r['consecutivo']}: $motivo", ['estado' => $r['estado'], 'radicado' => $r['numero_radicado']], ['estado' => 'anulada']);
            responderCartera(['message' => "Cuenta {$r['consecutivo']} anulada. Sus facturas vuelven a quedar por radicar."]);

        /* ---------------------------------------------------------- Glosas */

        case 'registrar_glosa':
            $tipo = ($_POST['tipo'] ?? '') === 'devolucion' ? 'devolucion' : 'glosa';
            $que = $tipo === 'glosa' ? 'glosa' : 'devolución';
            $facturaId = intval($_POST['factura_id'] ?? 0);
            $f = bloquearFacturasCartera($pdo, [$facturaId])[$facturaId] ?? null;
            if (!$f) {
                throw new Exception('Factura no encontrada.');
            }
            if ($f['estado_radicacion'] !== 'radicada') {
                throw new Exception('Primero registre el radicado de la factura: de esa fecha dependen los plazos.');
            }
            $fecha = fechaPost('fecha_recepcion', 'fecha en que la recibió', $f['fecha_radicacion'], 'la radicación');
            $previas = glosasCartera($pdo, "g.factura_id = ? AND g.estado <> 'anulada'", [$facturaId]);
            $abiertas = array_filter($previas, fn($g) => $g['turno'] !== null);
            $items = [];   // [línea, código, valor, detalle]
            if ($tipo === 'devolucion') {
                $codigo = textoPost('codigo_devolucion', 6);
                if (!isset(DEVOLUCION_CODIGOS[$codigo])) {
                    throw new Exception('Elija la causa de la devolución.');
                }
                if (in_array('devolucion', array_column($previas, 'tipo'), true)) {
                    throw new Exception('La EPS solo puede devolver una factura una vez (Resolución 2284 de 2023, art. 6) y esta ya tiene una devolución.');
                }
                if ($abiertas) {
                    throw new Exception('La factura tiene una glosa abierta. Ciérrela antes de registrar una devolución.');
                }
                if ($f['saldo'] <= 0) {
                    throw new Exception('La factura no tiene saldo.');
                }
                $items[] = [null, $codigo, $f['saldo'], textoPost('detalle_devolucion', 1000)];
            } else {
                if (in_array('devolucion', array_column($abiertas, 'tipo'), true)) {
                    throw new Exception('La factura tiene una devolución abierta. Ciérrela antes de registrar una glosa.');
                }
                $lineas = array_column(lineasFacturaCartera($pdo, $facturaId), null, 'id');
                $porLinea = [];
                foreach (listaPost('items') as $i) {
                    $codigo = (string) ($i['codigo'] ?? '');
                    $linea = $lineas[intval($i['linea'] ?? 0)] ?? null;
                    $valor = dineroCartera($i['valor'] ?? 0);
                    if (!isset(GLOSA_CODIGOS[$codigo]) || !$linea) {
                        throw new Exception('Cada glosa necesita el servicio y el código.');
                    }
                    $soloDatos = strncmp($codigo, 'SO61', 4) === 0;   // calidad del RIPS: no afecta el valor
                    if ($soloDatos ? $valor != 0 : $valor <= 0) {
                        throw new Exception($soloDatos ? "La glosa $codigo es por datos del RIPS y no afecta el valor: regístrela en 0." : "Escriba el valor glosado con $codigo.");
                    }
                    $porLinea[$linea['id']] = round(($porLinea[$linea['id']] ?? 0) + $valor, 2);
                    if ($porLinea[$linea['id']] > (float) $linea['disponible']) {
                        throw new Exception("De {$linea['nombre_servicio']} solo se pueden glosar " . pesosCartera($linea['disponible']) . '.');
                    }
                    $items[] = [$linea['id'], $codigo, $valor, mb_substr(trim((string) ($i['detalle'] ?? '')), 0, 1000)];
                }
                if (!$items) {
                    throw new Exception('Agregue al menos una glosa.');
                }
                $maximo = max(0, round($f['saldo'] - $f['en_glosa'] - $f['por_acreditar'], 2));
                if (round(array_sum($porLinea), 2) > $maximo) {
                    throw new Exception('Lo glosado supera lo que la EPS debe de esta factura (' . pesosCartera($maximo) . ').');
                }
            }
            $pdo->prepare('INSERT INTO glosas (clinica_id, factura_id, radicacion_id, tipo, numero_registro, fecha_recepcion, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$clinica, $facturaId, $f['radicacion_id'], $tipo, textoPost('numero_registro', 60) ?: null, $fecha, $yo]);
            $glosaId = (int) $pdo->lastInsertId();
            $stmt = $pdo->prepare('INSERT INTO glosa_items (glosa_id, factura_detalle_id, codigo, valor, detalle) VALUES (?, ?, ?, ?, ?)');
            foreach ($items as $i) {
                $stmt->execute([$glosaId, $i[0], $i[1], $i[2], $i[3] ?: null]);
            }
            $pdo->commit();
            $g = glosasCartera($pdo, 'g.id = ?', [$glosaId])[0];
            auditar($pdo, 'cartera', 'registrar_glosa', $glosaId, "Registró una $que de " . pesosCartera($g['valor']) . " a la factura {$f['numero_factura']}", null,
                ['tipo' => $tipo, 'fecha' => $fecha, 'items' => array_map(fn($i) => ['codigo' => $i[1], 'valor' => $i[2]], $items)]);
            $mensaje = ucfirst($que) . ' registrada. Tiene hasta el ' . fechaCorta($g['limite']) . ' para responder.';
            if ($g['extemporanea']) {
                $mensaje .= ' La EPS la envió fuera de plazo: puede responderla como extemporánea.';
            } elseif ($tipo === 'glosa' && in_array('glosa', array_column($previas, 'tipo'), true)) {
                $mensaje .= ' Esta factura ya había sido glosada: la EPS solo puede glosarla de nuevo por hechos nuevos (Ley 1438 de 2011, art. 57).';
            }
            responderCartera(['id' => $glosaId, 'message' => $mensaje]);

        case 'responder_glosa':
            $g = glosaParaCambiar($pdo, ['pendiente', 'respondida'], 'Esta glosa ya está decidida: la respuesta no se puede cambiar.');
            if ($g['acreditado'] > 0) {
                throw new Exception('Ya se emitió una nota crédito por esta glosa: la respuesta no se puede cambiar.');
            }
            $fecha = fechaPost('fecha', 'fecha de la respuesta', $g['fecha_recepcion'], 'la fecha en que la recibió');
            $respuestas = listaPost('items');
            $stmt = $pdo->prepare('UPDATE glosa_items SET codigo_respuesta = ?, valor_aceptado = ?, justificacion = ? WHERE id = ?');
            $aceptado = 0.0;
            $detalle = [];
            foreach (itemsGlosa($pdo, (int) $g['id']) as $i) {
                $r = (array) ($respuestas[$i['id']] ?? []);
                $codigo = (string) ($r['codigo'] ?? '');
                [, $para, $acepta] = GLOSA_RESPUESTAS[$codigo] ?? [null, null, null];
                if ($para !== $g['tipo']) {
                    throw new Exception("Elija la respuesta para {$i['codigo']}.");
                }
                if (in_array($codigo, ['RE9501', 'RE9502'], true) && !$g['extemporanea']) {
                    throw new Exception('No es extemporánea: la EPS tenía hasta el ' . fechaCorta($g['fin_objecion']) . '.');
                }
                $valor = $acepta === 'todo' ? $i['valor'] : ($acepta === 'parte' ? dineroCartera($r['valor'] ?? 0) : 0.0);
                if ($acepta === 'parte' && ($valor <= 0 || $valor >= $i['valor'])) {
                    throw new Exception("En {$i['codigo']}, lo aceptado en parte debe ser mayor que 0 y menor que " . pesosCartera($i['valor']) . '.');
                }
                $just = mb_substr(trim((string) ($r['justificacion'] ?? '')), 0, 2000);
                if ($acepta !== 'todo' && mb_strlen($just) < 10) {
                    throw new Exception("Escriba la justificación de {$i['codigo']} (mínimo 10 caracteres).");
                }
                $stmt->execute([$codigo, $valor, $just ?: null, $i['id']]);
                $aceptado += $valor;
                $detalle[] = ['codigo' => $i['codigo'], 'respuesta' => $codigo, 'aceptado' => $valor];
            }
            $todaAceptada = $g['valor'] > 0 && round($g['valor'] - $aceptado, 2) <= 0;
            $pdo->prepare('UPDATE glosas SET estado = ?, fecha_respuesta = ? WHERE id = ?')->execute([$todaAceptada ? 'cerrada' : 'respondida', $fecha, $g['id']]);
            $pdo->commit();
            auditar($pdo, 'cartera', 'responder_glosa', (int) $g['id'], "Respondió la glosa {$g['id']} de la factura {$g['numero_factura']}; aceptó " . pesosCartera($aceptado),
                ['estado' => $g['estado']], ['fecha' => $fecha, 'items' => $detalle]);
            responderCartera(['message' => 'Respuesta guardada.'
                . ($fecha > sumarDiasHabiles($g['fecha_recepcion'], PLAZO_RESPUESTA[$g['tipo']]) ? ' Está fuera de plazo: la EPS puede darla por aceptada.' : '')
                . ($aceptado > 0 ? ' Aceptó ' . pesosCartera($aceptado) . ': emita la nota crédito.' : '')
                . ($todaAceptada ? '' : ' La EPS tiene hasta el ' . fechaCorta(sumarDiasHabiles($fecha, PLAZO_EPS_DECIDE[$g['tipo']])) . ' para decidir.')]);

        case 'decidir_glosa':
            $g = glosaParaCambiar($pdo, ['respondida'], 'Esta glosa no está esperando la decisión de la EPS.');
            $fecha = fechaPost('fecha', 'fecha de la decisión', $g['fecha_respuesta'], 'la respuesta');
            $levanta = listaPost('items');
            $stmt = $pdo->prepare('UPDATE glosa_items SET valor_levantado = ? WHERE id = ?');
            $queda = 0.0;
            foreach (itemsGlosa($pdo, (int) $g['id']) as $i) {
                $valor = dineroCartera($levanta[$i['id']] ?? 0);
                if ($valor > $i['discusion']) {
                    throw new Exception("En {$i['codigo']} la EPS no puede levantar más de " . pesosCartera($i['discusion']) . '.');
                }
                $stmt->execute([$valor, $i['id']]);
                $queda = round($queda + $i['discusion'] - $valor, 2);
            }
            $pdo->prepare('UPDATE glosas SET estado = ?, fecha_decision = ? WHERE id = ?')->execute([$queda > 0 ? 'ratificada' : 'cerrada', $fecha, $g['id']]);
            $pdo->commit();
            auditar($pdo, 'cartera', 'decidir_glosa', (int) $g['id'], "Registró la decisión de la EPS sobre la glosa {$g['id']} de la factura {$g['numero_factura']}", null,
                ['fecha' => $fecha, 'levantado' => round($g['discusion'] - $queda, 2), 'queda_en_firme' => $queda]);
            responderCartera(['message' => $queda > 0
                ? 'La EPS mantiene ' . pesosCartera($queda) . '. Tiene hasta el ' . fechaCorta(sumarDiasHabiles($fecha, PLAZO_SUBSANAR)) . ' para subsanar; registre el resultado con Conciliar.'
                : 'La EPS levantó toda la glosa. Debe pagar ese valor a más tardar el ' . fechaCorta(sumarDiasHabiles($fecha, 5)) . '.']);

        case 'conciliar_glosa':
            $g = glosaParaCambiar($pdo, ['ratificada'], 'Esta glosa no está para conciliar.');
            $fecha = fechaPost('fecha', 'fecha del acuerdo', $g['fecha_decision'], 'la decisión de la EPS');
            $acta = textoPost('acta', 500);
            if (mb_strlen($acta) < 5) {
                throw new Exception('Escriba el número del acta o cómo se llegó al acuerdo.');
            }
            $acepta = listaPost('items');
            $stmt = $pdo->prepare('UPDATE glosa_items SET valor_conciliado = ? WHERE id = ?');
            $total = 0.0;
            foreach (itemsGlosa($pdo, (int) $g['id']) as $i) {
                $valor = dineroCartera($acepta[$i['id']] ?? 0);
                if ($valor > $i['discusion']) {
                    throw new Exception("En {$i['codigo']} no puede aceptar más de " . pesosCartera($i['discusion']) . '.');
                }
                $stmt->execute([$valor, $i['id']]);
                $total = round($total + $valor, 2);
            }
            $pdo->prepare("UPDATE glosas SET estado = 'cerrada', fecha_conciliacion = ?, acta_conciliacion = ? WHERE id = ?")->execute([$fecha, $acta, $g['id']]);
            $pdo->commit();
            auditar($pdo, 'cartera', 'conciliar_glosa', (int) $g['id'], "Cerró la glosa {$g['id']} de la factura {$g['numero_factura']}; la clínica aceptó " . pesosCartera($total), null,
                ['fecha' => $fecha, 'acta' => $acta, 'aceptado' => $total, 'paga_eps' => round($g['discusion'] - $total, 2)]);
            responderCartera(['message' => 'Glosa cerrada. La EPS paga ' . pesosCartera($g['discusion'] - $total)
                . ($total > 0 ? ' y la clínica acepta ' . pesosCartera($total) . ': emita la nota crédito.' : '.')]);

        case 'anular_glosa':
            $g = glosaParaCambiar($pdo, ['pendiente'], 'Ya fue respondida: no se puede anular.');
            $motivo = motivoPost();
            $pdo->prepare("UPDATE glosas SET estado = 'anulada' WHERE id = ?")->execute([$g['id']]);
            $pdo->commit();
            auditar($pdo, 'cartera', 'anular_glosa', (int) $g['id'], "Anuló la glosa {$g['id']} de la factura {$g['numero_factura']}: $motivo", ['valor' => $g['valor']], ['estado' => 'anulada']);
            responderCartera(['message' => 'Registro anulado.']);

        /* ---------------------------------------------------------- Pagos */

        case 'registrar_pago':
            $epsId = intval($_POST['eps_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT nombre FROM eps WHERE id = ? AND clinica_id = ? FOR UPDATE');   // evita registrar el mismo pago dos veces a la vez
            $stmt->execute([$epsId, $clinica]);
            $eps = $stmt->fetchColumn();
            if (!$eps) {
                throw new Exception('Elija la EPS.');
            }
            $fecha = fechaPost('fecha', 'fecha del pago');
            $valor = dineroCartera($_POST['valor'] ?? 0);
            $ret = dineroCartera($_POST['retenciones'] ?? 0);
            $ref = textoPost('referencia', 80);
            if ($valor <= 0) {
                throw new Exception('Escriba el valor que entró al banco.');
            }
            if ($ref === '') {
                throw new Exception('Escriba la referencia o el número del comprobante.');
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM pagos_eps WHERE clinica_id = ? AND eps_id = ? AND referencia = ? AND fecha = ? AND valor = ? AND anulado = 0');
            $stmt->execute([$clinica, $epsId, $ref, $fecha, $valor]);
            if ($stmt->fetchColumn()) {
                throw new Exception('Ese pago ya está registrado (misma EPS, fecha, referencia y valor).');
            }
            $pdo->prepare('INSERT INTO pagos_eps (clinica_id, centro_id, eps_id, fecha, valor, retenciones, referencia, observaciones, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$clinica, sedeActual(), $epsId, $fecha, $valor, $ret, $ref, textoPost('observaciones', 500) ?: null, $yo]);
            $id = (int) $pdo->lastInsertId();
            $aplicado = aplicarPagoFacturas($pdo, $id, $epsId, round($valor + $ret, 2));
            $pdo->commit();
            auditar($pdo, 'cartera', 'registrar_pago', $id, "Registró un pago de $eps por " . pesosCartera($valor) . " (ref. $ref)", null,
                ['valor' => $valor, 'retenciones' => $ret, 'fecha' => $fecha, 'aplicado' => $aplicado]);
            $resto = round($valor + $ret - array_sum($aplicado), 2);
            responderCartera(['id' => $id, 'message' => 'Pago registrado.' . ($resto > 0 ? ' Quedan ' . pesosCartera($resto) . ' sin aplicar a facturas.' : '')]);

        case 'aplicar_pago':
            $p = pagoParaCambiar($pdo);
            $aplicado = aplicarPagoFacturas($pdo, (int) $p['id'], (int) $p['eps_id'], $p['sin_aplicar']);
            if (!$aplicado) {
                throw new Exception('Escriba cuánto aplica a cada factura.');
            }
            $pdo->commit();
            $total = pesosCartera(array_sum($aplicado));
            auditar($pdo, 'cartera', 'aplicar_pago', (int) $p['id'], "Aplicó $total del pago {$p['referencia']}", null, ['aplicado' => $aplicado]);
            responderCartera(['message' => "Se aplicaron $total."]);

        case 'anular_pago':
            $p = pagoParaCambiar($pdo);
            $motivo = motivoPost();
            $pdo->prepare('UPDATE pagos_eps SET anulado = 1, motivo_anulacion = ? WHERE id = ?')->execute([$motivo, $p['id']]);
            $pdo->commit();
            auditar($pdo, 'cartera', 'anular_pago', (int) $p['id'], "Anuló el pago {$p['referencia']} de {$p['eps']} por " . pesosCartera($p['valor']) . ": $motivo",
                ['valor' => $p['valor'], 'aplicado' => $p['aplicado']], ['anulado' => 1]);
            responderCartera(['message' => 'Pago anulado. Las facturas recuperan su saldo.']);

        default:
            throw new Exception('Acción no válida.');
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)], JSON_UNESCAPED_UNICODE);
}
