<?php
/** Logo de la clínica (encabezado de historia clínica, factura y demás impresos): subir o quitar. */
session_start();
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('infraestructura.centros');
require_once '../config/db.php';
require_once '../config/clinica.php';
require_once '../config/auditoria.php';
header('Content-Type: application/json; charset=utf-8');

$clinicaId = (int) $_SESSION['clinica'];
$dir = __DIR__ . '/../uploads/logos';
$responder = fn($ok, $msg) => exit(json_encode(['status' => $ok ? 'success' : 'error', 'message' => $msg, 'logo' => logoClinica($clinicaId)]));
$borrar = function () use ($dir, $clinicaId) {
    foreach (['png', 'jpg'] as $ext) {
        @unlink("$dir/clinica_$clinicaId.$ext");
    }
};

$accion = $_POST['action'] ?? '';
if ($accion === 'quitar') {
    $borrar();
    auditar($pdo, 'infraestructura', 'eliminar', $clinicaId, 'Quitó el logo de la clínica');
    $responder(true, 'Logo eliminado. Los impresos mostrarán el nombre de la clínica.');
}
if ($accion !== 'subir') {
    $responder(false, 'Acción no válida.');
}

$f = $_FILES['logo'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
    $responder(false, 'Seleccione la imagen del logo.');
}
if ($f['size'] > 2 * 1024 * 1024) {
    $responder(false, 'El logo no puede pesar más de 2 MB.');
}
// Se valida el contenido real del archivo, no la extensión
$info = @getimagesize($f['tmp_name']);
$tipos = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'];
if (!$info || !isset($tipos[$info[2]])) {
    $responder(false, 'Formato no permitido. Suba una imagen PNG o JPG.');
}
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    $responder(false, 'No se pudo crear la carpeta de logos en el servidor.');
}
$borrar();
if (!move_uploaded_file($f['tmp_name'], "$dir/clinica_$clinicaId." . $tipos[$info[2]])) {
    $responder(false, 'No se pudo guardar el logo en el servidor.');
}
auditar($pdo, 'infraestructura', 'editar', $clinicaId, "Subió el logo de la clínica ({$info[0]}x{$info[1]} px)");
$responder(true, 'Logo actualizado. Saldrá en la historia clínica y en la factura.');
