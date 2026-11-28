<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('financiero.rips');
if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) {
    header("Location: login.php");
    exit();
}
include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>

<div class="content-wrapper" id="paginaRips">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-file-code text-indigo"></i> RIPS en JSON <small class="text-muted">Resolución 948 de 2026</small></h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <div class="alert alert-light border small">
                <i class="fas fa-info-circle text-info"></i>
                Cada factura y cada nota crédito lleva su propio RIPS. Descargue el JSON, valídelo en el
                <strong>Mecanismo Único de Validación (MUV)</strong> del Ministerio junto con el XML de la factura validada por la DIAN,
                y registre aquí el <strong>CUV</strong> que le devuelvan. Los documentos con errores muestran qué dato falta y dónde se corrige.
            </div>

            <div class="card card-outline card-indigo shadow-sm">
                <div class="card-body">
                    <form id="formFiltroRips" class="row align-items-end">
                        <div class="col-md-4 form-group mb-md-0">
                            <label>Desde</label>
                            <input type="date" name="fecha_inicio" id="fecha_inicio" class="form-control" value="<?= date('Y-m-01') ?>">
                        </div>
                        <div class="col-md-4 form-group mb-md-0">
                            <label>Hasta</label>
                            <input type="date" name="fecha_fin" id="fecha_fin" class="form-control" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-4 form-group mb-0">
                            <button type="submit" class="btn btn-indigo btn-block shadow-sm" style="background:#6610f2; color:#fff;">
                                <i class="fas fa-search"></i> Buscar facturas y notas
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card card-dark shadow-sm">
                <div class="card-header">
                    <h3 class="card-title">Documentos del periodo</h3>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-hover table-striped m-0">
                        <thead class="bg-light">
                            <tr>
                                <th>Documento</th>
                                <th>Fecha</th>
                                <th>Paciente</th>
                                <th class="text-right">Total</th>
                                <th>Estado del RIPS</th>
                                <th>CUV</th>
                                <th class="text-center" style="width: 150px;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="cuerpoRips">
                            <tr><td colspan="7" class="text-center text-muted py-4">Elija el periodo y pulse "Buscar".</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </section>
</div>

<!-- Detalle de validación -->
<div class="modal fade" id="modalValidacionRips" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-indigo" style="background:#6610f2; color:#fff;">
                <h5 class="modal-title"><i class="fas fa-clipboard-check"></i> RIPS <span id="ripsDocumento"></span></h5>
                <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div id="ripsErrores"></div>
                <div id="ripsAvisos"></div>
                <pre id="ripsVistaPrevia" class="bg-light border rounded p-2 small" style="max-height: 420px; overflow: auto; display: none;"></pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-success" id="btnDescargarDesdeModal" style="display:none;"><i class="fas fa-download"></i> Descargar JSON</button>
            </div>
        </div>
    </div>
</div>

<?php
include 'layout/footer.php';
?>
