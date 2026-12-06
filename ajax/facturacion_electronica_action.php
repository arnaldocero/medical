<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
session_start();
// Seguridad: sesión activa + permiso del módulo (valida también el token CSRF en POST)
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('financiero.facturacion_electronica');

require_once '../config/db.php';
require_once '../config/facturacion_electronica.php';

$action = $_REQUEST['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);

function responder(array $datos): void
{
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    // --- CONFIGURACIÓN DEL PROVEEDOR DE LA SEDE DE TRABAJO ---
    if ($action === 'guardar_config') {
        $centro = sedeActual();
        if (!$centro) {
            responder(['status' => 'warning', 'message' => 'Cambie a una sede específica (menú superior) para configurar su proveedor.']);
        }
        $proveedor = $_POST['proveedor'] ?? 'ninguno';
        $ambiente = $_POST['ambiente'] ?? 'pruebas';
        if (!isset(FE_CONECTORES[$proveedor]) || !isset(FE_AMBIENTES[$ambiente])) {
            responder(['status' => 'warning', 'message' => 'Proveedor o ambiente no válido.']);
        }
        $apiUrl = trim($_POST['api_url'] ?? '') ?: null;
        if ($apiUrl !== null && !preg_match('#^https://#i', $apiUrl)) {
            responder(['status' => 'warning', 'message' => 'La dirección del servicio del proveedor debe empezar por https://']);
        }
        $usuario = mb_substr(trim($_POST['usuario'] ?? ''), 0, 150) ?: null;
        $testSet = mb_substr(trim($_POST['test_set_id'] ?? ''), 0, 100) ?: null;
        $automatico = ($_POST['envio_automatico'] ?? '1') === '1' ? 1 : 0;

        $antes = feConfiguracion($pdo, $centro);
        $credencial = $antes['credencial_cifrada'] ?? null;
        $nueva = (string) ($_POST['credencial'] ?? '');
        if ($nueva !== '') {
            $credencial = feCifrar($nueva);   // exige FE_CLAVE_CIFRADO en el .env
        }

        $pdo->prepare("INSERT INTO fe_configuracion (clinica_id, centro_id, proveedor, ambiente, api_url, usuario, credencial_cifrada, test_set_id, envio_automatico, actualizado_por)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE proveedor = VALUES(proveedor), ambiente = VALUES(ambiente), api_url = VALUES(api_url), usuario = VALUES(usuario),
                           credencial_cifrada = VALUES(credencial_cifrada), test_set_id = VALUES(test_set_id), envio_automatico = VALUES(envio_automatico),
                           actualizado_por = VALUES(actualizado_por)")
            ->execute([$clinica_id, $centro, $proveedor, $ambiente, $apiUrl, $usuario, $credencial, $testSet, $automatico, intval($_SESSION['id'])]);

        $sinSecreto = fn($c) => ['proveedor' => $c['proveedor'], 'ambiente' => $c['ambiente'], 'api_url' => $c['api_url'], 'usuario' => $c['usuario'],
            'test_set_id' => $c['test_set_id'], 'envio_automatico' => (int) $c['envio_automatico'], 'credencial' => $c['credencial_cifrada'] ? 'guardada' : 'sin credencial'];
        auditar($pdo, 'factura_electronica', 'configurar', $centro, 'Configuró el proveedor de facturación electrónica de la sede',
            $sinSecreto($antes), $sinSecreto(feConfiguracion($pdo, $centro)));
        responder(['status' => 'success', 'message' => 'Configuración guardada.']);
    }

    // --- FACTURAS Y NOTAS DEL PERIODO CON SU ESTADO ANTE LA DIAN ---
    if ($action === 'listar') {
        $desde = $_GET['desde'] ?? '';
        $hasta = $_GET['hasta'] ?? '';
        if (!DateTime::createFromFormat('Y-m-d', $desde) || !DateTime::createFromFormat('Y-m-d', $hasta) || $desde > $hasta) {
            responder(['status' => 'error', 'message' => 'Rango de fechas no válido.']);
        }
        $stmt = $pdo->prepare("SELECT d.* FROM (
                                   SELECT f.id AS factura_id, NULL AS nota_id, 'factura' AS tipo, f.numero_factura AS numero, f.fecha_emision AS fecha, f.total,
                                          f.estado AS estado_factura, u.nombre AS paciente, f.centro_id
                                   FROM facturas f INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                                   WHERE f.clinica_id = ? AND " . sqlEnSedes('f.centro_id') . " AND DATE(f.fecha_emision) BETWEEN ? AND ?
                                   UNION ALL
                                   SELECT f.id, n.id, 'nota_credito', n.numero_nota, n.fecha_emision, n.total, 'NOTA CRÉDITO', u.nombre, n.centro_id
                                   FROM notas_credito n INNER JOIN facturas f ON f.id = n.factura_id INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                                   WHERE n.clinica_id = ? AND " . sqlEnSedes('n.centro_id') . " AND DATE(n.fecha_emision) BETWEEN ? AND ?
                               ) d ORDER BY d.fecha DESC");
        $stmt->execute([$clinica_id, $desde, $hasta, $clinica_id, $desde, $hasta]);
        $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($docs as &$d) {
            $reg = feRegistro($pdo, (int) $d['factura_id'], $d['nota_id'] ? (int) $d['nota_id'] : null);
            $d['estado_dian'] = $reg['estado'] ?? 'pendiente';
            $d['cufe'] = $reg['cufe'] ?? null;
            $d['mensaje'] = $reg['mensaje'] ?? null;
            $d['proveedor'] = $reg['proveedor'] ?? null;
            $d['intentos'] = (int) ($reg['intentos'] ?? 0);
            $d['fecha_txt'] = date('d/m/Y h:i A', strtotime($d['fecha']));
        }
        responder(['status' => 'success', 'data' => $docs]);
    }

    // --- ENVIAR (O REINTENTAR) UN DOCUMENTO ---
    if ($action === 'enviar') {
        $facturaId = intval($_POST['factura_id'] ?? 0);
        $notaId = intval($_POST['nota_id'] ?? 0) ?: null;
        $r = feEnviar($pdo, $facturaId, $clinica_id, $notaId, intval($_SESSION['id']));
        responder(['status' => $r['ok'] ? 'success' : 'warning', 'estado' => $r['estado'], 'message' => $r['mensaje'], 'cufe' => $r['cufe']]);
    }

    // --- VER: documento que se envió (o que se enviaría) y la respuesta ---
    if ($action === 'ver') {
        $facturaId = intval($_GET['factura_id'] ?? 0);
        $notaId = intval($_GET['nota_id'] ?? 0) ?: null;
        $previa = feConstruirDocumento($pdo, $facturaId, $clinica_id, $notaId);
        if (!$previa['factura']) {
            responder(['status' => 'error', 'message' => implode(' ', $previa['errores'])]);
        }
        $reg = feRegistro($pdo, $facturaId, $notaId);
        responder([
            'status' => 'success',
            'errores' => $previa['errores'],
            'documento' => $reg && $reg['documento'] ? json_decode($reg['documento'], true) : $previa['documento'],
            'registro' => $reg ? ['estado' => $reg['estado'], 'cufe' => $reg['cufe'], 'mensaje' => $reg['mensaje'], 'proveedor' => $reg['proveedor'],
                'ambiente' => $reg['ambiente'], 'intentos' => (int) $reg['intentos'], 'fecha' => $reg['fecha_respuesta'], 'qr_url' => $reg['qr_url']] : null,
        ]);
    }

    responder(['status' => 'error', 'message' => 'Acción no válida.']);
} catch (Throwable $e) {
    responder(['status' => 'error', 'message' => $e instanceof FEConfiguracionException ? $e->getMessage() : mensajeErrorInterno($e)]);
}
