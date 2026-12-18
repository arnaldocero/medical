<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
require_once 'config/caja.php';
protegerPagina(array_merge(PERMISOS_USAR_CAJA, ['caja.supervisar', 'medico.panel']));
require_once 'config/db.php';
if (!cajaActiva()) {
    header('Location: index.php');
    exit();
}

$sede = sedeActual();
$usa = puedeUsarCaja();
$supervisa = tienePermiso('caja.supervisar');
$caja = $usa && $sede ? cajaAbierta($pdo, intval($_SESSION['id']), $sede) : null;
$volver = in_array($_GET['volver'] ?? '', ['particular.php', 'facturacion.php'], true) ? $_GET['volver'] : '';
if ($caja) {
    $totales = totalesCaja($pdo, $caja);
    $movimientos = movimientosCaja($pdo, (int) $caja['id']);
    $vencida = cajaVencida($caja);
} elseif ($usa && $sede) {
    // Se propone la base de la última caja
    $stmt = $pdo->prepare('SELECT base FROM cajas WHERE usuario_id = ? AND centro_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([intval($_SESSION['id']), $sede]);
    $baseAnterior = $stmt->fetchColumn();
}
$tipos = ['cobro' => ['Cobro', 'success'], 'devolucion' => ['Devolución', 'warning'], 'entrada' => ['Entrada', 'info'], 'salida' => ['Salida', 'secondary']];

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>
<div class="content-wrapper" id="paginaCaja" data-volver="<?= $volver ?>">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-cash-register text-success"></i> Caja</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <?php if ($usa && !$sede): ?>
                <div class="alert alert-warning">Está en "Todas las sedes". Cambie a una sede (menú superior) para abrir su caja.</div>
            <?php elseif ($usa && !$caja): ?>
                <div class="card card-success card-outline">
                    <div class="card-header"><h3 class="card-title">Abrir mi caja</h3></div>
                    <form class="card-body" id="formAbrirCaja" autocomplete="off">
                        <p class="text-muted">Cuente el efectivo con el que empieza, por ejemplo el sencillo para dar cambio.</p>
                        <div class="form-row align-items-end">
                            <div class="form-group col-sm-6 col-md-4 col-lg-3">
                                <label for="cajaBase">Base en efectivo</label>
                                <input type="number" class="form-control form-control-lg" id="cajaBase" name="base" min="0" step="1" required value="<?= $baseAnterior !== false ? round($baseAnterior) : '' ?>">
                            </div>
                            <div class="form-group col-auto"><button class="btn btn-success btn-lg"><i class="fas fa-lock-open"></i> Abrir caja</button></div>
                        </div>
                    </form>
                </div>
            <?php elseif ($caja): ?>
                <?php if ($vencida): ?>
                    <div class="alert alert-danger">Esta caja quedó abierta desde el <?= date('d/m/Y', strtotime($caja['fecha_apertura'])) ?>. Ciérrela para poder cobrar hoy.</div>
                <?php endif; ?>
                <div class="card card-success card-outline">
                    <div class="card-header d-flex flex-wrap align-items-center">
                        <h3 class="card-title flex-grow-1">Mi caja <small class="text-muted">abierta el <?= date('d/m/Y h:i A', strtotime($caja['fecha_apertura'])) ?> · base <?= pesosCaja($caja['base']) ?></small></h3>
                        <div>
                            <?php if (!$vencida): ?><button class="btn btn-outline-secondary" id="btnMovimiento"><i class="fas fa-exchange-alt"></i> Entrada o salida</button><?php endif; ?>
                            <button class="btn btn-danger btnCerrarCaja" data-id="<?= $caja['id'] ?>"><i class="fas fa-lock"></i> Cerrar caja</button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="row no-gutters border-bottom text-center">
                            <?php foreach (MEDIOS_CAJA as $medio => $nombre): $cobrado = $totales['cobro'][$medio] + $totales['devolucion'][$medio]; ?>
                                <div class="col-6 col-md-3 p-3 border-right">
                                    <small class="d-block text-muted">Cobrado en <?= strtolower($nombre) ?></small>
                                    <strong class="h5"><?= pesosCaja($cobrado) ?></strong>
                                </div>
                            <?php endforeach; ?>
                            <div class="col-6 col-md-3 p-3 bg-light">
                                <small class="d-block text-muted">Efectivo que debe haber en caja</small>
                                <strong class="h5 text-success"><?= pesosCaja($totales['esperado']['EFECTIVO']) ?></strong>
                            </div>
                        </div>
                        <div class="table-responsive" style="max-height: 420px;">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="thead-light"><tr><th>Hora</th><th>Movimiento</th><th>Detalle</th><th>Medio</th><th class="text-right">Valor</th></tr></thead>
                                <tbody>
                                <?php if (!$movimientos): ?><tr><td colspan="5" class="text-center text-muted py-3">Todavía no hay movimientos.</td></tr><?php endif; ?>
                                <?php foreach ($movimientos as $m): ?>
                                    <tr>
                                        <td class="text-nowrap"><?= date('h:i A', strtotime($m['fecha'])) ?></td>
                                        <td><span class="badge badge-<?= $tipos[$m['tipo']][1] ?>"><?= $tipos[$m['tipo']][0] ?></span></td>
                                        <td><?= htmlspecialchars($m['concepto']) ?><?php if ($m['paciente']): ?><small class="d-block text-muted"><?= htmlspecialchars($m['paciente']) ?></small><?php endif; ?></td>
                                        <td><?= MEDIOS_CAJA[$m['medio']] ?></td>
                                        <td class="text-right text-nowrap <?= $m['valor'] < 0 ? 'text-danger' : '' ?>"><?= pesosCaja($m['valor']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card card-outline card-secondary">
                <div class="card-header">
                    <h3 class="card-title"><?= $supervisa ? 'Arqueos de todos los usuarios' : ($usa ? 'Mis arqueos' : 'Arqueos de mi asistente') ?></h3>
                </div>
                <div class="card-body">
                    <form id="formFiltroCaja" class="form-inline mb-3">
                        <label class="mr-2" for="cajaDesde">Desde</label>
                        <input type="date" class="form-control form-control-sm mr-3 mb-1" id="cajaDesde" name="desde" value="<?= date('Y-m-d', strtotime('-7 days')) ?>">
                        <label class="mr-2" for="cajaHasta">Hasta</label>
                        <input type="date" class="form-control form-control-sm mr-3 mb-1" id="cajaHasta" name="hasta" value="<?= date('Y-m-d') ?>">
                        <button class="btn btn-sm btn-primary mb-1"><i class="fas fa-search"></i> Ver</button>
                    </form>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover">
                            <thead class="thead-light"><tr><th>Usuario</th><th>Apertura y cierre</th><th class="text-right">Efectivo</th><th class="text-right">Tarjeta</th>
                                <th class="text-right">Transfer.</th><th class="text-right">Total</th><th>Resultado</th><th></th></tr></thead>
                            <tbody id="cajaLista"><tr><td colspan="8" class="text-center text-muted py-3">Cargando...</td></tr></tbody>
                            <tfoot id="cajaListaTotal"></tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="modalMovimiento" tabindex="-1" role="dialog" aria-labelledby="tituloMovimiento" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="formMovimiento" autocomplete="off">
            <div class="modal-header"><h5 class="modal-title" id="tituloMovimiento">Entrada o salida de efectivo</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body">
                <p class="text-muted small">Para el dinero que no es de una factura: una compra, o el efectivo que entrega durante el día.</p>
                <div class="form-group"><label for="movTipo">Tipo</label>
                    <select class="form-control" id="movTipo" name="tipo"><option value="salida">Sale dinero de la caja</option><option value="entrada">Entra dinero a la caja</option></select></div>
                <div class="form-group"><label for="movValor">Valor en efectivo</label><input type="number" class="form-control" id="movValor" name="valor" min="1" step="1" required></div>
                <div class="form-group mb-0"><label for="movConcepto">Motivo</label><input type="text" class="form-control" id="movConcepto" name="concepto" minlength="5" maxlength="200" required placeholder="Ej: compra de papelería"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="modalCierre" tabindex="-1" role="dialog" aria-labelledby="tituloCierre" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <form class="modal-content" id="formCierre" autocomplete="off">
            <div class="modal-header"><h5 class="modal-title" id="tituloCierre">Cerrar caja</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
            <div class="modal-body">
                <p class="text-muted">Cuente el efectivo (con la base incluida), sume los comprobantes del datáfono y verifique las transferencias que llegaron al banco.</p>
                <div class="table-responsive">
                    <table class="table mb-3">
                        <thead class="thead-light"><tr><th></th><th class="text-right">Debe haber</th><th style="width: 190px;">Contado</th><th class="text-right">Diferencia</th></tr></thead>
                        <tbody id="cierreLineas"></tbody>
                    </table>
                </div>
                <div class="form-group mb-0"><label for="cierreObs">Observaciones <small class="text-muted" id="cierreObsAyuda"></small></label>
                    <textarea class="form-control" id="cierreObs" name="observaciones" rows="2" maxlength="500"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-danger"><i class="fas fa-lock"></i> Cerrar caja</button></div>
        </form>
    </div>
</div>

<?php include 'layout/footer.php'; ?>
