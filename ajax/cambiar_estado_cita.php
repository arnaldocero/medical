<?php
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('citas.estados');
require_once '../config/db.php';

header('Content-Type: application/json');

// 1. Validar sesión activa
if (!isset($_SESSION['clinica'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión expirada']);
    exit;
}

$clinica_id   = $_SESSION['clinica'];
$cita_id      = $_POST['id'] ?? '';
$nuevo_estado = $_POST['estado'] ?? '';

// 2. Validar parámetros obligatorios
if (empty($cita_id) || empty($nuevo_estado)) {
    echo json_encode(['status' => 'error', 'message' => 'Datos incompletos para actualizar el estado']);
    exit;
}

// 3. Validar que el estado pertenezca a tu ENUM de la base de datos
// (cancelar y reprogramar van por cambios_cita_action.php, que pide el motivo)
$estados_permitidos = ['Asignada', 'En Sala', 'Atendida'];
if (!in_array($nuevo_estado, $estados_permitidos)) { 
    echo json_encode(['status' => 'error', 'message' => 'El estado enviado no es válido']);
    exit;
}

try {
    // 4. Ejecutar la actualización resguardando la clínica actual
    $sql = "UPDATE citas_medicas 
            SET estado = ?, fecha_actualizacion = CURRENT_TIMESTAMP 
            WHERE id = ? AND clinica_id = ? AND estado NOT IN ('Cancelada', 'Atendida') AND " . sqlEnSedes('centro_id') . ' AND ' . sqlMedicoAsistido('medico_id');
    
    $antesAud = filaAuditoria($pdo, 'SELECT estado FROM citas_medicas WHERE id = ? AND clinica_id = ?', [$cita_id, $clinica_id]);
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$nuevo_estado, $cita_id, $clinica_id]);

    if ($stmt->rowCount() > 0) {
        // Mensaje estético personalizado para SweetAlert
        $mensaje = "La cita ha sido modificada a: " . $nuevo_estado;
        if ($nuevo_estado === 'En Sala')  $mensaje = "El paciente ingresó correctamente a la Sala de Espera.";
        
        auditar($pdo, 'cita', 'cambiar_estado', $cita_id, "Cambió la cita #$cita_id a '$nuevo_estado'", $antesAud, ['estado' => $nuevo_estado]);
        echo json_encode(['status' => 'success', 'message' => $mensaje]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'No hubo cambios: la cita ya está cancelada o atendida, o no es de su sede.']);
    }

} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
}