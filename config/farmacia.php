<?php
/**
 * Farmacia: lotes, vencimientos y kardex.
 *
 * Regla: el stock SOLO cambia por medio de farmaciaMovimiento(), que en la misma transacción
 * bloquea el medicamento y el lote, actualiza las cantidades y escribe la línea del kardex
 * con el saldo resultante. Así el kardex siempre cuadra con medicamentos.stock_actual.
 *
 * Los despachos consumen primero el lote que vence antes (FEFO) y nunca entregan lotes vencidos.
 * Todas las funciones que mueven stock deben llamarse DENTRO de una transacción.
 */

const FARMACIA_TIPOS = [
    'SALDO_INICIAL'  => ['Saldo inicial', +1],
    'ENTRADA'        => ['Entrada por compra', +1],
    'AJUSTE_ENTRADA' => ['Ajuste de inventario (+)', +1],
    'SALIDA'         => ['Despacho de fórmula', -1],
    'AJUSTE_SALIDA'  => ['Ajuste de inventario (−)', -1],
    'BAJA_VENCIDO'   => ['Baja por vencimiento', -1],
];

const FARMACIA_DIAS_ALERTA = 90;   // se avisa cuando un lote vence en 90 días o menos

/** Error de negocio con un mensaje que se puede mostrar tal cual al usuario. */
class FarmaciaException extends Exception {}

/**
 * Registra un movimiento sobre un lote y actualiza saldos. $cantidad siempre positiva;
 * el tipo define si suma o resta. Devuelve el id del movimiento.
 */
function farmaciaMovimiento(PDO $pdo, int $loteId, string $tipo, int $cantidad, array $extra = []): int
{
    if (!isset(FARMACIA_TIPOS[$tipo]) || $cantidad <= 0) {
        throw new FarmaciaException('Movimiento de inventario no válido.');
    }
    $signo = FARMACIA_TIPOS[$tipo][1];

    $stmt = $pdo->prepare("SELECT l.*, m.stock_actual, m.nombre_generico FROM medicamento_lotes l
                           INNER JOIN medicamentos m ON m.id = l.medicamento_id WHERE l.id = ?");
    $stmt->execute([$loteId]);
    $lote = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$lote) {
        throw new FarmaciaException('El lote no existe.');
    }
    // Bloqueo en orden fijo (medicamento y luego lote) para evitar bloqueos cruzados
    $pdo->prepare("SELECT id FROM medicamentos WHERE id = ? FOR UPDATE")->execute([$lote['medicamento_id']]);
    $stmt = $pdo->prepare("SELECT cantidad_disponible FROM medicamento_lotes WHERE id = ? FOR UPDATE");
    $stmt->execute([$loteId]);
    $disponibleLote = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare("SELECT stock_actual FROM medicamentos WHERE id = ?");
    $stmt->execute([$lote['medicamento_id']]);
    $stockMedicamento = (int) $stmt->fetchColumn();

    if ($signo < 0 && $cantidad > $disponibleLote) {
        throw new FarmaciaException("El lote {$lote['numero_lote']} de {$lote['nombre_generico']} solo tiene $disponibleLote unidades.");
    }
    $nuevoLote = $disponibleLote + $signo * $cantidad;
    $nuevoStock = $stockMedicamento + $signo * $cantidad;

    $pdo->prepare("UPDATE medicamento_lotes SET cantidad_disponible = ? WHERE id = ?")->execute([$nuevoLote, $loteId]);
    $pdo->prepare("UPDATE medicamentos SET stock_actual = ? WHERE id = ?")->execute([$nuevoStock, $lote['medicamento_id']]);

    $pdo->prepare("INSERT INTO medicamento_movimientos (clinica_id, centro_id, medicamento_id, lote_id, tipo, entrada, salida, saldo, saldo_lote,
                                                         costo_unitario, documento, formula_id, observacion, usuario_id)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
        ->execute([$lote['clinica_id'], $lote['centro_id'], $lote['medicamento_id'], $loteId, $tipo,
            $signo > 0 ? $cantidad : 0, $signo < 0 ? $cantidad : 0, $nuevoStock, $nuevoLote,
            $extra['costo'] ?? $lote['costo_unitario'], isset($extra['documento']) ? mb_substr($extra['documento'], 0, 80) : null,
            $extra['formula_id'] ?? null, isset($extra['observacion']) ? mb_substr($extra['observacion'], 0, 255) : null,
            $extra['usuario_id'] ?? ($_SESSION['id'] ?? null)]);
    return (int) $pdo->lastInsertId();
}

/**
 * Entrada por compra: crea el lote (o suma al mismo número de lote con el mismo vencimiento)
 * y registra el movimiento. Devuelve el id del lote.
 */
function farmaciaEntrada(PDO $pdo, array $medicamento, string $numeroLote, ?string $vencimiento, int $cantidad, float $costo,
                         ?string $proveedor, ?string $documento, string $tipo = 'ENTRADA', ?int $usuarioId = null): int
{
    $numeroLote = mb_strtoupper(trim($numeroLote));
    if ($numeroLote === '' || $cantidad <= 0) {
        throw new FarmaciaException('Indique el número de lote y una cantidad mayor que cero.');
    }
    if ($vencimiento !== null) {
        $f = DateTime::createFromFormat('Y-m-d', $vencimiento);
        if (!$f || $f->format('Y-m-d') !== $vencimiento) {
            throw new FarmaciaException('La fecha de vencimiento no es válida.');
        }
        if ($vencimiento <= date('Y-m-d') && $tipo === 'ENTRADA') {
            throw new FarmaciaException('No se puede ingresar un lote que ya está vencido.');
        }
    }
    $pdo->prepare("SELECT id FROM medicamentos WHERE id = ? FOR UPDATE")->execute([$medicamento['id']]);   // mismo orden de bloqueo que las salidas
    $stmt = $pdo->prepare("SELECT id FROM medicamento_lotes WHERE medicamento_id = ? AND numero_lote = ? AND fecha_vencimiento <=> ? FOR UPDATE");
    $stmt->execute([$medicamento['id'], $numeroLote, $vencimiento]);
    $loteId = (int) $stmt->fetchColumn();
    if ($loteId) {
        $pdo->prepare("UPDATE medicamento_lotes SET cantidad_inicial = cantidad_inicial + ? WHERE id = ?")->execute([$cantidad, $loteId]);
    } else {
        $pdo->prepare("INSERT INTO medicamento_lotes (clinica_id, centro_id, medicamento_id, numero_lote, fecha_vencimiento, cantidad_inicial,
                                                      cantidad_disponible, costo_unitario, proveedor, usuario_id)
                       VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?)")
            ->execute([$medicamento['clinica_id'], $medicamento['centro_id'], $medicamento['id'], $numeroLote, $vencimiento, $cantidad,
                $costo, $proveedor ? mb_substr($proveedor, 0, 150) : null, $usuarioId ?? ($_SESSION['id'] ?? null)]);
        $loteId = (int) $pdo->lastInsertId();
    }
    farmaciaMovimiento($pdo, $loteId, $tipo, $cantidad, ['costo' => $costo, 'documento' => $documento,
        'observacion' => $proveedor ? "Proveedor: $proveedor" : null, 'usuario_id' => $usuarioId]);
    return $loteId;
}

/** Lotes con existencias que se pueden entregar (no vencidos), en orden FEFO. Úsese con $bloquear dentro de una transacción. */
function farmaciaLotesDisponibles(PDO $pdo, int $medicamentoId, bool $bloquear = false): array
{
    // FEFO: primero lo que vence antes; los lotes sin vencimiento (existencias anteriores al kardex) van primero por ser los más antiguos
    $stmt = $pdo->prepare("SELECT * FROM medicamento_lotes
                           WHERE medicamento_id = ? AND cantidad_disponible > 0 AND (fecha_vencimiento IS NULL OR fecha_vencimiento >= CURDATE())
                           ORDER BY fecha_vencimiento IS NOT NULL, fecha_vencimiento, id" . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([$medicamentoId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Unidades que se pueden entregar hoy (sin contar lotes vencidos). */
function farmaciaDisponible(PDO $pdo, int $medicamentoId): int
{
    return array_sum(array_column(farmaciaLotesDisponibles($pdo, $medicamentoId), 'cantidad_disponible'));
}

/** Cómo se repartiría una salida entre lotes (FEFO): [[lote, cantidad], ...] y lo que falte. */
function farmaciaPlanSalida(PDO $pdo, int $medicamentoId, int $cantidad, bool $bloquear = false): array
{
    $plan = [];
    $falta = $cantidad;
    foreach (farmaciaLotesDisponibles($pdo, $medicamentoId, $bloquear) as $lote) {
        if ($falta <= 0) {
            break;
        }
        $toma = min($falta, (int) $lote['cantidad_disponible']);
        $plan[] = [$lote, $toma];
        $falta -= $toma;
    }
    return ['plan' => $plan, 'falta' => $falta];
}

/**
 * Salida FEFO de un medicamento (despacho). Lanza FarmaciaException si no alcanza con lotes vigentes.
 * Devuelve los lotes usados: [['lote' => número, 'vence' => fecha, 'cantidad' => n], ...]
 */
function farmaciaSalidaFEFO(PDO $pdo, int $medicamentoId, int $cantidad, array $extra): array
{
    $pdo->prepare("SELECT id FROM medicamentos WHERE id = ? FOR UPDATE")->execute([$medicamentoId]);
    $r = farmaciaPlanSalida($pdo, $medicamentoId, $cantidad, true);
    if ($r['falta'] > 0) {
        $stmt = $pdo->prepare("SELECT nombre_generico, presentacion FROM medicamentos WHERE id = ?");
        $stmt->execute([$medicamentoId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        throw new FarmaciaException("No hay existencias vigentes suficientes de {$m['nombre_generico']} {$m['presentacion']}: se necesitan $cantidad y hay "
            . ($cantidad - $r['falta']) . ' sin vencer.');
    }
    $usados = [];
    foreach ($r['plan'] as [$lote, $toma]) {
        farmaciaMovimiento($pdo, (int) $lote['id'], 'SALIDA', $toma, $extra);
        $usados[] = ['lote' => $lote['numero_lote'], 'vence' => $lote['fecha_vencimiento'], 'cantidad' => $toma];
    }
    return $usados;
}

/** Semáforo de vencimiento de un lote: [texto, clase de color]. */
function farmaciaEstadoVencimiento(?string $vence): array
{
    if ($vence === null) {
        return ['Sin fecha', 'secondary'];
    }
    $dias = (int) floor((strtotime($vence) - strtotime(date('Y-m-d'))) / 86400);
    if ($dias < 0) {
        return ['Vencido', 'danger'];
    }
    if ($dias <= 30) {
        return ["Vence en $dias días", 'danger'];
    }
    if ($dias <= FARMACIA_DIAS_ALERTA) {
        return ["Vence en $dias días", 'warning'];
    }
    return ['Vigente', 'success'];
}
