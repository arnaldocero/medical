<?php
/**
 * Notas crédito: anulación total o parcial de facturas (la factura nunca se borra).
 *  - factura: datos de la factura con el saldo disponible por línea y sus notas anteriores
 *  - emitir:  emite una nota crédito (total o parcial) con el consecutivo de la sede
 */
session_start();
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('financiero.notas_credito');
require_once '../config/db.php';
require_once '../config/facturacion_electronica.php';
require_once '../config/caja.php';
require_once '../config/cartera.php';
header('Content-Type: application/json; charset=utf-8');

const CONCEPTOS_NC = [
    1 => 'Devolución parcial / no aceptación parcial del servicio',
    2 => 'Anulación de factura electrónica',
    3 => 'Rebaja total aplicada',
    4 => 'Descuento total aplicado',
    5 => 'Rescisión: nulidad por falta de requisitos',
    6 => 'Otros',
];

$clinica_id = intval($_SESSION['clinica']);
$action = $_POST['action'] ?? '';

/**
 * Factura de la clínica y de una sede visible, con el saldo de cada línea. $bloquear = SELECT ... FOR UPDATE.
 */
function facturaConSaldos($pdo, $facturaId, $clinica_id, $bloquear = false) {
    $stmt = $pdo->prepare("SELECT f.*, u.nombre AS paciente FROM facturas f INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                           WHERE f.id = ? AND f.clinica_id = ? AND " . sqlEnSedes('f.centro_id') . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([intval($facturaId), $clinica_id]);
    $factura = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$factura) return null;

    $stmt = $pdo->prepare("
        SELECT d.id, d.servicio_id, s.codigo_cups, s.nombre_servicio, d.cantidad, d.valor_unitario, d.valor_total,
               COALESCE(SUM(nd.cantidad), 0)    AS cantidad_acreditada,
               COALESCE(SUM(nd.valor_total), 0) AS valor_acreditado
        FROM factura_detalles d
        INNER JOIN servicios s ON s.id = d.servicio_id
        LEFT JOIN notas_credito_detalles nd ON nd.factura_detalle_id = d.id
        WHERE d.factura_id = ?
        GROUP BY d.id ORDER BY d.id");
    $stmt->execute([$factura['id']]);
    $lineas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($lineas as &$l) {
        $l['cantidad_disponible'] = max(0, (int) $l['cantidad'] - (int) $l['cantidad_acreditada']);
        $l['valor_disponible'] = round(max(0, (float) $l['valor_total'] - (float) $l['valor_acreditado']), 2);
    }
    $factura['lineas'] = $lineas;
    $factura['total_acreditado'] = round(array_sum(array_column($lineas, 'valor_acreditado')), 2);
    $factura['saldo'] = round(array_sum(array_column($lineas, 'valor_disponible')), 2);

    $stmt = $pdo->prepare("SELECT n.id, n.numero_nota, n.concepto, n.tipo, n.motivo, n.total, n.fecha_emision, n.estado_dian, u.nombre AS emitida_por
                           FROM notas_credito n LEFT JOIN usuarios_clinicas u ON u.id = n.usuario_id
                           WHERE n.factura_id = ? ORDER BY n.id");
    $stmt->execute([$factura['id']]);
    $factura['notas'] = array_map(function ($n) { $n['concepto_texto'] = CONCEPTOS_NC[$n['concepto']] ?? ''; return $n; }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    return $factura;
}

try {
    switch ($action) {

        case 'factura':
            $factura = facturaConSaldos($pdo, $_POST['factura_id'] ?? 0, $clinica_id);
            if ($factura) {
                $factura['pagado'] = cajaActiva() ? dineroDelPaciente($pdo, $factura, $factura['saldo']) : 0;
                $factura['glosa'] = $factura['contrato_id'] ? glosaPorAcreditar($pdo, (int) $factura['id']) : null;
            }
            echo json_encode($factura ? ['status' => 'success', 'factura' => $factura, 'conceptos' => CONCEPTOS_NC]
                                      : ['status' => 'error', 'message' => 'Factura no encontrada.'], JSON_UNESCAPED_UNICODE);
            break;

        case 'emitir':
            $concepto = intval($_POST['concepto'] ?? 0);
            $tipo = ($_POST['tipo'] ?? '') === 'parcial' ? 'parcial' : 'total';
            $motivo = trim($_POST['motivo'] ?? '');
            $items = (array) ($_POST['items'] ?? []);

            if (!isset(CONCEPTOS_NC[$concepto])) {
                echo json_encode(['status' => 'warning', 'message' => 'Seleccione el concepto de la nota crédito.']);
                exit();
            }
            if (mb_strlen($motivo) < 10) {
                echo json_encode(['status' => 'warning', 'message' => 'Describa el motivo de la nota crédito (mínimo 10 caracteres).']);
                exit();
            }
            if ($concepto === 2 && $tipo !== 'total') {
                echo json_encode(['status' => 'warning', 'message' => 'La anulación (concepto 2) siempre es por el saldo total de la factura.']);
                exit();
            }

            $pdo->beginTransaction();
            $factura = facturaConSaldos($pdo, $_POST['factura_id'] ?? 0, $clinica_id, true);   // bloquea la factura
            if (!$factura) {
                $pdo->rollBack();
                echo json_encode(['status' => 'error', 'message' => 'Factura no encontrada.']);
                exit();
            }
            // La nota se emite en la sede de la factura (su consecutivo y su NIT)
            if (sedeActual() !== (int) $factura['centro_id']) {
                $pdo->rollBack();
                echo json_encode(['status' => 'warning', 'message' => 'Cambie a la sede de la factura para emitir la nota crédito.']);
                exit();
            }
            if ($factura['saldo'] <= 0) {
                $pdo->rollBack();
                echo json_encode(['status' => 'warning', 'message' => "La factura {$factura['numero_factura']} ya no tiene saldo: está anulada o acreditada por completo."]);
                exit();
            }

            // Glosa aceptada que se acredita con esta nota (cartera.php)
            $glosa = intval($_POST['glosa_id'] ?? 0) ? glosaPorAcreditar($pdo, (int) $factura['id']) : null;
            if (intval($_POST['glosa_id'] ?? 0) !== intval($glosa['id'] ?? 0)) {
                throw new Exception('La glosa ya tiene su nota crédito. Vuelva a abrir la ventana.');
            }

            // Líneas de la nota
            $lineasNota = [];
            foreach ($factura['lineas'] as $l) {
                if ($tipo === 'total') {
                    if ($l['valor_disponible'] > 0) {
                        $lineasNota[] = ['linea' => $l, 'cantidad' => $l['cantidad_disponible'], 'valor' => $l['valor_disponible']];
                    }
                    continue;
                }
                $pedido = $items[$l['id']] ?? null;
                $valor = round((float) ($pedido['valor'] ?? 0), 2);
                $cantidad = intval($pedido['cantidad'] ?? 0);
                if ($valor <= 0) continue;
                if ($valor > $l['valor_disponible'] + 0.001 || $cantidad > $l['cantidad_disponible'] || $cantidad < 0) {
                    $pdo->rollBack();
                    echo json_encode(['status' => 'warning', 'message' => "El valor o la cantidad de \"{$l['nombre_servicio']}\" supera lo disponible (máximo \$" . number_format($l['valor_disponible'], 0, ',', '.') . ", {$l['cantidad_disponible']} unidades)."]);
                    exit();
                }
                $lineasNota[] = ['linea' => $l, 'cantidad' => $cantidad, 'valor' => $valor];
            }
            $total = round(array_sum(array_column($lineasNota, 'valor')), 2);
            if ($total <= 0) {
                $pdo->rollBack();
                echo json_encode(['status' => 'warning', 'message' => 'Indique al menos una línea con valor a acreditar.']);
                exit();
            }

            // Dinero que se devuelve al paciente: sale de la caja de quien emite la nota
            $pagado = cajaActiva() ? dineroDelPaciente($pdo, $factura, $factura['saldo']) : 0;
            $devolucion = $_POST['devolucion'] ?? '';
            $valorDevuelto = 0.0;
            $caja = null;
            if ($pagado > 0) {
                if ($devolucion !== 'NO' && !isset(MEDIOS_CAJA[$devolucion])) {
                    throw new Exception('Indique si devolvió dinero al paciente y por qué medio.');
                }
                if ($devolucion !== 'NO') {
                    // Al particular no se le devuelve más de lo que deja de deber; a una EPS, como mucho el pago moderador
                    $maximo = $factura['contrato_id'] ? min($pagado, $total) : max(0, round($pagado - ($factura['saldo'] - $total), 2));
                    $valorDevuelto = round((float) ($_POST['devolucion_valor'] ?? 0), 2);
                    if ($valorDevuelto <= 0 || $valorDevuelto > $maximo) {
                        throw new Exception('El valor devuelto debe ser mayor que cero y hasta ' . pesosCaja($maximo) . '.');
                    }
                    $caja = exigirCajaAbierta($pdo, (int) $factura['centro_id']);
                }
            }

            // Consecutivo de notas de la sede: NC + prefijo de la resolución de la factura (ej. NCFAC-1, NCPRA-1)
            $pdo->prepare("SELECT id FROM centros_medicos WHERE id = ? FOR UPDATE")->execute([$factura['centro_id']]);
            $prefijo = 'NC' . (string) $pdo->query("SELECT prefijo FROM dian_resoluciones WHERE id = " . intval($factura['dian_resolucion_id']))->fetchColumn();
            $stmt = $pdo->prepare("SELECT COALESCE(MAX(consecutivo), 0) + 1 FROM notas_credito WHERE centro_id = ?");
            $stmt->execute([$factura['centro_id']]);
            $consecutivo = (int) $stmt->fetchColumn();
            $numero = $prefijo . '-' . $consecutivo;

            $pdo->prepare("INSERT INTO notas_credito (clinica_id, centro_id, factura_id, glosa_id, numero_nota, consecutivo, concepto, tipo, motivo, subtotal, total, usuario_id)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$clinica_id, $factura['centro_id'], $factura['id'], $glosa['id'] ?? null, $numero, $consecutivo, $concepto, $tipo, $motivo, $total, $total, $_SESSION['id']]);
            $notaId = (int) $pdo->lastInsertId();
            $stmtDet = $pdo->prepare("INSERT INTO notas_credito_detalles (nota_id, factura_detalle_id, servicio_id, cantidad, valor_unitario, valor_total) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($lineasNota as $n) {
                $stmtDet->execute([$notaId, $n['linea']['id'], $n['linea']['servicio_id'], $n['cantidad'], $n['linea']['valor_unitario'], $n['valor']]);
            }

            registrarMovimientoCaja($pdo, $caja, 'devolucion', $devolucion, $valorDevuelto, "Devolución, nota $numero de la factura {$factura['numero_factura']}", (int) $factura['id'], $notaId);

            // Estado de la factura según el saldo que queda
            $saldoFinal = round($factura['saldo'] - $total, 2);
            $estadoFactura = $saldoFinal <= 0 ? 'ANULADA' : 'NOTA PARCIAL';
            $pdo->prepare("UPDATE facturas SET estado = ? WHERE id = ?")->execute([$estadoFactura, $factura['id']]);
            $pdo->commit();

            auditar($pdo, 'nota_credito', 'emitir', $notaId,
                "Emitió la nota crédito $numero por $" . number_format($total, 0, ',', '.') . " a la factura {$factura['numero_factura']} (" . CONCEPTOS_NC[$concepto] . ")",
                ['factura' => $factura['numero_factura'], 'estado' => $factura['estado'], 'saldo' => $factura['saldo']],
                ['factura' => $factura['numero_factura'], 'estado' => $estadoFactura, 'saldo' => $saldoFinal, 'nota' => $numero,
                 'concepto' => $concepto, 'tipo' => $tipo, 'motivo' => $motivo, 'glosa' => $glosa['id'] ?? null, 'devuelto' => $valorDevuelto, 'medio_devolucion' => $valorDevuelto ? $devolucion : null,
                 'lineas' => array_map(fn($n) => ['servicio' => $n['linea']['codigo_cups'], 'cantidad' => $n['cantidad'], 'valor' => $n['valor']], $lineasNota)]);

            // Envío automático a la DIAN si la sede tiene proveedor tecnológico (requiere la factura ya aceptada)
            $textoFE = feEnvioAutomatico($pdo, (int) $factura['id'], $clinica_id, (int) $notaId, intval($_SESSION['id']));
            echo json_encode(['status' => 'success', 'message' => "Nota crédito $numero emitida por $" . number_format($total, 0, ',', '.') . ". La factura queda: $estadoFactura." . $textoFE,
                              'nota_id' => $notaId, 'numero' => $numero], JSON_UNESCAPED_UNICODE);
            break;

        default:
            echo json_encode(['status' => 'error', 'message' => 'Acción no válida.']);
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
}
