<?php
/**
 * Configuración de una clínica por parte del PROVEEDOR del software (feature flags). Solo por consola.
 *
 *   php scripts/configurar_clinica.php --listar
 *   php scripts/configurar_clinica.php --clinica=1 --ver
 *   php scripts/configurar_clinica.php --clinica=1 --modo=particular
 *   php scripts/configurar_clinica.php --clinica=1 --desactivar=farmacia,inventario
 *   php scripts/configurar_clinica.php --clinica=1 --activar=farmacia
 *   php scripts/configurar_clinica.php --clinica=1 --suspender      (o --reactivar)
 *
 * Modos: mixto (particular y EPS), particular, eps.
 * Módulos: caja, avisos_citas, farmacia, inventario, rips, factura_electronica (eps y particular los decide el modo).
 * Los usuarios conectados ven el cambio en menos de un minuto.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo por consola.');
}
require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/config/clinica.php';

$op = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) {
        $op[$m[1]] = $m[2] ?? true;
    }
}

function mostrar(PDO $pdo, int $id): void
{
    $c = $pdo->query("SELECT * FROM clientes_clinicas WHERE id = $id")->fetch(PDO::FETCH_ASSOC);
    if (!$c) {
        exit("No existe la clínica $id.\n");
    }
    $cfg = cargarConfiguracionClinica($pdo, $id);
    echo "Clínica $id: {$c['nombre_clinica']}\n";
    echo "  Estado:      " . ($cfg['habilitada'] ? 'habilitada' : 'SUSPENDIDA o vencida') . " (vence: " . ($c['fecha_vencimiento'] ?: 'sin fecha') . ")\n";
    echo "  Facturación: " . CLINICA_MODOS_FACTURACION[$cfg['modo']] . "\n";
    foreach (CLINICA_MODULOS as $clave => $m) {
        echo '  ' . (in_array($clave, $cfg['inactivos'], true) ? '[ apagado ]' : '[activo   ]') . " $clave — {$m['nombre']}\n";
    }
}

if (isset($op['listar'])) {
    foreach ($pdo->query("SELECT id FROM clientes_clinicas ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        mostrar($pdo, (int) $id);
        echo "\n";
    }
    exit();
}

$id = intval($op['clinica'] ?? 0);
if (!$id) {
    exit("Indique la clínica: --clinica=ID (use --listar para verlas).\n");
}

$cambios = [];
if (isset($op['modo'])) {
    if (!isset(CLINICA_MODOS_FACTURACION[$op['modo']])) {
        exit("Modo no válido. Use: " . implode(', ', array_keys(CLINICA_MODOS_FACTURACION)) . "\n");
    }
    $pdo->prepare("UPDATE clientes_clinicas SET modo_facturacion = ? WHERE id = ?")->execute([$op['modo'], $id]);
    $cambios[] = "modo de facturación: {$op['modo']}";
}
if (isset($op['desactivar']) || isset($op['activar'])) {
    $actuales = array_filter(array_map('trim', explode(',', (string) $pdo->query("SELECT modulos_inactivos FROM clientes_clinicas WHERE id = $id")->fetchColumn())));
    $configurables = array_diff(array_keys(CLINICA_MODULOS), ['eps', 'particular']);
    foreach (array_filter(array_map('trim', explode(',', (string) ($op['desactivar'] ?? '')))) as $m) {
        if (!in_array($m, $configurables, true)) {
            exit("Módulo no válido: $m. Use: " . implode(', ', $configurables) . "\n");
        }
        $actuales[] = $m;
    }
    $quitar = array_filter(array_map('trim', explode(',', (string) ($op['activar'] ?? ''))));
    $nuevos = array_values(array_unique(array_diff($actuales, $quitar)));
    $pdo->prepare("UPDATE clientes_clinicas SET modulos_inactivos = ? WHERE id = ?")->execute([$nuevos ? implode(',', $nuevos) : null, $id]);
    $cambios[] = 'módulos apagados: ' . ($nuevos ? implode(', ', $nuevos) : 'ninguno');
}
if (isset($op['suspender']) || isset($op['reactivar'])) {
    $pdo->prepare("UPDATE clientes_clinicas SET estado = ? WHERE id = ?")->execute([isset($op['suspender']) ? 0 : 1, $id]);
    $cambios[] = isset($op['suspender']) ? 'clínica suspendida' : 'clínica reactivada';
}
if ($cambios) {
    $pdo->prepare("INSERT INTO auditoria (clinica_id, usuario_nombre, modulo, accion, registro_id, descripcion) VALUES (?, 'Proveedor (consola)', 'clinica', 'configurar', ?, ?)")
        ->execute([$id, $id, 'Configuración del proveedor: ' . implode('; ', $cambios)]);
    echo "Cambios aplicados: " . implode('; ', $cambios) . "\n\n";
}
mostrar($pdo, $id);
