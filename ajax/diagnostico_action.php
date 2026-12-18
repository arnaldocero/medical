<?php
ini_set('display_errors', 0); 
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('diagnosticos.cie10');

// Validación de seguridad de sesión general (Cualquier clínica activa puede consumir esta maestra)
if (!isset($_SESSION['id'])) {
    echo json_encode(["status" => "error", "message" => "Acceso denegado."]);
    exit();
}

require_once '../config/db.php'; 

$action = $_POST['action'] ?? '';

if (ob_get_length()) ob_clean();

try {
    // --- ACCIÓN: LISTAR CON FILTRADO EN TIEMPO REAL (SERVER-SIDE LIGERO) ---
    if ($action === 'listar') {
        $search = trim($_POST['search'] ?? '');
        
        // Si no han escrito nada, limitamos a los primeros 100 por rendimiento
        if (empty($search)) {
            $query = "SELECT id, codigo_cie, descripcion, version FROM diagnosticos WHERE estado = 1 ORDER BY codigo_cie ASC LIMIT 100";
            $stmt = $pdo->prepare($query);
            $stmt->execute();
        } else {
            // Buscamos coincidencia por código o por descripción de la enfermedad
            $query = "SELECT id, codigo_cie, descripcion, version 
                      FROM diagnosticos 
                      WHERE estado = 1 AND (codigo_cie LIKE ? OR descripcion LIKE ?) 
                      ORDER BY codigo_cie ASC LIMIT 150";
            $stmt = $pdo->prepare($query);
            $term = "%$search%";
            $stmt->execute([$term, $term]);
        }
        
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
        exit();
    }

    // El catálogo es común a todas las clínicas: solo lo cambia el proveedor desde su panel (HMSadmin)
    http_response_code(403);
    echo json_encode(["status" => "error", "message" => "El catálogo de diagnósticos es solo de consulta. Si falta un código o hay un error, comuníquese con su proveedor del sistema."], JSON_UNESCAPED_UNICODE);
    exit();

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => mensajeErrorInterno($e)]);
    exit();
}