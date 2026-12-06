<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('financiero.facturacion_electronica');
require_once 'config/db.php';
require_once 'config/facturacion_electronica.php';

$sede = sedeActual();
$config = $sede ? feConfiguracion($pdo, $sede) : null;
$nombreSede = $_SESSION['centro_nombre'] ?? '';

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>

<div class="content-wrapper" id="paginaFacturaElectronica">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-paper-plane text-info"></i> Factura electrónica <small class="text-muted">DIAN · sector salud</small></h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">

            <div class="row">
                <div class="col-lg-5">
                    <div class="card card-outline card-info shadow-sm">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-plug"></i> Proveedor tecnológico de la sede</h3></div>
                        <div class="card-body">
                            <?php if (!$sede): ?>
                                <div class="alert alert-warning mb-0">Está en "Todas las sedes". Cambie a una sede (menú superior) para ver o configurar su proveedor.</div>
                            <?php else: ?>
                            <p class="small text-muted">
                                Sede: <strong><?= htmlspecialchars($nombreSede) ?></strong>. El proveedor autorizado por la DIAN genera el XML, lo firma, lo transmite y devuelve el CUFE.
                                El sistema le entrega cada factura y nota crédito con los campos del sector salud.
                            </p>
                            <form id="formConfigFE" autocomplete="off">
                                <div class="form-group">
                                    <label for="fe_proveedor">Proveedor</label>
                                    <select name="proveedor" id="fe_proveedor" class="form-control">
                                        <?php foreach (FE_CONECTORES as $clave => [$nombre]): ?>
                                            <option value="<?= $clave ?>" <?= $config['proveedor'] === $clave ? 'selected' : '' ?>><?= htmlspecialchars($nombre) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="avisoSimulado" class="alert alert-warning small mt-2 mb-0" <?= $config['proveedor'] === 'simulado' ? '' : 'hidden' ?>>
                                        <i class="fas fa-flask"></i> Modo <strong>simulado</strong>: valida los documentos y calcula el CUFE con la fórmula de la DIAN,
                                        pero <strong>no transmite nada</strong>. Las facturas no tienen validez fiscal. Úselo solo para pruebas y demostraciones.
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="fe_ambiente">Ambiente</label>
                                    <select name="ambiente" id="fe_ambiente" class="form-control">
                                        <?php foreach (FE_AMBIENTES as $clave => $nombre): ?>
                                            <option value="<?= $clave ?>" <?= $config['ambiente'] === $clave ? 'selected' : '' ?>><?= htmlspecialchars($nombre) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="camposProveedorReal" <?= in_array($config['proveedor'], ['ninguno', 'simulado'], true) ? 'hidden' : '' ?>>
                                    <div class="form-group">
                                        <label for="fe_api_url">Dirección del servicio (API)</label>
                                        <input type="url" name="api_url" id="fe_api_url" class="form-control no-mayusculas" placeholder="https://..." value="<?= htmlspecialchars($config['api_url'] ?? '') ?>">
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label for="fe_usuario">Usuario / ID de cliente</label>
                                            <input type="text" name="usuario" id="fe_usuario" class="form-control no-mayusculas" value="<?= htmlspecialchars($config['usuario'] ?? '') ?>">
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label for="fe_credencial">Clave / token</label>
                                            <input type="password" name="credencial" id="fe_credencial" class="form-control" autocomplete="new-password"
                                                   placeholder="<?= !empty($config['credencial_cifrada']) ? 'Guardada (escriba para cambiarla)' : 'Sin guardar' ?>">
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="fe_test_set">TestSetId (habilitación DIAN)</label>
                                        <input type="text" name="test_set_id" id="fe_test_set" class="form-control no-mayusculas" value="<?= htmlspecialchars($config['test_set_id'] ?? '') ?>">
                                    </div>
                                </div>
                                <div class="custom-control custom-switch mb-3">
                                    <input type="checkbox" class="custom-control-input" id="fe_automatico" <?= (int) $config['envio_automatico'] ? 'checked' : '' ?>>
                                    <label class="custom-control-label" for="fe_automatico">Enviar a la DIAN automáticamente al emitir</label>
                                </div>
                                <button type="submit" class="btn btn-info"><i class="fas fa-save"></i> Guardar configuración</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-route"></i> Cómo funciona</h3></div>
                        <div class="card-body small">
                            <ol class="pl-3 mb-2">
                                <li>Se emite la factura (o la nota crédito) en el sistema, con su numeración DIAN.</li>
                                <li>El sistema arma el documento con los datos de la DIAN y los del sector salud: código del prestador, modalidad de pago, cobertura, contrato, copago y cuota moderadora.</li>
                                <li>El proveedor lo valida ante la DIAN y devuelve el <strong>CUFE</strong> (o CUDE en notas). Queda en la factura impresa con su código QR.</li>
                                <li>Con la factura aceptada se genera el <strong>RIPS</strong> y se valida en el MUV del Ministerio para obtener el CUV.</li>
                            </ol>
                            <p class="text-muted mb-0">Si la DIAN rechaza un documento o no hay comunicación, queda marcado y se puede reintentar desde la tabla de abajo.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-dark shadow-sm">
                <div class="card-header d-flex flex-wrap align-items-center">
                    <h3 class="card-title flex-grow-1">Documentos enviados a la DIAN</h3>
                    <form id="formFiltroFE" class="form-inline">
                        <label class="sr-only" for="fe_desde">Desde</label>
                        <input type="date" id="fe_desde" class="form-control form-control-sm mr-1" value="<?= date('Y-m-01') ?>">
                        <label class="sr-only" for="fe_hasta">Hasta</label>
                        <input type="date" id="fe_hasta" class="form-control form-control-sm mr-1" value="<?= date('Y-m-d') ?>">
                        <button type="submit" class="btn btn-sm btn-light"><i class="fas fa-search"></i> Buscar</button>
                    </form>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-hover table-striped m-0">
                        <thead class="bg-light">
                            <tr><th>Documento</th><th>Fecha</th><th>Paciente</th><th class="text-right">Total</th><th>Estado DIAN</th><th>CUFE / CUDE</th><th class="text-center">Acciones</th></tr>
                        </thead>
                        <tbody id="cuerpoFE">
                            <tr><td colspan="7" class="text-center text-muted py-4">Cargando...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="modalDocumentoFE" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info">
                <h5 class="modal-title"><i class="fas fa-file-invoice"></i> Documento <span id="feNumeroDoc"></span></h5>
                <button type="button" class="close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-body">
                <div id="feResumen"></div>
                <pre id="feJson" class="bg-light border rounded p-2 small" style="max-height: 420px; overflow: auto;"></pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<?php include 'layout/footer.php'; ?>
