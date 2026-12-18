<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
session_start();
// Seguridad: sesión activa + permiso del módulo
require_once __DIR__ . '/../config/security.php';
requerirPermisoAJAX(['financiero.facturar', 'financiero.historial']);

if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) {
    echo json_encode(["status" => "error", "message" => "Acceso denegado."]);
    exit();
}

require_once '../config/db.php';
require_once '../config/facturacion_electronica.php';
require_once '../config/facturacion.php';
require_once '../config/caja.php';
$action = $_POST['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);

try {
    // --- ACCIÓN 1: DETECTAR CONTRATO Y MANUAL DEL PACIENTE ---
    if ($action === 'obtener_cobertura_paciente') {
        $paciente_id = intval($_POST['paciente_id'] ?? 0);
        if (modoFacturacion() === 'particular') {   // clínica que solo factura particular
            echo json_encode(["status" => "particular", "message" => "La clínica factura solo como particular."]);
            exit();
        }
        
        // Buscamos el paciente, su EPS cruzando de manera segura mediante la tabla relacional pacientes_datos
        $query = "SELECT c.id AS contrato_id, c.numero_contrato, m.id AS manual_id, m.nombre_manual, e.nombre AS nombre_eps
                  FROM usuarios_clinicas u
                  INNER JOIN pacientes_datos pd ON pd.usuario_id = u.id
                  INNER JOIN eps e ON pd.eps_id = e.id
                  INNER JOIN contratos c ON c.eps_id = e.id 
                    AND c.estado = 1 
                    AND NOW() BETWEEN c.fecha_inicio AND c.fecha_fin
                  INNER JOIN manuales m ON c.manual_id = m.id
                  WHERE u.id = ? 
                    AND c.clinica_id = ? 
                  LIMIT 1";
                  
        $stmt = $pdo->prepare($query);
        validarUsuarioEnSedeAJAX($pdo, $paciente_id, 'El paciente no pertenece a su sede de trabajo.');
        $stmt->execute([$paciente_id, $clinica_id]);
        $resultado = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($resultado) {
            echo json_encode(["status" => "success", "data" => $resultado]);
        } else {
            echo json_encode(["status" => "particular", "message" => "Paciente sin contrato EPS vigente. Se liquidará como Particular."]);
        }
        exit();
    }

    // --- ACCIÓN 1B: CITAS DEL PACIENTE PENDIENTES DE FACTURAR (en la sede de trabajo) ---
    if ($action === 'citas_pendientes') {
        $paciente_id = intval($_POST['paciente_id'] ?? 0);
        validarUsuarioEnSedeAJAX($pdo, $paciente_id, 'El paciente no pertenece a su sede de trabajo.');
        $stmt = $pdo->prepare("SELECT cm.id, cm.fecha_cita, cm.hora_inicio, cm.estado, cm.servicio_id,
                                      CONCAT(s.codigo_cups, ' ', s.nombre_servicio) AS servicio, um.nombre AS medico
                               FROM citas_medicas cm
                               LEFT JOIN servicios s ON s.id = cm.servicio_id
                               LEFT JOIN usuarios_clinicas um ON um.id = cm.medico_id
                               WHERE cm.paciente_id = ? AND cm.clinica_id = ? AND cm.centro_id = ? AND cm.estado <> 'Cancelada'
                                 AND " . sqlCitaSinFacturar('cm.id') . ' AND ' . sqlMedicoAsistido('cm.medico_id') . "
                               ORDER BY cm.fecha_cita DESC, cm.hora_inicio DESC
                               LIMIT 50");
        $stmt->execute([$paciente_id, $clinica_id, sedeActual() ?? 0]);
        $citas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($citas as &$c) {
            $c['fecha_txt'] = date('d/m/Y h:i A', strtotime($c['fecha_cita'] . ' ' . $c['hora_inicio']));
        }
        echo json_encode(["status" => "success", "data" => $citas]);
        exit();
    }

    // --- ACCIÓN 2: OBTENER PRECIO CONFIGURADO DEL CUPS ---
    if ($action === 'obtener_precio_servicio') {
        $servicio_id = intval($_POST['servicio_id'] ?? 0);
        $manual_id = intval($_POST['manual_id'] ?? 0);
        // Tarifa del manual del contrato de la EPS, o precio particular del portafolio de servicios
        $precio = precioServicio($pdo, $servicio_id, $manual_id, $clinica_id);

        echo json_encode(["status" => "success", "precio" => $precio]);
        exit();
    }

    
    // --- ACCIÓN 3: PROCESAR / GUARDAR FACTURA COMPLETA ---
    if ($action === 'guardar_factura') {
        $paciente_id = intval($_POST['paciente_id'] ?? 0);
        $dian_resolucion_id = intval($_POST['dian_resolucion_id'] ?? 0); // Recibimos el ID enviado desde el JS
        $contrato_id = !empty($_POST['contrato_id']) ? intval($_POST['contrato_id']) : null;
        $metodo_pago = trim($_POST['metodo_pago'] ?? 'EFECTIVO');
        $detalles = (array) ($_POST['detalles'] ?? []);
        $concepto_recaudo = $contrato_id ? trim($_POST['concepto_recaudo'] ?? '05') : '05';
        $valor_recaudo = $concepto_recaudo === '05' ? 0 : round(floatval($_POST['valor_recaudo'] ?? 0));
        $num_doc_recaudo = $concepto_recaudo === '05' ? null : (mb_substr(trim($_POST['num_doc_recaudo'] ?? ''), 0, 30) ?: null);

        if (!in_array($concepto_recaudo, ['01', '02', '03', '05'], true)) {
            echo json_encode(["status" => "warning", "message" => "Tipo de pago moderador no válido."]);
            exit();
        }
        if ($concepto_recaudo !== '05' && $valor_recaudo < 1) {
            echo json_encode(["status" => "warning", "message" => "Indique el valor del pago moderador (copago o cuota moderadora)."]);
            exit();
        }

        if (!isset(MEDIOS_CAJA[$metodo_pago]) && $metodo_pago !== 'CREDITO_EPS') {
            echo json_encode(["status" => "warning", "message" => "Método de pago no válido."]);
            exit();
        }
        // Dinero que recibe la caja: del particular, el total; a una EPS, solo el pago moderador y con su propio medio
        $medio_caja = $contrato_id ? ($_POST['metodo_recaudo'] ?? $metodo_pago) : $metodo_pago;
        $recibe_dinero = $contrato_id ? $valor_recaudo > 0 : $metodo_pago !== 'CREDITO_EPS';
        if ($recibe_dinero && !isset(MEDIOS_CAJA[$medio_caja])) {
            echo json_encode(["status" => "warning", "message" => "Indique cómo pagó el paciente el pago moderador."]);
            exit();
        }

        if ($paciente_id === 0 || empty($detalles)) {
            echo json_encode(["status" => "warning", "message" => "Datos de facturación incompletos (Falta paciente o servicios)."]);
            exit();
        }
        // Modo de facturación de la clínica (configuración del proveedor del software)
        if (modoFacturacion() === 'particular' && $contrato_id) {
            echo json_encode(["status" => "warning", "message" => "La clínica factura solo como particular: no se aplican contratos de EPS."]);
            exit();
        }
        if (modoFacturacion() === 'eps' && !$contrato_id) {
            echo json_encode(["status" => "warning", "message" => "La clínica factura solo a EPS: el paciente debe tener un contrato vigente con su EPS."]);
            exit();
        }

        if ($dian_resolucion_id === 0) {
            echo json_encode(["status" => "error", "message" => "No se especificó una resolución DIAN válida para emitir la factura."]);
            exit();
        }

        // La factura se emite en la sede de trabajo, con su resolución y a un paciente de esa sede
        $centro_id = sedeParaRegistrarAJAX();
        if (!usuarioEnSede($pdo, $paciente_id, $centro_id)) {
            responderErrorSede('El paciente no está vinculado a esta sede.');
        }

        try {
            // Emisión con la lógica común (config/facturacion.php): consecutivo DIAN, precios, citas y campos de salud
            $pdo->beginTransaction();
            $caja = $recibe_dinero ? exigirCajaAbierta($pdo, $centro_id) : null;
            $emitida = emitirFactura($pdo, $clinica_id, $centro_id, ['paciente_id' => $paciente_id, 'dian_resolucion_id' => $dian_resolucion_id,
                'contrato_id' => $contrato_id, 'metodo_pago' => $metodo_pago, 'detalles' => $detalles, 'concepto_recaudo' => $concepto_recaudo,
                'valor_recaudo' => $valor_recaudo, 'num_doc_recaudo' => $num_doc_recaudo]);
            registrarMovimientoCaja($pdo, $caja, 'cobro', $medio_caja, $contrato_id ? $valor_recaudo : $emitida['total'],
                ($contrato_id ? 'Pago moderador, factura ' : 'Factura ') . $emitida['numero'], $emitida['id']);
            $pdo->commit();
            $factura_id = $emitida['id'];
            $numero_factura = $emitida['numero'];
            $total = $emitida['total'];

            auditar($pdo, 'factura', 'emitir', $factura_id, "Emitió la factura $numero_factura por $" . number_format($total, 0, ',', '.'), null, [
                'numero' => $numero_factura, 'paciente_id' => $paciente_id, 'total' => $total, 'contrato_id' => $contrato_id,
                'dian_resolucion_id' => $dian_resolucion_id, 'metodo_pago' => $metodo_pago, 'detalles' => $detalles]);
            // Si la sede tiene proveedor tecnológico con envío automático, la factura sale de una vez a la DIAN
            $textoFE = feEnvioAutomatico($pdo, (int) $factura_id, $clinica_id, null, intval($_SESSION['id']));
            echo json_encode([
                "status" => "success", 
                "message" => "Factura $numero_factura generada correctamente conforme a la ley." . $textoFE, 
                "factura_id" => $factura_id
            ]);
            exit();

        } catch (Exception $e) {
            // Si algo falla en cualquier punto, revertimos todo y la base de datos queda limpia e intacta
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            echo json_encode([
                "status" => "error",
                "message" => mensajeErrorInterno($e)
            ]);
            exit();
        }
    }
    // --- NUEVA ACCIÓN 4: VER DETALLE EN LÍNEA (HTML SEGURO DENTRO DE JSON) ---
    if ($action === 'ver_detalle_linea') {
        $factura_id = intval($_POST['factura_id'] ?? 0);

        // 1. Obtener la cabecera
        $stmtF = $pdo->prepare("SELECT f.*, u.nombre AS paciente, u.email, e.nombre AS eps 
                                FROM facturas f
                                INNER JOIN usuarios_clinicas u ON f.paciente_id = u.id
                                LEFT JOIN contratos c ON f.contrato_id = c.id
                                LEFT JOIN eps e ON c.eps_id = e.id
                                WHERE f.id = ? AND f.clinica_id = ? AND " . sqlEnSedes('f.centro_id') . ' AND ' . sqlFacturaAsistida('f.id'));
        $stmtF->execute([$factura_id, $clinica_id]);
        $factura = $stmtF->fetch(PDO::FETCH_ASSOC);

        if (!$factura) {
            echo json_encode(["status" => "error", "message" => "Factura no encontrada."]);
            exit();
        }

        // 2. Obtener los ítems
        $stmtD = $pdo->prepare("SELECT fd.*, s.codigo_cups, s.nombre_servicio 
                                FROM factura_detalles fd
                                INNER JOIN servicios s ON fd.servicio_id = s.id
                                WHERE fd.factura_id = ?");
        $stmtD->execute([$factura_id]);
        $detalles = $stmtD->fetchAll(PDO::FETCH_ASSOC);

        // Activamos el almacenamiento en búfer para capturar el diseño
        ob_start();
        ?>
        <div class="row mb-3">
            <div class="col-6">
                <strong>Nº Factura:</strong> <span class="text-navy"><?= $factura['numero_factura'] ?></span><br>
                <strong>Fecha Emisión:</strong> <?= date('d/m/Y h:i A', strtotime($factura['fecha_emision'])) ?><br>
                <strong>Método de Pago:</strong> <?= $factura['metodo_pago'] ?>
            </div>
            <div class="col-6 text-right">
                <strong>Paciente:</strong> <?= htmlspecialchars($factura['paciente']) ?><br>
                <strong>Cobertura:</strong> <?= $factura['eps'] ? htmlspecialchars($factura['eps']) : 'Particular' ?><br>
                <strong>Estado:</strong> <span class="badge badge-success"><?= $factura['estado'] ?></span>
            </div>
        </div>
        
        <table class="table table-sm table-bordered">
            <thead class="bg-light">
                <tr>
                    <th>CUPS / Código</th>
                    <th>Descripción Procedimiento</th>
                    <th class="text-center">Cant.</th>
                    <th class="text-right">V. Unitario</th>
                    <th class="text-right">V. Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detalles as $item): ?>
                    <tr>
                        <td><code><?= $item['codigo_cups'] ?></code></td>
                        <td><?= htmlspecialchars($item['nombre_servicio']) ?></td>
                        <td class="text-center"><?= $item['cantidad'] ?></td>
                        <td class="text-right">$ <?= number_format($item['valor_unitario'], 2, ',', '.') ?></td>
                        <td class="text-right">$ <?= number_format($item['valor_total'], 2, ',', '.') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th colspan="4" class="text-right">Total Liquidado:</th>
                    <th class="text-right text-success">$ <?= number_format($factura['total'], 2, ',', '.') ?></th>
                </tr>
            </tfoot>
        </table>
        <?php
        // Guardamos el contenido del búfer en una variable y lo limpiamos
        $html_output = ob_get_clean();

        // Enviamos la respuesta respetando estrictamente el formato JSON de la cabecera
        echo json_encode([
            "status" => "success",
            "html" => $html_output
        ]);
        exit();
    }

} catch (Exception $e) {
    // CORRECCIÓN: PDO no tiene isActive(). Solo validamos si hay una transacción activa.
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    // Devolvemos el error real para saber exactamente qué línea falló en la base de datos
    echo json_encode([
        "status" => "error", 
        "message" => mensajeErrorInterno($e),
        "file" => $e->getFile(),
        "line" => $e->getLine()
    ]);
    exit();
}