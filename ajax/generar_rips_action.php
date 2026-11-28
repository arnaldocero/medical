<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
session_start();
// Seguridad: sesión activa + permiso del módulo (valida también el token CSRF en POST)
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('financiero.rips');

require_once '../config/db.php';
require_once '../config/rips.php';

$action = $_REQUEST['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);

function responderJson(array $datos): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit();
}

/** Documento pedido (factura o nota crédito de esa factura). */
function documentoSolicitado(): array
{
    return [intval($_REQUEST['factura_id'] ?? 0), intval($_REQUEST['nota_id'] ?? 0) ?: null];
}

try {
    // --- LISTAR FACTURAS Y NOTAS CRÉDITO DEL PERIODO, CON EL ESTADO DE SU RIPS ---
    if ($action === 'listar') {
        $desde = $_GET['fecha_inicio'] ?? '';
        $hasta = $_GET['fecha_fin'] ?? '';
        if (!DateTime::createFromFormat('Y-m-d', $desde) || !DateTime::createFromFormat('Y-m-d', $hasta) || $desde > $hasta) {
            responderJson(['status' => 'error', 'message' => 'Rango de fechas no válido.']);
        }

        $stmt = $pdo->prepare("SELECT f.id AS factura_id, NULL AS nota_id, f.numero_factura AS numero, f.fecha_emision AS fecha,
                                      f.total, f.estado, u.nombre AS paciente, f.numero_factura AS factura
                               FROM facturas f INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                               WHERE f.clinica_id = ? AND " . sqlEnSedes('f.centro_id') . " AND DATE(f.fecha_emision) BETWEEN ? AND ?
                               UNION ALL
                               SELECT f.id, n.id, n.numero_nota, n.fecha_emision, n.total, 'NOTA CRÉDITO', u.nombre, f.numero_factura
                               FROM notas_credito n
                               INNER JOIN facturas f ON f.id = n.factura_id
                               INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                               WHERE n.clinica_id = ? AND " . sqlEnSedes('n.centro_id') . " AND DATE(n.fecha_emision) BETWEEN ? AND ?
                               ORDER BY fecha DESC");
        $stmt->execute([$clinica_id, $desde, $hasta, $clinica_id, $desde, $hasta]);
        $documentos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtUltimo = $pdo->prepare("SELECT fecha, cuv FROM rips_generados WHERE factura_id = ? AND nota_id <=> ? ORDER BY id DESC LIMIT 1");
        foreach ($documentos as &$d) {
            $r = construirRips($pdo, (int) $d['factura_id'], $clinica_id, $d['nota_id'] ? (int) $d['nota_id'] : null);
            $d['errores'] = count($r['errores']);
            $d['avisos'] = count($r['avisos']);
            $stmtUltimo->execute([$d['factura_id'], $d['nota_id']]);
            $ultimo = $stmtUltimo->fetch(PDO::FETCH_ASSOC);
            $d['generado'] = $ultimo ? date('d/m/Y h:i A', strtotime($ultimo['fecha'])) : null;
            $d['cuv'] = $ultimo['cuv'] ?? null;
            $d['fecha_txt'] = date('d/m/Y h:i A', strtotime($d['fecha']));
        }
        responderJson(['status' => 'success', 'data' => $documentos]);
    }

    // --- VALIDAR UN DOCUMENTO: errores, avisos y vista previa del JSON ---
    if ($action === 'validar') {
        [$facturaId, $notaId] = documentoSolicitado();
        $r = construirRips($pdo, $facturaId, $clinica_id, $notaId);
        responderJson([
            'status' => 'success',
            'documento' => $r['documento'],
            'errores' => $r['errores'],
            'avisos' => $r['avisos'],
            'json' => (!$r['errores'] && $r['rips']) ? ripsComoJson($r['rips']) : null,
        ]);
    }

    // --- DESCARGAR EL JSON (solo si no tiene errores); cada descarga queda registrada ---
    if ($action === 'descargar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        [$facturaId, $notaId] = documentoSolicitado();
        $r = construirRips($pdo, $facturaId, $clinica_id, $notaId);
        if ($r['errores'] || !$r['rips']) {
            header('Content-Type: text/plain; charset=utf-8');
            http_response_code(422);
            echo "El RIPS tiene errores y no se puede descargar:\n\n- " . implode("\n- ", $r['errores']);
            exit();
        }
        $json = ripsComoJson($r['rips']);
        $hash = hash('sha256', $json);
        $stmt = $pdo->prepare("INSERT INTO rips_generados (clinica_id, centro_id, factura_id, nota_id, numero_documento, contenido, hash_sha256, usuario_id)
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$clinica_id, $r['factura']['centro_id'], $facturaId, $notaId, $r['documento'], $json, $hash, intval($_SESSION['id'])]);
        auditar($pdo, 'rips', 'generar', $pdo->lastInsertId(), "Generó el RIPS JSON de " . ($notaId ? 'la nota crédito ' : 'la factura ') . $r['documento'], null,
            ['factura_id' => $facturaId, 'nota_id' => $notaId, 'sha256' => $hash]);

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="RIPS_' . $r['documento'] . '.json"');
        header('Cache-Control: no-store');
        header('Content-Length: ' . strlen($json));
        echo $json;
        exit();
    }

    // --- REGISTRAR EL CUV que devuelve el validador del Ministerio (MUV) ---
    if ($action === 'registrar_cuv') {
        [$facturaId, $notaId] = documentoSolicitado();
        $cuv = trim($_POST['cuv'] ?? '');
        if (!preg_match('/^[A-Za-z0-9]{20,120}$/', $cuv)) {
            responderJson(['status' => 'warning', 'message' => 'El CUV no es válido (solo letras y números).']);
        }
        $stmt = $pdo->prepare("SELECT g.id FROM rips_generados g INNER JOIN facturas f ON f.id = g.factura_id
                               WHERE g.factura_id = ? AND g.nota_id <=> ? AND g.clinica_id = ? AND " . sqlEnSedes('f.centro_id') . "
                               ORDER BY g.id DESC LIMIT 1");
        $stmt->execute([$facturaId, $notaId, $clinica_id]);
        $ripsId = $stmt->fetchColumn();
        if (!$ripsId) {
            responderJson(['status' => 'warning', 'message' => 'Primero descargue el RIPS de este documento y valídelo en el MUV.']);
        }
        $pdo->prepare("UPDATE rips_generados SET cuv = ?, estado_muv = 'validado' WHERE id = ?")->execute([$cuv, $ripsId]);
        auditar($pdo, 'rips', 'registrar_cuv', $ripsId, "Registró el CUV del RIPS", null, ['cuv' => $cuv]);
        responderJson(['status' => 'success', 'message' => 'CUV registrado.']);
    }

    responderJson(['status' => 'error', 'message' => 'Acción no válida.']);
} catch (Throwable $e) {
    responderJson(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
}
