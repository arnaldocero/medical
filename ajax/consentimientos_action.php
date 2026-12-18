<?php
/**
 * Consentimientos informados (consentimientos.php). Consultas por GET; lo que guarda, por POST (con CSRF).
 *  listar, pacientes, preparar, plantilla
 *  crear, enlace, enviar_correo, registrar_whatsapp, firmar_profesional, anular, revocar, plantilla_guardar, plantilla_estado
 */
session_start();
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('consentimientos.gestionar');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/consentimientos.php';
require_once __DIR__ . '/../config/correo.php';
header('Content-Type: application/json; charset=utf-8');

$clinica = intval($_SESSION['clinica']);
$yo = intval($_SESSION['id']);
$esPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$datos = $esPost ? $_POST : $_GET;
$action = (string) ($datos['action'] ?? '');
$entero = fn($k) => intval($datos[$k] ?? 0);
$texto = fn($k, $max) => is_string($datos[$k] ?? null) ? mb_substr(trim(str_replace("\r", '', $datos[$k])), 0, $max) : '';

function responderConsentimiento(array $d): void
{
    echo json_encode(['status' => 'success'] + $d, JSON_UNESCAPED_UNICODE);
    exit();
}

/** Documento visible y bloqueado, en uno de los estados. Dentro de una transacción. */
function consentimientoParaCambiar(PDO $pdo, int $id, array $estados, string $siNo): array
{
    $pdo->prepare('SELECT id FROM consentimientos WHERE id = ? FOR UPDATE')->execute([$id]);
    $c = consentimientoVisible($pdo, $id);
    if (!$c) {
        throw new Exception('Consentimiento no encontrado.');
    }
    if (!in_array($c['estado'], $estados, true)) {
        throw new Exception($siNo);
    }
    return $c;
}

/** Paciente de la sede y profesional que atiende en ella (para un asistente, el suyo). */
function validarPartes(PDO $pdo, int $clinica, int $centro, int $paciente, int $medico): void
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuarios_clinicas u INNER JOIN pacientes_datos pd ON pd.usuario_id = u.id WHERE u.id = ? AND u.clinica_id = ? AND u.estado = 1 AND ' . sqlUsuarioEnSedes('u.id'));
    $stmt->execute([$paciente, $clinica]);
    if (!$stmt->fetchColumn()) {
        throw new Exception('Elija el paciente.');
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM usuarios_clinicas u INNER JOIN asignacion_centros a ON a.usuario_id = u.id AND a.centro_id = ?
                           WHERE u.id = ? AND u.clinica_id = ? AND u.estado = 1 AND u.rol_id IN (' . listaSqlRoles(ROLES_MEDICOS) . ') AND ' . sqlMedicoAsistido('u.id'));
    $stmt->execute([$centro, $medico, $clinica]);
    if (!$stmt->fetchColumn()) {
        throw new Exception('Elija el profesional.');
    }
}

$puedePlantillas = tienePermiso('formatos.administrar') || esRolMedico($_SESSION['rol']);
try {
    if (in_array($action, ['listar', 'pacientes', 'preparar', 'plantilla'], true) === $esPost) {
        throw new Exception('Acción no válida.');
    }
    if (strncmp($action, 'plantilla', 9) === 0 && !$puedePlantillas) {
        throw new Exception('No tiene permiso para cambiar las plantillas.');
    }
    if ($esPost) {
        $pdo->beginTransaction();
    }
    switch ($action) {

        case 'listar':
            $w = [sqlConsentimientoVisible()];
            $p = [];
            if (isset(ESTADOS_CONSENTIMIENTO[$_GET['estado'] ?? ''])) {
                $w[] = 'c.estado = ?';
                $p[] = $_GET['estado'];
            }
            if ($t = $texto('texto', 60)) {
                $w[] = '(p.nombre LIKE ? OR pd.documento_identidad LIKE ? OR c.titulo LIKE ?)';
                $like = '%' . addcslashes($t, '%_\\') . '%';
                array_push($p, $like, $like, $like);
            }
            if ($entero('paciente_id')) {
                $w[] = 'c.paciente_id = ?';
                $p[] = $entero('paciente_id');
            }
            $stmt = $pdo->prepare('SELECT x.id, x.titulo, x.estado, x.creado, x.medico_id, x.paciente, x.documento_identidad, x.medico, x.sede, x.email, x.telefono_contacto, x.motivo_cierre,
                                          x.token_expira, x.token_canal, fp.fecha AS firmado, fp.canal, fp.representa, fm.fecha AS firmado_medico,
                                          (SELECT CONCAT(e.medio, \'|\', e.destino, \'|\', e.fecha) FROM consentimiento_envios e WHERE e.consentimiento_id = x.id ORDER BY e.id DESC LIMIT 1) AS envio
                                   FROM (' . sqlConsentimiento() . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY c.id DESC LIMIT 200) x
                                   LEFT JOIN consentimiento_firmas fp ON fp.consentimiento_id = x.id AND fp.parte = \'paciente\'
                                   LEFT JOIN consentimiento_firmas fm ON fm.consentimiento_id = x.id AND fm.parte = \'profesional\' ORDER BY x.id DESC');
            $stmt->execute($p);
            responderConsentimiento(['data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

        case 'pacientes':   // buscador (select2)
            $like = '%' . addcslashes($texto('q', 60), '%_\\') . '%';
            $stmt = $pdo->prepare("SELECT u.id, CONCAT(u.nombre, ' · ', pd.documento_identidad) AS text FROM usuarios_clinicas u INNER JOIN pacientes_datos pd ON pd.usuario_id = u.id
                                   WHERE u.clinica_id = ? AND u.estado = 1 AND (u.nombre LIKE ? OR pd.documento_identidad LIKE ?) AND " . sqlUsuarioEnSedes('u.id') . ' ORDER BY u.nombre LIMIT 20');
            $stmt->execute([$clinica, $like, $like]);
            responderConsentimiento(['results' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);

        case 'preparar':   // texto de la plantilla con los datos del paciente
            $centro = sedeParaRegistrarAJAX();
            validarPartes($pdo, $clinica, $centro, $entero('paciente_id'), $entero('medico_id'));
            $stmt = $pdo->prepare('SELECT nombre, contenido FROM consentimiento_plantillas WHERE id = ? AND clinica_id = ? AND estado = 1');
            $stmt->execute([$entero('plantilla_id'), $clinica]);
            $pl = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pl) {
                throw new Exception('Elija la plantilla.');
            }
            responderConsentimiento(['titulo' => $pl['nombre'], 'contenido' => rellenarConsentimiento($pdo, $pl['contenido'], $clinica, $centro, $entero('paciente_id'), $entero('medico_id'))]);

        case 'plantilla':
            $stmt = $pdo->prepare('SELECT id, nombre, contenido, estado FROM consentimiento_plantillas WHERE id = ? AND clinica_id = ?');
            $stmt->execute([$entero('id'), $clinica]);
            $pl = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$pl) {
                throw new Exception('Plantilla no encontrada.');
            }
            responderConsentimiento(['plantilla' => $pl]);

        case 'crear':
            $centro = sedeParaRegistrarAJAX();
            validarPartes($pdo, $clinica, $centro, $entero('paciente_id'), $entero('medico_id'));
            $titulo = $texto('titulo', 200);
            $contenido = $texto('contenido', 60000);
            if (mb_strlen($titulo) < 5 || mb_strlen($contenido) < 100) {
                throw new Exception('Escriba el título y el texto completo del consentimiento.');
            }
            if (consentimientoIncompleto($contenido)) {
                throw new Exception('Faltan partes por completar: reemplace todo lo que está entre corchetes [ESCRIBA ...].');
            }
            $cita = $entero('cita_id') ?: null;
            if ($cita) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM citas_medicas WHERE id = ? AND clinica_id = ? AND centro_id = ? AND paciente_id = ? AND medico_id = ?');
                $stmt->execute([$cita, $clinica, $centro, $entero('paciente_id'), $entero('medico_id')]);
                $cita = $stmt->fetchColumn() ? $cita : null;   // cambió el paciente o el profesional: queda sin cita
            }
            $pdo->prepare('INSERT INTO consentimientos (clinica_id, centro_id, paciente_id, medico_id, cita_id, titulo, contenido, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$clinica, $centro, $entero('paciente_id'), $entero('medico_id'), $cita, $titulo, $contenido, $yo]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            $c = consentimientoVisible($pdo, $id);
            auditar($pdo, 'consentimiento', 'crear', $id, "Preparó el consentimiento \"$titulo\" de {$c['paciente']}", null, ['medico' => $c['medico'], 'huella_texto' => hash('sha256', $contenido)]);
            responderConsentimiento(['id' => $id, 'message' => 'Consentimiento listo para firmar.']);

        case 'enlace':
            $c = consentimientoParaCambiar($pdo, $entero('id'), ['pendiente'], 'Este consentimiento ya no está pendiente de firma.');
            $canal = ($_POST['canal'] ?? '') === 'pantalla' ? 'pantalla' : 'enlace';
            $e = nuevoEnlaceFirma($pdo, (int) $c['id'], $canal);
            $pdo->commit();
            auditar($pdo, 'consentimiento', 'enlace', (int) $c['id'], ($canal === 'pantalla' ? 'Abrió la firma en pantalla' : 'Creó un enlace de firma') . " para {$c['paciente']}", null, ['canal' => $canal, 'vence' => $e['expira']]);
            $hola = mb_convert_case(explode(' ', trim($c['paciente']))[0], MB_CASE_TITLE);
            // El mensaje no dice qué procedimiento es: es un dato de salud
            $mensaje = "Hola, $hola. {$c['clinica']} le envía un documento para leer y firmar antes de su atención: {$e['url']}\n\nAl abrirlo le pedirá el número de documento del paciente. El enlace vence el "
                . date('d/m/Y', strtotime($e['expira'])) . '. No lo comparta.';
            responderConsentimiento($e + ['email' => $c['email'], 'telefono' => $c['telefono_contacto'], 'paciente' => $c['paciente'], 'mensaje' => $mensaje]);

        case 'enviar_correo':
        case 'registrar_whatsapp':
            $c = consentimientoParaCambiar($pdo, $entero('id'), ['pendiente'], 'Este consentimiento ya no está pendiente de firma.');
            $token = $texto('token', 40);
            if ($c['token_canal'] !== 'enlace' || !hash_equals((string) $c['token_hash'], hash('sha256', $token))) {
                throw new Exception('Ese enlace ya fue reemplazado. Cierre la ventana y vuelva a abrirla.');
            }
            $porCorreo = $action === 'enviar_correo';
            $destino = $porCorreo ? filter_var($texto('email', 150), FILTER_VALIDATE_EMAIL) : telefonoWhatsapp($texto('telefono', 30));
            if (!$destino) {
                throw new Exception($porCorreo ? 'Escriba un correo válido.' : 'Escriba un celular válido. Si no es de Colombia, póngale el indicativo del país.');
            }
            if ($porCorreo) {
                $h = fn($t) => htmlspecialchars((string) $t, ENT_QUOTES, 'UTF-8');
                $url = $h(urlBaseApp() . '/firmar.php#' . $token);
                $ok = enviarCorreo($destino, 'Documento para leer y firmar', '<p>Hola, ' . $h($c['paciente']) . '.</p><p>Tiene un documento para leer y firmar antes de su atención.</p>
                    <p><a href="' . $url . '" style="background:#28a745;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">Leer y firmar</a></p><p>O copie este enlace en su navegador:<br>' . $url . '</p>
                    <p>Le pedirá el número de documento del paciente. El enlace vence el ' . date('d/m/Y', strtotime($c['token_expira'])) . '. No lo comparta.</p>
                    <p>Si tiene dudas sobre lo que va a firmar, pregunte antes a su profesional de la salud.</p>', $c['clinica']);
                if (!$ok) {
                    throw new Exception('El servidor no pudo enviar el correo. Intente de nuevo o use WhatsApp.');
                }
            }
            $pdo->prepare('INSERT INTO consentimiento_envios (consentimiento_id, medio, destino, usuario_id) VALUES (?, ?, ?, ?)')->execute([$c['id'], $porCorreo ? 'correo' : 'whatsapp', $destino, $yo]);
            $pdo->commit();
            auditar($pdo, 'consentimiento', 'enviar', (int) $c['id'], ($porCorreo ? 'Envió por correo' : 'Preparó en WhatsApp') . " el enlace de firma de {$c['paciente']}", null, ['destino' => $destino]);
            responderConsentimiento(['destino' => $destino, 'message' => $porCorreo ? "Enlace enviado a $destino." : 'Se abrió WhatsApp con el mensaje. Falta que usted lo envíe.']);

        case 'firmar_profesional':
            $c = consentimientoParaCambiar($pdo, $entero('id'), ['pendiente', 'firmado', 'rechazado'], 'Este consentimiento ya está cerrado.');
            if (intval($c['medico_id']) !== $yo) {
                throw new Exception("Solo {$c['medico']} puede firmar como profesional.");
            }
            if (isset(firmasConsentimiento($pdo, $c)['profesional'])) {
                throw new Exception('Usted ya firmó este documento.');
            }
            if (!empty($_POST['usar_anterior'])) {
                $stmt = $pdo->prepare("SELECT f.firma FROM consentimiento_firmas f INNER JOIN consentimientos c ON c.id = f.consentimiento_id WHERE f.parte = 'profesional' AND c.medico_id = ? ORDER BY f.id DESC LIMIT 1");
                $stmt->execute([$yo]);
                $firma = $stmt->fetchColumn();
                if (!$firma) {
                    throw new Exception('Todavía no tiene una firma anterior. Dibújela.');
                }
            } else {
                $firma = firmaDibujada($_POST['firma'] ?? '');
            }
            $m = medicoImpresion($pdo, $yo);
            $doc = trim(($m['tipo_documento'] ?? '') . ' ' . ($m['numero_documento'] ?? '')) . (!empty($m['licencia_medica']) ? ' · Registro ' . $m['licencia_medica'] : '');
            $huella = guardarFirmaConsentimiento($pdo, $c, ['parte' => 'profesional', 'firmante_nombre' => $m['nombre'], 'firmante_documento' => mb_substr(trim($doc, ' ·'), 0, 40), 'canal' => 'sistema', 'firma' => $firma]);
            $pdo->commit();
            auditar($pdo, 'consentimiento', 'firmar_profesional', (int) $c['id'], "Firmó como profesional el consentimiento de {$c['paciente']}", null, ['huella' => $huella]);
            responderConsentimiento(['message' => 'Firmado.' . ($c['estado'] === 'pendiente' ? ' Falta la firma del paciente.' : '')]);

        case 'anular':
        case 'revocar':
            $revoca = $action === 'revocar';
            $c = consentimientoParaCambiar($pdo, $entero('id'), [$revoca ? 'firmado' : 'pendiente'], $revoca ? 'Solo se puede revocar un consentimiento firmado.' : 'Ya fue firmado: no se puede anular.');
            $motivo = $texto('motivo', 500);
            if (mb_strlen($motivo) < 5) {
                throw new Exception('Escriba el motivo (mínimo 5 caracteres).');
            }
            $pdo->prepare('UPDATE consentimientos SET estado = ?, motivo_cierre = ?, fecha_cierre = NOW(), token_hash = NULL WHERE id = ?')->execute([$revoca ? 'revocado' : 'anulado', $motivo, $c['id']]);
            $pdo->commit();
            auditar($pdo, 'consentimiento', $action, (int) $c['id'], ($revoca ? 'Registró la revocatoria del' : 'Anuló el') . " consentimiento \"{$c['titulo']}\" de {$c['paciente']}: $motivo", ['estado' => $c['estado']], ['estado' => $revoca ? 'revocado' : 'anulado']);
            responderConsentimiento(['message' => $revoca ? 'Revocatoria registrada. El documento firmado se conserva.' : 'Consentimiento anulado.']);

        case 'plantilla_guardar':
            $nombre = $texto('nombre', 150);
            $contenido = $texto('contenido', 60000);
            if (mb_strlen($nombre) < 5 || mb_strlen($contenido) < 100) {
                throw new Exception('Escriba el nombre y el texto completo de la plantilla.');
            }
            preg_match_all('/\{[^{}\n]*\}/u', $contenido, $v);
            if ($mala = array_diff($v[0], array_keys(VARIABLES_CONSENTIMIENTO))) {
                throw new Exception('No existe la variable ' . reset($mala) . '. Use las de la lista.');
            }
            $id = $entero('id');
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM consentimiento_plantillas WHERE clinica_id = ? AND nombre = ? AND id <> ?');
            $stmt->execute([$clinica, $nombre, $id]);
            if ($stmt->fetchColumn()) {
                throw new Exception('Ya hay una plantilla con ese nombre.');
            }
            if ($id) {
                $pdo->prepare('UPDATE consentimiento_plantillas SET nombre = ?, contenido = ? WHERE id = ? AND clinica_id = ?')->execute([$nombre, $contenido, $id, $clinica]);
            } else {
                $pdo->prepare('INSERT INTO consentimiento_plantillas (clinica_id, nombre, contenido) VALUES (?, ?, ?)')->execute([$clinica, $nombre, $contenido]);
                $id = (int) $pdo->lastInsertId();
            }
            $pdo->commit();
            auditar($pdo, 'consentimiento', 'plantilla', $id, "Guardó la plantilla de consentimiento \"$nombre\"", null, ['contenido' => $contenido]);
            responderConsentimiento(['message' => 'Plantilla guardada. Los documentos ya hechos no cambian.']);

        case 'plantilla_estado':
            $pdo->prepare('UPDATE consentimiento_plantillas SET estado = 1 - estado WHERE id = ? AND clinica_id = ?')->execute([$entero('id'), $clinica]);
            $pdo->commit();
            auditar($pdo, 'consentimiento', 'plantilla_estado', $entero('id'), 'Activó o desactivó una plantilla de consentimiento');
            responderConsentimiento(['message' => 'Plantilla actualizada.']);

        default:
            throw new Exception('Acción no válida.');
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)], JSON_UNESCAPED_UNICODE);
}
