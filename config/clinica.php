<?php
/**
 * Configuración por clínica (feature flags) y estado del contrato de la clínica con el proveedor del software.
 *
 * - Modo de facturación: particular, eps o mixto.
 * - Módulos que se pueden apagar por clínica.
 * Un módulo apagado anula sus permisos para TODOS los usuarios de la clínica (también el administrador):
 * desaparece del menú y sus pantallas y llamadas AJAX responden "sin permiso". Así no hay que tocar
 * cada pantalla y no se mezclan reglas de un cliente en el código de otro.
 */

/** Módulos que se pueden apagar y los permisos que controlan. */
const CLINICA_MODULOS = [
    'eps'                 => ['nombre' => 'EPS, contratos y manuales tarifarios', 'permisos' => ['financiero.eps', 'financiero.contratos', 'financiero.manuales', 'financiero.cartera']],
    'particular'          => ['nombre' => 'Caja particular (cobrar antes de atender)', 'permisos' => ['particular.admision']],
    'caja'                => ['nombre' => 'Arqueo de caja (abrir caja para poder cobrar)', 'permisos' => ['caja.supervisar']],
    'avisos_citas'        => ['nombre' => 'Avisos de citas al paciente por correo', 'permisos' => []],
    'farmacia'            => ['nombre' => 'Farmacia (inventario, fórmulas y despacho)', 'permisos' => ['farmacia.medicamentos', 'farmacia.crear_formula', 'farmacia.despachar']],
    'inventario'          => ['nombre' => 'Inventario de artículos', 'permisos' => ['inventario.articulos', 'inventario.movimientos']],
    'rips'                => ['nombre' => 'RIPS en JSON', 'permisos' => ['financiero.rips']],
    'factura_electronica' => ['nombre' => 'Factura electrónica DIAN', 'permisos' => ['financiero.facturacion_electronica']],
];

const CLINICA_MODOS_FACTURACION = [
    'mixto'      => 'Particular y EPS',
    'particular' => 'Solo particular',
    'eps'        => 'Solo EPS',
];

/** Lee la configuración de la clínica y la guarda en la sesión (se refresca cada minuto). */
function cargarConfiguracionClinica(PDO $pdo, $clinicaId): array
{
    $stmt = $pdo->prepare("SELECT nombre_clinica, estado, fecha_vencimiento, modo_facturacion, modulos_inactivos FROM clientes_clinicas WHERE id = ?");
    $stmt->execute([intval($clinicaId)]);
    $c = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $modo = isset(CLINICA_MODOS_FACTURACION[$c['modo_facturacion'] ?? '']) ? $c['modo_facturacion'] : 'mixto';
    $inactivos = array_values(array_intersect(array_map('trim', explode(',', (string) ($c['modulos_inactivos'] ?? ''))), array_keys(CLINICA_MODULOS)));
    // El modo de facturación apaga el módulo que no corresponde. En solo particular queda la lista de EPS
    // (Gestión EPS): el paciente puede estar afiliado aunque se le cobre como particular.
    $listaEps = $modo === 'particular' && !in_array('eps', $inactivos, true);
    if ($modo === 'particular') {
        $inactivos[] = 'eps';
    } elseif ($modo === 'eps') {
        $inactivos[] = 'particular';
    }
    $cfg = [
        'clinica'   => intval($clinicaId),
        'nombre'    => $c['nombre_clinica'] ?? '',
        'habilitada'=> clinicaHabilitada($c),
        'modo'      => $modo,
        'inactivos' => array_values(array_unique($inactivos)),
        'lista_eps' => $listaEps,
        'leida'     => time(),
    ];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['clinica_cfg'] = $cfg;
    }
    return $cfg;
}

/** La clínica puede usar el sistema: activa y con su suscripción vigente. */
function clinicaHabilitada(array $fila): bool
{
    if ((int) ($fila['estado'] ?? 0) !== 1) {
        return false;
    }
    return empty($fila['fecha_vencimiento']) || $fila['fecha_vencimiento'] >= date('Y-m-d');
}

/** Refresca la configuración en sesión si tiene más de 60 segundos (o es de otra clínica). */
function refrescarConfiguracionClinica(PDO $pdo): void
{
    if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['clinica'])) {
        return;
    }
    $cfg = $_SESSION['clinica_cfg'] ?? null;
    if (!$cfg || ($cfg['clinica'] ?? 0) !== intval($_SESSION['clinica']) || time() - ($cfg['leida'] ?? 0) > 60) {
        cargarConfiguracionClinica($pdo, $_SESSION['clinica']);
    }
}

function configuracionClinica(): array
{
    return $_SESSION['clinica_cfg'] ?? ['modo' => 'mixto', 'inactivos' => [], 'nombre' => '', 'habilitada' => true];
}

function modoFacturacion(): string
{
    return configuracionClinica()['modo'] ?? 'mixto';
}

function moduloActivo(string $modulo): bool
{
    return !in_array($modulo, configuracionClinica()['inactivos'] ?? [], true);
}

/** El permiso pertenece a un módulo apagado para la clínica de la sesión. */
function permisoBloqueadoPorClinica(string $permiso): bool
{
    if ($permiso === 'financiero.eps' && !empty(configuracionClinica()['lista_eps'])) {
        return false;
    }
    foreach (configuracionClinica()['inactivos'] ?? [] as $modulo) {
        if (in_array($permiso, CLINICA_MODULOS[$modulo]['permisos'] ?? [], true)) {
            return true;
        }
    }
    return false;
}

/**
 * Servicios activos de la clínica para agendar una cita, una fila por servicio, con su valor de referencia:
 * en modo particular, el precio particular; si no, la tarifa del manual activo y, sin manual, el precio particular.
 * (Antes solo salían los servicios con tarifa en un manual, y un consultorio particular no tiene manuales.)
 * El valor definitivo lo fija la factura.
 */
function serviciosParaCita(PDO $pdo, int $clinicaId): array
{
    $valor = modoFacturacion() === 'particular'
        ? 's.precio_base'
        : 'COALESCE((SELECT mt.valor FROM manual_tarifas mt JOIN manuales m ON m.id = mt.manual_id
                     WHERE mt.servicio_id = s.id AND m.estado = 1 ORDER BY m.id DESC LIMIT 1), s.precio_base)';
    $stmt = $pdo->prepare("SELECT s.id, s.codigo_cups, s.nombre_servicio, $valor AS valor
                           FROM servicios s WHERE s.clinica_id = ? AND s.estado = 1 ORDER BY s.nombre_servicio");
    $stmt->execute([$clinicaId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Ruta relativa (desde la raíz) del logo de la clínica, o null si no ha subido uno. */
function logoClinica(int $clinicaId): ?string
{
    foreach (['png', 'jpg'] as $ext) {
        $ruta = "uploads/logos/clinica_$clinicaId.$ext";
        if (is_file(__DIR__ . '/../' . $ruta)) {
            return $ruta . '?v=' . filemtime(__DIR__ . '/../' . $ruta);
        }
    }
    return null;
}
