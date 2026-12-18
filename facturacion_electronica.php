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
$certificado = $config && $config['certificado_info'] ? json_decode($config['certificado_info'], true) : null;
$diasCertificado = $certificado ? (int) floor((strtotime($certificado['vence']) - time()) / 86400) : null;
$faltan = $config && $config['proveedor'] === 'dian' ? feFaltantesDian($config) : [];

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>

<link rel="stylesheet" href="plugins/select2/css/select2.min.css">
<link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">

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
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-plug"></i> Cómo factura esta sede</h3></div>
                        <div class="card-body">
                            <?php if (!$sede): ?>
                                <div class="alert alert-warning mb-0">Está en "Todas las sedes". Cambie a una sede (menú superior) para ver o configurar su facturación electrónica.</div>
                            <?php else: ?>
                            <p class="small text-muted">
                                Sede: <strong><?= htmlspecialchars($nombreSede) ?></strong>. Con <strong>software propio</strong> el sistema genera y firma el XML con el certificado de la clínica.
                                Con un <strong>proveedor tecnológico</strong>, el proveedor genera el XML, lo firma y lo transmite.
                            </p>
                            <form id="formConfigFE" autocomplete="off">
                                <div class="form-group">
                                    <label for="fe_proveedor">Modalidad</label>
                                    <select name="proveedor" id="fe_proveedor" class="form-control">
                                        <?php foreach (FE_CONECTORES as $clave => [$nombre]): ?>
                                            <option value="<?= $clave ?>" <?= $config['proveedor'] === $clave ? 'selected' : '' ?>><?= htmlspecialchars($nombre) ?></option>
                                        <?php endforeach; ?>
                                        <?php if (count(array_diff(array_keys(FE_CONECTORES), ['ninguno', 'simulado', 'dian'])) === 0): ?>
                                            <option disabled>Proveedor tecnológico (se activa al contratar uno)</option>
                                        <?php endif; ?>
                                    </select>
                                    <div id="avisoPropio" class="alert alert-info small mt-2 mb-0" <?= $config['proveedor'] === 'dian' ? '' : 'hidden' ?>>
                                        <i class="fas fa-info-circle"></i> La factura <strong>solo tiene validez fiscal cuando la DIAN la acepta</strong> en el ambiente de producción.
                                        En pruebas los documentos no valen y no se envían al cliente.
                                    </div>
                                    <?php if ($faltan): ?>
                                        <div class="alert alert-warning small mt-2 mb-0"><i class="fas fa-exclamation-triangle"></i> Falta <?= htmlspecialchars(implode(', ', $faltan)) ?>.</div>
                                    <?php endif; ?>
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
                                <div class="camposFiscales" <?= in_array($config['proveedor'], ['ninguno', 'simulado'], true) ? 'hidden' : '' ?>>
                                    <h6 class="border-bottom pb-1">Datos del RUT</h6>
                                    <div class="form-row">
                                        <div class="form-group col-12 col-xl-8">
                                            <label for="fe_razon">Razón social</label>
                                            <input type="text" name="razon_social" id="fe_razon" class="form-control" maxlength="200" value="<?= htmlspecialchars($config['razon_social'] ?? '') ?>">
                                        </div>
                                        <div class="form-group col-12 col-xl-4">
                                            <label for="fe_persona">Persona</label>
                                            <select name="tipo_persona" id="fe_persona" class="form-control">
                                                <option value="1">Jurídica</option>
                                                <option value="2" <?= (int) $config['tipo_persona'] === 2 ? 'selected' : '' ?>>Natural</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-12 col-xl-8">
                                            <label for="fe_municipio">Municipio</label>
                                            <select name="municipio" id="fe_municipio" class="form-control" style="width:100%;"><?= opcionesMunicipiosRips($pdo, $config['municipio']) ?></select>
                                        </div>
                                        <div class="form-group col-12 col-xl-4">
                                            <label for="fe_tributo">Tributo</label>
                                            <select name="tributo" id="fe_tributo" class="form-control">
                                                <?php foreach (FE_TRIBUTOS as $clave => $nombre): ?>
                                                    <option value="<?= $clave ?>" <?= $config['tributo'] === (string) $clave ? 'selected' : '' ?>><?= htmlspecialchars($nombre) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <fieldset class="form-group">
                                        <legend class="col-form-label font-weight-bold pt-0">Responsabilidades (casilla 53 del RUT)</legend>
                                        <?php $actuales = explode(';', (string) $config['responsabilidades']); ?>
                                        <?php foreach (FE_RESPONSABILIDADES as $clave => $nombre): ?>
                                            <div class="custom-control custom-checkbox">
                                                <input type="checkbox" class="custom-control-input" name="responsabilidades[]" id="fe_r_<?= $clave ?>" value="<?= $clave ?>" <?= in_array($clave, $actuales, true) ? 'checked' : '' ?>>
                                                <label class="custom-control-label font-weight-normal" for="fe_r_<?= $clave ?>"><?= $clave ?> · <?= htmlspecialchars($nombre) ?></label>
                                            </div>
                                        <?php endforeach; ?>
                                    </fieldset>
                                </div>
                                <div class="camposPropio" <?= $config['proveedor'] === 'dian' ? '' : 'hidden' ?>>
                                    <h6 class="border-bottom pb-1">Software registrado en la DIAN</h6>
                                    <div class="form-row">
                                        <div class="form-group col-12 col-xl-8">
                                            <label for="fe_software_id">ID del software</label>
                                            <input type="text" name="software_id" id="fe_software_id" class="form-control no-mayusculas" maxlength="64" value="<?= htmlspecialchars($config['software_id'] ?? '') ?>">
                                        </div>
                                        <div class="form-group col-12 col-xl-4">
                                            <label for="fe_software_pin">PIN</label>
                                            <input type="password" name="software_pin" id="fe_software_pin" class="form-control" autocomplete="new-password"
                                                   placeholder="<?= !empty($config['software_pin_cifrado']) ? 'Guardado' : 'Sin guardar' ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="camposProveedorReal" <?= in_array($config['proveedor'], ['ninguno', 'simulado', 'dian'], true) ? 'hidden' : '' ?>>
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
                                </div>
                                <div class="camposFiscales" <?= in_array($config['proveedor'], ['ninguno', 'simulado'], true) ? 'hidden' : '' ?>>
                                    <div class="form-group">
                                        <label for="fe_test_set">TestSetId (habilitación DIAN)</label>
                                        <input type="text" name="test_set_id" id="fe_test_set" class="form-control no-mayusculas" value="<?= htmlspecialchars($config['test_set_id'] ?? '') ?>">
                                        <small class="form-text text-muted">Solo durante las pruebas. Cuando la DIAN apruebe el set, bórrelo.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch mb-3">
                                    <input type="checkbox" class="custom-control-input" id="fe_automatico" <?= (int) $config['envio_automatico'] ? 'checked' : '' ?>>
                                    <label class="custom-control-label" for="fe_automatico">Procesar automáticamente al emitir</label>
                                </div>
                                <button type="submit" class="btn btn-info"><i class="fas fa-save"></i> Guardar configuración</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($sede && $config['proveedor'] === 'dian'): ?>
                    <div class="card card-outline card-info shadow-sm camposPropio">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-certificate"></i> Certificado digital</h3></div>
                        <div class="card-body">
                            <?php if ($certificado): ?>
                                <dl class="small mb-2">
                                    <dt>Titular</dt><dd><?= htmlspecialchars($certificado['titular']) ?></dd>
                                    <dt>Emitido por</dt><dd><?= htmlspecialchars($certificado['emisor']) ?></dd>
                                    <dt>Vence</dt><dd><?= date('d/m/Y', strtotime($certificado['vence'])) ?></dd>
                                </dl>
                                <?php if ($diasCertificado < 0): ?>
                                    <div class="alert alert-danger small">El certificado está vencido: no se puede firmar hasta subir el nuevo.</div>
                                <?php elseif ($diasCertificado <= 30): ?>
                                    <div class="alert alert-warning small">Vence en <?= $diasCertificado ?> días. Solicite la renovación.</div>
                                <?php endif; ?>
                                <?php if ($certificado['autofirmado']): ?>
                                    <div class="alert alert-warning small">Es un certificado de prueba (autofirmado). La DIAN no lo acepta.</div>
                                <?php endif; ?>
                            <?php endif; ?>
                            <form id="formCertificadoFE" autocomplete="off">
                                <div class="form-group">
                                    <label for="fe_certificado"><?= $certificado ? 'Reemplazar por otro archivo' : 'Archivo del certificado' ?> (.p12 o .pfx)</label>
                                    <input type="file" name="certificado" id="fe_certificado" class="form-control-file" accept=".p12,.pfx" required>
                                </div>
                                <div class="form-group">
                                    <label for="fe_contrasena">Contraseña del certificado</label>
                                    <input type="password" name="contrasena" id="fe_contrasena" class="form-control" autocomplete="new-password">
                                    <small class="text-muted">Solo se usa para abrir el archivo; no se guarda. El certificado queda cifrado.</small>
                                </div>
                                <button type="submit" class="btn btn-info"><i class="fas fa-upload"></i> Guardar certificado</button>
                                <?php if ($certificado): ?>
                                    <button type="button" class="btn btn-outline-danger" id="btnQuitarCertificado">Quitar</button>
                                <?php endif; ?>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="col-lg-7">
                    <div class="card shadow-sm">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-route"></i> Cómo funciona</h3></div>
                        <div class="card-body small">
                            <ol class="pl-3 mb-2">
                                <li>Se emite la factura (o la nota crédito) en el sistema, con su numeración DIAN.</li>
                                <li>El sistema arma el documento con los datos de la DIAN y los del sector salud: código del prestador, modalidad de pago, cobertura, contrato, copago y cuota moderadora.</li>
                                <li>Con software propio, el sistema genera el XML oficial, calcula el <strong>CUFE</strong> (o CUDE en notas), lo firma y lo envía. Con un proveedor, él hace este paso.</li>
                                <li>La DIAN lo valida. Al aceptarlo, la factura impresa muestra el CUFE y su código QR, y el cliente recibe por correo el XML y el PDF.</li>
                                <li>Con la factura aceptada se genera el <strong>RIPS</strong> y se valida en el MUV del Ministerio para obtener el CUV.</li>
                            </ol>
                            <p class="text-muted mb-0">Si la DIAN rechaza un documento, corrija lo que indica y vuelva a enviarlo desde la tabla de abajo. Si no hubo comunicación, el sistema lo intenta de nuevo por su cuenta.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-dark shadow-sm">
                <div class="card-header d-flex flex-wrap align-items-center">
                    <h3 class="card-title flex-grow-1">Documentos electrónicos</h3>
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
