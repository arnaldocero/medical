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
$action = $_POST['action'] ?? '';
$clinica_id = intval($_SESSION['clinica']);

/** Condición SQL: la cita no está cobrada en una factura vigente (si la factura se anuló, se puede facturar de nuevo). */
function sqlCitaSinFacturar(string $columna): string
{
    return "NOT EXISTS (SELECT 1 FROM factura_detalles fdx INNER JOIN facturas fx ON fx.id = fdx.factura_id
                        WHERE fdx.cita_id = $columna AND fx.estado <> 'ANULADA')";
}

/** Precio del servicio: tarifa del manual del contrato, o precio particular del portafolio. */
function precioServicio(PDO $pdo, int $servicioId, int $manualId, int $clinicaId): float
{
    if ($manualId > 0) {
        $stmt = $pdo->prepare("SELECT valor FROM manual_tarifas WHERE manual_id = ? AND servicio_id = ?");
        $stmt->execute([$manualId, $servicioId]);
    } else {
        $stmt = $pdo->prepare("SELECT precio_base FROM servicios WHERE id = ? AND clinica_id = ?");
        $stmt->execute([$servicioId, $clinicaId]);
    }
    $v = $stmt->fetchColumn();
    return $v === false ? 0.0 : (float) $v;
}

if (ob_get_length()) ob_clean();

try {
    // --- ACCIÓN 1: DETECTAR CONTRATO Y MANUAL DEL PACIENTE ---
    if ($action === 'obtener_cobertura_paciente') {
        $paciente_id = intval($_POST['paciente_id'] ?? 0);
        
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
                                 AND " . sqlCitaSinFacturar('cm.id') . "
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

        if ($paciente_id === 0 || empty($detalles)) {
            echo json_encode(["status" => "warning", "message" => "Datos de facturación incompletos (Falta paciente o servicios)."]);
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
            // 1. Iniciamos la transacción atómica de manera inmediata
            $pdo->beginTransaction();

            // 2. BLOQUEO SEGURO (FOR UPDATE): Consultamos y bloqueamos la resolución elegida
            // Esto evita que dos cajeros tomen el mismo consecutivo al mismo milisegundo.
            $stmtDian = $pdo->prepare("
                SELECT id, prefijo, consecutivo_actual, numero_final, fecha_vencimiento, estado 
                FROM dian_resoluciones 
                WHERE id = ? AND clinica_id = ? AND centro_id = ?
                FOR UPDATE
            ");
            $stmtDian->execute([$dian_resolucion_id, $clinica_id, $centro_id]);
            $resolucion = $stmtDian->fetch(PDO::FETCH_ASSOC);

            // Validaciones estrictas de la resolución DIAN antes de quemar folios
            if (!$resolucion) {
                throw new Exception("La resolución DIAN seleccionada no existe o no pertenece a esta clínica.");
            }
            if ($resolucion['estado'] !== 'activa') {
                throw new Exception("La resolución seleccionada ya no está activa (Estado actual: " . $resolucion['estado'] . ").");
            }
            if (date('Y-m-d') > $resolucion['fecha_vencimiento']) {
                throw new Exception("La resolución DIAN está vencida desde el " . $resolucion['fecha_vencimiento']);
            }

            // Calcular el número que le corresponde a esta venta
            $nuevo_consecutivo = intval($resolucion['consecutivo_actual']) + 1;

            if ($nuevo_consecutivo > intval($resolucion['numero_final'])) {
                throw new Exception("Rango de numeración agotado. Límite máximo autorizado: " . $resolucion['numero_final']);
            }

            // Construcción del número legal (Ej: "SETT-1001" o "FAC-1" si no lleva prefijo)
            $prefijo = !empty($resolucion['prefijo']) ? $resolucion['prefijo'] . "-" : "";
            $numero_factura = $prefijo . $nuevo_consecutivo;


            // 3. Validar líneas y recalcular precios en el servidor (no se confía en el precio enviado por el navegador)
            $manual_id = 0;
            // Campos del sector salud de la factura electrónica (Documento Técnico 2): particular = cobertura 15, sin contrato 07
            $salud = ['modalidad_pago' => '04', 'cobertura_plan' => '15', 'factura_sin_contrato' => '07'];
            if ($contrato_id) {
                $stmtContrato = $pdo->prepare("SELECT manual_id, modalidad_pago, cobertura_plan FROM contratos WHERE id = ? AND clinica_id = ? AND estado = 1");
                $stmtContrato->execute([$contrato_id, $clinica_id]);
                $contrato = $stmtContrato->fetch(PDO::FETCH_ASSOC) ?: [];
                $manual_id = intval($contrato['manual_id'] ?? 0);
                $salud = ['modalidad_pago' => $contrato['modalidad_pago'] ?? null, 'cobertura_plan' => $contrato['cobertura_plan'] ?? null, 'factura_sin_contrato' => null];
                if ($manual_id === 0) {
                    throw new Exception("El contrato de la EPS no está vigente.");
                }
            }
            $stmtServ = $pdo->prepare("SELECT id, codigo_cups, tipo_rips FROM servicios WHERE id = ? AND clinica_id = ? AND estado = 1");
            $stmtCita = $pdo->prepare("SELECT id FROM citas_medicas WHERE id = ? AND paciente_id = ? AND clinica_id = ? AND centro_id = ? AND estado <> 'Cancelada'
                                       AND " . sqlCitaSinFacturar('citas_medicas.id') . " FOR UPDATE");
            $lineas = [];
            $consultasPorCita = [];
            $subtotal = 0.00;
            foreach ($detalles as $item) {
                $s_id = intval($item['servicio_id'] ?? 0);
                $cant = intval($item['cantidad'] ?? 0);
                $cita_linea = intval($item['cita_id'] ?? 0) ?: null;
                $stmtServ->execute([$s_id, $clinica_id]);
                $servicio = $stmtServ->fetch(PDO::FETCH_ASSOC);
                if (!$servicio || $cant <= 0) {
                    throw new Exception("La factura incluye un servicio o una cantidad no válidos.");
                }
                if ($servicio['tipo_rips'] !== 'otro' && !$cita_linea) {
                    throw new Exception("El servicio {$servicio['codigo_cups']} es una consulta o procedimiento: debe facturarse sobre una cita del paciente.");
                }
                if ($cita_linea) {
                    $stmtCita->execute([$cita_linea, $paciente_id, $clinica_id, $centro_id]);
                    if (!$stmtCita->fetchColumn()) {
                        throw new Exception("La cita elegida para {$servicio['codigo_cups']} no es del paciente en esta sede, está cancelada o ya fue facturada.");
                    }
                }
                if ($servicio['tipo_rips'] === 'consulta') {
                    if ($cant !== 1 || isset($consultasPorCita[$cita_linea])) {
                        throw new Exception("Cada cita se factura con una sola consulta, con cantidad 1.");
                    }
                    $consultasPorCita[$cita_linea] = true;
                }
                $v_uni = precioServicio($pdo, $s_id, $manual_id, $clinica_id);
                $subtotal += $cant * $v_uni;
                $lineas[] = [$s_id, $cita_linea, mb_substr(trim($item['num_autorizacion'] ?? ''), 0, 30) ?: null, $cant, $v_uni, $cant * $v_uni];
            }
            $total = $subtotal;
            if ($valor_recaudo > $total) {
                throw new Exception("El pago moderador no puede ser mayor que el total de la factura.");
            }


            // 4. Insertar Cabecera de Factura (Guardando la relación a la resolución que la generó)
            // Agregamos la columna 'dian_resolucion_id' a la factura para trazabilidad y auditorías futuras
            $queryFactura = "INSERT INTO facturas (clinica_id, centro_id, dian_resolucion_id, paciente_id, contrato_id, numero_factura, subtotal, total, metodo_pago,
                                                   concepto_recaudo, valor_recaudo, num_doc_recaudo, modalidad_pago, cobertura_plan, factura_sin_contrato, estado, fecha_emision)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'EMITIDA', NOW())";
            $stmtFactura = $pdo->prepare($queryFactura);
            $stmtFactura->execute([$clinica_id, $centro_id, $dian_resolucion_id, $paciente_id, $contrato_id, $numero_factura, $subtotal, $total, $metodo_pago,
                                   $concepto_recaudo, $valor_recaudo, $num_doc_recaudo, $salud['modalidad_pago'], $salud['cobertura_plan'], $salud['factura_sin_contrato']]);
            $factura_id = $pdo->lastInsertId();


            // 5. Insertar Detalle de Factura (cada línea ligada a su cita)
            $queryDetalle = "INSERT INTO factura_detalles (factura_id, servicio_id, cita_id, num_autorizacion, cantidad, valor_unitario, valor_total) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmtDetalle = $pdo->prepare($queryDetalle);

            foreach ($lineas as $linea) {
                $stmtDetalle->execute(array_merge([$factura_id], $linea));
            }


            // 6. ACTUALIZAR RESOLUCIÓN DIAN: Avanzar el consecutivo actual en la base de datos
            // Si el nuevo consecutivo llega al límite exacto, la marcamos de una vez como 'agotada'
            $nuevo_estado = ($nuevo_consecutivo === intval($resolucion['numero_final'])) ? 'agotada' : 'activa';
            
            $stmtUpdateDian = $pdo->prepare("
                UPDATE dian_resoluciones 
                SET consecutivo_actual = ?, estado = ? 
                WHERE id = ?
            ");
            $stmtUpdateDian->execute([$nuevo_consecutivo, $nuevo_estado, $dian_resolucion_id]);


            // Si todo salió bien, guardamos los cambios de forma permanente
            $pdo->commit();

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
                                WHERE f.id = ? AND f.clinica_id = ? AND " . sqlEnSedes('f.centro_id'));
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