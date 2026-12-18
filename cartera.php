<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('financiero.cartera');
require_once 'config/db.php';
require_once 'config/cartera.php';

$stmt = $pdo->prepare('SELECT id, nombre FROM eps WHERE clinica_id = ? ORDER BY nombre');
$stmt->execute([intval($_SESSION['clinica'])]);
$opcionesEps = '';
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $e) {
    $opcionesEps .= '<option value="' . $e['id'] . '">' . htmlspecialchars($e['nombre']) . '</option>';
}
$sede = sedeActual();
$hoy = date('Y-m-d');

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>
<link rel="stylesheet" href="plugins/select2/css/select2.min.css">
<link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
<div class="content-wrapper" id="paginaCartera" data-hoy="<?= $hoy ?>" data-notas="<?= tienePermiso('financiero.notas_credito') ? 1 : 0 ?>">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-hand-holding-usd text-success"></i> Cartera de EPS</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="card card-success card-outline card-outline-tabs">
                <div class="card-header p-0 border-bottom-0">
                    <ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#carResumen" role="tab">Resumen</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#carFacturas" role="tab">Facturas</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#carRadicar" role="tab">Radicar</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#carGlosas" role="tab">Glosas</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="tab" href="#carPagos" role="tab">Pagos</a></li>
                    </ul>
                </div>
                <div class="card-body tab-content">

                    <div class="tab-pane active" id="carResumen" role="tabpanel">
                        <div id="carAvisos"></div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                            <span class="text-muted">Lo que debe cada EPS, por días desde la radicación.</span>
                            <a href="cartera_pdf.php?tipo=csv" class="btn btn-sm btn-outline-success"><i class="fas fa-file-excel"></i> Descargar para Excel</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="thead-light"><tr><th>EPS</th>
                                    <?php foreach (EDADES_CARTERA as $n): ?><th class="text-right text-nowrap"><?= $n ?></th><?php endforeach; ?>
                                    <th class="text-right">Total</th><th class="text-right">En glosa</th><th class="text-right">Pagos sin aplicar</th><th></th></tr></thead>
                                <tbody id="carResumenLista"><tr><td colspan="12" class="text-center text-muted py-3">Cargando...</td></tr></tbody>
                                <tfoot id="carResumenTotal"></tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane" id="carFacturas" role="tabpanel">
                        <form class="form-row align-items-end mb-2" id="formFiltroCartera" autocomplete="off">
                            <div class="form-group col-sm-4"><label for="carFiltroEps">EPS</label>
                                <select class="form-control" id="carFiltroEps" name="eps_id"><option value="">Todas</option><?= $opcionesEps ?></select></div>
                            <div class="form-group col-sm-4"><label for="carFiltroTexto">Factura, paciente o radicado</label>
                                <input type="text" class="form-control" id="carFiltroTexto" name="texto" maxlength="60"></div>
                            <div class="form-group col-auto"><div class="custom-control custom-checkbox mb-2">
                                <input type="checkbox" class="custom-control-input" id="carFiltroTodas" name="todas" value="1"><label class="custom-control-label" for="carFiltroTodas">Incluir pagadas</label></div></div>
                            <div class="form-group col-auto"><button class="btn btn-primary"><i class="fas fa-search"></i> Buscar</button></div>
                        </form>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="thead-light"><tr><th>Factura</th><th>EPS</th><th>Radicado</th><th class="text-right">Vale para la EPS</th><th class="text-right">Pagado</th>
                                    <th class="text-right">Saldo</th><th>Estado</th><th></th></tr></thead>
                                <tbody id="carFacturasLista"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane" id="carRadicar" role="tabpanel">
                        <?php if ($sede === null): ?>
                            <div class="alert alert-warning">Está en "Todas las sedes". Cambie a una sede (menú superior) para preparar una cuenta de cobro.</div>
                        <?php else: ?>
                        <form id="formRadicar" autocomplete="off" class="mb-4">
                            <div class="form-group col-sm-5 px-0"><label for="carRadEps">EPS a la que va a cobrar</label>
                                <select class="form-control" id="carRadEps" name="eps_id" required><option value="">Seleccione...</option><?= $opcionesEps ?></select></div>
                            <div id="carRadDatos" hidden>
                                <div class="table-responsive" style="max-height: 380px;">
                                    <table class="table table-sm table-hover">
                                        <thead class="thead-light"><tr><th style="width: 40px;"><input type="checkbox" id="carRadTodas" aria-label="Elegir todas"></th><th>Factura</th><th>Paciente</th>
                                            <th>Radicar antes de</th><th>RIPS</th><th class="text-right">Valor</th></tr></thead>
                                        <tbody id="carRadLista"></tbody>
                                    </table>
                                </div>
                                <p class="h5">Elegidas: <span id="carRadCuantas">0</span> · <span id="carRadTotal">$0</span></p>
                                <div class="form-row align-items-end">
                                    <div class="form-group col-sm-4"><label for="carRadNumero">Número de radicado <small class="text-muted">si ya lo tiene</small></label>
                                        <input type="text" class="form-control" id="carRadNumero" name="numero_radicado" maxlength="60"></div>
                                    <div class="form-group col-sm-3"><label for="carRadFecha">Fecha de radicación</label>
                                        <input type="date" class="form-control" id="carRadFecha" name="fecha_radicacion" max="<?= $hoy ?>" value="<?= $hoy ?>"></div>
                                    <div class="form-group col-sm-5"><label for="carRadObs">Observaciones</label>
                                        <input type="text" class="form-control" id="carRadObs" name="observaciones" maxlength="500"></div>
                                </div>
                                <button class="btn btn-success"><i class="fas fa-file-export"></i> Crear cuenta de cobro</button>
                            </div>
                        </form>
                        <?php endif; ?>
                        <h5>Cuentas de cobro</h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="thead-light"><tr><th>N.º</th><th>EPS</th><th>Facturas</th><th class="text-right">Valor</th><th>Radicado</th><th></th></tr></thead>
                                <tbody id="carRadicaciones"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane" id="carGlosas" role="tabpanel">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                            <span class="text-muted">Para registrar una, busque la factura en la pestaña Facturas.</span>
                            <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="carGlosasTodas"><label class="custom-control-label" for="carGlosasTodas">Incluir cerradas</label></div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="thead-light"><tr><th>Factura</th><th>EPS</th><th>Recibida</th><th class="text-right">Objetado</th><th class="text-right">Aceptado</th><th>Estado</th><th>Plazo</th><th></th></tr></thead>
                                <tbody id="carGlosasLista"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane" id="carPagos" role="tabpanel">
                        <button class="btn btn-success mb-3" id="btnNuevoPago"><i class="fas fa-plus"></i> Registrar pago de una EPS</button>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="thead-light"><tr><th>Fecha</th><th>EPS</th><th>Referencia</th><th class="text-right">Recibido</th><th class="text-right">Retenciones</th>
                                    <th class="text-right">Aplicado</th><th class="text-right">Sin aplicar</th><th></th></tr></thead>
                                <tbody id="carPagosLista"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- Ver una factura, una glosa o un pago -->
<div class="modal fade" id="modalCarVer" tabindex="-1" role="dialog" aria-labelledby="tituloCarVer" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="tituloCarVer"></h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body" id="carVerCuerpo"></div>
        <div class="modal-footer" id="carVerPie"></div>
    </div></div>
</div>

<div class="modal fade" id="modalCarRadicado" tabindex="-1" role="dialog" aria-labelledby="tituloCarRadicado" aria-hidden="true">
    <div class="modal-dialog" role="document"><form class="modal-content" id="formCarRadicado" autocomplete="off">
        <div class="modal-header"><h5 class="modal-title" id="tituloCarRadicado">Registrar radicado</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <input type="hidden" name="id">
            <div class="form-group"><label for="crNumero">Número de radicado que dio la EPS</label><input type="text" class="form-control" id="crNumero" name="numero_radicado" maxlength="60" required></div>
            <div class="form-group mb-0"><label for="crFecha">Fecha en que la EPS la recibió</label><input type="date" class="form-control" id="crFecha" name="fecha_radicacion" max="<?= $hoy ?>" required></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
    </form></div>
</div>

<div class="modal fade" id="modalCarGlosa" role="dialog" aria-labelledby="tituloCarGlosa" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><form class="modal-content" id="formCarGlosa" autocomplete="off" style="max-height: calc(100vh - 3.5rem);">
        <div class="modal-header"><h5 class="modal-title" id="tituloCarGlosa"></h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <input type="hidden" name="factura_id">
            <div class="form-row">
                <div class="form-group col-md-4"><label for="cgTipo">¿Qué envió la EPS?</label>
                    <select class="form-control" id="cgTipo" name="tipo"><option value="glosa">Glosa: objeta uno o varios servicios</option><option value="devolucion">Devolución: devuelve toda la factura</option></select></div>
                <div class="form-group col-md-4"><label for="cgFecha">Fecha en que la recibió</label><input type="date" class="form-control" id="cgFecha" name="fecha_recepcion" max="<?= $hoy ?>" required></div>
                <div class="form-group col-md-4"><label for="cgRegistro">Número que le puso la EPS <small class="text-muted">opcional</small></label><input type="text" class="form-control" id="cgRegistro" name="numero_registro" maxlength="60"></div>
            </div>
            <div id="cgGlosa">
                <div id="cgItems"></div>
                <button type="button" class="btn btn-sm btn-outline-primary" id="cgAgregar"><i class="fas fa-plus"></i> Agregar otra glosa</button>
                <p class="h5 mt-3 mb-0">Total glosado: <span id="cgTotal">$0</span></p>
            </div>
            <div id="cgDevolucion" hidden>
                <div class="form-group"><label for="cgCausa">Causa de la devolución</label>
                    <select class="form-control" id="cgCausa" name="codigo_devolucion"><option value="">Seleccione...</option>
                        <?php foreach (DEVOLUCION_CODIGOS as $c => $t): ?><option value="<?= $c ?>"><?= $c ?> · <?= htmlspecialchars($t) ?></option><?php endforeach; ?></select></div>
                <div class="form-group mb-0"><label for="cgDetalle">Lo que dice la EPS</label><textarea class="form-control" id="cgDetalle" name="detalle_devolucion" rows="2" maxlength="1000"></textarea></div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
    </form></div>
</div>

<!-- Responder, registrar la decisión de la EPS o conciliar: mismas líneas, distintos campos -->
<div class="modal fade" id="modalCarTramite" tabindex="-1" role="dialog" aria-labelledby="tituloCarTramite" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><form class="modal-content" id="formCarTramite" autocomplete="off" style="max-height: calc(100vh - 3.5rem);">
        <div class="modal-header"><h5 class="modal-title" id="tituloCarTramite"></h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <input type="hidden" name="id"><input type="hidden" name="action">
            <p class="text-muted" id="ctAyuda"></p>
            <div class="form-row">
                <div class="form-group col-sm-4"><label for="ctFecha" id="ctFechaNombre"></label><input type="date" class="form-control" id="ctFecha" name="fecha" max="<?= $hoy ?>" required></div>
                <div class="form-group col-sm-8" id="ctActaBloque" hidden><label for="ctActa">Acta o forma del acuerdo</label><input type="text" class="form-control" id="ctActa" name="acta" maxlength="500" placeholder="Ej: acta 045 de conciliación"></div>
            </div>
            <div id="ctItems"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
    </form></div>
</div>

<div class="modal fade" id="modalCarPago" tabindex="-1" role="dialog" aria-labelledby="tituloCarPago" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><form class="modal-content" id="formCarPago" autocomplete="off" style="max-height: calc(100vh - 3.5rem);">
        <div class="modal-header"><h5 class="modal-title" id="tituloCarPago"></h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <input type="hidden" name="id">
            <div id="cpDatos">
                <div class="form-row">
                    <div class="form-group col-md-5"><label for="cpEps">EPS</label><select class="form-control" id="cpEps" name="eps_id" required><option value="">Seleccione...</option><?= $opcionesEps ?></select></div>
                    <div class="form-group col-md-3"><label for="cpFecha">Fecha del pago</label><input type="date" class="form-control" id="cpFecha" name="fecha" max="<?= $hoy ?>" required></div>
                    <div class="form-group col-md-4"><label for="cpRef">Referencia o comprobante</label><input type="text" class="form-control" id="cpRef" name="referencia" maxlength="80" required></div>
                    <div class="form-group col-md-3"><label for="cpValor">Valor que entró al banco</label><input type="number" class="form-control" id="cpValor" name="valor" min="0.01" step="0.01" required></div>
                    <div class="form-group col-md-3"><label for="cpRet">Retenciones que descontó</label><input type="number" class="form-control" id="cpRet" name="retenciones" min="0" step="0.01" placeholder="0"></div>
                    <div class="form-group col-md-6"><label for="cpObs">Observaciones</label><input type="text" class="form-control" id="cpObs" name="observaciones" maxlength="500"></div>
                </div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                <strong>Por aplicar: <span id="cpResta">$0</span></strong>
                <button type="button" class="btn btn-sm btn-outline-primary" id="cpAuto" title="Empieza por las facturas radicadas hace más tiempo">Repartir desde la más antigua</button>
            </div>
            <div class="table-responsive" style="max-height: 340px;">
                <table class="table table-sm table-hover mb-0">
                    <thead class="thead-light"><tr><th>Factura</th><th>Radicada</th><th class="text-right">Debe</th><th class="text-right">En glosa</th><th style="width: 170px;">Aplicar</th></tr></thead>
                    <tbody id="cpFacturas"></tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-success">Guardar</button></div>
    </form></div>
</div>

<script>
window.CARTERA = <?= json_encode(['edades' => array_map('strval', array_keys(EDADES_CARTERA)), 'grupos' => GLOSA_GRUPOS, 'codigos' => GLOSA_CODIGOS, 'respuestas' => GLOSA_RESPUESTAS], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<?php include 'layout/footer.php'; ?>
