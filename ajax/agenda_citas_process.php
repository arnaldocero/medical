<?php
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('citas.agendar');
require_once '../config/db.php'; 
require_once '../config/agenda.php';
require_once '../config/avisos_cita.php';

header('Content-Type: application/json');

if (!isset($_SESSION['clinica'])) {
    echo json_encode(['status' => 'error', 'message' => 'Sesión no activa']);
    exit;
}

$clinica_id = $_SESSION['clinica'];
$action = $_GET['action'] ?? '';

switch ($action) {

    case 'obtener_consultorios':
        $centro_id = validarSedeAJAX($_GET['centro_id'] ?? 0);
        try {
            $stmt = $pdo->prepare("SELECT id, nombre_consultorio FROM consultorios WHERE centro_id = ? AND clinica_id = ? AND estado = 1");
            $stmt->execute([$centro_id, $clinica_id]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Exception $e) {
            echo json_encode([]);
        }
        break;

        case 'obtener_horas_disponibles':
            $medico_id = intval($_GET['medico_id'] ?? 0);
            $centro_id = intval($_GET['centro_id'] ?? 0);
            $fecha     = (string) ($_GET['fecha'] ?? '');
            if (!$medico_id || !$centro_id || $fecha === '') {
                echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros de consulta']);
                exit;
            }
            validarSedeAJAX($centro_id);
            validarMedicoAsistidoAJAX($medico_id);
            try {
                $res = horariosDisponibles($pdo, $medico_id, $centro_id, $fecha);
                if ($res['status'] === 'success') {
                    // Servicios activos con su valor de referencia (ver serviciosParaCita en config/clinica.php)
                    $res['servicios'] = serviciosParaCita($pdo, $clinica_id);
                }
                echo json_encode($res);
            } catch (Exception $e) {
                echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
            }
            break;

    case 'guardar':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit;

        $paciente_id    = $_POST['paciente_id'] ?? '';
        $medico_id      = $_POST['medico_id'] ?? '';
        $centro_id      = $_POST['centro_id'] ?? '';
        $consultorio_id = $_POST['consultorio_id'] ?? '';
        $servicio_id    = $_POST['servicio_id'] ?? '';
        $fecha_cita     = $_POST['fecha_cita'] ?? '';
        $hora_inicio    = $_POST['hora_inicio'] ?? '';
        $duracion       = $_POST['duracion_calculada'] ?? 20; 
        $valor_cita     = $_POST['valor_cita'] ?? 0;
        $motivo         = $_POST['motivo_consulta'] ?? '';

        // Sede, paciente, médico y consultorio deben corresponder a la sede de la cita
        validarSedeAJAX($centro_id);
        validarMedicoAsistidoAJAX($medico_id);
        if (!usuarioEnSede($pdo, $paciente_id, $centro_id)) {
            responderErrorSede('El paciente no está vinculado a esta sede. Vincúlelo desde Gestión Pacientes.');
        }
        if (!usuarioEnSede($pdo, $medico_id, $centro_id)) {
            responderErrorSede('El médico no está asignado a esta sede.');
        }
        if (!consultorioEnSede($pdo, $consultorio_id, $centro_id)) {
            responderErrorSede('El consultorio no pertenece a la sede seleccionada.');
        }

        $hora_inicio = date('H:i:s', strtotime($hora_inicio));
        $hora_fin = date('H:i:s', strtotime("+$duracion minutes", strtotime($hora_inicio)));

        try {
            $pdo->beginTransaction();
            bloquearAgendaMedico($pdo, (int) $medico_id);   // dos personas no toman el mismo horario
            $checkSql = "SELECT COUNT(*) FROM citas_medicas 
                         WHERE medico_id = :medico_id AND fecha_cita = :fecha_cita AND estado != 'Cancelada'
                           AND (hora_inicio < :hora_fin AND hora_fin > :hora_inicio)";
            $stmtCheck = $pdo->prepare($checkSql);
            $stmtCheck->execute([
                ':medico_id'   => (int)$medico_id,
                ':fecha_cita'  => $fecha_cita,
                ':hora_inicio' => $hora_inicio,
                ':hora_fin'    => $hora_fin
            ]);

            if ($stmtCheck->fetchColumn() > 0) {
                echo json_encode(['status' => 'error', 'message' => 'El horario seleccionado acaba de ser ocupado. Por favor elija otra hora.']);
                exit;
            }

            $sqlInsert = "INSERT INTO citas_medicas (clinica_id, paciente_id, medico_id, centro_id, consultorio_id, servicio_id, fecha_cita, hora_inicio, hora_fin, motivo_consulta, valor_cita) 
                          VALUES (:clinica_id, :paciente_id, :medico_id, :centro_id, :consultorio_id, :servicio_id, :fecha_cita, :hora_inicio, :hora_fin, :motivo, :valor_cita)";
            $stmtInsert = $pdo->prepare($sqlInsert);
            $res = $stmtInsert->execute([
                ':clinica_id'     => $clinica_id,
                ':paciente_id'    => (int)$paciente_id,
                ':medico_id'      => (int)$medico_id,
                ':centro_id'      => (int)$centro_id,
                ':consultorio_id' => (int)$consultorio_id,
                ':servicio_id'    => (int)$servicio_id,
                ':fecha_cita'     => $fecha_cita,
                ':hora_inicio'    => $hora_inicio,
                ':hora_fin'       => $hora_fin,
                ':motivo'         => $motivo,
                ':valor_cita'     => $valor_cita
            ]);

            if ($res) {
                $citaAud = $pdo->lastInsertId();
                $pdo->commit();
                auditar($pdo, 'cita', 'crear', $citaAud, "Agendó la cita #$citaAud para el $fecha_cita a las $hora_inicio", null,
                    ['paciente_id' => (int) $paciente_id, 'medico_id' => (int) $medico_id, 'sede' => (int) $centro_id, 'consultorio_id' => (int) $consultorio_id,
                     'servicio_id' => (int) $servicio_id, 'fecha' => $fecha_cita, 'hora' => $hora_inicio, 'valor' => $valor_cita]);
                echo json_encode(['status' => 'success', 'message' => 'Cita agendada.' . avisarCitaAlPaciente($pdo, (int) $citaAud, 'agendada')]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'No se pudo guardar la cita médica.']);
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
        }
        break;
}