<?php 
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('citas.estados');
if (!isset($_SESSION['id'])) { header("Location: login.php"); exit(); }

include 'layout/header.php'; 
include 'layout/nav.php'; 
include 'layout/sidebar.php'; 
require_once 'config/db.php';

$clinica_id = $_SESSION['clinica'];

// CONSULTA: Sedes para filtrar
$stmtCentros = $pdo->prepare("SELECT id, nombre_centro FROM centros_medicos WHERE clinica_id = ? AND estado = 1 AND " . sqlEnSedes('id') . " ORDER BY nombre_centro ASC");
$stmtCentros->execute([$clinica_id]);
$centros = $stmtCentros->fetchAll();
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-tasks text-info"></i> Control de Estados e Ingreso de Citas</h1>
        </div>
    </section>

    <section class="content">
        <div class="card card-info card-outline mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 mb-2">
                        <label for="filtroPaciente">Buscar paciente</label>
                        <input type="search" id="filtroPaciente" class="form-control" placeholder="Nombre o documento" autocomplete="off">
                        <small class="text-muted">Muestra sus citas desde hace un mes en adelante.</small>
                    </div>
                    <div class="col-md-2 mb-2">
                        <label for="filtroFecha">Fecha</label>
                        <input type="date" id="filtroFecha" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-3 mb-2">
                        <label>Sede / Centro Médico</label>
                        <select id="filtroCentro" class="form-control">
                            <option value="">-- Todas las sedes --</option>
                            <?php foreach($centros as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['nombre_centro']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 mb-2">
                        <label class="d-none d-md-block">&nbsp;</label>
                        <button type="button" id="btnBuscarCitas" class="btn btn-info btn-block">
                            <i class="fas fa-search"></i> Actualizar Listado
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-light">
                <h3 class="card-title"><i class="fas fa-clock text-secondary"></i> Pacientes Programados</h3>
            </div>
            <div class="card-body p-0" id="divTablaCitasControl">
                </div>
        </div>
    </section>
</div>

<!-- Cancelar o reprogramar: un solo formulario -->
<div class="modal fade" id="modalCambioCita" tabindex="-1" role="dialog" aria-labelledby="tituloCambioCita" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="formCambioCita" autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title" id="tituloCambioCita"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <p id="ccResumen"></p>
                <div id="ccReprogramar">
                    <div class="form-group">
                        <label for="ccMedico">Médico</label>
                        <select id="ccMedico" name="medico_id" class="form-control"></select>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label for="ccFecha">Nueva fecha</label>
                            <input type="date" id="ccFecha" name="fecha" class="form-control" min="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group col-6">
                            <label for="ccHora">Nueva hora</label>
                            <select id="ccHora" name="hora" class="form-control"></select>
                        </div>
                    </div>
                    <p class="text-danger small" id="ccSinHoras" hidden></p>
                </div>
                <div class="form-group">
                    <label for="ccSolicita">¿Quién lo pidió?</label>
                    <select id="ccSolicita" name="solicitado_por" class="form-control" required>
                        <option value="">Seleccione...</option>
                        <option value="paciente">El paciente</option>
                        <option value="clinica">El médico o la clínica</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="ccMotivo">Motivo</label>
                    <input type="text" id="ccMotivo" name="motivo" class="form-control" minlength="5" maxlength="300" required placeholder="Ej: tiene un viaje ese día">
                </div>
                <div id="ccCambios" class="small text-muted mt-3"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Volver</button>
                <button type="submit" class="btn" id="btnCambioCita"></button>
            </div>
        </form>
    </div>
</div>

<?php include 'layout/footer.php'; ?>

