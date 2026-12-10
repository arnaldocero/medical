<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
session_start();
// Seguridad: sesión activa + permiso del módulo (valida también el token CSRF en POST)
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/roles.php';
requerirPermisoAJAX('particular.admision');

require_once '../config/db.php';
require_once '../config/rips.php';
require_once '../config/facturacion.php';
require_once '../config/facturacion_electronica.php';

$action = $_REQUEST['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);
$usuario_id = intval($_SESSION['id']);

const METODOS_PAGO_PARTICULAR = ['EFECTIVO' => 'Efectivo', 'TARJETA' => 'Tarjeta débito / crédito', 'TRANSFERENCIA' => 'Transferencia / Nequi / Daviplata'];

function responder(array $d): void
{
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    // La caja particular trabaja en una sede concreta
    $centro_id = sedeActual();
    if (!$centro_id) {
        responder(['status' => 'warning', 'message' => 'Cambie a una sede específica (menú superior) para cobrar.']);
    }

    // ------------------------------------------------------------ Buscar paciente (nombre o documento)
    if ($action === 'buscar_pacientes') {
        $q = trim($_GET['q'] ?? '');
        if (mb_strlen($q) < 2) {
            responder(['results' => []]);
        }
        $stmt = $pdo->prepare("SELECT u.id, u.nombre, pd.tipo_documento, pd.documento_identidad, e.nombre AS eps
                               FROM usuarios_clinicas u
                               INNER JOIN pacientes_datos pd ON pd.usuario_id = u.id
                               LEFT JOIN eps e ON e.id = pd.eps_id
                               WHERE u.clinica_id = ? AND u.estado = 1 AND u.rol_id IN (" . listaSqlRoles(ROLES_PACIENTES) . ")
                                 AND " . sqlUsuarioEnSedes('u.id') . " AND (u.nombre LIKE ? OR pd.documento_identidad LIKE ?)
                               ORDER BY u.nombre LIMIT 15");
        $stmt->execute([$clinica_id, "%$q%", "$q%"]);
        $resultados = array_map(fn($r) => ['id' => $r['id'], 'text' => "{$r['nombre']} · {$r['tipo_documento']} {$r['documento_identidad']}",
            'documento' => $r['documento_identidad'], 'eps' => $r['eps']], $stmt->fetchAll(PDO::FETCH_ASSOC));
        responder(['results' => $resultados]);
    }

    // ------------------------------------------------------------ Registro rápido de paciente particular
    if ($action === 'registrar_paciente') {
        $tipoDoc = strtoupper(trim($_POST['tipo_documento'] ?? 'CC'));
        $documento = preg_replace('/\s+/', '', $_POST['documento_identidad'] ?? '');
        $nombre = mb_strtoupper(trim($_POST['nombre'] ?? ''));
        $nacimiento = $_POST['fecha_nacimiento'] ?? '';
        $genero = $_POST['genero'] ?? '';
        $telefono = trim($_POST['telefono_contacto'] ?? '');
        $municipio = trim($_POST['municipio_residencia'] ?? '');
        $zona = trim($_POST['zona_residencia'] ?? '02');
        $email = trim($_POST['email'] ?? '') ?: null;

        $fn = DateTime::createFromFormat('Y-m-d', $nacimiento);
        if (mb_strlen($nombre) < 5 || strlen($documento) < 4 || !$fn || $nacimiento > date('Y-m-d') || !in_array($genero, ['Masculino', 'Femenino', 'Otro'], true) || $telefono === '') {
            responder(['status' => 'warning', 'message' => 'Complete nombre, documento, fecha de nacimiento, sexo y teléfono.']);
        }
        if (!codigoEnCatalogo($pdo, 'TipoIdPISIS', $tipoDoc) || !codigoEnCatalogo($pdo, 'Municipio', $municipio) || !codigoEnCatalogo($pdo, 'ZonaVersion2', $zona)) {
            responder(['status' => 'warning', 'message' => 'Revise el tipo de documento, el municipio y la zona.']);
        }
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            responder(['status' => 'warning', 'message' => 'El correo no es válido.']);
        }

        // Si el documento ya existe en la clínica, se vincula a esta sede en vez de duplicarlo
        $stmt = $pdo->prepare("SELECT u.id, u.nombre, u.clinica_id FROM pacientes_datos pd INNER JOIN usuarios_clinicas u ON u.id = pd.usuario_id WHERE pd.documento_identidad = ? LIMIT 1");
        $stmt->execute([$documento]);
        $existe = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existe) {
            if ((int) $existe['clinica_id'] !== $clinica_id) {
                responder(['status' => 'warning', 'message' => 'El documento ya está registrado.']);
            }
            asignarUsuarioASede($pdo, (int) $existe['id'], $centro_id);
            responder(['status' => 'success', 'message' => "El paciente {$existe['nombre']} ya estaba registrado: quedó disponible en esta sede.",
                'paciente' => ['id' => (int) $existe['id'], 'text' => "{$existe['nombre']} · $tipoDoc $documento"]]);
        }

        $pdo->beginTransaction();
        $usuario = 'p' . $documento;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios_clinicas WHERE usuario = ?");
        $stmt->execute([$usuario]);
        if ((int) $stmt->fetchColumn() > 0) {
            $usuario .= '-' . random_int(100, 999);
        }
        // El paciente no inicia sesión en el sistema: su clave es aleatoria
        $pdo->prepare("INSERT INTO usuarios_clinicas (clinica_id, rol_id, nombre, usuario, email, password, estado) VALUES (?, 9, ?, ?, ?, ?, 1)")
            ->execute([$clinica_id, $nombre, $usuario, $email, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $pacienteId = (int) $pdo->lastInsertId();
        asignarUsuarioASede($pdo, $pacienteId, $centro_id);
        $pdo->prepare("INSERT INTO pacientes_datos (usuario_id, fecha_nacimiento, genero, documento_identidad, tipo_documento, tipo_usuario, telefono_contacto, direccion,
                                                   pais_residencia, municipio_residencia, zona_residencia, pais_origen, eps_id)
                       VALUES (?, ?, ?, ?, ?, '12', ?, ?, '170', ?, ?, '170', NULL)")
            ->execute([$pacienteId, $nacimiento, $genero, $documento, $tipoDoc, $telefono, mb_strtoupper(trim($_POST['direccion'] ?? '')), $municipio, $zona]);
        $pdo->commit();
        auditar($pdo, 'paciente', 'crear', $pacienteId, "Registró al paciente particular $nombre (documento $documento) desde la caja particular");
        responder(['status' => 'success', 'message' => 'Paciente registrado.', 'paciente' => ['id' => $pacienteId, 'text' => "$nombre · $tipoDoc $documento"]]);
    }

    // ------------------------------------------------------------ Citas agendadas del paciente aún sin pagar
    if ($action === 'citas_por_pagar') {
        $pacienteId = intval($_POST['paciente_id'] ?? 0);
        validarUsuarioEnSedeAJAX($pdo, $pacienteId, 'El paciente no pertenece a su sede de trabajo.');
        $stmt = $pdo->prepare("SELECT cm.id, cm.fecha_cita, cm.hora_inicio, cm.estado, cm.servicio_id, s.codigo_cups, s.nombre_servicio, s.precio_base, um.nombre AS medico
                               FROM citas_medicas cm
                               LEFT JOIN servicios s ON s.id = cm.servicio_id
                               LEFT JOIN usuarios_clinicas um ON um.id = cm.medico_id
                               WHERE cm.paciente_id = ? AND cm.clinica_id = ? AND cm.centro_id = ? AND cm.estado <> 'Cancelada'
                                 AND cm.fecha_cita >= CURDATE() AND " . sqlCitaSinFacturar('cm.id') . "
                               ORDER BY cm.fecha_cita, cm.hora_inicio LIMIT 20");
        $stmt->execute([$pacienteId, $clinica_id, $centro_id]);
        $citas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($citas as &$c) {
            $c['texto'] = ($c['fecha_cita'] === date('Y-m-d') ? 'Hoy' : date('d/m/Y', strtotime($c['fecha_cita']))) . ' ' . date('h:i A', strtotime($c['hora_inicio']))
                . " · {$c['medico']} · " . ($c['nombre_servicio'] ?? 'Sin servicio');
        }
        responder(['status' => 'success', 'data' => $citas]);
    }

    // ------------------------------------------------------------ Cobrar: factura + cita en sala
    if ($action === 'cobrar') {
        $pacienteId = intval($_POST['paciente_id'] ?? 0);
        $modo = $_POST['modo'] ?? '';
        $servicios = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['servicios'] ?? [])))));
        $metodo = $_POST['metodo_pago'] ?? 'EFECTIVO';
        $recibido = round(floatval($_POST['recibido'] ?? 0));

        if (!in_array($modo, ['cita', 'ahora'], true) || !$servicios || !isset(METODOS_PAGO_PARTICULAR[$metodo])) {
            responder(['status' => 'warning', 'message' => 'Elija qué va a pagar el paciente, los servicios y el medio de pago.']);
        }
        validarUsuarioEnSedeAJAX($pdo, $pacienteId, 'El paciente no pertenece a su sede de trabajo.');
        $resolucion = resolucionActivaSede($pdo, $clinica_id, $centro_id);
        if (!$resolucion) {
            responder(['status' => 'error', 'message' => 'La sede no tiene una resolución DIAN activa: no se puede facturar.']);
        }

        $pdo->beginTransaction();
        $hoy = date('Y-m-d');
        if ($modo === 'ahora') {
            // Atención inmediata: se crea la cita de una vez, con el paciente ya en sala
            $medicoId = intval($_POST['medico_id'] ?? 0);
            $consultorioId = intval($_POST['consultorio_id'] ?? 0);
            if (!$medicoId || !$consultorioId || !esRolMedico((int) $pdo->query("SELECT rol_id FROM usuarios_clinicas WHERE id = $medicoId")->fetchColumn())
                || !usuarioEnSede($pdo, $medicoId, $centro_id) || !consultorioEnSede($pdo, $consultorioId, $centro_id)) {
                throw new Exception('Elija un médico y un consultorio de esta sede.');
            }
            $inicio = date('H:i:s');
            $pdo->prepare("INSERT INTO citas_medicas (clinica_id, paciente_id, medico_id, centro_id, consultorio_id, servicio_id, fecha_cita, hora_inicio, hora_fin, motivo_consulta, valor_cita, estado)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'En Sala')")
                ->execute([$clinica_id, $pacienteId, $medicoId, $centro_id, $consultorioId, $servicios[0], $hoy, $inicio, date('H:i:s', strtotime('+20 minutes')),
                    mb_strtoupper(mb_substr(trim($_POST['motivo'] ?? ''), 0, 500)) ?: 'ATENCIÓN PARTICULAR']);
            $citaId = (int) $pdo->lastInsertId();
            $estadoCita = 'En Sala';
        } else {
            $citaId = intval($_POST['cita_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM citas_medicas WHERE id = ? AND paciente_id = ? AND clinica_id = ? AND centro_id = ? AND estado <> 'Cancelada' FOR UPDATE");
            $stmt->execute([$citaId, $pacienteId, $clinica_id, $centro_id]);
            $cita = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$cita) {
                throw new Exception('La cita no es del paciente en esta sede o fue cancelada.');
            }
            // Si la cita es de hoy y aún no llegaba, al pagar pasa a la sala de espera
            $estadoCita = $cita['estado'];
            if ($cita['fecha_cita'] === $hoy && $cita['estado'] === 'Asignada') {
                $pdo->prepare("UPDATE citas_medicas SET estado = 'En Sala' WHERE id = ?")->execute([$citaId]);
                $estadoCita = 'En Sala';
            }
        }

        $emitida = emitirFactura($pdo, $clinica_id, $centro_id, [
            'paciente_id' => $pacienteId, 'dian_resolucion_id' => (int) $resolucion['id'], 'contrato_id' => null, 'metodo_pago' => $metodo,
            'concepto_recaudo' => '05', 'valor_recaudo' => 0, 'num_doc_recaudo' => null,
            'detalles' => array_map(fn($s) => ['servicio_id' => $s, 'cantidad' => 1, 'cita_id' => $citaId], $servicios),
        ]);
        if ($metodo === 'EFECTIVO' && $recibido > 0 && $recibido < $emitida['total']) {
            throw new Exception('El efectivo recibido ($' . number_format($recibido, 0, ',', '.') . ') no alcanza para el total ($' . number_format($emitida['total'], 0, ',', '.') . ').');
        }
        $pdo->prepare("UPDATE citas_medicas SET valor_cita = ? WHERE id = ?")->execute([$emitida['total'], $citaId]);
        $pdo->commit();

        auditar($pdo, 'factura', 'emitir', $emitida['id'], "Cobró al particular la factura {$emitida['numero']} por $" . number_format($emitida['total'], 0, ',', '.') . " (" . METODOS_PAGO_PARTICULAR[$metodo] . ")",
            null, ['numero' => $emitida['numero'], 'paciente_id' => $pacienteId, 'cita_id' => $citaId, 'servicios' => $servicios, 'total' => $emitida['total'], 'metodo_pago' => $metodo]);
        $textoFE = feEnvioAutomatico($pdo, $emitida['id'], $clinica_id, null, $usuario_id);
        $cambio = ($metodo === 'EFECTIVO' && $recibido > 0) ? $recibido - $emitida['total'] : null;
        responder(['status' => 'success', 'factura_id' => $emitida['id'], 'numero' => $emitida['numero'], 'total' => $emitida['total'], 'cambio' => $cambio,
            'estado_cita' => $estadoCita, 'message' => "Factura {$emitida['numero']} por $" . number_format($emitida['total'], 0, ',', '.') . '.'
            . ($estadoCita === 'En Sala' ? ' El paciente quedó en la sala de espera.' : ' La cita queda pagada para el día agendado.') . $textoFE]);
    }

    // ------------------------------------------------------------ Cobros particulares de hoy en la sede
    if ($action === 'hoy') {
        $stmt = $pdo->prepare("SELECT f.id, f.numero_factura, f.fecha_emision, f.total, f.metodo_pago, f.estado, u.nombre AS paciente,
                                      (SELECT GROUP_CONCAT(s.nombre_servicio SEPARATOR ' + ') FROM factura_detalles fd INNER JOIN servicios s ON s.id = fd.servicio_id WHERE fd.factura_id = f.id) AS servicios,
                                      (SELECT cm.estado FROM factura_detalles fd INNER JOIN citas_medicas cm ON cm.id = fd.cita_id WHERE fd.factura_id = f.id LIMIT 1) AS estado_cita,
                                      (SELECT fe.estado FROM fe_documentos fe WHERE fe.factura_id = f.id AND fe.nota_id IS NULL ORDER BY fe.id DESC LIMIT 1) AS estado_dian
                               FROM facturas f INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                               WHERE f.clinica_id = ? AND f.centro_id = ? AND f.contrato_id IS NULL AND DATE(f.fecha_emision) = CURDATE()
                               ORDER BY f.id DESC");
        $stmt->execute([$clinica_id, $centro_id]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $totales = array_fill_keys(array_keys(METODOS_PAGO_PARTICULAR), 0.0);
        foreach ($filas as &$f) {
            $f['hora'] = date('h:i A', strtotime($f['fecha_emision']));
            if ($f['estado'] !== 'ANULADA' && isset($totales[$f['metodo_pago']])) {
                $totales[$f['metodo_pago']] += (float) $f['total'];
            }
        }
        responder(['status' => 'success', 'data' => $filas, 'totales' => $totales, 'total' => array_sum($totales)]);
    }

    responder(['status' => 'error', 'message' => 'Acción no válida.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Los mensajes de negocio (Exception) se muestran; errores de base de datos o de PHP se ocultan
    $interno = $e instanceof PDOException || $e instanceof Error;
    responder(['status' => 'error', 'message' => $interno ? mensajeErrorInterno($e) : $e->getMessage()]);
}
