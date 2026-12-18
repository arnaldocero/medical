<?php
/**
 * Asistente del médico: usuario de recepción que trabaja para UN solo médico (consultorios pequeños).
 *
 * - Lo crea el propio médico en "Mi asistente" (mi_asistente.php). Uno activo por médico; cuenta en el límite de usuarios.
 * - usuarios_clinicas.medico_asistido_id guarda el médico; al entrar queda en $_SESSION['medico_asistido'].
 * - Sus permisos son los de PERMISOS_ASISTENTE, aunque la clínica cambie los del rol Recepción.
 * - Trabaja en las mismas sedes de su médico.
 *
 * OJO: toda consulta nueva de citas o facturas que pueda abrir recepción debe llevar sqlMedicoAsistido() o
 *      sqlFacturaAsistida(), y toda pantalla con datos clínicos debe pedir permisosVerHistoria().
 */
require_once __DIR__ . '/roles.php';

/** Rol con el que figura en las listas. Los permisos NO salen de este rol. */
const ROL_ASISTENTE = 3;

const PERMISOS_ASISTENTE = ['pacientes.gestionar', 'citas.agendar', 'citas.estados', 'sala.espera', 'financiero.facturar', 'particular.admision'];

/** ID del médico para el que trabaja el usuario de la sesión, o null si no es un asistente. */
function medicoAsistidoId(): ?int
{
    return isset($_SESSION['medico_asistido']) ? intval($_SESSION['medico_asistido']) : null;
}

function esAsistente(): bool
{
    return medicoAsistidoId() !== null;
}

/** Condición SQL: para un asistente, la columna es su médico; para los demás no filtra. */
function sqlMedicoAsistido(string $columna): string
{
    $medico = medicoAsistidoId();
    return $medico === null ? '1 = 1' : "$columna = $medico";
}

/** Condición SQL: para un asistente, la factura es solo de citas de su médico. */
function sqlFacturaAsistida(string $columna): string
{
    $medico = medicoAsistidoId();
    if ($medico === null) {
        return '1 = 1';
    }
    $base = "SELECT 1 FROM factura_detalles fda INNER JOIN citas_medicas cma ON cma.id = fda.cita_id WHERE fda.factura_id = $columna AND cma.medico_id";
    return "(EXISTS ($base = $medico) AND NOT EXISTS ($base <> $medico))";
}

/** Detiene la petición si el asistente intenta usar a otro médico. */
function validarMedicoAsistidoAJAX($medicoId): void
{
    if (esAsistente() && intval($medicoId) !== medicoAsistidoId()) {
        responderErrorSede('Solo puede trabajar con las citas de su médico.');
    }
}

/** Permisos que abren la información clínica del paciente. El asistente gestiona pacientes, pero no la ve. */
function permisosVerHistoria(): array
{
    return esAsistente() ? ['medico.panel'] : ['medico.panel', 'pacientes.gestionar'];
}

/** El asistente sigue activo y asignado a ese médico, y el médico sigue activo. */
function asistenteVigente(PDO $pdo, int $usuarioId, int $medicoId): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuarios_clinicas a INNER JOIN usuarios_clinicas m ON m.id = a.medico_asistido_id AND m.clinica_id = a.clinica_id
                           WHERE a.id = ? AND a.estado = 1 AND m.id = ? AND m.estado = 1 AND m.rol_id IN (' . listaSqlRoles(ROLES_MEDICOS) . ')');
    $stmt->execute([$usuarioId, $medicoId]);
    return $stmt->fetchColumn() > 0;
}

/** En cada petición (config/db.php): si lo desactivaron a él o a su médico, la sesión termina de inmediato. */
function verificarSesionAsistente(PDO $pdo): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || !esAsistente() || asistenteVigente($pdo, intval($_SESSION['id'] ?? 0), medicoAsistidoId())) {
        return;
    }
    $_SESSION = [];
    session_destroy();
    if (basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'ajax') {
        responderErrorSede('Su acceso como asistente fue desactivado. Consulte con su médico.', 401);
    }
    header('Location: login.php?asistente=1');
    exit();
}

/** Deja al asistente en las mismas sedes de su médico (para las listas de personal por sede). */
function copiarSedesAsistente(PDO $pdo, int $medicoId): void
{
    $pdo->prepare('DELETE FROM asignacion_centros WHERE usuario_id IN (SELECT id FROM usuarios_clinicas WHERE medico_asistido_id = ?)')->execute([$medicoId]);
    $pdo->prepare('INSERT IGNORE INTO asignacion_centros (clinica_id, usuario_id, centro_id)
                   SELECT a.clinica_id, a.id, s.centro_id FROM usuarios_clinicas a INNER JOIN asignacion_centros s ON s.usuario_id = a.medico_asistido_id
                   WHERE a.medico_asistido_id = ?')->execute([$medicoId]);
}
