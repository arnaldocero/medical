<?php
/**
 * Arqueo de caja: cada usuario abre su caja en la sede, cobra y la cierra contando el dinero.
 *
 * - Con el módulo "caja" activo no se puede recibir ni devolver dinero sin una caja abierta.
 * - caja_movimientos guarda cada cobro, devolución, entrada y salida; "valor" lleva signo.
 * - Lo esperado se calcula siempre de los movimientos; al cerrar queda guardado junto a lo contado.
 *
 * OJO: todo código nuevo que reciba dinero del paciente debe llamar a exigirCajaAbierta() y registrarMovimientoCaja()
 *      dentro de la misma transacción.
 */
const MEDIOS_CAJA = ['EFECTIVO' => 'Efectivo', 'TARJETA' => 'Tarjeta', 'TRANSFERENCIA' => 'Transferencia'];

/** Horas que una caja de un día anterior puede seguir cobrando (turnos que pasan la medianoche). */
const CAJA_HORAS_MAXIMO = 16;

/** Permisos con los que un usuario recibe o devuelve dinero. */
const PERMISOS_USAR_CAJA = ['particular.admision', 'financiero.facturar', 'financiero.notas_credito'];

function cajaActiva(): bool
{
    return moduloActivo('caja');
}

function puedeUsarCaja(): bool
{
    return cajaActiva() && array_filter(PERMISOS_USAR_CAJA, 'tienePermiso');
}

function pesosCaja($valor): string
{
    $v = round((float) $valor);
    return ($v < 0 ? '-' : '') . '$' . number_format(abs($v), 0, ',', '.');
}

/** Caja abierta del usuario en la sede, o null. $bloquear: dentro de una transacción, para que no la cierren a la vez. */
function cajaAbierta(PDO $pdo, int $usuarioId, int $centroId, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM cajas WHERE usuario_id = ? AND centro_id = ? AND abierta = 1' . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([$usuarioId, $centroId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** La caja quedó abierta de un día anterior: hay que cerrarla antes de seguir cobrando. */
function cajaVencida(array $caja): bool
{
    $apertura = strtotime($caja['fecha_apertura']);
    return date('Y-m-d', $apertura) < date('Y-m-d') && time() - $apertura > CAJA_HORAS_MAXIMO * 3600;
}

/**
 * Caja abierta (y bloqueada) del usuario de la sesión para mover dinero. Debe llamarse dentro de una transacción.
 * Devuelve null si la clínica no usa el arqueo de caja. Lanza Exception si debe abrirla o cerrar la anterior.
 */
function exigirCajaAbierta(PDO $pdo, int $centroId): ?array
{
    if (!cajaActiva()) {
        return null;
    }
    $caja = cajaAbierta($pdo, intval($_SESSION['id']), $centroId, true);
    if (!$caja) {
        throw new Exception('Abra su caja antes de recibir o devolver dinero (menú Caja).');
    }
    if (cajaVencida($caja)) {
        throw new Exception('Su caja del ' . date('d/m/Y', strtotime($caja['fecha_apertura'])) . ' sigue abierta. Ciérrela y abra la de hoy (menú Caja).');
    }
    return $caja;
}

/** Guarda un movimiento. $valor siempre positivo: el signo lo pone el tipo. Sin caja (módulo apagado) no hace nada. */
function registrarMovimientoCaja(PDO $pdo, ?array $caja, string $tipo, string $medio, float $valor, string $concepto, ?int $facturaId = null, ?int $notaId = null): void
{
    if (!$caja || $valor <= 0) {
        return;
    }
    $sale = in_array($tipo, ['devolucion', 'salida'], true);
    if ($sale && $medio === 'EFECTIVO') {
        $disponible = totalesCaja($pdo, $caja)['esperado']['EFECTIVO'];
        if ($valor > $disponible) {
            throw new Exception('En su caja solo hay ' . pesosCaja($disponible) . ' en efectivo.');
        }
    }
    $pdo->prepare('INSERT INTO caja_movimientos (caja_id, tipo, medio, valor, factura_id, nota_id, concepto) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$caja['id'], $tipo, $medio, $sale ? -$valor : $valor, $facturaId, $notaId, mb_substr($concepto, 0, 200)]);
}

/** Totales por medio de pago: 'cobro', 'devolucion', 'entrada', 'salida' y 'esperado' (incluye la base en efectivo). */
function totalesCaja(PDO $pdo, array $caja): array
{
    $cero = array_fill_keys(array_keys(MEDIOS_CAJA), 0.0);
    $t = ['cobro' => $cero, 'devolucion' => $cero, 'entrada' => $cero, 'salida' => $cero, 'esperado' => $cero];
    $t['esperado']['EFECTIVO'] = (float) $caja['base'];
    $stmt = $pdo->prepare('SELECT tipo, medio, SUM(valor) AS total FROM caja_movimientos WHERE caja_id = ? GROUP BY tipo, medio');
    $stmt->execute([$caja['id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $t[$f['tipo']][$f['medio']] = (float) $f['total'];
        $t['esperado'][$f['medio']] = round($t['esperado'][$f['medio']] + (float) $f['total'], 2);
    }
    return $t;
}

function movimientosCaja(PDO $pdo, int $cajaId): array
{
    $stmt = $pdo->prepare('SELECT m.*, f.numero_factura, u.nombre AS paciente FROM caja_movimientos m
                           LEFT JOIN facturas f ON f.id = m.factura_id LEFT JOIN usuarios_clinicas u ON u.id = f.paciente_id
                           WHERE m.caja_id = ? ORDER BY m.id DESC');
    $stmt->execute([$cajaId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Condición SQL (alias c = cajas): la propia, las de su asistente si es médico, o todas las de sus sedes si supervisa.
 * Quien puede ver una caja abierta también puede cerrarla.
 */
function sqlCajaVisible(): string
{
    $yo = intval($_SESSION['id']);
    $quien = tienePermiso('caja.supervisar') ? '1 = 1'
        : "(c.usuario_id = $yo OR EXISTS (SELECT 1 FROM usuarios_clinicas asi WHERE asi.id = c.usuario_id AND asi.medico_asistido_id = $yo))";
    return 'c.clinica_id = ' . intval($_SESSION['clinica']) . " AND $quien AND " . sqlEnSedes('c.centro_id');
}

function cajaVisible(PDO $pdo, int $id, bool $bloquear = false): ?array
{
    $stmt = $pdo->prepare('SELECT c.*, u.nombre AS usuario, s.nombre_centro AS sede, s.nit, s.direccion, s.ciudad,
                                  (SELECT nombre FROM usuarios_clinicas WHERE id = c.cerrada_por) AS cerrada_por_nombre
                           FROM cajas c INNER JOIN usuarios_clinicas u ON u.id = c.usuario_id INNER JOIN centros_medicos s ON s.id = c.centro_id
                           WHERE c.id = ? AND ' . sqlCajaVisible() . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Dinero que el paciente tiene pagado en la factura (lo cobrado menos lo devuelto). $saldo: lo que queda sin acreditar.
 * Las facturas anteriores al arqueo no tienen cobro en caja: se toma lo que dice la factura.
 */
function dineroDelPaciente(PDO $pdo, array $factura, float $saldo): float
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(valor), 0), COALESCE(SUM(tipo = 'cobro'), 0) FROM caja_movimientos WHERE factura_id = ?");
    $stmt->execute([$factura['id']]);
    [$neto, $cobros] = $stmt->fetch(PDO::FETCH_NUM);
    if (!$cobros) {
        if ($factura['contrato_id']) {
            $neto += (float) $factura['valor_recaudo'];
        } elseif (isset(MEDIOS_CAJA[$factura['metodo_pago']])) {
            $neto = min($saldo, (float) $factura['total'] + $neto);
        }
    }
    return max(0.0, round((float) $neto, 2));
}

/** Aviso para las pantallas de cobro cuando el usuario no tiene una caja lista. */
function htmlAvisoCaja(PDO $pdo, ?int $centroId, string $pantalla): string
{
    if (!$centroId || !cajaActiva()) {
        return '';
    }
    $caja = cajaAbierta($pdo, intval($_SESSION['id']), $centroId);
    if ($caja && !cajaVencida($caja)) {
        return '';
    }
    [$texto, $boton] = $caja
        ? ['Su caja del ' . date('d/m/Y', strtotime($caja['fecha_apertura'])) . ' sigue abierta. Ciérrela para poder cobrar hoy.', 'Cerrar caja']
        : ['Abra su caja para poder recibir dinero.', 'Abrir mi caja'];
    return '<div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between" id="avisoCaja"><span><i class="fas fa-cash-register"></i> ' . $texto
        . '</span><a href="caja.php?volver=' . urlencode($pantalla) . '" class="btn btn-sm btn-dark text-white" style="text-decoration:none">' . $boton . '</a></div>';
}
