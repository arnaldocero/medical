<?php
/**
 * Cancelar y reprogramar citas (Control de Estados).
 *  - preparar: datos de la cita, médicos de la sede, impedimentos y cambios anteriores
 *  - horas: horarios libres de un médico para mover la cita
 *  - cancelar / reprogramar: con motivo y quién lo pidió
 */
ini_set('display_errors', 0);
session_start();
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('citas.estados');
require_once '../config/db.php';
require_once '../config/agenda.php';
require_once '../config/avisos_cita.php';
header('Content-Type: application/json; charset=utf-8');

function responderCita(string $status, string $message, array $extra = []): void
{
    echo json_encode(['status' => $status, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    $action = $_REQUEST['action'] ?? '';
    $id = intval($_REQUEST['id'] ?? 0);

    if ($action === 'preparar') {
        $cita = citaParaCambiar($pdo, $id) ?? responderCita('error', 'Cita no encontrada.');
        // Médicos de la sede; un asistente solo ve al suyo
        $stmt = $pdo->prepare('SELECT u.id, u.nombre FROM usuarios_clinicas u INNER JOIN asignacion_centros a ON a.usuario_id = u.id AND a.centro_id = ?
                               WHERE u.clinica_id = ? AND u.rol_id IN (' . listaSqlRoles(ROLES_MEDICOS) . ') AND ' . sqlMedicoAsistido('u.id') . '
                                 AND u.estado = 1 AND EXISTS (SELECT 1 FROM disponibilidad_medica d WHERE d.usuario_id = u.id AND d.centro_id = a.centro_id AND d.estado = 1)
                               ORDER BY u.nombre');
        $stmt->execute([$cita['centro_id'], $cita['clinica_id']]);
        $medicos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = $pdo->prepare('SELECT cc.*, u.nombre AS usuario FROM citas_cambios cc LEFT JOIN usuarios_clinicas u ON u.id = cc.usuario_id WHERE cc.cita_id = ? ORDER BY cc.id DESC');
        $stmt->execute([$id]);
        $cambios = array_map(fn($c) => ['antes' => textoFechaCita($c['fecha_anterior'], $c['hora_anterior']), 'motivo' => $c['motivo'], 'pidio' => $c['solicitado_por'],
            'usuario' => $c['usuario'], 'fecha' => date('d/m/Y h:i A', strtotime($c['fecha']))], $stmt->fetchAll(PDO::FETCH_ASSOC));
        responderCita('success', '', ['cita' => ['id' => (int) $cita['id'], 'paciente' => $cita['paciente'], 'medico' => $cita['medico'], 'medico_id' => (int) $cita['medico_id'],
            'sede' => $cita['sede'], 'cuando' => textoFechaCita($cita['fecha_cita'], $cita['hora_inicio']), 'fecha' => $cita['fecha_cita'], 'factura' => $cita['factura']],
            'medicos' => $medicos, 'cambios' => $cambios, 'no_cancelar' => impedimentoCambioCita($cita, 'cancelar'), 'no_reprogramar' => impedimentoCambioCita($cita, 'reprogramar')]);
    }

    if ($action === 'horas') {
        $cita = citaParaCambiar($pdo, $id) ?? responderCita('error', 'Cita no encontrada.');
        $medico = intval($_GET['medico_id'] ?? 0);
        validarMedicoAsistidoAJAX($medico);
        if (!usuarioEnSede($pdo, $medico, $cita['centro_id'])) {
            responderCita('error', 'El médico no atiende en la sede de la cita.');
        }
        echo json_encode(horariosDisponibles($pdo, $medico, (int) $cita['centro_id'], (string) ($_GET['fecha'] ?? ''), $id), JSON_UNESCAPED_UNICODE);
        exit();
    }

    if (!in_array($action, ['cancelar', 'reprogramar'], true) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        responderCita('error', 'Acción no válida.');
    }

    $motivo = mb_substr(trim($_POST['motivo'] ?? ''), 0, 300);
    $solicita = $_POST['solicitado_por'] ?? '';
    if (!in_array($solicita, ['paciente', 'clinica'], true) || mb_strlen($motivo) < 5) {
        responderCita('warning', 'Indique quién lo pidió y el motivo (mínimo 5 letras).');
    }

    $pdo->beginTransaction();
    $medico = intval($_POST['medico_id'] ?? 0);
    if ($action === 'reprogramar') {
        bloquearAgendaMedico($pdo, $medico);
    }
    $cita = citaParaCambiar($pdo, $id, true);
    $impedimento = $cita ? impedimentoCambioCita($cita, $action) : 'Cita no encontrada.';
    if ($impedimento) {
        throw new Exception($impedimento);
    }
    $antes = ['fecha' => $cita['fecha_cita'], 'hora' => $cita['hora_inicio'], 'medico' => $cita['medico'], 'estado' => $cita['estado']];
    $cuando = textoFechaCita($cita['fecha_cita'], $cita['hora_inicio']);

    if ($action === 'cancelar') {
        $pdo->prepare("UPDATE citas_medicas SET estado = 'Cancelada' WHERE id = ?")->execute([$id]);
        registrarCambioCita($pdo, $cita, 'cancelada', $solicita, $motivo);
        $pdo->commit();
        auditar($pdo, 'cita', 'cancelar', $id, "Canceló la cita #$id de {$cita['paciente']} ($cuando): $motivo", $antes, ['estado' => 'Cancelada', 'solicitado_por' => $solicita, 'motivo' => $motivo]);
        responderCita('success', 'El horario quedó libre.' . avisarCitaAlPaciente($pdo, $id, 'cancelada'));
    }

    // Reprogramar: el horario debe estar libre en la agenda del médico; el consultorio sale de esa agenda
    $fecha = (string) ($_POST['fecha'] ?? '');
    $hora = (string) ($_POST['hora'] ?? '');
    $nombreMedico = $pdo->prepare('SELECT nombre FROM usuarios_clinicas WHERE id = ? AND clinica_id = ? AND estado = 1 AND rol_id IN (' . listaSqlRoles(ROLES_MEDICOS) . ') AND ' . sqlMedicoAsistido('id'));
    $nombreMedico->execute([$medico, $cita['clinica_id']]);
    $nombreMedico = $nombreMedico->fetchColumn();
    if (!$nombreMedico || !usuarioEnSede($pdo, $medico, $cita['centro_id'])) {
        throw new Exception('Elija un médico activo de la sede de la cita.');
    }
    if ($fecha === $cita['fecha_cita'] && $hora === substr($cita['hora_inicio'], 0, 5) && $medico === (int) $cita['medico_id']) {
        throw new Exception('La cita ya está en ese horario.');
    }
    $libres = horariosDisponibles($pdo, $medico, (int) $cita['centro_id'], $fecha, $id);
    if ($libres['status'] !== 'success') {
        throw new Exception($libres['message']);
    }
    $bloque = array_column($libres['horas'], null, 'valor')[$hora] ?? null;
    if (!$bloque) {
        throw new Exception('Ese horario ya no está libre. Elija otra hora.');
    }
    $pdo->prepare("UPDATE citas_medicas SET fecha_cita = ?, hora_inicio = ?, hora_fin = ?, medico_id = ?, consultorio_id = ?, estado = 'Asignada' WHERE id = ?")
        ->execute([$fecha, "$hora:00", $bloque['fin'], $medico, $bloque['consultorio_id'], $id]);
    registrarCambioCita($pdo, $cita, 'reprogramada', $solicita, $motivo, ['fecha' => $fecha, 'hora' => "$hora:00", 'medico' => $medico]);
    $pdo->commit();
    $nuevo = textoFechaCita($fecha, $hora);
    auditar($pdo, 'cita', 'reprogramar', $id, "Reprogramó la cita #$id de {$cita['paciente']}: del $cuando al $nuevo. Motivo: $motivo", $antes,
        ['fecha' => $fecha, 'hora' => "$hora:00", 'medico' => $nombreMedico, 'estado' => 'Asignada', 'solicitado_por' => $solicita, 'motivo' => $motivo]);
    responderCita('success', "Nueva cita: $nuevo con $nombreMedico." . ($cita['factura'] ? ' Conserva el pago.' : '') . avisarCitaAlPaciente($pdo, $id, 'reprogramada'), ['fecha' => $fecha]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responderCita('error', mensajeErrorInterno($e));
}
