<?php 
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('farmacia.crear_formula');
if (!isset($_SESSION['id']) || !isset($_SESSION['clinica'])) { header("Location: login.php"); exit(); }
include 'layout/header.php'; 
include 'layout/nav.php'; 
include 'layout/sidebar.php'; 
?>

<link rel="stylesheet" href="plugins/select2/css/select2.min.css">
<link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1><i class="fas fa-file-medical"></i> Nueva Fórmula Médica</h1>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <form id="formNuevaFormula">
                <div class="row">
                    
                    <!-- PANEL IZQUIERDO: DATOS DE CONTROL Y PACIENTE -->
                    <div class="col-md-4">
                        <div class="card card-outline card-primary">
                            <div class="card-header"><h3 class="card-title">Información de la Consulta</h3></div>
                            <div class="card-body">
                                <div class="form-group">
                                    <label>Paciente *</label>
                                    <select name="paciente_id" id="selectPaciente" class="form-control select2" required>
                                        <option value="">Seleccione un paciente...</option>
                                        <?php
                                        require_once 'config/db.php';
                                        // Ajuste Relacional: Traemos el ID de pacientes_datos uniendo con usuarios_clinicas
                                        $stmtP = $pdo->prepare("
                                            SELECT pd.id AS paciente_datos_id, pd.documento_identidad, uc.nombre 
                                            FROM pacientes_datos pd
                                            INNER JOIN usuarios_clinicas uc ON pd.usuario_id = uc.id
                                            WHERE uc.clinica_id = ? AND uc.estado = 1 AND " . sqlUsuarioEnSedes('uc.id') . "
                                        ");
                                        $stmtP->execute([$_SESSION['clinica']]);
                                        while($p = $stmtP->fetch(PDO::FETCH_ASSOC)) {
                                            echo "<option value='{$p['paciente_datos_id']}'>{$p['documento_identidad']} - {$p['nombre']}</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Diagnóstico Principal (CIE-10) *</label>
                                    <select name="diagnostico_cie10" id="selectDiagnostico" class="form-control" required>
                                        <option value="">Escribe el código o nombre del diagnóstico...</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label>Observaciones / Recomendaciones</label>
                                    <textarea name="observaciones" class="form-control" rows="4" placeholder="Ej: Tomar abundante agua, reposo..."></textarea>
                                </div>
                                <div class="form-group">
                                    <label>Vigencia de la fórmula</label>
                                    <select name="vigencia_formula" class="form-control">
                                        <option value="30">30 días</option><option value="15">15 días</option><option value="60">60 días</option><option value="90">90 días (tratamiento crónico)</option>
                                    </select>
                                </div>
                                <datalist id="dlFrecuencias"><option value="cada 4 horas"><option value="cada 6 horas"><option value="cada 8 horas"><option value="cada 12 horas"><option value="cada 24 horas"><option value="una vez al día"><option value="en la noche"><option value="dosis única"><option value="si hay dolor o fiebre"></datalist>
                                <datalist id="dlDuraciones"><option value="1 día"><option value="3 días"><option value="5 días"><option value="7 días"><option value="10 días"><option value="14 días"><option value="30 días"><option value="uso continuo"></datalist>
                            </div>
                        </div>
                    </div>

                    <!-- PANEL DERECHO: MEDICAMENTOS -->
                    <div class="col-md-8">
                        <div class="card card-primary">
                            <div class="card-header"><h3 class="card-title"><i class="fas fa-pills"></i> Prescripción de Medicamentos</h3></div>
                            <div class="card-body">
                                
                                <div class="row align-items-end mb-4 bg-light p-3 rounded border">
                                    <div class="col-md-8 form-group">
                                        <label>Buscar Medicamento (Catálogo Activo)</label>
                                        <select id="buscadorMedicamento" class="form-control"></select>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <button type="button" id="btnAgregarMedicamento" class="btn btn-success btn-block">
                                            <i class="fas fa-plus-circle"></i> Agregar a la Fórmula
                                        </button>
                                    </div>
                                </div>

                                <table id="tablaFormula" class="table table-bordered table-striped">
                                    <thead>
                                        <tr>
                                            <th>Medicamento</th>
                                            <th style="width: 100px;">Dosis *</th>
                                            <th style="width: 120px;">Vía *</th>
                                            <th style="width: 120px;">Frecuencia *</th>
                                            <th style="width: 100px;">Duración *</th>
                                            <th style="width: 80px;">Cant. total *</th>
                                            <th>Indicaciones</th>
                                            <th style="width: 45px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="cuerpoFormula">
                                        <tr id="filaVacia"><td colspan="8" class="text-center text-muted">No se han recetado medicamentos aún.</td></tr>
                                    </tbody>
                                </table>

                            </div>
                            <div class="card-footer text-right">
                                <button type="submit" class="btn btn-primary btn-lg shadow"><i class="fas fa-save"></i> Guardar y Firmar Fórmula</button>
                            </div>
                        </div>
                    </div>

                </div>
            </form>
        </div>
    </section>
</div>

<?php include 'layout/footer.php'; ?>
