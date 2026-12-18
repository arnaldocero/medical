<?php
/**
 * Emisión de facturas: una sola lógica para el Panel de facturación y la sección Particular.
 *
 * - Consecutivo DIAN con bloqueo de la resolución (dos cajeros no toman el mismo número).
 * - Precios calculados en el servidor: tarifa del manual del contrato o precio particular.
 * - Consultas y procedimientos ligados a una cita del paciente en la sede, sin facturar.
 * - Campos del sector salud para la factura electrónica (Documento Técnico 2).
 */
require_once __DIR__ . '/asistente.php';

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

/** Resolución DIAN activa de la sede (o null). */
function resolucionActivaSede(PDO $pdo, int $clinicaId, int $centroId): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM dian_resoluciones WHERE clinica_id = ? AND centro_id = ? AND estado = 'activa' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$clinicaId, $centroId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Emite una factura. Debe llamarse DENTRO de una transacción (el que llama hace commit / rollBack).
 * $d: paciente_id, dian_resolucion_id, contrato_id|null, metodo_pago, detalles[] (servicio_id, cantidad, cita_id, num_autorizacion),
 *     concepto_recaudo, valor_recaudo, num_doc_recaudo.
 * Devuelve ['id' => int, 'numero' => string, 'total' => float]. Lanza Exception con un mensaje para el usuario.
 */
function emitirFactura(PDO $pdo, int $clinicaId, int $centroId, array $d): array
{
    $pacienteId = (int) $d['paciente_id'];
    $resolucionId = (int) $d['dian_resolucion_id'];
    $contratoId = !empty($d['contrato_id']) ? (int) $d['contrato_id'] : null;
    $concepto = $d['concepto_recaudo'] ?? '05';
    $valorRecaudo = (float) ($d['valor_recaudo'] ?? 0);

    // 1. Resolución DIAN bloqueada: el consecutivo no se repite aunque dos cajeros facturen a la vez
    $stmtDian = $pdo->prepare("SELECT id, prefijo, consecutivo_actual, numero_final, fecha_vencimiento, estado
                               FROM dian_resoluciones WHERE id = ? AND clinica_id = ? AND centro_id = ? FOR UPDATE");
    $stmtDian->execute([$resolucionId, $clinicaId, $centroId]);
    $resolucion = $stmtDian->fetch(PDO::FETCH_ASSOC);
    if (!$resolucion) {
        throw new Exception("La resolución DIAN seleccionada no existe o no pertenece a esta clínica.");
    }
    if ($resolucion['estado'] !== 'activa') {
        throw new Exception("La resolución seleccionada ya no está activa (Estado actual: " . $resolucion['estado'] . ").");
    }
    if (date('Y-m-d') > $resolucion['fecha_vencimiento']) {
        throw new Exception("La resolución DIAN está vencida desde el " . $resolucion['fecha_vencimiento']);
    }
    $nuevoConsecutivo = intval($resolucion['consecutivo_actual']) + 1;
    if ($nuevoConsecutivo > intval($resolucion['numero_final'])) {
        throw new Exception("Rango de numeración agotado. Límite máximo autorizado: " . $resolucion['numero_final']);
    }
    $numero = (!empty($resolucion['prefijo']) ? $resolucion['prefijo'] . "-" : "") . $nuevoConsecutivo;

    // 2. Contrato y campos de salud (particular: cobertura 15, sin contrato 07)
    $manualId = 0;
    $salud = ['modalidad_pago' => '04', 'cobertura_plan' => '15', 'factura_sin_contrato' => '07'];
    if ($contratoId) {
        $stmtContrato = $pdo->prepare("SELECT manual_id, modalidad_pago, cobertura_plan FROM contratos WHERE id = ? AND clinica_id = ? AND estado = 1");
        $stmtContrato->execute([$contratoId, $clinicaId]);
        $contrato = $stmtContrato->fetch(PDO::FETCH_ASSOC) ?: [];
        $manualId = intval($contrato['manual_id'] ?? 0);
        $salud = ['modalidad_pago' => $contrato['modalidad_pago'] ?? null, 'cobertura_plan' => $contrato['cobertura_plan'] ?? null, 'factura_sin_contrato' => null];
        if ($manualId === 0) {
            throw new Exception("El contrato de la EPS no está vigente.");
        }
    }

    // 3. Líneas: precios del servidor y cada consulta/procedimiento sobre una cita sin facturar
    $stmtServ = $pdo->prepare("SELECT id, codigo_cups, tipo_rips FROM servicios WHERE id = ? AND clinica_id = ? AND estado = 1");
    $stmtCita = $pdo->prepare("SELECT id FROM citas_medicas WHERE id = ? AND paciente_id = ? AND clinica_id = ? AND centro_id = ? AND estado <> 'Cancelada'
                               AND " . sqlCitaSinFacturar('citas_medicas.id') . ' AND ' . sqlMedicoAsistido('citas_medicas.medico_id') . " FOR UPDATE");
    $lineas = [];
    $consultasPorCita = [];
    $subtotal = 0.00;
    foreach ((array) $d['detalles'] as $item) {
        $sId = intval($item['servicio_id'] ?? 0);
        $cant = intval($item['cantidad'] ?? 0);
        $citaLinea = intval($item['cita_id'] ?? 0) ?: null;
        $stmtServ->execute([$sId, $clinicaId]);
        $servicio = $stmtServ->fetch(PDO::FETCH_ASSOC);
        if (!$servicio || $cant <= 0) {
            throw new Exception("La factura incluye un servicio o una cantidad no válidos.");
        }
        if ($servicio['tipo_rips'] !== 'otro' && !$citaLinea) {
            throw new Exception("El servicio {$servicio['codigo_cups']} es una consulta o procedimiento: debe facturarse sobre una cita del paciente.");
        }
        if (!$citaLinea && esAsistente()) {
            throw new Exception("Elija la cita de su médico a la que corresponde {$servicio['codigo_cups']}.");
        }
        if ($citaLinea) {
            $stmtCita->execute([$citaLinea, $pacienteId, $clinicaId, $centroId]);
            if (!$stmtCita->fetchColumn()) {
                throw new Exception("La cita elegida para {$servicio['codigo_cups']} no es del paciente en esta sede, está cancelada o ya fue facturada.");
            }
        }
        if ($servicio['tipo_rips'] === 'consulta') {
            if ($cant !== 1 || isset($consultasPorCita[$citaLinea])) {
                throw new Exception("Cada cita se factura con una sola consulta, con cantidad 1.");
            }
            $consultasPorCita[$citaLinea] = true;
        }
        $vUni = precioServicio($pdo, $sId, $manualId, $clinicaId);
        $subtotal += $cant * $vUni;
        $lineas[] = [$sId, $citaLinea, mb_substr(trim($item['num_autorizacion'] ?? ''), 0, 30) ?: null, $cant, $vUni, $cant * $vUni];
    }
    if (!$lineas) {
        throw new Exception("La factura no tiene servicios.");
    }
    $total = $subtotal;
    if ($valorRecaudo > $total) {
        throw new Exception("El pago moderador no puede ser mayor que el total de la factura.");
    }

    // 4. Cabecera, detalle y consecutivo
    $pdo->prepare("INSERT INTO facturas (clinica_id, centro_id, dian_resolucion_id, paciente_id, contrato_id, numero_factura, subtotal, total, metodo_pago,
                                         concepto_recaudo, valor_recaudo, num_doc_recaudo, modalidad_pago, cobertura_plan, factura_sin_contrato, estado, fecha_emision)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'EMITIDA', NOW())")
        ->execute([$clinicaId, $centroId, $resolucionId, $pacienteId, $contratoId, $numero, $subtotal, $total, $d['metodo_pago'] ?? 'EFECTIVO',
            $concepto, $valorRecaudo, $d['num_doc_recaudo'] ?? null, $salud['modalidad_pago'], $salud['cobertura_plan'], $salud['factura_sin_contrato']]);
    $facturaId = (int) $pdo->lastInsertId();

    $stmtDetalle = $pdo->prepare("INSERT INTO factura_detalles (factura_id, servicio_id, cita_id, num_autorizacion, cantidad, valor_unitario, valor_total) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($lineas as $linea) {
        $stmtDetalle->execute(array_merge([$facturaId], $linea));
    }

    $estadoResolucion = ($nuevoConsecutivo === intval($resolucion['numero_final'])) ? 'agotada' : 'activa';
    $pdo->prepare("UPDATE dian_resoluciones SET consecutivo_actual = ?, estado = ? WHERE id = ?")->execute([$nuevoConsecutivo, $estadoResolucion, $resolucionId]);

    return ['id' => $facturaId, 'numero' => $numero, 'total' => $total];
}
