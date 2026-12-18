<?php
/**
 * Página pública de firma (firmar.php). NO usa la sesión: la autorización es el código del enlace y, si el enlace
 * se envió al paciente, también su número de documento (config/consentimientos.php, consentimientoPorToken).
 *  abrir:  muestra el documento (o la copia firmada)
 *  firmar: guarda la decisión y la firma
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/consentimientos.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$campo = fn($k, $max) => is_string($_POST[$k] ?? null) ? mb_substr(trim($_POST[$k]), 0, $max) : '';
$documentoHtml = function (array $c) use ($pdo) {
    $firmas = firmasConsentimiento($pdo, $c);
    return ['status' => 'success', 'estado' => $c['estado'], 'id' => (int) $c['id'], 'clinica' => $c['clinica'], 'sede' => $c['sede'], 'titulo' => $c['titulo'], 'paciente' => $c['paciente'],
        'medico' => $c['medico'], 'menor' => esMenorConsentimiento($c), 'texto' => textoConsentimientoHtml($c['contenido']), 'firmas' => isset($firmas['paciente']) ? firmasConsentimientoHtml($c, $firmas) : ''];
};
function esMenorConsentimiento(array $c): bool
{
    return (new DateTime($c['fecha_nacimiento']))->diff(new DateTime())->y < 18;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Acción no válida.');
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'abrir') {
        $c = consentimientoPorToken($pdo, $_POST['t'] ?? '', $_POST['documento'] ?? '');
        echo json_encode(isset($c['pide']) ? ['status' => 'success', 'pide' => true, 'clinica' => $c['clinica']] : $documentoHtml($c), JSON_UNESCAPED_UNICODE);
        exit();
    }
    if ($action !== 'firmar') {
        throw new Exception('Acción no válida.');
    }

    // El documento se comprueba antes de la transacción, para que un intento fallido quede contado
    if (isset(consentimientoPorToken($pdo, $_POST['t'] ?? '', $_POST['documento'] ?? '')['pide'])) {
        throw new Exception('Escriba el número de documento del paciente.');
    }
    $pdo->beginTransaction();
    $c = consentimientoPorToken($pdo, $_POST['t'], $_POST['documento'] ?? '', true);
    if ($c['estado'] !== 'pendiente') {
        throw new Exception('Este documento ya fue firmado.');
    }
    $acepta = ($_POST['decision'] ?? '') === 'acepta';
    if (!$acepta && ($_POST['decision'] ?? '') !== 'rechaza') {
        throw new Exception('Indique si acepta o no acepta.');
    }
    if (empty($_POST['declara_lectura']) || empty($_POST['declara_firma'])) {
        throw new Exception('Marque las declaraciones para poder firmar.');
    }
    $f = ['parte' => 'paciente', 'decision' => $acepta ? 'acepta' : 'rechaza', 'canal' => $c['token_canal'], 'motivo' => $acepta ? null : ($campo('motivo', 500) ?: null),
        'firmante_nombre' => $c['paciente'], 'firmante_documento' => trim($c['tipo_documento'] . ' ' . $c['documento_identidad'])];
    if (($_POST['quien'] ?? '') === 'representante') {
        $nombre = mb_strtoupper(preg_replace('/\s+/u', ' ', $campo('rep_nombre', 150)));
        $doc = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $campo('rep_documento', 20)));
        $parentesco = $campo('rep_parentesco', 60);
        $motivo = $campo('rep_motivo', 150);
        if (mb_strlen($nombre) < 5 || strlen($doc) < 4 || !in_array($parentesco, PARENTESCOS, true)) {
            throw new Exception('Escriba el nombre, el documento y el parentesco de quien firma por el paciente.');
        }
        if ($doc === strtoupper($c['documento_identidad'])) {
            throw new Exception('Escriba el documento de quien firma, no el del paciente.');
        }
        if (!esMenorConsentimiento($c) && mb_strlen($motivo) < 5) {
            throw new Exception('Escriba por qué el paciente no puede firmar.');
        }
        $f['firmante_nombre'] = $nombre;
        $f['firmante_documento'] = "Documento $doc";
        $f['representa'] = $parentesco . ($motivo !== '' ? ". $motivo" : (esMenorConsentimiento($c) ? '. El paciente es menor de edad' : ''));
    } elseif (esMenorConsentimiento($c)) {
        throw new Exception('El paciente es menor de edad: debe firmar su madre, su padre o su representante.');
    }
    $f['firma'] = firmaDibujada($_POST['firma'] ?? '');
    $huella = guardarFirmaConsentimiento($pdo, $c, $f);
    $pdo->prepare("UPDATE consentimientos SET estado = ?, token_hash = IF(token_canal = 'pantalla', NULL, token_hash) WHERE id = ?")->execute([$acepta ? 'firmado' : 'rechazado', $c['id']]);
    $pdo->commit();
    auditar($pdo, 'consentimiento', $acepta ? 'firmar' : 'rechazar', (int) $c['id'], "{$f['firmante_nombre']} " . ($acepta ? 'firmó' : 'no aceptó') . " el consentimiento \"{$c['titulo']}\" de {$c['paciente']}", null,
        ['canal' => $f['canal'], 'representa' => $f['representa'] ?? null, 'huella' => $huella], ['id' => null, 'nombre' => $f['firmante_nombre'], 'clinica' => $c['clinica_id']]);
    $c['estado'] = $acepta ? 'firmado' : 'rechazado';
    echo json_encode($documentoHtml($c), JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (get_class($e) !== 'Exception') {
        error_log('Firma de consentimiento: ' . $e->getMessage());
    }
    echo json_encode(['status' => 'error', 'message' => get_class($e) === 'Exception' ? $e->getMessage() : 'Ocurrió un error. Intente de nuevo o avise a la clínica.'], JSON_UNESCAPED_UNICODE);
}
