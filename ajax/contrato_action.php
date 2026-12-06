<?php
ini_set('display_errors', 0); 
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('financiero.contratos');

if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) {
    echo json_encode(["status" => "error", "message" => "Acceso denegado."]);
    exit();
}

require_once '../config/db.php';
require_once '../config/rips.php';

/** Datos de salud del contrato (tablas oficiales modalidadPago y coberturaPlan). Devuelve [datos, error]. */
function datosSaludContratoPost(PDO $pdo): array
{
    $d = [$_POST['modalidad_pago'] ?? '04', $_POST['cobertura_plan'] ?? '01', mb_substr(trim($_POST['numero_poliza'] ?? ''), 0, 50) ?: null];
    if (!codigoEnCatalogo($pdo, 'modalidadPago', $d[0]) || !codigoEnCatalogo($pdo, 'coberturaPlan', $d[1])) {
        return [$d, 'Seleccione la modalidad de pago y la cobertura o plan de beneficios.'];
    }
    return [$d, null];
} 

$action = $_POST['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);

if (ob_get_length()) ob_clean();

try {
    // --- ACCIÓN: LISTAR CONTRATOS VINCULADOS ---
    if ($action === 'listar') {
        $query = "SELECT c.id, c.numero_contrato, e.nombre AS nombre_eps, m.nombre_manual, 
                         c.fecha_inicio, c.fecha_fin, c.estado, c.modalidad_pago, c.cobertura_plan, c.numero_poliza 
                  FROM contratos c
                  INNER JOIN eps e ON c.eps_id = e.id
                  INNER JOIN manuales m ON c.manual_id = m.id
                  WHERE c.clinica_id = ? 
                  ORDER BY c.estado DESC, c.fecha_fin ASC";
                  
        $stmt = $pdo->prepare($query);
        $stmt->execute([$clinica_id]);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
        exit();
    }

    // --- ACCIÓN: REGISTRAR CONTRATO ---
    if ($action === 'registrar') {
        $eps_id = intval($_POST['eps_id'] ?? 0);
        $manual_id = intval($_POST['manual_id'] ?? 0);
        $numero_contrato = trim($_POST['numero_contrato'] ?? '');
        $objeto_contrato = trim($_POST['objeto_contrato'] ?? '');
        $fecha_inicio = $_POST['fecha_inicio'] ?? '';
        $fecha_fin = $_POST['fecha_fin'] ?? '';
        $porcentaje = floatval($_POST['porcentaje_cobertura'] ?? 100);

        if ($eps_id === 0 || $manual_id === 0 || empty($numero_contrato) || empty($fecha_inicio) || empty($fecha_fin)) {
            echo json_encode(["status" => "warning", "message" => "Por favor, completa todos los campos mandatorios."]);
            exit();
        }

        // Validación lógica de fechas
        if (strtotime($fecha_inicio) > strtotime($fecha_fin)) {
            echo json_encode(["status" => "warning", "message" => "La fecha de inicio no puede ser posterior a la fecha de finalización."]);
            exit();
        }

        [$salud, $errorSalud] = datosSaludContratoPost($pdo);
        if ($errorSalud) {
            echo json_encode(["status" => "warning", "message" => $errorSalud]);
            exit();
        }

        // Inserción segura parametrizada
        $query = "INSERT INTO contratos (clinica_id, eps_id, manual_id, numero_contrato, objeto_contrato, fecha_inicio, fecha_fin, porcentaje_cobertura,
                                         modalidad_pago, cobertura_plan, numero_poliza, estado) 
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
        $stmt = $pdo->prepare($query);
        $stmt->execute(array_merge([$clinica_id, $eps_id, $manual_id, $numero_contrato, $objeto_contrato, $fecha_inicio, $fecha_fin, $porcentaje], $salud));

        echo json_encode(["status" => "success", "message" => "Contrato legalizado e integrado al sistema con éxito."]);
        exit();
    }

    // --- ACCIÓN: DATOS DE SALUD (factura electrónica) ---
    if ($action === 'salud') {
        $id = intval($_POST['contrato_id'] ?? 0);
        [$salud, $errorSalud] = datosSaludContratoPost($pdo);
        if ($errorSalud) {
            echo json_encode(["status" => "warning", "message" => $errorSalud]);
            exit();
        }
        $antes = filaAuditoria($pdo, 'SELECT numero_contrato, modalidad_pago, cobertura_plan, numero_poliza FROM contratos WHERE id = ? AND clinica_id = ?', [$id, $clinica_id]);
        if (!$antes) {
            echo json_encode(["status" => "warning", "message" => "Contrato no encontrado."]);
            exit();
        }
        $pdo->prepare("UPDATE contratos SET modalidad_pago = ?, cobertura_plan = ?, numero_poliza = ? WHERE id = ? AND clinica_id = ?")
            ->execute(array_merge($salud, [$id, $clinica_id]));
        auditar($pdo, 'contrato', 'editar', $id, "Actualizó los datos de salud del contrato {$antes['numero_contrato']}", $antes,
            filaAuditoria($pdo, 'SELECT numero_contrato, modalidad_pago, cobertura_plan, numero_poliza FROM contratos WHERE id = ?', [$id]));
        echo json_encode(["status" => "success", "message" => "Datos de salud del contrato actualizados."]);
        exit();
    }

    // --- ACCIÓN: CAMBIAR ESTADO ---
    if ($action === 'estado') {
        $id = intval($_POST['contrato_id'] ?? 0);
        $nuevo_estado = intval($_POST['nuevo_estado'] ?? 0);

        $stmt = $pdo->prepare("UPDATE contratos SET estado = ? WHERE id = ? AND clinica_id = ?");
        $stmt->execute([$nuevo_estado, $id, $clinica_id]);

        echo json_encode(["status" => "success", "message" => "El estado del contrato ha sido actualizado."]);
        exit();
    }

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => mensajeErrorInterno($e)]);
    exit();
}