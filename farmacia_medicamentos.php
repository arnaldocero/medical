<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('farmacia.medicamentos');
if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) { header("Location: login.php"); exit(); }
require_once 'config/farmacia.php';
include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>

<link rel="stylesheet" href="plugins/datatables-bs4/css/dataTables.bootstrap4.min.css">
<link rel="stylesheet" href="plugins/datatables-responsive/css/responsive.bootstrap4.min.css">

<div class="content-wrapper" id="paginaFarmacia">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-pills"></i> Farmacia: inventario, lotes y kardex</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <!-- ALERTAS -->
            <div class="row">
                <div class="col-md-4">
                    <div class="small-box bg-danger">
                        <div class="inner"><h3 id="alertaVencidos">–</h3><p>Lotes vencidos con existencias</p></div>
                        <div class="icon"><i class="fas fa-skull-crossbones"></i></div>
                        <a href="#" class="small-box-footer verAlertas" data-tipo="vencidos">Ver detalle <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="small-box bg-warning">
                        <div class="inner"><h3 id="alertaPorVencer">–</h3><p>Lotes que vencen en <?= FARMACIA_DIAS_ALERTA ?> días o menos</p></div>
                        <div class="icon"><i class="fas fa-hourglass-half"></i></div>
                        <a href="#" class="small-box-footer verAlertas" data-tipo="por_vencer">Ver detalle <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="small-box bg-info">
                        <div class="inner"><h3 id="alertaMinimo">–</h3><p>Medicamentos en o bajo el mínimo</p></div>
                        <div class="icon"><i class="fas fa-box-open"></i></div>
                        <a href="#" class="small-box-footer verAlertas" data-tipo="bajo_minimo">Ver detalle <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
            </div>

            <div class="row">
                <!-- REGISTRO -->
                <div class="col-lg-4">
                    <div class="card card-teal">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-plus"></i> Nuevo medicamento</h3>
                        </div>
                        <form id="formMedicamento">
                            <input type="hidden" name="action" value="guardar">
                            <div class="card-body">
                                <div class="form-group">
                                    <label>Nombre genérico (principio activo) *</label>
                                    <input type="text" name="nombre_generico" class="form-control" placeholder="Ej: Acetaminofén" required>
                                </div>
                                <div class="form-group">
                                    <label>Nombre comercial / laboratorio</label>
                                    <input type="text" name="nombre_comercial" class="form-control" placeholder="Ej: MK / Genfar">
                                </div>
                                <div class="form-group">
                                    <label>Presentación y concentración *</label>
                                    <input type="text" name="presentacion" class="form-control" placeholder="Ej: Tableta 500 mg" required>
                                </div>
                                <div class="form-row">
                                    <div class="col-6 form-group">
                                        <label>Código CUM</label>
                                        <input type="text" name="codigo_cum" class="form-control" maxlength="30" placeholder="Ej: 19943251-1">
                                    </div>
                                    <div class="col-6 form-group">
                                        <label>Registro INVIMA</label>
                                        <input type="text" name="registro_invima" class="form-control" maxlength="50">
                                    </div>
                                </div>
                                <div class="form-row">
                                    <div class="col-6 form-group">
                                        <label>Alerta mínima</label>
                                        <input type="number" name="stock_minimo" class="form-control" value="10" min="0">
                                    </div>
                                    <div class="col-6 form-group">
                                        <label>Código de barras</label>
                                        <input type="text" name="codigo_barras" class="form-control" placeholder="Opcional">
                                    </div>
                                </div>
                                <h6 class="text-teal border-bottom pb-1 mt-2">Existencia inicial <small class="text-muted">(opcional)</small></h6>
                                <div class="form-row">
                                    <div class="col-6 form-group">
                                        <label>Número de lote</label>
                                        <input type="text" name="numero_lote" class="form-control" maxlength="50">
                                    </div>
                                    <div class="col-6 form-group">
                                        <label>Vencimiento</label>
                                        <input type="date" name="fecha_vencimiento" class="form-control" min="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                                    </div>
                                    <div class="col-6 form-group">
                                        <label>Cantidad</label>
                                        <input type="number" name="cantidad" class="form-control" value="0" min="0">
                                    </div>
                                    <div class="col-6 form-group">
                                        <label>Costo unitario</label>
                                        <input type="number" name="costo_unitario" class="form-control" value="0" min="0" step="0.01">
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer">
                                <button type="submit" class="btn btn-teal btn-block" style="background:#20c997; color:#fff;"><i class="fas fa-save"></i> Registrar medicamento</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- LISTADO -->
                <div class="col-lg-8">
                    <div class="card card-outline card-teal">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-boxes"></i> Existencias</h3>
                        </div>
                        <div class="card-body">
                            <table id="tablaMedicamentos" class="table table-bordered table-striped table-hover dt-responsive nowrap" style="width:100%;">
                                <thead>
                                    <tr>
                                        <th>Medicamento</th>
                                        <th>Presentación</th>
                                        <th class="text-center">Existencias</th>
                                        <th>Próximo vencimiento</th>
                                        <th>Estado</th>
                                        <th class="text-center">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- MODAL: ENTRADA POR COMPRA -->
<div class="modal fade" id="modalEntrada" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="formEntrada">
                <input type="hidden" name="action" value="entrada">
                <input type="hidden" name="medicamento_id" id="entradaMedicamentoId">
                <div class="modal-header bg-success">
                    <h5 class="modal-title"><i class="fas fa-truck-loading"></i> Entrada · <span id="entradaNombre"></span></h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-row">
                        <div class="col-6 form-group">
                            <label for="entradaLote">Número de lote *</label>
                            <input type="text" name="numero_lote" id="entradaLote" class="form-control" maxlength="50" required>
                        </div>
                        <div class="col-6 form-group">
                            <label for="entradaVence">Vencimiento *</label>
                            <input type="date" name="fecha_vencimiento" id="entradaVence" class="form-control" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                        </div>
                        <div class="col-6 form-group">
                            <label for="entradaCantidad">Cantidad *</label>
                            <input type="number" name="cantidad" id="entradaCantidad" class="form-control" min="1" required>
                        </div>
                        <div class="col-6 form-group">
                            <label for="entradaCosto">Costo unitario</label>
                            <input type="number" name="costo_unitario" id="entradaCosto" class="form-control" min="0" step="0.01" value="0">
                        </div>
                        <div class="col-6 form-group">
                            <label for="entradaProveedor">Proveedor</label>
                            <input type="text" name="proveedor" id="entradaProveedor" class="form-control" maxlength="150">
                        </div>
                        <div class="col-6 form-group">
                            <label for="entradaDocumento">Factura / remisión</label>
                            <input type="text" name="documento" id="entradaDocumento" class="form-control" maxlength="80">
                        </div>
                    </div>
                    <small class="text-muted">Si el lote ya existe con el mismo vencimiento, la cantidad se suma a ese lote.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Registrar entrada</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: LOTES -->
<div class="modal fade" id="modalLotes" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-teal" style="background:#20c997;">
                <h5 class="modal-title text-white"><i class="fas fa-layer-group"></i> Lotes · <span id="lotesNombre"></span></h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body p-0 table-responsive">
                <table class="table table-sm table-striped mb-0">
                    <thead class="thead-light">
                        <tr><th>Lote</th><th>Vencimiento</th><th>Estado</th><th class="text-right">Ingresó</th><th class="text-right">Disponible</th><th>Proveedor</th><th class="text-center">Acciones</th></tr>
                    </thead>
                    <tbody id="lotesCuerpo"></tbody>
                </table>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button></div>
        </div>
    </div>
</div>

<!-- MODAL: KARDEX -->
<div class="modal fade" id="modalKardex" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark">
                <h5 class="modal-title"><i class="fas fa-book"></i> Kardex · <span id="kardexNombre"></span></h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <form id="formKardex" class="form-inline mb-3">
                    <input type="hidden" id="kardexMedicamentoId">
                    <label class="mr-1" for="kardexDesde">Desde</label>
                    <input type="date" id="kardexDesde" class="form-control form-control-sm mr-2" value="<?= date('Y-m-01', strtotime('-2 months')) ?>">
                    <label class="mr-1" for="kardexHasta">Hasta</label>
                    <input type="date" id="kardexHasta" class="form-control form-control-sm mr-2" value="<?= date('Y-m-d') ?>">
                    <button type="submit" class="btn btn-sm btn-dark mr-2"><i class="fas fa-search"></i> Consultar</button>
                    <a href="#" id="kardexCsv" class="btn btn-sm btn-success"><i class="fas fa-file-excel"></i> Exportar a Excel</a>
                </form>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered table-striped">
                        <thead class="thead-light">
                            <tr><th>Fecha</th><th>Movimiento</th><th>Documento</th><th>Lote</th><th class="text-right">Entrada</th><th class="text-right">Salida</th><th class="text-right">Saldo</th><th>Usuario</th></tr>
                        </thead>
                        <tbody id="kardexCuerpo"></tbody>
                        <tfoot id="kardexPie"></tfoot>
                    </table>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button></div>
        </div>
    </div>
</div>

<?php include 'layout/footer.php'; ?>
