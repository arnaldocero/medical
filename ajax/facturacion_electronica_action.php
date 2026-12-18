<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
session_start();
// Seguridad: sesión activa + permiso del módulo (valida también el token CSRF en POST)
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX('financiero.facturacion_electronica');

require_once '../config/db.php';
require_once '../config/facturacion_electronica.php';

$action = $_REQUEST['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);

function responder(array $datos): void
{
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit();
}

try {
    // --- CONFIGURACIÓN DEL PROVEEDOR DE LA SEDE DE TRABAJO ---
    if ($action === 'guardar_config') {
        $centro = sedeActual();
        if (!$centro) {
            responder(['status' => 'warning', 'message' => 'Cambie a una sede específica (menú superior) para configurar su proveedor.']);
        }
        $proveedor = $_POST['proveedor'] ?? 'ninguno';
        $ambiente = $_POST['ambiente'] ?? 'pruebas';
        if (!isset(FE_CONECTORES[$proveedor]) || !isset(FE_AMBIENTES[$ambiente])) {
            responder(['status' => 'warning', 'message' => 'Proveedor o ambiente no válido.']);
        }
        $apiUrl = trim($_POST['api_url'] ?? '') ?: null;
        if ($apiUrl !== null && !preg_match('#^https://#i', $apiUrl)) {
            responder(['status' => 'warning', 'message' => 'La dirección del servicio del proveedor debe empezar por https://']);
        }
        $usuario = mb_substr(trim($_POST['usuario'] ?? ''), 0, 150) ?: null;
        $testSet = mb_substr(trim($_POST['test_set_id'] ?? ''), 0, 100) ?: null;
        $automatico = ($_POST['envio_automatico'] ?? '1') === '1' ? 1 : 0;

        $antes = feConfiguracion($pdo, $centro);
        $credencial = $antes['credencial_cifrada'] ?? null;
        $nueva = (string) ($_POST['credencial'] ?? '');
        if ($nueva !== '') {
            $credencial = feCifrar($nueva);   // exige FE_CLAVE_CIFRADO en el .env
        }

        // Datos fiscales y software registrado en la DIAN (si el formulario los trae)
        $fiscales = array_intersect_key($antes, array_flip(['razon_social', 'tipo_persona', 'responsabilidades', 'tributo', 'municipio', 'software_id', 'software_pin_cifrado']));
        if (isset($_POST['razon_social'])) {
            $resp = array_values(array_intersect(array_keys(FE_RESPONSABILIDADES), (array) ($_POST['responsabilidades'] ?? [])));
            if (count($resp) > 1) {
                $resp = array_values(array_diff($resp, ['R-99-PN']));   // "No aplica" no se combina con otras
            }
            $municipio = trim($_POST['municipio'] ?? '') ?: null;
            $tributo = $_POST['tributo'] ?? 'ZZ';
            if (($municipio && !codigoEnCatalogo($pdo, 'Municipio', $municipio)) || !isset(FE_TRIBUTOS[$tributo])) {
                responder(['status' => 'warning', 'message' => 'El municipio o el tributo no son válidos.']);
            }
            $fiscales = ['razon_social' => mb_substr(trim($_POST['razon_social']), 0, 200) ?: null, 'tipo_persona' => ($_POST['tipo_persona'] ?? '1') === '2' ? 2 : 1,
                'responsabilidades' => implode(';', $resp) ?: 'R-99-PN', 'tributo' => $tributo, 'municipio' => $municipio,
                'software_id' => mb_substr(trim($_POST['software_id'] ?? ''), 0, 64) ?: null] + $fiscales;
            $pin = trim((string) ($_POST['software_pin'] ?? ''));
            if ($pin !== '') {
                $fiscales['software_pin_cifrado'] = feCifrar($pin);
            }
        }

        $pdo->prepare("INSERT INTO fe_configuracion (clinica_id, centro_id, proveedor, ambiente, api_url, usuario, credencial_cifrada, test_set_id, envio_automatico, actualizado_por)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE proveedor = VALUES(proveedor), ambiente = VALUES(ambiente), api_url = VALUES(api_url), usuario = VALUES(usuario),
                           credencial_cifrada = VALUES(credencial_cifrada), test_set_id = VALUES(test_set_id), envio_automatico = VALUES(envio_automatico),
                           actualizado_por = VALUES(actualizado_por)")
            ->execute([$clinica_id, $centro, $proveedor, $ambiente, $apiUrl, $usuario, $credencial, $testSet, $automatico, intval($_SESSION['id'])]);
        $pdo->prepare("UPDATE fe_configuracion SET razon_social = ?, tipo_persona = ?, responsabilidades = ?, tributo = ?, municipio = ?, software_id = ?, software_pin_cifrado = ? WHERE centro_id = ?")
            ->execute([$fiscales['razon_social'], $fiscales['tipo_persona'], $fiscales['responsabilidades'], $fiscales['tributo'], $fiscales['municipio'],
                $fiscales['software_id'], $fiscales['software_pin_cifrado'], $centro]);

        $sinSecreto = fn($c) => ['proveedor' => $c['proveedor'], 'ambiente' => $c['ambiente'], 'api_url' => $c['api_url'], 'usuario' => $c['usuario'],
            'razon_social' => $c['razon_social'], 'responsabilidades' => $c['responsabilidades'], 'tributo' => $c['tributo'], 'municipio' => $c['municipio'],
            'software_id' => $c['software_id'], 'pin' => $c['software_pin_cifrado'] ? 'guardado' : 'sin PIN',
            'test_set_id' => $c['test_set_id'], 'envio_automatico' => (int) $c['envio_automatico'], 'credencial' => $c['credencial_cifrada'] ? 'guardada' : 'sin credencial'];
        auditar($pdo, 'factura_electronica', 'configurar', $centro, 'Configuró el proveedor de facturación electrónica de la sede',
            $sinSecreto($antes), $sinSecreto(feConfiguracion($pdo, $centro)));
        $faltan = $proveedor === 'dian' ? feFaltantesDian(feConfiguracion($pdo, $centro)) : [];
        responder(['status' => 'success', 'message' => 'Configuración guardada.' . ($faltan ? ' Todavía falta ' . implode(', ', $faltan) . '.' : '')]);
    }

    // --- CERTIFICADO DIGITAL DE LA SEDE: se guarda cifrado; la contraseña solo se usa para abrirlo ---
    if ($action === 'subir_certificado' || $action === 'quitar_certificado') {
        $centro = $_SERVER['REQUEST_METHOD'] === 'POST' ? sedeActual() : 0;
        if (!$centro) {
            responder(['status' => 'warning', 'message' => 'Cambie a una sede específica (menú superior) para manejar su certificado.']);
        }
        $guardar = $pdo->prepare("INSERT INTO fe_configuracion (clinica_id, centro_id, certificado_cifrado, certificado_info, certificado_vence, actualizado_por) VALUES (?, ?, ?, ?, ?, ?)
                                  ON DUPLICATE KEY UPDATE certificado_cifrado = VALUES(certificado_cifrado), certificado_info = VALUES(certificado_info),
                                      certificado_vence = VALUES(certificado_vence), actualizado_por = VALUES(actualizado_por)");
        if ($action === 'quitar_certificado') {
            $guardar->execute([$clinica_id, $centro, null, null, null, intval($_SESSION['id'])]);
            auditar($pdo, 'factura_electronica', 'quitar_certificado', $centro, 'Quitó el certificado digital de la sede');
            responder(['status' => 'success', 'message' => 'Certificado eliminado.']);
        }
        $archivo = $_FILES['certificado'] ?? null;
        if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 100 * 1024) {
            responder(['status' => 'warning', 'message' => 'Seleccione el archivo .p12 o .pfx del certificado (máximo 100 KB).']);
        }
        $datos = feLeerCertificado((string) file_get_contents($archivo['tmp_name']), (string) ($_POST['contrasena'] ?? ''));
        $info = feInfoCertificado($datos['cert']);
        $guardar->execute([$clinica_id, $centro, feCifrar(json_encode($datos)), json_encode($info, JSON_UNESCAPED_UNICODE), $info['vence'], intval($_SESSION['id'])]);
        auditar($pdo, 'factura_electronica', 'subir_certificado', $centro, 'Guardó el certificado digital de la sede', null,
            ['titular' => $info['titular'], 'emisor' => $info['emisor'], 'serie' => $info['serie'], 'vence' => $info['vence']]);

        $stmt = $pdo->prepare("SELECT nit FROM centros_medicos WHERE id = ?");
        $stmt->execute([$centro]);
        $nit = nitSinDv($stmt->fetchColumn());
        $delNit = array_filter($info['numeros'], fn($n) => $nit !== '' && strpos($n, $nit) === 0);
        $avisos = [];
        if (!$delNit) {
            $avisos[] = "No se encontró el NIT de la sede ($nit) en el certificado: compruebe que sea el de esta clínica, o la DIAN rechazará las facturas.";
        }
        if (!$datos['cadena']) {
            $avisos[] = 'El archivo no trae los certificados de la entidad certificadora. Si la DIAN rechaza la firma, pida el .p12 con la cadena completa.';
        }
        responder(['status' => $avisos ? 'warning' : 'success', 'guardado' => true, 'message' => trim('Certificado guardado. ' . implode(' ', $avisos))]);
    }

    // --- DESCARGAR EL XML FIRMADO ---
    if ($action === 'xml') {
        $notaId = intval($_GET['nota_id'] ?? 0) ?: null;
        $stmt = $pdo->prepare("SELECT d.id, d.numero, d.xml FROM fe_documentos d WHERE d.factura_id = ? AND d.nota_id <=> ? AND d.clinica_id = ? AND " . sqlEnSedes('d.centro_id')
            . ' AND d.xml IS NOT NULL ORDER BY d.id DESC LIMIT 1');
        $stmt->execute([intval($_GET['factura_id'] ?? 0), $notaId, $clinica_id]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) {
            http_response_code(404);
            responder(['status' => 'error', 'message' => 'El documento no tiene XML firmado.']);
        }
        auditar($pdo, 'factura_electronica', 'descargar_xml', $doc['id'], "Descargó el XML firmado de {$doc['numero']}");
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . numeroDocumentoFEV($doc['numero']) . '.xml"');
        header('X-Content-Type-Options: nosniff');
        echo $doc['xml'];
        exit();
    }

    // --- FACTURAS Y NOTAS DEL PERIODO CON SU ESTADO ANTE LA DIAN ---
    if ($action === 'listar') {
        $desde = $_GET['desde'] ?? '';
        $hasta = $_GET['hasta'] ?? '';
        if (!DateTime::createFromFormat('Y-m-d', $desde) || !DateTime::createFromFormat('Y-m-d', $hasta) || $desde > $hasta) {
            responder(['status' => 'error', 'message' => 'Rango de fechas no válido.']);
        }
        $stmt = $pdo->prepare("SELECT d.* FROM (
                                   SELECT f.id AS factura_id, NULL AS nota_id, 'factura' AS tipo, f.numero_factura AS numero, f.fecha_emision AS fecha, f.total,
                                          f.estado AS estado_factura, u.nombre AS paciente, f.centro_id
                                   FROM facturas f INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                                   WHERE f.clinica_id = ? AND " . sqlEnSedes('f.centro_id') . " AND DATE(f.fecha_emision) BETWEEN ? AND ?
                                   UNION ALL
                                   SELECT f.id, n.id, 'nota_credito', n.numero_nota, n.fecha_emision, n.total, 'NOTA CRÉDITO', u.nombre, n.centro_id
                                   FROM notas_credito n INNER JOIN facturas f ON f.id = n.factura_id INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
                                   WHERE n.clinica_id = ? AND " . sqlEnSedes('n.centro_id') . " AND DATE(n.fecha_emision) BETWEEN ? AND ?
                               ) d ORDER BY d.fecha DESC");
        $stmt->execute([$clinica_id, $desde, $hasta, $clinica_id, $desde, $hasta]);
        $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $configs = [];
        foreach ($docs as &$d) {
            $config = $configs[$d['centro_id']] ??= feConfiguracion($pdo, (int) $d['centro_id']);
            $reg = feRegistro($pdo, (int) $d['factura_id'], $d['nota_id'] ? (int) $d['nota_id'] : null);
            $d['estado_dian'] = $reg['estado'] ?? 'pendiente';
            $d['cufe'] = $reg['cufe'] ?? null;
            $d['mensaje'] = $reg['mensaje'] ?? null;
            $d['proveedor'] = $reg['proveedor'] ?? null;
            $d['tiene_xml'] = (int) ($reg['tiene_xml'] ?? 0);
            $d['propio'] = $config['proveedor'] === 'dian';
            $d['puede_enviar'] = !($reg && $reg['estado'] === 'aceptado' && feVigente($reg, $config));
            $d['ambiente'] = $reg['ambiente'] ?? null;
            $d['entregable'] = $reg && $reg['estado'] === 'aceptado' && $reg['proveedor'] === 'dian' && (int) $reg['tiene_xml'];
            $d['correo'] = $reg['correo_estado'] ?? null;
            $d['correo_para'] = $reg['correo_para'] ?? null;
            $d['correo_cliente'] = $d['entregable'] ? (json_decode((string) $reg['documento'], true)['adquiriente']['email'] ?? '') : '';
            $d['intentos'] = (int) ($reg['intentos'] ?? 0);
            $d['fecha_txt'] = date('d/m/Y h:i A', strtotime($d['fecha']));
        }
        responder(['status' => 'success', 'data' => $docs]);
    }

    // --- ENVIAR (O REINTENTAR) UN DOCUMENTO ---
    if ($action === 'enviar') {
        $facturaId = intval($_POST['factura_id'] ?? 0);
        $notaId = intval($_POST['nota_id'] ?? 0) ?: null;
        session_write_close();   // no frenar las otras pestañas mientras contesta la DIAN
        $r = feEnviar($pdo, $facturaId, $clinica_id, $notaId, intval($_SESSION['id']));
        responder(['status' => $r['ok'] ? 'success' : 'warning', 'estado' => $r['estado'], 'message' => $r['mensaje'], 'cufe' => $r['cufe']]);
    }

    // --- ENTREGA AL CLIENTE: ZIP con el contenedor electrónico (XML) y el PDF, por correo o descargado ---
    if ($action === 'correo' || $action === 'paquete') {
        $origen = $action === 'correo' ? $_POST : $_GET;
        $stmt = $pdo->prepare("SELECT d.id FROM fe_documentos d WHERE d.factura_id = ? AND d.nota_id <=> ? AND d.clinica_id = ? AND " . sqlEnSedes('d.centro_id') . ' ORDER BY d.id DESC LIMIT 1');
        $stmt->execute([intval($origen['factura_id'] ?? 0), intval($origen['nota_id'] ?? 0) ?: null, $clinica_id]);
        $registroId = (int) $stmt->fetchColumn();
        if (!$registroId) {
            http_response_code(404);
            responder(['status' => 'error', 'message' => 'El documento no existe.']);
        }
        session_write_close();   // no frenar las otras pestañas mientras se prepara
        if ($action === 'correo') {
            $r = feEnviarCorreo($pdo, $registroId, trim((string) ($_POST['para'] ?? '')) ?: null);
            responder(['status' => $r['ok'] ? 'success' : 'warning', 'message' => $r['mensaje']]);
        }
        $registro = feRegistroCompleto($pdo, $registroId);
        $paquete = fePaquete($pdo, $registro);
        auditar($pdo, 'factura_electronica', 'descargar_paquete', $registroId, "Descargó el XML y el PDF de {$registro['numero']}");
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $paquete['nombre'] . '"');
        header('X-Content-Type-Options: nosniff');
        echo $paquete['zip'];
        exit();
    }

    // --- VER: documento que se envió (o que se enviaría) y la respuesta ---
    if ($action === 'ver') {
        $facturaId = intval($_GET['factura_id'] ?? 0);
        $notaId = intval($_GET['nota_id'] ?? 0) ?: null;
        $previa = feConstruirDocumento($pdo, $facturaId, $clinica_id, $notaId);
        if (!$previa['factura']) {
            responder(['status' => 'error', 'message' => implode(' ', $previa['errores'])]);
        }
        $reg = feRegistro($pdo, $facturaId, $notaId);
        $documento = $reg && $reg['documento'] ? json_decode($reg['documento'], true) : $previa['documento'];
        unset($documento['clave_tecnica']);   // secreto: no sale del servidor
        responder([
            'status' => 'success',
            'errores' => $previa['errores'],
            'documento' => $documento,
            'registro' => $reg ? ['tiene_xml' => (int) $reg['tiene_xml'], 'estado' => $reg['estado'], 'cufe' => $reg['cufe'], 'mensaje' => $reg['mensaje'], 'proveedor' => $reg['proveedor'],
                'ambiente' => $reg['ambiente'], 'intentos' => (int) $reg['intentos'], 'fecha' => $reg['fecha_respuesta'], 'qr_url' => $reg['qr_url']] : null,
        ]);
    }

    responder(['status' => 'error', 'message' => 'Acción no válida.']);
} catch (Throwable $e) {
    responder(['status' => 'error', 'message' => $e instanceof FEConfiguracionException || $e instanceof FEFirmaException ? $e->getMessage() : mensajeErrorInterno($e)]);
}
