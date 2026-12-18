<?php
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('citas.estados');
require_once '../config/db.php';
require_once '../config/agenda.php';

if (!isset($_SESSION['clinica'])) {
    echo '<div class="p-3 text-center text-danger">Sesión expirada. Redireccionando...</div>';
    exit;
}

$clinica_id = $_SESSION['clinica'];
$fecha      = $_POST['fecha'] ?? date('Y-m-d');
$centro_id  = $_POST['centro_id'] ?? '';
$buscar     = trim($_POST['paciente'] ?? '');
$porPaciente = mb_strlen($buscar) >= 3;   // por paciente: sus citas del último mes en adelante, sin importar la fecha

// Construcción dinámica de la query
$sql = "SELECT cm.id, cm.fecha_cita, cm.hora_inicio, cm.hora_fin, cm.estado, cm.motivo_consulta,
               cc.tipo AS cambio, cc.motivo AS cambio_motivo, cc.solicitado_por, cc.fecha_anterior, cc.hora_anterior,
               p.email, pd.telefono_contacto, av.tipo AS aviso, av.estado AS aviso_estado, COALESCE(av.enviado, av.creado) AS aviso_fecha,
               p.nombre AS paciente, m.nombre AS medico, c.nombre_centro, con.nombre_consultorio
        FROM citas_medicas cm
        INNER JOIN usuarios_clinicas p ON cm.paciente_id = p.id
        INNER JOIN usuarios_clinicas m ON cm.medico_id = m.id
        INNER JOIN centros_medicos c ON cm.centro_id = c.id
        INNER JOIN consultorios con ON cm.consultorio_id = con.id
        LEFT JOIN pacientes_datos pd ON pd.usuario_id = p.id
        LEFT JOIN citas_cambios cc ON cc.id = (SELECT MAX(x.id) FROM citas_cambios x WHERE x.cita_id = cm.id)
        LEFT JOIN avisos_cita av ON av.id = (SELECT MAX(y.id) FROM avisos_cita y WHERE y.cita_id = cm.id)
        WHERE cm.clinica_id = ? AND " . ($porPaciente ? 'cm.fecha_cita >= CURDATE() - INTERVAL 30 DAY AND (p.nombre LIKE ? OR pd.documento_identidad LIKE ?)' : 'cm.fecha_cita = ?')
        . ' AND ' . sqlEnSedes('cm.centro_id') . ' AND ' . sqlMedicoAsistido('cm.medico_id');

$params = $porPaciente ? [$clinica_id, "%$buscar%", "$buscar%"] : [$clinica_id, $fecha];

if (!empty($centro_id)) {
    $sql .= " AND cm.centro_id = ?";
    $params[] = $centro_id;
}

$sql .= " ORDER BY cm.fecha_cita DESC, cm.hora_inicio ASC LIMIT 300";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$citas = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($citas) === 0) {
    echo '<div class="p-4 text-center text-muted"><strong>No hay citas agendadas para los criterios seleccionados.</strong></div>';
    exit;
}
?>

<div class="table-responsive">
    <table class="table table-hover table-striped m-0 vertical-align-middle">
        <thead class="thead-dark">
            <tr>
                <th>Hora</th>
                <th>Paciente</th>
                <th>Especialista</th>
                <th>Sede / Consultorio</th>
                <th class="text-center">Estado</th>
                <th class="text-right">Acciones Disponibles</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($citas as $c): 
                // Definir el color de la etiqueta según el estado de tu ENUM
                $badge_class = 'badge-primary'; // 'Asignada' Default
                if ($c['estado'] === 'En Sala')  $badge_class = 'badge-warning text-dark';
                if ($c['estado'] === 'Atendida') $badge_class = 'badge-success';
                if ($c['estado'] === 'Cancelada') $badge_class = 'badge-danger';
            ?>
                <tr>
                    <td>
                        <?php if ($porPaciente): ?><span class="d-block text-nowrap"><?= date('d/m/Y', strtotime($c['fecha_cita'])) ?></span><?php endif; ?>
                        <strong class="text-indigo text-nowrap"><i class="far fa-clock"></i> <?= date('g:i A', strtotime($c['hora_inicio'])) ?></strong>
                    </td>
                    <td><?= htmlspecialchars($c['paciente']) ?>
                        <?php if ($c['telefono_contacto']): ?><small class="d-block text-muted text-nowrap"><i class="fas fa-phone-alt"></i> <?= htmlspecialchars($c['telefono_contacto']) ?></small><?php endif; ?>
                        <?php if ($c['aviso'] && moduloActivo('avisos_citas')): ?>
                            <small class="d-block <?= $c['aviso_estado'] === 'enviado' ? 'text-success' : 'text-danger' ?>"><i class="far fa-envelope"></i>
                                <?= $c['aviso_estado'] === 'enviado' ? ($c['aviso'] === 'recordatorio' ? 'Recordatorio enviado' : 'Avisado') . ' ' . date('d/m', strtotime($c['aviso_fecha'])) : 'No se pudo avisar por correo' ?></small>
                        <?php elseif ($c['estado'] === 'Asignada' && !$c['email'] && moduloActivo('avisos_citas')): ?>
                            <small class="d-block text-muted"><i class="far fa-envelope"></i> Sin correo</small>
                        <?php endif; ?>
                    </td>
                    <td>Dr(a). <?= htmlspecialchars($c['medico']) ?></td>
                    <td>
                        <small class="d-block text-muted"><?= htmlspecialchars($c['nombre_centro']) ?></small>
                        <span class="badge badge-light border"><i class="fas fa-door-open"></i> <?= htmlspecialchars($c['nombre_consultorio']) ?></span>
                    </td>
                    <td class="text-center">
                        <span class="badge <?= $badge_class ?> p-2" style="font-size: 0.9rem;"><?= $c['estado'] ?></span>
                        <?php if ($c['cambio']): ?>
                            <small class="d-block text-muted mt-1"><?= $c['cambio'] === 'cancelada' ? '' : 'Antes: ' . textoFechaCita($c['fecha_anterior'], $c['hora_anterior']) . '. ' ?><?= htmlspecialchars($c['cambio_motivo']) ?>
                                (<?= $c['solicitado_por'] === 'paciente' ? 'pidió el paciente' : 'por la clínica' ?>)</small>
                        <?php endif; ?>
                    </td>
                    <td class="text-right">
                        <div class="d-flex flex-wrap justify-content-end" style="gap: 4px;">
                            <?php if ($c['estado'] === 'Asignada' && $c['fecha_cita'] <= date('Y-m-d')): ?>
                                <button type="button" class="btn btn-warning btn-sm text-nowrap btnCambiarEstado" data-id="<?= $c['id'] ?>" data-estado="En Sala" title="Registrar llegada a Sala de Espera">
                                    <i class="fas fa-sign-in-alt"></i> Llegó
                                </button>
                            <?php endif; ?>

                            <?php if ($c['estado'] === 'En Sala'): ?>
                                <button type="button" class="btn btn-success btn-sm btnCambiarEstado" data-id="<?= $c['id'] ?>" data-estado="Atendida" title="Finalizar consulta médica">
                                    <i class="fas fa-user-check"></i> Atendido
                                </button>
                            <?php endif; ?>

                            <?php if ($c['estado'] !== 'Cancelada' && tienePermiso('consentimientos.gestionar')): ?>
                                <a class="btn btn-outline-success btn-sm" href="consentimientos.php?cita=<?= $c['id'] ?>"><i class="fas fa-signature"></i> Consentimiento</a>
                            <?php endif; ?>
                            <?php if (in_array($c['estado'], ['Asignada', 'En Sala'], true)): ?>
                                <button type="button" class="btn btn-outline-primary btn-sm btnReprogramarCita" data-id="<?= $c['id'] ?>">
                                    <i class="far fa-calendar-alt"></i> Reprogramar
                                </button>
                            <?php endif; ?>
                            <?php if (!in_array($c['estado'], ['Cancelada', 'Atendida'], true)): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm btnCancelarCita" data-id="<?= $c['id'] ?>">
                                    <i class="fas fa-times-circle"></i> Cancelar
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-light btn-sm" disabled>Sin acciones</button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>