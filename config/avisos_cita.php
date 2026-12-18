<?php
/**
 * Avisos de citas al paciente por correo: agendada, reprogramada, cancelada y recordatorio del día anterior.
 *
 * - Se apagan por clínica con el módulo "avisos_citas".
 * - El correo NO lleva datos de salud: ni el servicio ni el motivo de la consulta.
 * - Un fallo al avisar nunca detiene la operación. scripts/recordatorios_citas.php reintenta los fallidos.
 */
require_once __DIR__ . '/correo.php';
require_once __DIR__ . '/clinica.php';

const AVISO_CITA_INTENTOS = 3;

function fechaLargaCita(string $fecha): string
{
    $t = strtotime($fecha);
    $dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    return $dias[date('w', $t)] . ' ' . date('j', $t) . ' de ' . $meses[date('n', $t)] . ' de ' . date('Y', $t);
}

function datosAvisoCita(PDO $pdo, int $citaId): ?array
{
    $stmt = $pdo->prepare('SELECT cm.id, cm.clinica_id, cm.fecha_cita, cm.hora_inicio, cm.estado, p.nombre AS paciente, p.email, pd.telefono_contacto AS tel_paciente, m.nombre AS medico,
                                  s.nombre_centro AS sede, s.direccion, s.ciudad, s.telefono, con.nombre_consultorio AS consultorio, cl.nombre_clinica AS clinica, cl.telefono AS tel_clinica
                           FROM citas_medicas cm INNER JOIN usuarios_clinicas p ON p.id = cm.paciente_id LEFT JOIN pacientes_datos pd ON pd.usuario_id = p.id
                           INNER JOIN usuarios_clinicas m ON m.id = cm.medico_id INNER JOIN centros_medicos s ON s.id = cm.centro_id
                           INNER JOIN consultorios con ON con.id = cm.consultorio_id INNER JOIN clientes_clinicas cl ON cl.id = cm.clinica_id
                           WHERE cm.id = ?');
    $stmt->execute([$citaId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** [asunto, contenido HTML] del aviso. */
function contenidoAvisoCita(PDO $pdo, array $c, string $tipo): array
{
    $h = fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
    $hora = date('h:i A', strtotime($c['hora_inicio']));
    $cuando = fechaLargaCita($c['fecha_cita']) . ", $hora";
    $telefono = trim((string) ($c['telefono'] ?: $c['tel_clinica']));
    $llamar = $telefono !== '' ? ' al <strong>' . $h($telefono) . '</strong>' : ' a la clínica';

    $textos = [
        'agendada'     => ["Su cita del " . date('d/m/Y', strtotime($c['fecha_cita'])), 'Su cita quedó agendada.', "Si no puede asistir, avísenos con tiempo$llamar."],
        'reprogramada' => ['Su cita cambió de horario', 'Su cita cambió. Estos son los datos nuevos:', "Si este horario no le sirve, comuníquese$llamar."],
        'cancelada'    => ['Su cita fue cancelada', 'Su cita fue cancelada.', "Si necesita una nueva cita, o si no pidió cancelarla, comuníquese$llamar."],
        'recordatorio' => ['Recordatorio: su cita es ' . ($c['fecha_cita'] === date('Y-m-d') ? 'hoy' : 'mañana') . " a las $hora", 'Le recordamos su próxima cita.', "Si no puede asistir, avísenos$llamar."],
    ];
    [$asunto, $intro, $cierre] = $textos[$tipo];

    $filas = ['Fecha' => "<strong>$cuando</strong>", 'Médico' => $h($c['medico'])];
    if ($tipo === 'reprogramada') {
        $stmt = $pdo->prepare("SELECT fecha_anterior, hora_anterior FROM citas_cambios WHERE cita_id = ? AND tipo = 'reprogramada' ORDER BY id DESC LIMIT 1");
        $stmt->execute([$c['id']]);
        if ($a = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $filas['Antes era'] = '<s>' . fechaLargaCita($a['fecha_anterior']) . ', ' . date('h:i A', strtotime($a['hora_anterior'])) . '</s>';
        }
    }
    if ($tipo !== 'cancelada') {
        $filas['Lugar'] = $h($c['sede']) . ', ' . $h($c['consultorio']) . (trim((string) $c['direccion']) !== '' ? '<br>' . $h(trim($c['direccion'] . ' ' . $c['ciudad'])) : '');
    }
    $tabla = '';
    foreach ($filas as $k => $v) {
        $tabla .= '<tr><td style="padding:6px 16px 6px 0;color:#666;vertical-align:top;">' . $k . '</td><td style="padding:6px 0;">' . $v . '</td></tr>';
    }
    return [$asunto, '<p>Hola, ' . $h($c['paciente']) . ".</p><p>$intro</p><table style=\"border-collapse:collapse;font-size:14px;\">$tabla</table><p>$cierre</p>"];
}

/** Envía (o reintenta) un aviso ya registrado. */
function intentarAvisoCita(PDO $pdo, int $avisoId, array $cita, string $tipo, string $email): bool
{
    $pdo->prepare('UPDATE avisos_cita SET intentos = intentos + 1 WHERE id = ?')->execute([$avisoId]);
    [$asunto, $html] = contenidoAvisoCita($pdo, $cita, $tipo);
    $ok = (bool) enviarCorreo($email, $asunto, $html, $cita['clinica']);
    $pdo->prepare("UPDATE avisos_cita SET estado = ?, enviado = IF(? = 1, NOW(), NULL) WHERE id = ?")->execute([$ok ? 'enviado' : 'fallido', (int) $ok, $avisoId]);
    return $ok;
}

/** Registra y envía un aviso. Devuelve true (enviado), false (falló) o null (no hay a quién o la cita ya pasó). */
function enviarAvisoCita(PDO $pdo, array $cita, string $tipo): ?bool
{
    if (!filter_var((string) $cita['email'], FILTER_VALIDATE_EMAIL) || "{$cita['fecha_cita']} {$cita['hora_inicio']}" <= date('Y-m-d H:i:s')) {
        return null;
    }
    $pdo->prepare('INSERT INTO avisos_cita (cita_id, tipo, email, fecha_cita, hora) VALUES (?, ?, ?, ?, ?)')
        ->execute([$cita['id'], $tipo, $cita['email'], $cita['fecha_cita'], $cita['hora_inicio']]);
    return intentarAvisoCita($pdo, (int) $pdo->lastInsertId(), $cita, $tipo, $cita['email']);
}

/**
 * Para las pantallas: avisa al paciente y devuelve el texto que se añade al mensaje de recepción.
 * Llamar DESPUÉS del commit.
 */
function avisarCitaAlPaciente(PDO $pdo, int $citaId, string $tipo): string
{
    if (!moduloActivo('avisos_citas')) {
        return '';
    }
    try {
        $cita = datosAvisoCita($pdo, $citaId);
        if (!$cita || "{$cita['fecha_cita']} {$cita['hora_inicio']}" <= date('Y-m-d H:i:s')) {
            return '';
        }
        $ok = enviarAvisoCita($pdo, $cita, $tipo);
        if ($ok) {
            return " Se avisó al paciente por correo ({$cita['email']}).";
        }
        $llame = trim((string) $cita['tel_paciente']) !== '' ? " Avísele al {$cita['tel_paciente']}." : ' Avísele por teléfono.';
        return ($ok === null ? ' El paciente no tiene correo registrado.' : ' No se pudo enviar el correo al paciente.') . $llame;
    } catch (Throwable $e) {
        error_log('Aviso de cita #' . $citaId . ': ' . $e->getMessage());
        return ' No se pudo enviar el correo al paciente.';
    }
}
