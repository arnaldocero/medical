<?php
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('infraestructura.centros');
require_once '../config/db.php';

// Validar que el usuario esté logueado
if (!isset($_SESSION['clinica'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión no válida']);
    exit;
}

$idCentro = $_POST['idCentro'] ?? null;
$clinica_id = $_SESSION['clinica']; // Capturamos el ID del cliente de la sesión
$nombre = $_POST['nombre_centro'];
$nit = trim($_POST['nit'] ?? '');
$ciudad = trim($_POST['ciudad'] ?? '');
$direccion = trim($_POST['direccion'] ?? '');
$email = trim($_POST['email'] ?? '') ?: null;
$telefono = trim($_POST['telefono'] ?? '') ?: null;
// Código de habilitación del prestador en el REPS (12 dígitos): lo exige el RIPS
$codigo_habilitacion = preg_replace('/\D/', '', $_POST['codigo_habilitacion'] ?? '') ?: null;
if ($codigo_habilitacion !== null && strlen($codigo_habilitacion) !== 12) {
    echo json_encode(['status' => 'error', 'message' => 'El código de habilitación REPS debe tener 12 dígitos.']);
    exit;
}

try {
    if ($idCentro) {
        // UPDATE: Validamos que el centro pertenezca a la clínica del usuario por seguridad
        $sql = "UPDATE centros_medicos SET nombre_centro=?, nit=?, codigo_habilitacion=?, email=?, telefono=?, ciudad=?, direccion=? 
                WHERE id=? AND clinica_id=?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$nombre, $nit, $codigo_habilitacion, $email, $telefono, $ciudad, $direccion, $idCentro, $clinica_id]);
        $mensaje = "Centro actualizado correctamente";
    } else {
        // INSERT: Incluimos el clinica_id
        $sql = "INSERT INTO centros_medicos (clinica_id, nombre_centro, nit, codigo_habilitacion, email, telefono, ciudad, direccion) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$clinica_id, $nombre, $nit, $codigo_habilitacion, $email, $telefono, $ciudad, $direccion]);
        $mensaje = "Centro médico registrado con éxito";
    }

    echo json_encode(['status' => 'success', 'message' => $mensaje]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
}