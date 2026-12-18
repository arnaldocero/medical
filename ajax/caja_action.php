<?php
/**
 * Arqueo de caja: abrir, registrar entradas o salidas de efectivo, cerrar (contando el dinero), detalle y lista.
 */
ini_set('display_errors', 0);
session_start();
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/caja.php';
requerirPermisoAJAX(array_merge(PERMISOS_USAR_CAJA, ['caja.supervisar', 'medico.panel']));
require_once '../config/db.php';
header('Content-Type: application/json; charset=utf-8');

function responderCaja(string $status, string $message, array $extra = []): void
{
    echo json_encode(['status' => $status, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    exit();
}

/**
 * Valor en pesos del formulario: null si viene vacío o no es un número. Negativo solo se acepta en tarjeta y transferencia
 * (cuando se devolvió por ese medio más de lo que se cobró).
 */
function valorCaja(string $campo, bool $negativo = false): ?float
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    return is_numeric($v) && ($negativo || $v >= 0) && abs($v) < 1e10 ? round((float) $v, 2) : null;
}

try {
    if (!cajaActiva()) {
        responderCaja('error', 'Su clínica no tiene activo el arqueo de caja.');
    }
    $action = $_REQUEST['action'] ?? '';
    $yo = intval($_SESSION['id']);

    if (in_array($action, ['abrir', 'movimiento', 'cerrar'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        responderCaja('error', 'Petición no válida.');
    }

    // ------------------------------------------------------------ Abrir
    if ($action === 'abrir') {
        if (!puedeUsarCaja()) {
            responderCaja('error', 'Su usuario no recibe dinero: no necesita abrir caja.');
        }
        $centro = sedeParaRegistrarAJAX();
        $base = valorCaja('base');
        if ($base === null) {
            responderCaja('warning', 'Escriba la base en efectivo con la que empieza (0 si no tiene).');
        }
        try {
            $pdo->prepare('INSERT INTO cajas (clinica_id, centro_id, usuario_id, base) VALUES (?, ?, ?, ?)')->execute([intval($_SESSION['clinica']), $centro, $yo, $base]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) == 1062) {
                responderCaja('warning', 'Ya tiene una caja abierta en esta sede.');
            }
            throw $e;
        }
        $id = (int) $pdo->lastInsertId();
        auditar($pdo, 'caja', 'abrir', $id, 'Abrió su caja con una base de ' . pesosCaja($base), null, ['base' => $base]);
        responderCaja('success', 'Caja abierta con una base de ' . pesosCaja($base) . '.', ['id' => $id]);
    }

    // ------------------------------------------------------------ Entrada o salida de efectivo (no es un cobro)
    if ($action === 'movimiento') {
        $tipo = $_POST['tipo'] ?? '';
        $valor = valorCaja('valor');
        $concepto = trim($_POST['concepto'] ?? '');
        if (!in_array($tipo, ['entrada', 'salida'], true) || !$valor || mb_strlen($concepto) < 5) {
            responderCaja('warning', 'Indique si entra o sale dinero, el valor y el motivo (mínimo 5 letras).');
        }
        $centro = sedeParaRegistrarAJAX();
        $pdo->beginTransaction();
        $caja = exigirCajaAbierta($pdo, $centro);
        registrarMovimientoCaja($pdo, $caja, $tipo, 'EFECTIVO', $valor, $concepto);
        $pdo->commit();
        auditar($pdo, 'caja', $tipo, $caja['id'], ($tipo === 'entrada' ? 'Entró ' : 'Sacó ') . pesosCaja($valor) . " en efectivo de su caja: $concepto", null, ['valor' => $valor, 'concepto' => $concepto]);
        responderCaja('success', ($tipo === 'entrada' ? 'Entrada' : 'Salida') . ' de ' . pesosCaja($valor) . ' registrada.');
    }

    // ------------------------------------------------------------ Cerrar: lo contado contra lo esperado
    if ($action === 'cerrar') {
        $contado = ['EFECTIVO' => valorCaja('contado_efectivo'), 'TARJETA' => valorCaja('contado_tarjeta', true), 'TRANSFERENCIA' => valorCaja('contado_transferencia', true)];
        if (in_array(null, $contado, true)) {
            responderCaja('warning', 'Escriba lo que contó en efectivo, tarjeta y transferencia (0 si no hay).');
        }
        $obs = mb_substr(trim($_POST['observaciones'] ?? ''), 0, 500);
        $pdo->beginTransaction();
        $caja = cajaVisible($pdo, intval($_POST['id'] ?? 0), true);
        if (!$caja || !$caja['abierta']) {
            throw new Exception($caja ? 'Esta caja ya está cerrada.' : 'Caja no encontrada.');
        }
        $esperado = totalesCaja($pdo, $caja)['esperado'];
        $textos = [];
        foreach (MEDIOS_CAJA as $medio => $nombre) {
            $dif = round($contado[$medio] - $esperado[$medio]);
            if ($dif != 0) {
                $textos[] = "$nombre: " . ($dif > 0 ? 'sobran ' : 'faltan ') . pesosCaja(abs($dif));
            }
        }
        if ($textos && mb_strlen($obs) < 5) {
            $pdo->rollBack();
            responderCaja('warning', 'Hay diferencias (' . implode('; ', $textos) . '). Revise lo contado o explique el motivo en las observaciones.');
        }
        $pdo->prepare('UPDATE cajas SET abierta = NULL, fecha_cierre = NOW(), cerrada_por = ?, esperado_efectivo = ?, esperado_tarjeta = ?, esperado_transferencia = ?,
                              contado_efectivo = ?, contado_tarjeta = ?, contado_transferencia = ?, observaciones = ? WHERE id = ?')
            ->execute(array_merge([$yo], array_values($esperado), array_values($contado), [$obs ?: null, $caja['id']]));
        $pdo->commit();
        $de = intval($caja['usuario_id']) === $yo ? 'su caja' : "la caja de {$caja['usuario']}";
        $resumen = $textos ? implode('; ', $textos) : 'sin diferencias';
        auditar($pdo, 'caja', 'cerrar', $caja['id'], "Cerró $de: $resumen", ['esperado' => $esperado], ['contado' => $contado, 'observaciones' => $obs]);
        responderCaja('success', $textos ? 'Caja cerrada con diferencias. ' . ucfirst($resumen) . '.' : 'Caja cerrada. Todo cuadra.', ['id' => (int) $caja['id'], 'cuadra' => !$textos]);
    }

    // ------------------------------------------------------------ Detalle de una caja
    if ($action === 'detalle') {
        $caja = cajaVisible($pdo, intval($_REQUEST['id'] ?? 0));
        if (!$caja) {
            responderCaja('error', 'Caja no encontrada.');
        }
        $movs = array_map(fn($m) => ['hora' => date('d/m h:i A', strtotime($m['fecha'])), 'tipo' => $m['tipo'], 'medio' => MEDIOS_CAJA[$m['medio']],
            'valor' => (float) $m['valor'], 'concepto' => $m['concepto'], 'paciente' => $m['paciente']], movimientosCaja($pdo, (int) $caja['id']));
        responderCaja('success', '', ['caja' => $caja, 'totales' => totalesCaja($pdo, $caja), 'movimientos' => $movs]);
    }

    // ------------------------------------------------------------ Lista de arqueos (las abiertas salen siempre)
    if ($action === 'lista') {
        $fecha = fn($c, $def) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET[$c] ?? '') ? $_GET[$c] : $def;
        $stmt = $pdo->prepare("SELECT c.*, u.nombre AS usuario, s.nombre_centro AS sede,
                                      COALESCE(SUM(IF(m.medio = 'EFECTIVO', m.valor, 0)), 0) AS efectivo,
                                      COALESCE(SUM(IF(m.medio = 'TARJETA', m.valor, 0)), 0) AS tarjeta,
                                      COALESCE(SUM(IF(m.medio = 'TRANSFERENCIA', m.valor, 0)), 0) AS transferencia
                               FROM cajas c INNER JOIN usuarios_clinicas u ON u.id = c.usuario_id INNER JOIN centros_medicos s ON s.id = c.centro_id
                               LEFT JOIN caja_movimientos m ON m.caja_id = c.id AND m.tipo IN ('cobro', 'devolucion')
                               WHERE " . sqlCajaVisible() . " AND (c.abierta = 1 OR c.fecha_apertura BETWEEN ? AND ?)
                               GROUP BY c.id ORDER BY c.abierta DESC, c.fecha_apertura DESC LIMIT 500");
        $stmt->execute([$fecha('desde', date('Y-m-d', strtotime('-7 days'))) . ' 00:00:00', $fecha('hasta', date('Y-m-d')) . ' 23:59:59']);
        $filas = array_map(fn($c) => [
            'id' => (int) $c['id'], 'usuario' => $c['usuario'], 'sede' => $c['sede'], 'abierta' => (bool) $c['abierta'], 'vencida' => $c['abierta'] && cajaVencida($c),
            'apertura' => date('d/m/Y h:i A', strtotime($c['fecha_apertura'])), 'cierre' => $c['fecha_cierre'] ? date('d/m/Y h:i A', strtotime($c['fecha_cierre'])) : null,
            'efectivo' => (float) $c['efectivo'], 'tarjeta' => (float) $c['tarjeta'], 'transferencia' => (float) $c['transferencia'],
            'diferencias' => $c['abierta'] ? null : [
                'Efectivo' => round($c['contado_efectivo'] - $c['esperado_efectivo']),
                'Tarjeta' => round($c['contado_tarjeta'] - $c['esperado_tarjeta']),
                'Transferencia' => round($c['contado_transferencia'] - $c['esperado_transferencia'])],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
        responderCaja('success', '', ['data' => $filas]);
    }

    responderCaja('error', 'Acción no válida.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responderCaja('error', mensajeErrorInterno($e));
}
