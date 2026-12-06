<?php
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('farmacia.medicamentos');
if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión no válida.']);
    exit();
}

require_once '../config/db.php';
require_once '../config/farmacia.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);
$usuario_id = intval($_SESSION['id']);
if ($action !== 'kardex_csv') {
    header('Content-Type: application/json');
}

function responder(array $d): void
{
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit();
}

/** Medicamento de la clínica y de las sedes visibles (o null). */
function medicamentoVisible(PDO $pdo, int $id, int $clinicaId): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM medicamentos WHERE id = ? AND clinica_id = ? AND " . sqlEnSedes('centro_id'));
    $stmt->execute([$id, $clinicaId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Lote de un medicamento visible (o null). */
function loteVisible(PDO $pdo, int $loteId, int $clinicaId): ?array
{
    $stmt = $pdo->prepare("SELECT l.*, m.nombre_generico, m.presentacion FROM medicamento_lotes l INNER JOIN medicamentos m ON m.id = l.medicamento_id
                           WHERE l.id = ? AND m.clinica_id = ? AND " . sqlEnSedes('m.centro_id'));
    $stmt->execute([$loteId, $clinicaId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function fechaValida(?string $f): bool
{
    $d = $f ? DateTime::createFromFormat('Y-m-d', $f) : false;
    return $d && $d->format('Y-m-d') === $f;
}

/** Movimientos del kardex de un medicamento en un rango, con el saldo anterior al rango. */
function kardexMedicamento(PDO $pdo, int $medicamentoId, string $desde, string $hasta): array
{
    $stmt = $pdo->prepare("SELECT saldo FROM medicamento_movimientos WHERE medicamento_id = ? AND fecha < ? ORDER BY fecha DESC, id DESC LIMIT 1");
    $stmt->execute([$medicamentoId, "$desde 00:00:00"]);
    $saldoAnterior = (int) ($stmt->fetchColumn() ?: 0);
    $stmt = $pdo->prepare("SELECT mv.*, l.numero_lote, l.fecha_vencimiento, u.nombre AS usuario
                           FROM medicamento_movimientos mv
                           LEFT JOIN medicamento_lotes l ON l.id = mv.lote_id
                           LEFT JOIN usuarios_clinicas u ON u.id = mv.usuario_id
                           WHERE mv.medicamento_id = ? AND mv.fecha BETWEEN ? AND ?
                           ORDER BY mv.fecha, mv.id");
    $stmt->execute([$medicamentoId, "$desde 00:00:00", "$hasta 23:59:59"]);
    return [$saldoAnterior, $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

try {
    switch ($action) {
        // ------------------------------------------------------------ Catálogo con existencias
        case 'listar':
            $stmt = $pdo->prepare("SELECT m.*, c.nombre_centro,
                    (SELECT COALESCE(SUM(l.cantidad_disponible), 0) FROM medicamento_lotes l
                      WHERE l.medicamento_id = m.id AND (l.fecha_vencimiento IS NULL OR l.fecha_vencimiento >= CURDATE())) AS disponible,
                    (SELECT COALESCE(SUM(l.cantidad_disponible), 0) FROM medicamento_lotes l
                      WHERE l.medicamento_id = m.id AND l.fecha_vencimiento < CURDATE()) AS vencido,
                    (SELECT MIN(l.fecha_vencimiento) FROM medicamento_lotes l
                      WHERE l.medicamento_id = m.id AND l.cantidad_disponible > 0 AND l.fecha_vencimiento >= CURDATE()) AS proximo_vencimiento
                FROM medicamentos m LEFT JOIN centros_medicos c ON c.id = m.centro_id
                WHERE m.clinica_id = ? AND " . sqlEnSedes('m.centro_id') . " ORDER BY m.nombre_generico ASC");
            $stmt->execute([$clinica_id]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($data as &$m) {
                [$m['vence_txt'], $m['vence_color']] = farmaciaEstadoVencimiento($m['proximo_vencimiento']);
            }
            responder(['status' => 'success', 'data' => $data]);

        // ------------------------------------------------------------ Alertas: vencidos, por vencer, bajo mínimo
        case 'alertas':
            $stmt = $pdo->prepare("SELECT l.id, l.numero_lote, l.fecha_vencimiento, l.cantidad_disponible, m.id AS medicamento_id, m.nombre_generico, m.presentacion
                                   FROM medicamento_lotes l INNER JOIN medicamentos m ON m.id = l.medicamento_id
                                   WHERE m.clinica_id = ? AND " . sqlEnSedes('m.centro_id') . " AND l.cantidad_disponible > 0
                                     AND l.fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL " . FARMACIA_DIAS_ALERTA . " DAY)
                                   ORDER BY l.fecha_vencimiento");
            $stmt->execute([$clinica_id]);
            $lotes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($lotes as &$l) {
                [$l['estado_txt'], $l['estado_color']] = farmaciaEstadoVencimiento($l['fecha_vencimiento']);
                $l['vence_txt'] = date('d/m/Y', strtotime($l['fecha_vencimiento']));
            }
            $stmt = $pdo->prepare("SELECT id, nombre_generico, presentacion, stock_actual, stock_minimo FROM medicamentos
                                   WHERE clinica_id = ? AND estado = 'activo' AND " . sqlEnSedes('centro_id') . " AND stock_actual <= stock_minimo ORDER BY stock_actual");
            $stmt->execute([$clinica_id]);
            $hoy = date('Y-m-d');
            responder(['status' => 'success',
                'vencidos' => array_values(array_filter($lotes, fn($l) => $l['fecha_vencimiento'] < $hoy)),
                'por_vencer' => array_values(array_filter($lotes, fn($l) => $l['fecha_vencimiento'] >= $hoy)),
                'bajo_minimo' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

        // ------------------------------------------------------------ Nuevo medicamento (con su primer lote opcional)
        case 'guardar':
            $nombre_generico = trim($_POST['nombre_generico'] ?? '');
            $nombre_comercial = trim($_POST['nombre_comercial'] ?? '') ?: null;
            $presentacion = trim($_POST['presentacion'] ?? '');
            $stock_minimo = max(0, intval($_POST['stock_minimo'] ?? 10));
            $codigo_barras = trim($_POST['codigo_barras'] ?? '') ?: null;
            $codigo_cum = mb_substr(trim($_POST['codigo_cum'] ?? ''), 0, 30) ?: null;
            $registro_invima = mb_substr(trim($_POST['registro_invima'] ?? ''), 0, 50) ?: null;
            $cantidad = intval($_POST['cantidad'] ?? 0);
            $lote = trim($_POST['numero_lote'] ?? '');
            $vence = trim($_POST['fecha_vencimiento'] ?? '') ?: null;

            if (empty($nombre_generico) || empty($presentacion)) {
                responder(['status' => 'error', 'message' => 'El nombre genérico y la presentación son obligatorios.']);
            }
            if ($cantidad > 0 && ($lote === '' || !fechaValida($vence))) {
                responder(['status' => 'error', 'message' => 'Para ingresar existencias indique el número de lote y la fecha de vencimiento.']);
            }

            $centro_id = sedeParaRegistrarAJAX();
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO medicamentos (clinica_id, centro_id, nombre_generico, nombre_comercial, presentacion, stock_actual, stock_minimo, codigo_barras, codigo_cum, registro_invima)
                           VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?)")
                ->execute([$clinica_id, $centro_id, $nombre_generico, $nombre_comercial, $presentacion, $stock_minimo, $codigo_barras, $codigo_cum, $registro_invima]);
            $id = (int) $pdo->lastInsertId();
            if ($cantidad > 0) {
                farmaciaEntrada($pdo, medicamentoVisible($pdo, $id, $clinica_id), $lote, $vence, $cantidad, floatval($_POST['costo_unitario'] ?? 0),
                    trim($_POST['proveedor'] ?? '') ?: null, trim($_POST['documento'] ?? '') ?: 'EXISTENCIA INICIAL', 'ENTRADA', $usuario_id);
            }
            $pdo->commit();

            auditar($pdo, 'medicamento', 'crear', $id, "Registró el medicamento $nombre_generico" . ($cantidad > 0 ? " con $cantidad unidades (lote $lote)" : ''), null,
                ['nombre_generico' => $nombre_generico, 'presentacion' => $presentacion, 'cum' => $codigo_cum, 'invima' => $registro_invima, 'cantidad' => $cantidad, 'lote' => $lote, 'sede' => $centro_id]);
            responder(['status' => 'success', 'message' => 'Medicamento registrado en el inventario.']);

        // ------------------------------------------------------------ Lotes de un medicamento
        case 'lotes':
            $m = medicamentoVisible($pdo, intval($_POST['medicamento_id'] ?? 0), $clinica_id);
            if (!$m) {
                responder(['status' => 'error', 'message' => 'Medicamento no encontrado.']);
            }
            $stmt = $pdo->prepare("SELECT * FROM medicamento_lotes WHERE medicamento_id = ? ORDER BY cantidad_disponible = 0, fecha_vencimiento IS NOT NULL, fecha_vencimiento, id");
            $stmt->execute([$m['id']]);
            $lotes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($lotes as &$l) {
                [$l['estado_txt'], $l['estado_color']] = $l['cantidad_disponible'] > 0 ? farmaciaEstadoVencimiento($l['fecha_vencimiento']) : ['Agotado', 'light'];
                $l['vence_txt'] = $l['fecha_vencimiento'] ? date('d/m/Y', strtotime($l['fecha_vencimiento'])) : 'Sin fecha';
            }
            responder(['status' => 'success', 'medicamento' => $m, 'lotes' => $lotes]);

        // ------------------------------------------------------------ Entrada por compra
        case 'entrada':
            $m = medicamentoVisible($pdo, intval($_POST['medicamento_id'] ?? 0), $clinica_id);
            if (!$m) {
                responder(['status' => 'error', 'message' => 'Medicamento no encontrado.']);
            }
            $vence = trim($_POST['fecha_vencimiento'] ?? '');
            if (!fechaValida($vence)) {
                responder(['status' => 'warning', 'message' => 'Indique la fecha de vencimiento del lote.']);
            }
            $cantidad = intval($_POST['cantidad'] ?? 0);
            $lote = trim($_POST['numero_lote'] ?? '');
            $pdo->beginTransaction();
            $loteId = farmaciaEntrada($pdo, $m, $lote, $vence, $cantidad, max(0, floatval($_POST['costo_unitario'] ?? 0)),
                trim($_POST['proveedor'] ?? '') ?: null, trim($_POST['documento'] ?? '') ?: null, 'ENTRADA', $usuario_id);
            $pdo->commit();
            auditar($pdo, 'farmacia', 'entrada', $loteId, "Ingresó $cantidad unidades de {$m['nombre_generico']} (lote " . mb_strtoupper($lote) . ", vence $vence)", null,
                ['medicamento_id' => $m['id'], 'lote' => $lote, 'vence' => $vence, 'cantidad' => $cantidad, 'documento' => $_POST['documento'] ?? null]);
            responder(['status' => 'success', 'message' => "Entrada registrada: $cantidad unidades en el lote " . mb_strtoupper($lote) . '.']);

        // ------------------------------------------------------------ Ajuste de inventario sobre un lote
        case 'ajuste':
            $l = loteVisible($pdo, intval($_POST['lote_id'] ?? 0), $clinica_id);
            $cantidad = intval($_POST['cantidad'] ?? 0);
            $sentido = $_POST['sentido'] ?? '';
            $motivo = trim($_POST['motivo'] ?? '');
            if (!$l || !in_array($sentido, ['+', '-'], true) || $cantidad <= 0) {
                responder(['status' => 'warning', 'message' => 'Indique el lote, si el ajuste suma o resta, y la cantidad.']);
            }
            if (mb_strlen($motivo) < 5) {
                responder(['status' => 'warning', 'message' => 'Explique el motivo del ajuste (mínimo 5 caracteres).']);
            }
            $tipo = $sentido === '+' ? 'AJUSTE_ENTRADA' : 'AJUSTE_SALIDA';
            $pdo->beginTransaction();
            farmaciaMovimiento($pdo, (int) $l['id'], $tipo, $cantidad, ['documento' => 'AJUSTE DE INVENTARIO', 'observacion' => $motivo, 'usuario_id' => $usuario_id]);
            $pdo->commit();
            auditar($pdo, 'farmacia', 'ajuste', $l['id'], "Ajustó el lote {$l['numero_lote']} de {$l['nombre_generico']}: {$sentido}{$cantidad} ($motivo)",
                ['cantidad' => (int) $l['cantidad_disponible']], ['cantidad' => (int) $l['cantidad_disponible'] + ($sentido === '+' ? $cantidad : -$cantidad), 'motivo' => $motivo]);
            responder(['status' => 'success', 'message' => 'Ajuste registrado en el kardex.']);

        // ------------------------------------------------------------ Baja de un lote vencido
        case 'baja_vencido':
            $l = loteVisible($pdo, intval($_POST['lote_id'] ?? 0), $clinica_id);
            if (!$l || !$l['fecha_vencimiento'] || $l['fecha_vencimiento'] >= date('Y-m-d')) {
                responder(['status' => 'warning', 'message' => 'Solo se pueden dar de baja lotes vencidos.']);
            }
            if ((int) $l['cantidad_disponible'] <= 0) {
                responder(['status' => 'warning', 'message' => 'El lote ya no tiene existencias.']);
            }
            $pdo->beginTransaction();
            farmaciaMovimiento($pdo, (int) $l['id'], 'BAJA_VENCIDO', (int) $l['cantidad_disponible'],
                ['documento' => 'BAJA POR VENCIMIENTO', 'observacion' => 'Vencido el ' . date('d/m/Y', strtotime($l['fecha_vencimiento'])), 'usuario_id' => $usuario_id]);
            $pdo->commit();
            auditar($pdo, 'farmacia', 'baja_vencido', $l['id'], "Dio de baja {$l['cantidad_disponible']} unidades vencidas de {$l['nombre_generico']} (lote {$l['numero_lote']})");
            responder(['status' => 'success', 'message' => "Se dieron de baja {$l['cantidad_disponible']} unidades vencidas."]);

        // ------------------------------------------------------------ Corregir número de lote / vencimiento
        case 'editar_lote':
            $l = loteVisible($pdo, intval($_POST['lote_id'] ?? 0), $clinica_id);
            $numero = mb_strtoupper(trim($_POST['numero_lote'] ?? ''));
            $vence = trim($_POST['fecha_vencimiento'] ?? '');
            if (!$l || $numero === '' || !fechaValida($vence)) {
                responder(['status' => 'warning', 'message' => 'Indique el número de lote y la fecha de vencimiento.']);
            }
            $pdo->prepare("UPDATE medicamento_lotes SET numero_lote = ?, fecha_vencimiento = ? WHERE id = ?")->execute([mb_substr($numero, 0, 50), $vence, $l['id']]);
            auditar($pdo, 'farmacia', 'editar_lote', $l['id'], "Corrigió el lote de {$l['nombre_generico']}",
                ['numero_lote' => $l['numero_lote'], 'vence' => $l['fecha_vencimiento']], ['numero_lote' => $numero, 'vence' => $vence]);
            responder(['status' => 'success', 'message' => 'Lote actualizado.']);

        // ------------------------------------------------------------ Kardex
        case 'kardex':
        case 'kardex_csv':
            $m = medicamentoVisible($pdo, intval($_REQUEST['medicamento_id'] ?? 0), $clinica_id);
            $desde = $_REQUEST['desde'] ?? date('Y-m-01');
            $hasta = $_REQUEST['hasta'] ?? date('Y-m-d');
            if (!$m || !fechaValida($desde) || !fechaValida($hasta) || $desde > $hasta) {
                if ($action === 'kardex_csv') {
                    http_response_code(400);
                    exit('Parámetros no válidos.');
                }
                responder(['status' => 'error', 'message' => 'Medicamento o rango de fechas no válido.']);
            }
            [$saldoAnterior, $movs] = kardexMedicamento($pdo, (int) $m['id'], $desde, $hasta);

            if ($action === 'kardex') {
                foreach ($movs as &$mv) {
                    $mv['tipo_txt'] = FARMACIA_TIPOS[$mv['tipo']][0] ?? $mv['tipo'];
                    $mv['fecha_txt'] = date('d/m/Y h:i A', strtotime($mv['fecha']));
                    $mv['vence_txt'] = $mv['fecha_vencimiento'] ? date('d/m/Y', strtotime($mv['fecha_vencimiento'])) : '';
                }
                responder(['status' => 'success', 'medicamento' => $m, 'saldo_anterior' => $saldoAnterior, 'movimientos' => $movs,
                    'entradas' => array_sum(array_column($movs, 'entrada')), 'salidas' => array_sum(array_column($movs, 'salida'))]);
            }

            // CSV para Excel (separador ; y BOM UTF-8 para que abra con tildes)
            $nombre = preg_replace('/[^A-Za-z0-9]+/', '_', $m['nombre_generico']);
            header('Content-Type: text/csv; charset=utf-8');
            header("Content-Disposition: attachment; filename=\"Kardex_{$nombre}_{$desde}_{$hasta}.csv\"");
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Kardex de ' . $m['nombre_generico'] . ' ' . $m['presentacion'], "Del $desde al $hasta"], ';');
            fputcsv($out, ['Fecha', 'Movimiento', 'Documento', 'Lote', 'Vence', 'Entrada', 'Salida', 'Saldo', 'Costo unitario', 'Usuario', 'Observación'], ';');
            fputcsv($out, ['', 'Saldo anterior', '', '', '', '', '', $saldoAnterior, '', '', ''], ';');
            foreach ($movs as $mv) {
                fputcsv($out, [date('d/m/Y H:i', strtotime($mv['fecha'])), FARMACIA_TIPOS[$mv['tipo']][0] ?? $mv['tipo'], $mv['documento'], $mv['numero_lote'],
                    $mv['fecha_vencimiento'] ? date('d/m/Y', strtotime($mv['fecha_vencimiento'])) : '', $mv['entrada'], $mv['salida'], $mv['saldo'],
                    number_format((float) $mv['costo_unitario'], 2, ',', ''), $mv['usuario'], $mv['observacion']], ';');
            }
            fclose($out);
            exit();

        default:
            responder(['status' => 'error', 'message' => 'Acción no permitida.']);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($action === 'kardex_csv') {
        http_response_code(500);
        exit('No se pudo generar el archivo.');
    }
    responder(['status' => $e instanceof FarmaciaException ? 'warning' : 'error',
        'message' => $e instanceof FarmaciaException ? $e->getMessage() : mensajeErrorInterno($e)]);
}
