<?php
/**
 * Horarios libres de un médico y cambios de las citas. Lógica común para agendar y reprogramar.
 */

/** Evita que dos personas tomen el mismo horario: bloquea al médico mientras dura la transacción. */
function bloquearAgendaMedico(PDO $pdo, int $medicoId): void
{
    $pdo->prepare('SELECT id FROM usuarios_clinicas WHERE id = ? FOR UPDATE')->execute([$medicoId]);
}

/**
 * Bloques libres del médico en la sede y fecha, según su agenda. $exceptoCita: cita que se está moviendo (no se cruza consigo misma).
 * Devuelve ['status' => 'success', 'duracion' => min, 'horas' => [['valor','formato','fin','consultorio_id'], ...]]
 * o ['status' => 'no_disponible', 'message' => ...].
 */
function horariosDisponibles(PDO $pdo, int $medicoId, int $centroId, string $fecha, int $exceptoCita = 0): array
{
    $no = fn($m) => ['status' => 'no_disponible', 'message' => $m];
    $dia = DateTime::createFromFormat('!Y-m-d', $fecha);
    if (!$dia || $dia->format('Y-m-d') !== $fecha) {
        return $no('La fecha no es válida.');
    }
    $hoy = date('Y-m-d');
    if ($fecha < $hoy) {
        return $no('No se puede elegir una fecha del pasado.');
    }
    $numDia = (int) $dia->format('N');
    $textoDia = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'][$numDia];

    $losDias = 'los ' . mb_strtolower($textoDia) . ($numDia > 5 ? 's' : '');

    $stmt = $pdo->prepare('SELECT centro_id, consultorio_id, estado, duracion_cita, hora_inicio, hora_fin FROM disponibilidad_medica
                           WHERE usuario_id = ? AND (dia_semana = ? OR dia_semana = ?) ORDER BY hora_inicio');
    $stmt->execute([$medicoId, $numDia, $textoDia]);
    $todas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $agendas = array_values(array_filter($todas, fn($a) => (int) $a['centro_id'] === $centroId && (int) $a['estado'] === 1));
    if (!$agendas) {
        if (!$todas) {
            return $no("El médico no tiene agenda $losDias.");
        }
        return $no(array_filter($todas, fn($a) => (int) $a['centro_id'] === $centroId)
            ? "La agenda del médico $losDias está inactiva en esta sede." : "El médico atiende $losDias, pero en otra sede.");
    }

    $stmt = $pdo->prepare("SELECT hora_inicio, hora_fin FROM citas_medicas WHERE medico_id = ? AND fecha_cita = ? AND estado <> 'Cancelada' AND id <> ?");
    $stmt->execute([$medicoId, $fecha, $exceptoCita]);
    $ocupadas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $horas = [];
    foreach ($agendas as $a) {
        $paso = (int) $a['duracion_cita'] * 60;
        if ($paso <= 0) {
            continue;
        }
        for ($t = strtotime($a['hora_inicio']); $t + $paso <= strtotime($a['hora_fin']); $t += $paso) {
            $inicio = date('H:i:s', $t);
            $fin = date('H:i:s', $t + $paso);
            if ($fecha === $hoy && $inicio <= date('H:i:s')) {
                continue;
            }
            foreach ($ocupadas as $c) {
                if ($inicio < $c['hora_fin'] && $fin > $c['hora_inicio']) {
                    continue 2;
                }
            }
            $horas[] = ['valor' => date('H:i', $t), 'formato' => date('h:i A', $t), 'fin' => $fin, 'consultorio_id' => (int) $a['consultorio_id']];
        }
    }
    return $horas ? ['status' => 'success', 'duracion' => (int) $agendas[0]['duracion_cita'], 'horas' => $horas]
                  : $no('El médico no tiene más horarios libres ese día.');
}

/** Cita de la clínica, en las sedes visibles y (para un asistente) de su médico. Con su factura vigente y si ya tiene historia. */
function citaParaCambiar(PDO $pdo, int $id, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare("SELECT cm.*, p.nombre AS paciente, m.nombre AS medico, c.nombre_centro AS sede,
                                  (SELECT f.numero_factura FROM factura_detalles fd INNER JOIN facturas f ON f.id = fd.factura_id
                                   WHERE fd.cita_id = cm.id AND f.estado <> 'ANULADA' LIMIT 1) AS factura,
                                  EXISTS (SELECT 1 FROM historias_clinicas h WHERE h.cita_id = cm.id) AS con_historia
                           FROM citas_medicas cm INNER JOIN usuarios_clinicas p ON p.id = cm.paciente_id INNER JOIN usuarios_clinicas m ON m.id = cm.medico_id
                           INNER JOIN centros_medicos c ON c.id = cm.centro_id
                           WHERE cm.id = ? AND cm.clinica_id = ? AND " . sqlEnSedes('cm.centro_id') . ' AND ' . sqlMedicoAsistido('cm.medico_id') . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([$id, intval($_SESSION['clinica'])]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Por qué no se puede 'cancelar' o 'reprogramar' la cita, o null si se puede. */
function impedimentoCambioCita(array $cita, string $accion): ?string
{
    if ($cita['estado'] === 'Cancelada') {
        return 'La cita ya está cancelada.';
    }
    if ($cita['estado'] === 'Atendida' || $cita['con_historia']) {
        return 'La cita ya fue atendida: no se puede cambiar.';
    }
    if ($accion === 'reprogramar' && $cita['estado'] === 'En Consulta') {
        return 'El paciente está en consulta: no se puede reprogramar.';
    }
    if ($accion === 'cancelar' && $cita['factura']) {
        return "La cita ya está facturada ({$cita['factura']}). Puede reprogramarla y conserva el pago. Para cancelarla, primero anule la factura con una nota crédito.";
    }
    return null;
}

function registrarCambioCita(PDO $pdo, array $cita, string $tipo, string $solicita, string $motivo, array $nueva = []): void
{
    $pdo->prepare('INSERT INTO citas_cambios (cita_id, tipo, solicitado_por, motivo, fecha_anterior, hora_anterior, medico_anterior, fecha_nueva, hora_nueva, medico_nuevo, usuario_id)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$cita['id'], $tipo, $solicita, $motivo, $cita['fecha_cita'], $cita['hora_inicio'], $cita['medico_id'],
            $nueva['fecha'] ?? null, $nueva['hora'] ?? null, $nueva['medico'] ?? null, $_SESSION['id']]);
}

function textoFechaCita(string $fecha, string $hora): string
{
    return date('d/m/Y', strtotime($fecha)) . ' ' . date('h:i A', strtotime($hora));
}
