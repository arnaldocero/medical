<?php 
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('servicios.cups');
if (!isset($_SESSION['id'])) { header("Location: login.php"); exit(); }

include 'layout/header.php'; 
include 'layout/nav.php'; 
include 'layout/sidebar.php'; 
require_once 'config/db.php';
require_once 'config/rips.php';
// Servicios habilitados del REPS (tabla oficial "Servicios"), con su grupo para filtrarlos en el formulario
$serviciosReps = $pdo->query("SELECT codigo, nombre, extra FROM rips_catalogos WHERE tabla = 'Servicios' AND habilitado = 1 ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-concierge-bell"></i> Portafolio de Servicios (CUPS)</h1>
                </div>
                <div class="col-sm-6 text-right">
                    <button class="btn btn-success" data-toggle="modal" data-target="#modalServicio" id="btnNuevoServicio">
                        <i class="fas fa-plus"></i> Agregar Servicio / CUPS
                    </button>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table id="tablaServicios" class="table table-bordered table-striped w-100">
                        <thead>
                            <tr>
                                <th style="width: 15%;">Código CUPS</th>
                                <th>Descripción del Servicio</th>
                                <th style="width: 16%;">RIPS</th>
                                <th style="width: 10%;">Precio particular</th>
                                <th style="width: 18%;">Fecha de Alta</th>
                                <th style="width: 12%;">Estado</th>
                                <th style="width: 15%;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- MODAL DE GESTIÓN -->
<div class="modal fade" id="modalServicio" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formServicio">
                <input type="hidden" name="action" id="action" value="registrar">
                <input type="hidden" name="servicio_id" id="servicio_id" value="">

                <div class="modal-header bg-navy text-white">
                    <h4 class="modal-title" id="modalTitle"><i class="fas fa-plus"></i> Nuevo Servicio</h4>
                    <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="codigo_cups">Código CUPS *</label>
                        <input type="text" name="codigo_cups" id="codigo_cups" class="form-control text-uppercase" placeholder="Ej: 890201" required>
                    </div>
                    <div class="form-group">
                        <label for="nombre_servicio">Nombre / Descripción del Servicio *</label>
                        <textarea name="nombre_servicio" id="nombre_servicio" class="form-control" rows="3" placeholder="Ej: Consulta de primera vez por especialista en medicina interna..." required></textarea>
                    </div>
                    <div class="form-group">
                        <label for="precio_base">Precio particular (venta directa)</label>
                        <input type="number" name="precio_base" id="precio_base" class="form-control" min="0" step="1" value="0">
                        <small class="text-muted">A las EPS se les cobra la tarifa del manual del contrato.</small>
                    </div>

                    <h6 class="text-primary border-bottom pb-1 mt-3"><i class="fas fa-file-code"></i> Clasificación para el RIPS</h6>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="tipo_rips">Se reporta como *</label>
                            <select name="tipo_rips" id="tipo_rips" class="form-control" required>
                                <?php foreach (RIPS_TIPOS_SERVICIO as $k => $v): ?>
                                    <option value="<?= $k ?>"><?= htmlspecialchars($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6 soloAtencion">
                            <label for="modalidad">Modalidad de atención</label>
                            <select name="modalidad" id="modalidad" class="form-control">
                                <?= opcionesCatalogoRips($pdo, 'ModalidadAtencion', '01') ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6 soloAtencion">
                            <label for="grupo_servicios">Grupo de servicios</label>
                            <select name="grupo_servicios" id="grupo_servicios" class="form-control">
                                <?= opcionesCatalogoRips($pdo, 'GrupoServicios', '01') ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6 soloAtencion">
                            <label for="cod_servicio">Servicio habilitado (REPS) *</label>
                            <select name="cod_servicio" id="cod_servicio" class="form-control">
                                <option value="">Seleccione...</option>
                                <?php foreach ($serviciosReps as $sr): ?>
                                    <option value="<?= $sr['codigo'] ?>" data-grupo="<?= $sr['extra'] ?>"><?= $sr['codigo'] ?> - <?= htmlspecialchars($sr['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6 soloProcedimiento">
                            <label for="via_ingreso">Vía de ingreso del usuario</label>
                            <select name="via_ingreso" id="via_ingreso" class="form-control">
                                <?= opcionesCatalogoRips($pdo, 'ViaIngresoUsuario', '02') ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6 soloOtro">
                            <label for="tipo_os">Tipo de otro servicio *</label>
                            <select name="tipo_os" id="tipo_os" class="form-control">
                                <?= opcionesCatalogoRips($pdo, 'TipoOtrosServicios', null, true, 'Seleccione...') ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-primary" id="btnGuardar">Guardar Servicio</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'layout/footer.php'; ?>
