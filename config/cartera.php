<?php
/**
 * Cartera de EPS: cuánto debe cada EPS, plazos legales y trámite de devoluciones y glosas.
 *
 * Lo que debe la EPS por una factura = total - notas crédito - pago moderador que conserva la clínica - pagos aplicados.
 * El saldo nunca se guarda: se calcula siempre de las facturas, las notas, la caja y los pagos.
 *
 * Trámite de una glosa: pendiente -> respondida -> (cerrada | ratificada) -> cerrada (conciliación).
 * Plazos en días hábiles: Ley 1438 de 2011 art. 57 y Resolución 2284 de 2023 art. 6.
 */
require_once __DIR__ . '/glosas_catalogo.php';

const PLAZO_RADICAR = 22;                                          // desde la expedición de la factura (causal DE5601)
const PLAZO_EPS_OBJETA = ['devolucion' => 5, 'glosa' => 20];       // desde la radicación
const PLAZO_RESPUESTA = ['devolucion' => 5, 'glosa' => 15];        // desde que la clínica la recibe
const PLAZO_EPS_DECIDE = ['devolucion' => 5, 'glosa' => 10];       // desde que la EPS recibe la respuesta
const PLAZO_SUBSANAR = 7;                                          // desde que la EPS la deja en firme
const DIAS_AVISO_GLOSA = 3;

const EDADES_CARTERA = ['sin' => 'Sin radicar', '0' => '0 a 30', '31' => '31 a 60', '61' => '61 a 90', '91' => '91 a 180', '181' => '181 a 360', '361' => 'Más de 360'];
const GLOSA_ABIERTA = "('pendiente','respondida','ratificada')";

function pesosCartera($v): string
{
    $v = round((float) $v);
    return ($v < 0 ? '-' : '') . '$' . number_format(abs($v), 0, ',', '.');
}

function fechaCorta(?string $f): string
{
    return $f ? date('d/m/Y', strtotime($f)) : '';
}

/** Festivos de Colombia (Ley 51 de 1983): ['Y-m-d' => true]. */
function festivosColombia(int $anio): array
{
    static $cache = [];
    if (isset($cache[$anio])) {
        return $cache[$anio];
    }
    $dias = [];
    foreach (['01-01', '05-01', '07-20', '08-07', '12-08', '12-25'] as $d) {
        $dias["$anio-$d"] = true;
    }
    foreach (['01-06', '03-19', '06-29', '08-15', '10-12', '11-01', '11-11'] as $d) {   // se trasladan al lunes
        $f = new DateTime("$anio-$d");
        if ($f->format('N') !== '1') {
            $f->modify('next monday');
        }
        $dias[$f->format('Y-m-d')] = true;
    }
    // Domingo de Pascua (algoritmo de Meeus)
    $a = $anio % 19;
    $b = intdiv($anio, 100);
    $c = $anio % 100;
    $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
    $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $n = $h + $l - 7 * $m + 114;
    $pascua = sprintf('%d-%02d-%02d', $anio, intdiv($n, 31), $n % 31 + 1);
    foreach ([-3, -2, 43, 64, 71] as $d) {   // Jueves y Viernes Santo, Ascensión, Corpus Christi, Sagrado Corazón
        $dias[(new DateTime($pascua))->modify("$d days")->format('Y-m-d')] = true;
    }
    return $cache[$anio] = $dias;
}

/** Fecha que resulta de contar $n días hábiles después de $fecha (no cuenta sábados, domingos ni festivos). */
function sumarDiasHabiles(string $fecha, int $n): string
{
    $f = new DateTime(substr($fecha, 0, 10));
    while ($n > 0) {
        $f->modify('+1 day');
        if ($f->format('N') < 6 && !isset(festivosColombia((int) $f->format('Y'))[$f->format('Y-m-d')])) {
            $n--;
        }
    }
    return $f->format('Y-m-d');
}

/** Días hábiles que faltan para la fecha (0 = vence hoy; -1 = ya venció). */
function diasHabilesHasta(string $limite): int
{
    $hoy = date('Y-m-d');
    if ($limite < $hoy) {
        return -1;
    }
    $n = 0;
    while ($n < 60 && sumarDiasHabiles($hoy, $n) < $limite) {
        $n++;
    }
    return $n;
}

/* ------------------------------------------------------------------ Facturas y saldos */

/** Subconsulta SQL: facturas a EPS de la clínica en las sedes visibles, con lo que vale para la EPS y lo aplicado. */
function sqlCartera(): string
{
    return "(SELECT f.id, f.centro_id, f.numero_factura, f.fecha_emision, f.total, f.estado, f.paciente_id, u.nombre AS paciente,
                    c.eps_id, e.nombre AS eps, s.nombre_centro AS sede,
                    ROUND(GREATEST(0, f.total - (SELECT COALESCE(SUM(n.total), 0) FROM notas_credito n WHERE n.factura_id = f.id)
                        - GREATEST(0, f.valor_recaudo + (SELECT COALESCE(SUM(m.valor), 0) FROM caja_movimientos m WHERE m.factura_id = f.id AND m.tipo = 'devolucion'))), 2) AS neto,
                    (SELECT COALESCE(SUM(pf.valor), 0) FROM pagos_eps_facturas pf INNER JOIN pagos_eps p ON p.id = pf.pago_id AND p.anulado = 0 WHERE pf.factura_id = f.id) AS pagado,
                    (SELECT COALESCE(SUM(gi.valor - gi.valor_aceptado - gi.valor_levantado), 0) FROM glosas g INNER JOIN glosa_items gi ON gi.glosa_id = g.id
                        WHERE g.factura_id = f.id AND g.estado IN " . GLOSA_ABIERTA . ") AS en_glosa,
                    GREATEST(0, (SELECT COALESCE(SUM(gi.valor_aceptado + gi.valor_conciliado), 0) FROM glosas g INNER JOIN glosa_items gi ON gi.glosa_id = g.id WHERE g.factura_id = f.id AND g.estado <> 'anulada')
                        - (SELECT COALESCE(SUM(n.total), 0) FROM notas_credito n WHERE n.factura_id = f.id AND n.glosa_id IS NOT NULL)) AS por_acreditar,
                    (SELECT COUNT(*) FROM glosas g WHERE g.factura_id = f.id AND g.tipo = 'devolucion' AND g.estado IN " . GLOSA_ABIERTA . ") AS devuelta,
                    r.id AS radicacion_id, r.consecutivo AS cuenta, r.estado AS estado_radicacion, r.numero_radicado, r.fecha_radicacion
             FROM facturas f
             INNER JOIN contratos c ON c.id = f.contrato_id
             INNER JOIN eps e ON e.id = c.eps_id
             INNER JOIN usuarios_clinicas u ON u.id = f.paciente_id
             INNER JOIN centros_medicos s ON s.id = f.centro_id
             LEFT JOIN radicacion_facturas rf ON rf.factura_id = f.id AND rf.activa = 1
             LEFT JOIN radicaciones r ON r.id = rf.radicacion_id
             WHERE f.clinica_id = " . intval($_SESSION['clinica']) . ' AND ' . sqlEnSedes('f.centro_id') . ')';
}

/**
 * Facturas de la cartera con saldo, edad y estado calculados.
 * $filtro: eps_id, ids[], con_saldo (bool), sin_radicar (bool), texto. $limite 0 = todas.
 */
function facturasCartera(PDO $pdo, array $filtro = [], int $limite = 0): array
{
    $w = ['1 = 1'];
    $p = [];
    if (!empty($filtro['eps_id'])) {
        $w[] = 'x.eps_id = ?';
        $p[] = intval($filtro['eps_id']);
    }
    if (isset($filtro['ids'])) {
        $w[] = 'x.id IN (' . (implode(',', array_map('intval', $filtro['ids'])) ?: '0') . ')';
    }
    if (!empty($filtro['con_saldo'])) {
        $w[] = 'ROUND(x.neto - x.pagado, 2) <> 0';
    }
    if (!empty($filtro['sin_radicar'])) {
        $w[] = 'x.radicacion_id IS NULL AND x.neto > 0';
    }
    if (($filtro['texto'] ?? '') !== '') {
        $w[] = '(x.numero_factura LIKE ? OR x.paciente LIKE ? OR x.numero_radicado LIKE ?)';
        $t = '%' . addcslashes($filtro['texto'], '%_\\') . '%';
        array_push($p, $t, $t, $t);
    }
    $stmt = $pdo->prepare('SELECT x.*, ROUND(x.neto - x.pagado, 2) AS saldo FROM ' . sqlCartera() . ' x WHERE ' . implode(' AND ', $w)
        . ' ORDER BY x.fecha_emision, x.id' . ($limite ? ' LIMIT ' . $limite : ''));
    $stmt->execute($p);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($filas as $k => $f) {
        foreach (['total', 'neto', 'pagado', 'en_glosa', 'por_acreditar', 'saldo'] as $campo) {
            $f[$campo] = (float) $f[$campo];
        }
        $filas[$k] = $f + estadoCartera($f);
    }
    return $filas;
}

/** Edad (desde la radicación), estado para mostrar y, si falta radicarla, la fecha límite. */
function estadoCartera(array $f): array
{
    $hoy = date('Y-m-d');
    $radicada = $f['estado_radicacion'] === 'radicada';
    $edad = 'sin';
    $dias = $limite = $finRevision = null;
    if ($radicada) {
        $dias = max(0, (int) (new DateTime($f['fecha_radicacion']))->diff(new DateTime($hoy))->format('%r%a'));
        foreach ([361, 181, 91, 61, 31, 0] as $desde) {
            if ($dias >= $desde) {
                $edad = (string) $desde;
                break;
            }
        }
        $finRevision = sumarDiasHabiles($f['fecha_radicacion'], PLAZO_EPS_OBJETA['glosa']);
    }
    if ($f['saldo'] < 0) {
        $e = ['A favor de la EPS', 'danger'];
    } elseif ($f['neto'] <= 0) {
        $e = ['Acreditada', 'secondary'];
    } elseif ($f['saldo'] == 0) {
        $e = ['Pagada', 'success'];
    } elseif (!$radicada) {
        $limite = sumarDiasHabiles($f['fecha_emision'], PLAZO_RADICAR);
        $e = [$f['radicacion_id'] ? "En cuenta {$f['cuenta']}, falta el radicado" : 'Por radicar', 'warning'];
    } elseif ($f['devuelta']) {
        $e = ['Devuelta', 'danger'];
    } elseif ($f['en_glosa'] > 0) {
        $e = ['Con glosa', 'danger'];
    } else {
        $e = $hoy <= $finRevision ? ['En revisión de la EPS', 'info'] : ['Por pagar', 'primary'];
    }
    return ['dias' => $dias, 'edad' => $edad, 'estado_texto' => $e[0], 'estado_color' => $e[1],
        'limite' => $limite, 'limite_vencido' => $limite !== null && $limite < $hoy, 'fin_revision' => $finRevision];
}

/** Bloquea las facturas (para que no cambien a la vez) y las devuelve por id. Dentro de una transacción. */
function bloquearFacturasCartera(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    sort($ids);
    if (!$ids) {
        return [];
    }
    $pdo->query('SELECT id FROM facturas WHERE id IN (' . implode(',', $ids) . ') ORDER BY id FOR UPDATE')->fetchAll();
    return array_column(facturasCartera($pdo, ['ids' => $ids]), null, 'id');
}

/** Líneas de la factura con lo que aún se puede glosar (sin lo acreditado ni lo que ya está en otra glosa abierta). */
function lineasFacturaCartera(PDO $pdo, int $facturaId): array
{
    $stmt = $pdo->prepare('SELECT d.id, s.codigo_cups, s.nombre_servicio, d.cantidad, d.valor_total, d.num_autorizacion,
                                  ROUND(GREATEST(0, d.valor_total
                                    - (SELECT COALESCE(SUM(nd.valor_total), 0) FROM notas_credito_detalles nd WHERE nd.factura_detalle_id = d.id)
                                    - (SELECT COALESCE(SUM(gi.valor - gi.valor_levantado), 0) FROM glosa_items gi INNER JOIN glosas g ON g.id = gi.glosa_id
                                       WHERE gi.factura_detalle_id = d.id AND g.estado IN ' . GLOSA_ABIERTA . ')), 2) AS disponible
                           FROM factura_detalles d INNER JOIN servicios s ON s.id = d.servicio_id WHERE d.factura_id = ? ORDER BY d.id');
    $stmt->execute([$facturaId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* ------------------------------------------------------------------ Glosas */

/** Glosas visibles con totales y plazos. $donde: condición extra (alias g) con sus parámetros. */
function glosasCartera(PDO $pdo, string $donde = '1 = 1', array $params = []): array
{
    $stmt = $pdo->prepare("SELECT g.*, x.numero_factura, x.eps, x.eps_id, x.paciente, x.paciente_id, x.sede, x.centro_id,
                                  r.numero_radicado, r.fecha_radicacion, t.valor, t.aceptado, t.levantado, t.conciliado, t.items,
                                  (SELECT COALESCE(SUM(n.total), 0) FROM notas_credito n WHERE n.glosa_id = g.id) AS acreditado
                           FROM glosas g
                           INNER JOIN " . sqlCartera() . " x ON x.id = g.factura_id
                           INNER JOIN radicaciones r ON r.id = g.radicacion_id
                           INNER JOIN (SELECT glosa_id, SUM(valor) AS valor, SUM(valor_aceptado) AS aceptado, SUM(valor_levantado) AS levantado,
                                              SUM(valor_conciliado) AS conciliado, COUNT(*) AS items FROM glosa_items GROUP BY glosa_id) t ON t.glosa_id = g.id
                           WHERE $donde ORDER BY g.fecha_recepcion, g.id");
    $stmt->execute($params);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($filas as $k => $g) {
        foreach (['valor', 'aceptado', 'levantado', 'conciliado', 'acreditado'] as $campo) {
            $g[$campo] = (float) $g[$campo];
        }
        // Plazo que corre: de la clínica (para responder o subsanar) o de la EPS (para decidir)
        [$g['turno'], $g['limite']] = match ($g['estado']) {
            'pendiente'  => ['clinica', sumarDiasHabiles($g['fecha_recepcion'], PLAZO_RESPUESTA[$g['tipo']])],
            'respondida' => ['eps', sumarDiasHabiles($g['fecha_respuesta'], PLAZO_EPS_DECIDE[$g['tipo']])],
            'ratificada' => ['clinica', sumarDiasHabiles($g['fecha_decision'], PLAZO_SUBSANAR)],
            default      => [null, null],
        };
        $g['faltan'] = $g['limite'] ? diasHabilesHasta($g['limite']) : null;
        $g['discusion'] = $g['turno'] ? round($g['valor'] - $g['aceptado'] - $g['levantado'], 2) : 0.0;
        // Lo aceptado se acredita con una nota crédito
        $g['falta_nota'] = $g['estado'] === 'anulada' ? 0.0 : max(0.0, round($g['aceptado'] + $g['conciliado'] - $g['acreditado'], 2));
        $g['fin_objecion'] = sumarDiasHabiles($g['fecha_radicacion'], PLAZO_EPS_OBJETA[$g['tipo']]);
        $g['extemporanea'] = $g['fecha_recepcion'] > $g['fin_objecion'];
        $filas[$k] = $g;
    }
    return $filas;
}

function itemsGlosa(PDO $pdo, int $glosaId): array
{
    $stmt = $pdo->prepare('SELECT gi.*, s.codigo_cups, s.nombre_servicio FROM glosa_items gi LEFT JOIN factura_detalles d ON d.id = gi.factura_detalle_id
                           LEFT JOIN servicios s ON s.id = d.servicio_id WHERE gi.glosa_id = ? ORDER BY gi.id');
    $stmt->execute([$glosaId]);
    return array_map(function ($i) {
        foreach (['valor', 'valor_aceptado', 'valor_levantado', 'valor_conciliado'] as $k) {
            $i[$k] = (float) $i[$k];
        }
        $i['descripcion'] = descripcionGlosa($i['codigo']);
        $i['respuesta'] = descripcionGlosa((string) $i['codigo_respuesta']);
        $i['discusion'] = round($i['valor'] - $i['valor_aceptado'] - $i['valor_levantado'], 2);
        return $i;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** Glosa de la factura aceptada y todavía sin nota crédito, con el valor por línea (para prellenar la nota). */
function glosaPorAcreditar(PDO $pdo, int $facturaId): ?array
{
    $stmt = $pdo->prepare("SELECT g.id, g.tipo, g.numero_registro, ROUND(SUM(gi.valor_aceptado + gi.valor_conciliado), 2) AS aceptado,
                                  (SELECT COALESCE(SUM(n.total), 0) FROM notas_credito n WHERE n.glosa_id = g.id) AS acreditado
                           FROM glosas g INNER JOIN glosa_items gi ON gi.glosa_id = g.id WHERE g.factura_id = ? AND g.estado <> 'anulada'
                           GROUP BY g.id HAVING aceptado > acreditado ORDER BY g.id LIMIT 1");
    $stmt->execute([$facturaId]);
    $g = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$g) {
        return null;
    }
    $items = itemsGlosa($pdo, (int) $g['id']);
    $g['codigos'] = implode(', ', array_unique(array_column($items, 'codigo')));
    $g['lineas'] = [];
    foreach ($items as $i) {
        if ($i['factura_detalle_id']) {
            $g['lineas'][$i['factura_detalle_id']] = round(($g['lineas'][$i['factura_detalle_id']] ?? 0) + $i['valor_aceptado'] + $i['valor_conciliado'], 2);
        }
    }
    return $g;
}

/* ------------------------------------------------------------------ Pagos y cuentas de cobro */

/** Pagos de las sedes visibles. Los que se registraron para varias sedes solo se ven en "Todas las sedes". */
function pagosCartera(PDO $pdo, string $donde = '1 = 1', array $params = []): array
{
    $stmt = $pdo->prepare('SELECT p.*, e.nombre AS eps, u.nombre AS usuario, COALESCE((SELECT SUM(pf.valor) FROM pagos_eps_facturas pf WHERE pf.pago_id = p.id), 0) AS aplicado
                           FROM pagos_eps p INNER JOIN eps e ON e.id = p.eps_id LEFT JOIN usuarios_clinicas u ON u.id = p.usuario_id
                           WHERE p.clinica_id = ' . intval($_SESSION['clinica']) . ' AND (' . sqlEnSedes('p.centro_id') . (sedeActual() === null ? ' OR p.centro_id IS NULL' : '') . ")
                           AND $donde ORDER BY p.fecha DESC, p.id DESC");
    $stmt->execute($params);
    return array_map(function ($p) {
        foreach (['valor', 'retenciones', 'aplicado'] as $k) {
            $p[$k] = (float) $p[$k];
        }
        $p['sin_aplicar'] = $p['anulado'] ? 0.0 : round($p['valor'] + $p['retenciones'] - $p['aplicado'], 2);
        return $p;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

function radicacionesCartera(PDO $pdo, string $donde = '1 = 1', array $params = []): array
{
    $stmt = $pdo->prepare('SELECT r.*, e.nombre AS eps, e.nit AS eps_nit, e.codigo_minsalud, s.nombre_centro AS sede, u.nombre AS usuario,
                                  (SELECT COUNT(*) FROM radicacion_facturas rf WHERE rf.radicacion_id = r.id) AS facturas,
                                  (SELECT COALESCE(SUM(rf.valor), 0) FROM radicacion_facturas rf WHERE rf.radicacion_id = r.id) AS valor
                           FROM radicaciones r INNER JOIN eps e ON e.id = r.eps_id INNER JOIN centros_medicos s ON s.id = r.centro_id
                           LEFT JOIN usuarios_clinicas u ON u.id = r.usuario_id
                           WHERE r.clinica_id = ' . intval($_SESSION['clinica']) . ' AND ' . sqlEnSedes('r.centro_id') . " AND $donde ORDER BY r.id DESC");
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Resumen por EPS: saldo por edad, en glosa y pagos sin aplicar. $facturas: las que tienen saldo. */
function resumenCartera(PDO $pdo, array $facturas): array
{
    $r = [];
    $fila = function ($x) use (&$r) {
        $r[$x['eps_id']] ??= ['eps_id' => $x['eps_id'], 'eps' => $x['eps'], 'edades' => array_fill_keys(array_keys(EDADES_CARTERA), 0.0),
            'saldo' => 0.0, 'en_glosa' => 0.0, 'facturas' => 0, 'sin_aplicar' => 0.0];
        return $x['eps_id'];
    };
    foreach ($facturas as $f) {
        $id = $fila($f);
        $r[$id]['edades'][$f['edad']] += $f['saldo'];
        $r[$id]['saldo'] += $f['saldo'];
        $r[$id]['en_glosa'] += $f['en_glosa'];
        $r[$id]['facturas']++;
    }
    foreach (pagosCartera($pdo, 'p.anulado = 0') as $p) {
        if ($p['sin_aplicar'] > 0) {
            $r[$fila($p)]['sin_aplicar'] += $p['sin_aplicar'];
        }
    }
    usort($r, fn($a, $b) => $b['saldo'] <=> $a['saldo']);
    return $r;
}
