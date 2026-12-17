<?php
/** Registro rápido de paciente desde la caja Particular o la Agenda (config/pacientes.php). */
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');
session_start();
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX(['particular.admision', 'citas.agendar', 'pacientes.gestionar']);
require_once '../config/db.php';
require_once '../config/pacientes.php';

$responder = function (array $d) {
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit();
};
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $responder(['status' => 'warning', 'message' => 'Método no permitido.']);
    }
    // Sede donde queda el paciente: la sede activa; si trabaja en "todas las sedes", la elegida en la pantalla o la primera visible
    $centroId = sedeActual();
    if (!$centroId) {
        $pedido = (int) ($_POST['centro_id'] ?? 0);
        $visibles = sedesVisibles();
        $centroId = $pedido && puedeVerSede($pedido) ? $pedido : ($visibles[0] ?? 0);
    }
    if (!$centroId) {
        $responder(['status' => 'warning', 'message' => 'Su usuario no tiene una sede asignada.']);
    }
    $origen = ($_POST['origen'] ?? '') === 'agenda' ? 'la agenda' : 'la caja particular';
    $responder(registrarPacienteRapido($pdo, $_POST, (int) $_SESSION['clinica'], (int) $centroId, $origen));
} catch (Throwable $e) {
    error_log('paciente_rapido: ' . $e->getMessage());
    $responder(['status' => 'error', 'message' => 'No se pudo registrar el paciente.']);
}
