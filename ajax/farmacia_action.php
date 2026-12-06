<?php
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('farmacia.despachar');
if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión no válida.']);
    exit();
}

require_once '../config/db.php';
require_once '../config/farmacia.php';
$action = $_GET['action'] ?? '';

header('Content-Type: application/json');

switch ($action) {
    case 'buscar_formula':
        // Fórmula pendiente por documento del paciente o número de fórmula
        $busqueda = trim($_POST['busqueda'] ?? '');

        try {
            $stmt = $pdo->prepare("
                SELECT f.id AS formula_id, f.diagnostico_cie10, f.observaciones, f.fecha_prescripcion,
                       uc.nombre AS paciente_nombre, pd.documento_identidad
                FROM formulas_medicas f
                INNER JOIN pacientes_datos pd ON f.paciente_id = pd.id
                INNER JOIN usuarios_clinicas uc ON pd.usuario_id = uc.id
                WHERE (pd.documento_identidad = ? OR f.id = ?)
                  AND f.estado = 'PENDIENTE'
                  AND uc.clinica_id = ?
                  AND " . sqlEnSedes('f.centro_id') . "
                ORDER BY f.id DESC
                LIMIT 1
            ");
            $stmt->execute([$busqueda, $busqueda, $_SESSION['clinica']]);
            $formula = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$formula) {
                echo json_encode(['status' => 'error', 'message' => 'No se encontró ninguna fórmula pendiente para este criterio.']);
                exit();
            }

            $stmtDetalle = $pdo->prepare("
                SELECT df.id AS detalle_id, df.medicamento_id, df.cantidad_solicitada, df.dosificacion,
                       m.nombre_generico, m.nombre_comercial, m.presentacion, m.stock_actual
                FROM formula_detalles df
                INNER JOIN medicamentos m ON df.medicamento_id = m.id
                WHERE df.formula_id = ?
            ");
            $stmtDetalle->execute([$formula['formula_id']]);
            $medicamentos = $stmtDetalle->fetchAll(PDO::FETCH_ASSOC);

            // Disponibilidad real (sin lotes vencidos) y de qué lotes saldría cada medicamento (FEFO)
            foreach ($medicamentos as &$m) {
                $plan = farmaciaPlanSalida($pdo, (int) $m['medicamento_id'], (int) $m['cantidad_solicitada']);
                $m['disponible'] = farmaciaDisponible($pdo, (int) $m['medicamento_id']);
                $m['alcanza'] = $plan['falta'] === 0;
                $m['lotes'] = array_map(fn($p) => ['lote' => $p[0]['numero_lote'], 'cantidad' => $p[1],
                    'vence' => $p[0]['fecha_vencimiento'] ? date('d/m/Y', strtotime($p[0]['fecha_vencimiento'])) : null], $plan['plan']);
            }

            echo json_encode([
                'status' => 'success',
                'formula' => $formula,
                'medicamentos' => $medicamentos
            ]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
        }
        break;

    case 'despachar_formula':
        $formula_id = intval($_POST['formula_id'] ?? 0);

        try {
            // Transacción ATÓMICA: o se entrega todo, o no se descuenta nada
            $pdo->beginTransaction();

            // 1. Verificar que la fórmula siga pendiente (y bloquearla)
            $stmtCheck = $pdo->prepare("SELECT estado, centro_id FROM formulas_medicas WHERE id = ? AND clinica_id = ? AND " . sqlEnSedes('centro_id') . " FOR UPDATE");
            $stmtCheck->execute([$formula_id, $_SESSION['clinica']]);
            $formulaSede = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (($formulaSede['estado'] ?? null) !== 'PENDIENTE') {
                throw new FarmaciaException("Esta fórmula ya fue procesada o no es válida.");
            }

            // 2. Medicamentos de la fórmula (deben ser de la farmacia de la sede de la fórmula)
            $stmtDetalle = $pdo->prepare("SELECT df.id, df.medicamento_id, df.cantidad_solicitada, m.centro_id, m.nombre_generico
                                          FROM formula_detalles df INNER JOIN medicamentos m ON m.id = df.medicamento_id
                                          WHERE df.formula_id = ? ORDER BY df.medicamento_id");
            $stmtDetalle->execute([$formula_id]);
            $items = $stmtDetalle->fetchAll(PDO::FETCH_ASSOC);

            // 3. Salida por lotes (primero lo que vence antes, nunca lotes vencidos); cada salida queda en el kardex
            $entregado = [];
            $stmtDespachado = $pdo->prepare("UPDATE formula_detalles SET cantidad_despachada = ? WHERE id = ?");
            foreach ($items as $item) {
                if ((int) $item['centro_id'] !== (int) $formulaSede['centro_id']) {
                    throw new FarmaciaException("{$item['nombre_generico']} no pertenece a la farmacia de la sede de la fórmula.");
                }
                $lotes = farmaciaSalidaFEFO($pdo, (int) $item['medicamento_id'], (int) $item['cantidad_solicitada'],
                    ['documento' => "FÓRMULA #$formula_id", 'formula_id' => $formula_id, 'usuario_id' => intval($_SESSION['id'])]);
                $stmtDespachado->execute([$item['cantidad_solicitada'], $item['id']]);
                $entregado[] = ['medicamento' => $item['nombre_generico'], 'cantidad' => (int) $item['cantidad_solicitada'], 'lotes' => $lotes];
            }

            // 4. Fórmula entregada
            $stmtFinalizar = $pdo->prepare("UPDATE formulas_medicas SET estado = 'DESPACHADA', entregado_por = ?, fecha_entrega = NOW() WHERE id = ?");
            $stmtFinalizar->execute([$_SESSION['id'], $formula_id]);

            $pdo->commit();
            auditar($pdo, 'formula', 'despachar', $formula_id, "Despachó la fórmula #$formula_id", ['estado' => 'PENDIENTE'], ['estado' => 'DESPACHADA', 'entregado' => $entregado]);
            echo json_encode(['status' => 'success', 'message' => 'Fórmula despachada. Las salidas quedaron registradas en el kardex con su lote.', 'entregado' => $entregado]);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo json_encode(['status' => 'error', 'message' => $e instanceof FarmaciaException ? $e->getMessage() : mensajeErrorInterno($e)]);
        }
        break;
}
