<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('particular.admision');
require_once 'config/db.php';
require_once 'config/roles.php';
require_once 'config/rips.php';
require_once 'config/facturacion.php';

$clinica_id = intval($_SESSION['clinica']);
$sede = sedeActual();
$servicios = $medicos = $consultorios = [];
$resolucion = null;
if ($sede) {
    // Servicios que se cobran al particular (con su precio de venta)
    $stmt = $pdo->prepare("SELECT id, codigo_cups, nombre_servicio, tipo_rips, precio_base FROM servicios WHERE clinica_id = ? AND estado = 1 ORDER BY tipo_rips = 'consulta' DESC, nombre_servicio");
    $stmt->execute([$clinica_id]);
    $servicios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare("SELECT u.id, u.nombre FROM usuarios_clinicas u INNER JOIN asignacion_centros a ON a.usuario_id = u.id AND a.centro_id = ?
                           WHERE u.clinica_id = ? AND u.estado = 1 AND u.rol_id IN (" . listaSqlRoles(ROLES_MEDICOS) . ") ORDER BY u.nombre");
    $stmt->execute([$sede, $clinica_id]);
    $medicos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $pdo->prepare("SELECT id, nombre_consultorio FROM consultorios WHERE centro_id = ? AND estado = 1 ORDER BY nombre_consultorio");
    $stmt->execute([$sede]);
    $consultorios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $resolucion = resolucionActivaSede($pdo, $clinica_id, $sede);
}

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>
<link rel="stylesheet" href="plugins/select2/css/select2.min.css">
<link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">

<div class="content-wrapper" id="paginaParticular">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-cash-register text-success"></i> Atención particular <small class="text-muted">primero se cobra, después se atiende</small></h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <?php if (!$sede): ?>
                <div class="alert alert-warning">Está en "Todas las sedes". Cambie a una sede (menú superior) para cobrar.</div>
            <?php elseif (!$resolucion): ?>
                <div class="alert alert-danger">La sede no tiene una resolución DIAN activa. Configúrela en Área financiera › Resoluciones DIAN para poder facturar.</div>
            <?php else: ?>
            <div class="row">
                <!-- COBRO -->
                <div class="col-lg-5">
                    <form id="formParticular" autocomplete="off">
                        <div class="card card-success card-outline">
                            <div class="card-header"><h3 class="card-title"><strong>1.</strong> Paciente</h3></div>
                            <div class="card-body">
                                <div class="d-flex">
                                    <div class="flex-grow-1 mr-2" style="min-width: 0;">
                                        <label class="sr-only" for="parPaciente">Paciente</label>
                                        <select id="parPaciente" class="form-control" style="width:100%;"></select>
                                    </div>
                                    <button type="button" class="btn btn-outline-success" data-toggle="modal" data-target="#modalNuevoPaciente" title="Registrar paciente nuevo">
                                        <i class="fas fa-user-plus"></i> Nuevo
                                    </button>
                                </div>
                                <small id="parInfoPaciente" class="d-block text-muted mt-2">Busque por nombre o número de documento.</small>
                            </div>
                        </div>

                        <div class="card card-success card-outline">
                            <div class="card-header"><h3 class="card-title"><strong>2.</strong> ¿Qué va a pagar?</h3></div>
                            <div class="card-body">
                                <div class="btn-group btn-group-toggle d-flex mb-3" data-toggle="buttons">
                                    <label class="btn btn-outline-secondary flex-fill active">
                                        <input type="radio" name="modo" value="ahora" checked> <i class="fas fa-bolt"></i> Atender ahora
                                    </label>
                                    <label class="btn btn-outline-secondary flex-fill">
                                        <input type="radio" name="modo" value="cita"> <i class="far fa-calendar-check"></i> Cita agendada
                                    </label>
                                </div>
                                <div id="bloqueAhora">
                                    <div class="form-row">
                                        <div class="form-group col-7">
                                            <label for="parMedico">Médico</label>
                                            <select id="parMedico" name="medico_id" class="form-control">
                                                <?php foreach ($medicos as $m): ?>
                                                    <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['nombre']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-group col-5">
                                            <label for="parConsultorio">Consultorio</label>
                                            <select id="parConsultorio" name="consultorio_id" class="form-control">
                                                <?php foreach ($consultorios as $c): ?>
                                                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre_consultorio']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="parMotivo">Motivo de la consulta</label>
                                        <input type="text" id="parMotivo" name="motivo" class="form-control" maxlength="500" placeholder="Ej: dolor de garganta">
                                    </div>
                                </div>
                                <div id="bloqueCita" hidden>
                                    <div class="form-group">
                                        <label for="parCita">Cita del paciente</label>
                                        <select id="parCita" name="cita_id" class="form-control"><option value="">Seleccione primero el paciente</option></select>
                                        <small class="text-muted">Si la cita es de hoy, al pagar el paciente pasa a la sala de espera.</small>
                                    </div>
                                </div>
                                <div class="form-group mb-1">
                                    <label for="parServicios">Servicios</label>
                                    <select id="parServicios" name="servicios[]" class="form-control" multiple style="width:100%;">
                                        <?php foreach ($servicios as $s): ?>
                                            <option value="<?= $s['id'] ?>" data-precio="<?= (float) $s['precio_base'] ?>" data-tipo="<?= $s['tipo_rips'] ?>">
                                                <?= htmlspecialchars($s['codigo_cups'] . ' · ' . $s['nombre_servicio']) ?> — $<?= number_format((float) $s['precio_base'], 0, ',', '.') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="card card-success">
                            <div class="card-header"><h3 class="card-title"><strong>3.</strong> Cobro</h3></div>
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-baseline mb-3">
                                    <span class="text-muted">Total a pagar</span>
                                    <span id="parTotal" class="h2 mb-0 font-weight-bold text-success">$ 0</span>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-6">
                                        <label for="parMetodo">Medio de pago</label>
                                        <select id="parMetodo" name="metodo_pago" class="form-control">
                                            <option value="EFECTIVO">Efectivo</option>
                                            <option value="TARJETA">Tarjeta débito / crédito</option>
                                            <option value="TRANSFERENCIA">Transferencia / Nequi / Daviplata</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-6" id="bloqueRecibido">
                                        <label for="parRecibido">Recibe</label>
                                        <input type="number" id="parRecibido" name="recibido" class="form-control" min="0" step="100" placeholder="Efectivo recibido">
                                    </div>
                                </div>
                                <div id="parCambio" class="alert alert-light border py-2 text-center" hidden></div>
                                <button type="submit" class="btn btn-success btn-lg btn-block" id="btnCobrar"><i class="fas fa-check-circle"></i> Cobrar y enviar a sala</button>
                                <small class="d-block text-muted mt-2">Se emite la factura (y la factura electrónica, si la sede la tiene activa) con la numeración DIAN de la sede.</small>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- COBROS DE HOY -->
                <div class="col-lg-7">
                    <div class="card card-outline card-secondary">
                        <div class="card-header d-flex align-items-center">
                            <h3 class="card-title flex-grow-1"><i class="fas fa-receipt"></i> Cobros particulares de hoy</h3>
                            <button type="button" class="btn btn-sm btn-light" id="btnRefrescarHoy" title="Actualizar"><i class="fas fa-sync-alt"></i></button>
                        </div>
                        <div class="card-body p-0">
                            <div class="d-flex flex-wrap border-bottom" id="parTotales"></div>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0">
                                    <thead class="thead-light"><tr><th>Hora</th><th>Factura</th><th>Paciente</th><th class="text-right">Valor</th><th>Pago</th><th>Atención</th><th></th></tr></thead>
                                    <tbody id="parHoy"><tr><td colspan="7" class="text-center text-muted py-3">Cargando...</td></tr></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<!-- MODAL: PACIENTE NUEVO (registro rápido en caja) -->
<div class="modal fade" id="modalNuevoPaciente" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <form id="formNuevoPaciente" autocomplete="off">
                <input type="hidden" name="action" value="registrar_paciente">
                <div class="modal-header bg-success">
                    <h5 class="modal-title"><i class="fas fa-user-plus"></i> Paciente particular nuevo</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="npTipoDoc">Tipo de documento *</label>
                            <select name="tipo_documento" id="npTipoDoc" class="form-control"><?= $sede ? opcionesCatalogoRips($pdo, 'TipoIdPISIS', 'CC') : '' ?></select>
                        </div>
                        <div class="form-group col-md-4">
                            <label for="npDoc">Número de documento *</label>
                            <input type="text" name="documento_identidad" id="npDoc" class="form-control" required minlength="4" maxlength="20">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="npTel">Teléfono *</label>
                            <input type="text" name="telefono_contacto" id="npTel" class="form-control" required maxlength="20">
                        </div>
                        <div class="form-group col-md-8">
                            <label for="npNombre">Nombre completo *</label>
                            <input type="text" name="nombre" id="npNombre" class="form-control" required minlength="5" maxlength="150">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="npNacimiento">Fecha de nacimiento *</label>
                            <input type="date" name="fecha_nacimiento" id="npNacimiento" class="form-control" required max="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="npGenero">Sexo *</label>
                            <select name="genero" id="npGenero" class="form-control" required>
                                <option value="">Seleccione...</option><option value="Femenino">Femenino</option><option value="Masculino">Masculino</option><option value="Otro">Otro</option>
                            </select>
                        </div>
                        <div class="form-group col-md-5">
                            <label for="npMunicipio">Municipio de residencia *</label>
                            <select name="municipio_residencia" id="npMunicipio" class="form-control" style="width:100%;" required><?= $sede ? opcionesMunicipiosRips($pdo) : '' ?></select>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="npZona">Zona *</label>
                            <select name="zona_residencia" id="npZona" class="form-control"><?= $sede ? opcionesCatalogoRips($pdo, 'ZonaVersion2', '02', false) : '' ?></select>
                        </div>
                        <div class="form-group col-md-7">
                            <label for="npDireccion">Dirección</label>
                            <input type="text" name="direccion" id="npDireccion" class="form-control" maxlength="200">
                        </div>
                        <div class="form-group col-md-5">
                            <label for="npEmail">Correo (para enviarle la factura)</label>
                            <input type="email" name="email" id="npEmail" class="form-control" maxlength="100">
                        </div>
                    </div>
                    <small class="text-muted">Los datos que pide el RIPS quedan completos desde el registro. El resto de la ficha se puede completar luego en Gestión de pacientes.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Registrar y seleccionar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'layout/footer.php'; ?>
