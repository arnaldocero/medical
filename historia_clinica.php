<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('medico.panel');
if (!isset($_SESSION['id'])) { header("Location: login.php"); exit(); }

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
require_once 'config/db.php';
require_once 'config/rips.php';
require_once 'config/odontograma.php';
require_once 'config/antecedentes.php';
require_once 'config/formulas.php';

$cita_id = $_GET['cita_id'] ?? '';

if (empty($cita_id)) {
    echo "<script>window.location='panel_medico.php';</script>";
    exit();
}

// 1. CONSULTA DE DATOS DE LA CITA E IDENTIFICACIÓN DE LA ESPECIALIDAD DEL MÉDICO
$stmt = $pdo->prepare("
    SELECT 
        cm.id AS cita_id, 
        cm.fecha_cita, 
        cm.hora_inicio, 
        p.id AS paciente_id, 
        p.nombre AS paciente, 
        con.nombre_consultorio,
        pd.id AS paciente_datos_id,
        pd.documento_identidad, 
        pd.fecha_nacimiento, 
        pd.genero, 
        pd.tipo_sangre, 
        pd.telefono_contacto, 
        pd.direccion, 
        pd.eps_id, 
        pd.contacto_emergencia_nombre, 
        pd.contacto_emergencia_telefono,
        esp.nombre
    FROM citas_medicas cm
    INNER JOIN usuarios_clinicas p ON cm.paciente_id = p.id
    INNER JOIN consultorios con ON cm.consultorio_id = con.id
    INNER JOIN pacientes_datos pd ON p.id = pd.usuario_id
    INNER JOIN datos_medicos dm ON cm.medico_id = dm.usuario_id
    INNER JOIN especialidades esp ON dm.especialidad = esp.id
    WHERE cm.id = ? AND cm.medico_id = ? AND " . sqlEnSedes('cm.centro_id') . "
");
$stmt->execute([$cita_id, $_SESSION['id']]);
$datos = $stmt->fetch();

if (!$datos) {
    echo "<div class='content-wrapper'><p class='p-4 text-danger'>Cita no válida o no asignada a su usuario.</p></div>";
    include 'layout/footer.php';
    exit();
}

// Calcular edad del paciente
$cumpleanos = new DateTime($datos['fecha_nacimiento']);
$hoy = new DateTime();
$edad = $hoy->diff($cumpleanos)->y;

// 2. FORMATO DE HISTORIA CLÍNICA: los asignados al médico (o el predeterminado de la clínica)
require_once 'config/formatos.php';
$formatosMedico = formatosDelMedico($pdo, $_SESSION['id'], $_SESSION['clinica']);
$idsFormatos = array_map('intval', array_column($formatosMedico, 'id'));
$formatoElegido = intval($_GET['formato_id'] ?? 0);

if (empty($formatosMedico)) {
    echo "<div class='content-wrapper'><div class='p-4'><div class='alert alert-warning'><i class='fas fa-exclamation-triangle'></i> No tiene formatos de historia clínica asignados. Solicite al administrador que le asigne uno en <strong>Formatos de Historia</strong>.</div>
          <a href='panel_medico.php' class='btn btn-secondary'><i class='fas fa-arrow-left'></i> Volver</a></div></div>";
    include 'layout/footer.php';
    exit();
}

if (!in_array($formatoElegido, $idsFormatos, true)) {
    if (count($formatosMedico) === 1) {
        $formatoElegido = $idsFormatos[0];
    } else {
        // Varios formatos asignados: el médico elige con cuál atender ?>
        <div class="content-wrapper">
            <section class="content-header">
                <div class="container-fluid">
                    <h1><i class="fas fa-file-medical text-success"></i> Seleccione el formato de atención</h1>
                    <p class="text-muted mb-0">Paciente: <strong class="text-uppercase"><?= htmlspecialchars($datos['paciente']) ?></strong></p>
                </div>
            </section>
            <section class="content">
                <div class="container-fluid">
                    <div class="row">
                        <?php foreach ($formatosMedico as $f): $secs = normalizarSecciones($f['secciones']); ?>
                            <div class="col-md-4">
                                <a href="historia_clinica.php?cita_id=<?= intval($cita_id) ?>&formato_id=<?= intval($f['id']) ?>" class="card card-outline card-success shadow-sm text-dark" style="text-decoration:none;">
                                    <div class="card-body">
                                        <h5 class="text-success font-weight-bold"><i class="fas fa-file-signature"></i> <?= htmlspecialchars($f['nombre']) ?></h5>
                                        <p class="text-muted small mb-2"><?= htmlspecialchars($f['descripcion'] ?? '') ?></p>
                                        <?php foreach ($secs as $s): ?>
                                            <span class="badge badge-light border mb-1"><i class="fas <?= SECCIONES_FORMATO[$s][1] ?>"></i> <?= htmlspecialchars(SECCIONES_FORMATO[$s][0]) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <a href="panel_medico.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Volver al panel</a>
                </div>
            </section>
        </div>
        <?php
        include 'layout/footer.php';
        exit();
    }
}

$formato = obtenerFormato($pdo, $formatoElegido, $_SESSION['clinica']);

// Secciones visibles según el formato
$ver_signos      = formatoTieneSeccion($formato, 'signos_vitales');
$ver_examen      = formatoTieneSeccion($formato, 'examen_fisico');
$ver_formula     = formatoTieneSeccion($formato, 'plan_formula');
$ver_anexos      = formatoTieneSeccion($formato, 'anexos');
$es_odontologo   = formatoTieneSeccion($formato, 'odontograma');
$es_optometra    = formatoTieneSeccion($formato, 'vision');
$campos_formato  = $formato['campos'];
?>

<link rel="stylesheet" href="plugins/select2/css/select2.min.css">
<link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
<style>
    /* Estilos personalizados para el Odontograma Geométrico (Mantenido de tu código) */
    .geometric-tooth {
        display: inline-block;
        background: #fff;
    }
    .cara-diente {
        transition: all 0.2s ease;
        font-weight: bold;
        user-select: none;
    }
    .cara-diente:hover {
        filter: brightness(0.9);
        box-shadow: inset 0 0 3px rgba(0,0,0,0.2);
    }

    /* === NUEVAS MEJORAS VISUALES PARA LAS PESTAÑAS (TABS) === */
    
    /* Forzar que las pestañas ocultas NO se muestren en bloque */
    .tab-content > .tab-pane {
        display: none;
    }
    .tab-content > .active {
        display: block !important;
    }

    /* Diseño moderno para la barra de pestañas */
    #hcTabs {
        border-bottom: none;
        padding: 0 10px;
        background-color: #f4f6f9; /* Fondo gris suave para resaltar las pestañas */
        border-top-left-radius: .25rem;
        border-top-right-radius: .25rem;
    }

    #hcTabs .nav-item {
        margin-bottom: -1px;
        margin-top: 5px;
    }

    #hcTabs .nav-link {
        border: none;
        color: #495057;
        font-weight: 600;
        padding: 12px 20px;
        border-radius: 8px 8px 0 0;
        transition: all 0.3s ease;
        margin-right: 4px;
    }

    /* Efecto al pasar el cursor por encima */
    #hcTabs .nav-link:hover {
        background-color: rgba(40, 167, 69, 0.1);
        color: #28a745;
    }

    /* Estilo de la pestaña Activa (Seleccionada) */
    #hcTabs .nav-link.active {
        background-color: #ffffff !important;
        color: #28a745 !important;
        border-top: 3px solid #28a745 !important;
        box-shadow: 0 -4px 10px rgba(0,0,0,0.05);
    }

    /* Separación y empaque del cuerpo de las pestañas */
    .card-body {
        padding: 1.5rem;
        background: #ffffff;
    }
</style>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1><i class="fas fa-file-medical text-success"></i> Consulta Médica Activa</h1>
                    <span class="badge badge-success p-2"><i class="fas fa-file-signature"></i> <?= htmlspecialchars($formato['nombre']) ?></span>
                    <?php if (count($formatosMedico) > 1): ?>
                        <a href="historia_clinica.php?cita_id=<?= intval($cita_id) ?>" class="small ml-2"><i class="fas fa-exchange-alt"></i> Cambiar formato</a>
                    <?php endif; ?>
                </div>
                <div class="col-sm-6 text-right">
                    <?php if (tienePermiso('consentimientos.gestionar')): ?>
                    <a href="consentimientos.php?cita=<?= intval($cita_id) ?>" target="_blank" class="btn btn-outline-success shadow-sm" title="Se abre en otra pestaña: no pierde lo que lleva escrito">
                        <i class="fas fa-signature"></i> Consentimiento
                    </a>
                    <?php endif; ?>
                    <a href="panel_medico.php" class="btn btn-secondary shadow-sm">
                        <i class="fas fa-arrow-left"></i> Salir sin guardar
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            
            <div class="card card-dark shadow-sm">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-id-card"></i> Datos del Paciente</h3>
                </div>
                <div class="card-body bg-light">
                    <div class="row">
                        <div class="col-md-4">
                            <strong><i class="fas fa-user mr-1"></i> Nombre:</strong> 
                            <span class="text-uppercase"><?= htmlspecialchars($datos['paciente']) ?></span>
                        </div>
                        <div class="col-md-2">
                            <strong><i class="fas fa-id-card mr-1"></i> Cédula:</strong> <?= htmlspecialchars($datos['documento_identidad']) ?>
                        </div>
                        <div class="col-md-2">
                            <strong><i class="fas fa-birthday-cake mr-1"></i> Edad:</strong> <?= $edad ?> años
                        </div>
                        <div class="col-md-2">
                            <strong><i class="fas fa-venus-mars mr-1"></i> Género:</strong> <span class="text-uppercase"><?= htmlspecialchars($datos['genero'] ?? 'No definido') ?></span>
                        </div>
                        <div class="col-md-2 text-right">
                            <span class="badge badge-indigo p-2"><i class="fas fa-clinic-medical"></i> <?= htmlspecialchars($datos['nombre_consultorio']) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <?php
            // Antecedentes: se parte de los de la última atención del paciente
            $antPrevios = ultimosAntecedentes($pdo, (int) $datos['paciente_id']);
            $antDatos = $antPrevios['datos'];
            $alergias = alergiasPaciente($antDatos);
            ?>
            <?php if ($alergias): ?>
            <div class="alert alert-danger py-2 shadow-sm"><i class="fas fa-allergies mr-1"></i> <strong>ALERGIAS:</strong> <?= htmlspecialchars($alergias) ?></div>
            <?php endif; ?>

            <form id="formHistoriaClinica">
                <input type="hidden" name="cita_id" value="<?= $datos['cita_id'] ?>">
                <input type="hidden" name="paciente_id" value="<?= $datos['paciente_id'] ?>">
                <input type="hidden" name="odontograma_json" id="odontograma_json" value="[]">
                <input type="hidden" name="formato_id" value="<?= intval($formato['id']) ?>">

                <div class="card card-success card-tabs shadow">
                    <div class="card-header p-0 pt-1">
                        <ul class="nav nav-tabs" id="hcTabs" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link active" id="motivo-tab" data-toggle="pill" href="#tab-motivo" role="tab"><i class="fas fa-comment-medical"></i> Motivo y Anamnesis</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" id="antecedentes-tab" data-toggle="pill" href="#tab-antecedentes" role="tab"><i class="fas fa-notes-medical"></i> Antecedentes</a>
                            </li>
                            <?php if ($es_odontologo): ?>
                            <li class="nav-item">
                                <a class="nav-link" id="examen-odonto-tab" data-toggle="pill" href="#tab-examen-odonto" role="tab"><i class="fas fa-teeth-open text-warning"></i> Examen odontológico</a>
                            </li>
                            <?php endif; ?>
                            <?php if ($ver_signos): ?>
                            <li class="nav-item">
                                <a class="nav-link" id="signos-tab" data-toggle="pill" href="#tab-signos" role="tab"><i class="fas fa-heartbeat"></i> Signos Vitales</a>
                            </li>
                            <?php endif; ?>
                            <?php if (!empty($campos_formato)): ?>
                            <li class="nav-item">
                                <a class="nav-link" id="campos-tab" data-toggle="pill" href="#tab-campos" role="tab"><i class="fas fa-list-ul text-success"></i> <?= htmlspecialchars($formato['nombre']) ?></a>
                            </li>
                            <?php endif; ?>
                            <li class="nav-item">
                                <a class="nav-link" id="diagnostico-tab" data-toggle="pill" href="#tab-diagnostico" role="tab"><i class="fas fa-stethoscope"></i> Diagnóstico y Notas</a>
                            </li>
                            <?php if ($ver_formula): ?>
                            <li class="nav-item">
                                <a class="nav-link" id="tratamiento-tab" data-toggle="pill" href="#tab-prescription" role="tab"><i class="fas fa-pills"></i> Plan / Receta Médica</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" id="ordenes-tab" data-toggle="pill" href="#tab-ordenes" role="tab"><i class="fas fa-file-medical"></i> Órdenes y remisión</a>
                            </li>
                            <?php endif; ?>
                            <?php if ($ver_anexos): ?>
                            <li class="nav-item">
                                <a class="nav-link" id="anexos-tab" data-toggle="pill" href="#tab-anexos" role="tab"><i class="fas fa-paperclip"></i> Anexos y Ayudas</a>
                            </li>
                            <?php endif; ?>
                            <?php if ($es_odontologo): ?>
                            <li class="nav-item">
                                <a class="nav-link" id="odontograma-tab" data-toggle="pill" href="#tab-odontograma" role="tab"><i class="fas fa-tooth text-warning"></i> Odontograma</a>
                            </li>
                            <?php endif; ?>
                            
                            <?php if ($es_optometra): ?>
                            <li class="nav-item">
                                <a class="nav-link" id="vision-tab" data-toggle="pill" href="#tab-vision" role="tab"><i class="fas fa-eye text-info"></i> Examen de la Vista</a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    
                    <div class="card-body">
                        <div class="tab-content" id="hcTabsContent">
                            
                            <div class="tab-pane fade show active" id="tab-motivo" role="tabpanel">
                                <div class="form-group">
                                    <label>Motivo de la Consulta <span class="text-danger">*</span></label>
                                    <textarea class="form-control" name="motivo_consulta" rows="3" placeholder="Ej. Paciente presenta dolor abdominal agudo desde hace 24 horas..." required></textarea>
                                </div>
                                <div class="form-group">
                                    <label>Enfermedad Actual / Antecedentes Relevantes</label>
                                    <textarea class="form-control" name="enfermedad_actual" rows="4" placeholder="Detalle del desarrollo de los síntomas o antecedentes médicos..."></textarea>
                                </div>
                            </div>


                            <div class="tab-pane fade" id="tab-antecedentes" role="tabpanel">
                                <?php if ($antPrevios['fecha']): ?>
                                <div class="alert alert-light border small py-2"><i class="fas fa-history text-info mr-1"></i>
                                    Se cargaron los antecedentes registrados el <strong><?= date('d/m/Y', strtotime($antPrevios['fecha'])) ?></strong>. Confírmelos o actualícelos.</div>
                                <?php else: ?>
                                <div class="alert alert-light border small py-2"><i class="fas fa-info-circle text-info mr-1"></i>
                                    Primera vez que se registran antecedentes de este paciente. Marque SÍ o NO en cada uno (lo que quede sin marcar no se guarda).</div>
                                <?php endif; ?>
                                <?= formularioAntecedentesHtml(ANTECEDENTES_GRUPOS, $antDatos) ?>
                            </div>

                            <?php if ($es_odontologo): $exPrevio = ultimosAntecedentes($pdo, (int) $datos['paciente_id'], EXAMEN_ODONTOLOGICO_GRUPOS); ?>
                            <div class="tab-pane fade" id="tab-examen-odonto" role="tabpanel">
                                <?php if ($exPrevio['fecha']): ?>
                                <div class="alert alert-light border small py-2"><i class="fas fa-history text-info mr-1"></i>
                                    Se cargó el examen de la atención odontológica del <strong><?= date('d/m/Y', strtotime($exPrevio['fecha'])) ?></strong>. Revíselo y actualícelo con lo encontrado hoy.</div>
                                <?php endif; ?>
                                <?= formularioAntecedentesHtml(EXAMEN_ODONTOLOGICO_GRUPOS, $exPrevio['datos']) ?>
                            </div>
                            <?php endif; ?>

                            <?php if ($ver_signos): ?>
                            <div class="tab-pane fade" id="tab-signos" role="tabpanel">
                                <div class="row">
                                    <div class="col-md-3 form-group">
                                        <label>Presión Arterial (PA)</label>
                                        <input type="text" class="form-control" name="presion_arterial" placeholder="120/80 mmHg">
                                    </div>
                                    <div class="col-md-3 form-group">
                                        <label>Frecuencia Cardíaca (FC)</label>
                                        <input type="text" class="form-control" name="frecuencia_cardiaca" placeholder="75 lpm">
                                    </div>
                                    <div class="col-md-3 form-group">
                                        <label>Temperatura (°C)</label>
                                        <input type="text" class="form-control" name="temperatura" placeholder="36.5 °C">
                                    </div>
                                    <div class="col-md-3 form-group">
                                        <label>Saturación de Oxígeno (O2)</label>
                                        <input type="text" class="form-control" name="saturacion_oxigeno" placeholder="98%">
                                    </div>
                                </div>
                                <div class="row mt-2">
                                    <div class="col-md-4 form-group">
                                        <label>Peso (Kg)</label>
                                        <input type="number" step="0.01" class="form-control vital-calc" id="peso" name="peso" placeholder="70">
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Estatura (Metros)</label>
                                        <input type="number" step="0.01" class="form-control vital-calc" id="estatura" name="estatura" placeholder="1.70">
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Índice de Masa Corporal (IMC)</label>
                                        <input type="text" class="form-control" id="imc" name="imc" readonly style="background-color: #e9ecef;">
                                    </div>
                                </div>
                            </div>

                            <?php endif; ?>

                            <?php if (!empty($campos_formato)): ?>
                            <div class="tab-pane fade" id="tab-campos" role="tabpanel">
                                <div class="alert alert-light border mb-3">
                                    <i class="fas fa-file-signature text-success"></i> Campos del formato <strong><?= htmlspecialchars($formato['nombre']) ?></strong>.
                                    Los marcados con <span class="text-danger">*</span> son obligatorios.
                                </div>
                                <div class="row">
                                    <?php foreach ($campos_formato as $c):
                                        $nombreCampo = 'campos_formato[' . intval($c['id']) . ']';
                                        $req = intval($c['obligatorio']) === 1 ? 'required' : '';
                                        $ancho = in_array($c['tipo'], ['parrafo'], true) ? 'col-md-12' : 'col-md-6'; ?>
                                        <div class="<?= $ancho ?> form-group">
                                            <label><?= htmlspecialchars($c['etiqueta']) ?> <?= $req ? '<span class="text-danger">*</span>' : '' ?></label>
                                            <?php if ($c['tipo'] === 'parrafo'): ?>
                                                <textarea class="form-control" name="<?= $nombreCampo ?>" rows="3" <?= $req ?>></textarea>
                                            <?php elseif ($c['tipo'] === 'numero'): ?>
                                                <input type="number" step="any" class="form-control" name="<?= $nombreCampo ?>" <?= $req ?>>
                                            <?php elseif ($c['tipo'] === 'fecha'): ?>
                                                <input type="date" class="form-control" name="<?= $nombreCampo ?>" <?= $req ?>>
                                            <?php elseif ($c['tipo'] === 'si_no'): ?>
                                                <select class="form-control" name="<?= $nombreCampo ?>" <?= $req ?>>
                                                    <option value="">Seleccione...</option>
                                                    <option value="SI">Sí</option>
                                                    <option value="NO">No</option>
                                                </select>
                                            <?php elseif ($c['tipo'] === 'lista'): ?>
                                                <select class="form-control" name="<?= $nombreCampo ?>" <?= $req ?>>
                                                    <option value="">Seleccione...</option>
                                                    <?php foreach (opcionesCampo($c) as $op): ?>
                                                        <option value="<?= htmlspecialchars($op) ?>"><?= htmlspecialchars($op) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            <?php else: ?>
                                                <input type="text" class="form-control" name="<?= $nombreCampo ?>" <?= $req ?>>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="tab-pane fade" id="tab-diagnostico" role="tabpanel">
                                <?php if ($ver_examen): ?>
                                <div class="form-group">
                                    <label>Examen Físico / Hallazgos</label>
                                    <textarea class="form-control" name="examen_physical" rows="3" placeholder="Resultados de la exploración física..."></textarea>
                                </div>
                                <?php endif; ?>

                                <div class="form-group position-relative">
                                    <label>Diagnóstico Principal (Buscador CIE-10) <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                                        </div>
                                        <input type="text" id="buscar_cie10" class="form-control" placeholder="Escriba el código o nombre del diagnóstico... (Ej: Gastroenteritis)" autocomplete="off" required>
                                    </div>
                                    <input type="hidden" id="diagnostico_id" name="diagnostico_id" value="" required>
                                    <div id="resultados_cie10" class="list-group position-absolute w-100 shadow" style="z-index: 1050; display: none; max-height: 250px; overflow-y: auto;"></div>
                                </div>

                                <!-- Datos que exige el RIPS (Resolución 948 de 2026) -->
                                <div class="row">
                                    <div class="col-md-4 form-group">
                                        <label>Tipo de diagnóstico principal <span class="text-danger">*</span></label>
                                        <select name="tipo_diagnostico" class="form-control" required>
                                            <?= opcionesCatalogoRips($pdo, 'RIPSTipoDiagnosticoPrincipalVersion2', '01') ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Finalidad de la consulta <span class="text-danger">*</span></label>
                                        <select name="finalidad" class="form-control" required>
                                            <?= opcionesCatalogoRips($pdo, 'RIPSFinalidadConsultaVersion2', '15') ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4 form-group">
                                        <label>Causa que motiva la atención <span class="text-danger">*</span></label>
                                        <select name="causa_atencion" class="form-control" required>
                                            <?= opcionesCatalogoRips($pdo, 'RIPSCausaExternaVersion2', '38') ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="row">
                                    <?php for ($r = 1; $r <= 3; $r++): ?>
                                    <div class="col-md-4 form-group position-relative">
                                        <label>Diagnóstico relacionado <?= $r ?> <small class="text-muted">(opcional)</small></label>
                                        <input type="text" class="form-control buscar-cie-rel" data-destino="#diagnostico_rel<?= $r ?>_id" placeholder="Código o nombre CIE-10" autocomplete="off">
                                        <input type="hidden" name="diagnostico_rel<?= $r ?>_id" id="diagnostico_rel<?= $r ?>_id" value="">
                                        <div class="list-group position-absolute w-100 shadow resultados-cie-rel" style="z-index: 1050; display: none; max-height: 220px; overflow-y: auto;"></div>
                                    </div>
                                    <?php endfor; ?>
                                </div>
                                <div class="form-group">
                                    <label>¿Se expide incapacidad?</label>
                                    <select name="incapacidad" class="form-control" style="max-width: 160px;">
                                        <option value="NO">No</option>
                                        <option value="SI">Sí</option>
                                    </select>
                                </div>
                            </div>

                            <?php if ($ver_formula): ?>
                            <div class="tab-pane fade" id="tab-prescription" role="tabpanel">
                                <div class="row">
                                    <div class="col-md-12">
                                        <div class="card card-outline card-success shadow-sm">
                                            <div class="card-header">
                                                <h3 class="card-title"><i class="fas fa-pills text-success"></i> Componentes de la Fórmula Médica</h3>
                                            </div>
                                            <div class="card-body">
                                                <div class="row align-items-end mb-4 bg-light p-3 rounded border" style="margin-left:0; margin-right:0;">
                                                    <div class="col-md-8 form-group mb-0">
                                                        <label>Buscar Medicamento (Catálogo Clínico Activo)</label>
                                                        <select id="buscadorMedicamento_hc" class="form-control" style="width: 100%;"></select>
                                                    </div>
                                                    <div class="col-md-4 form-group mb-0">
                                                        <button type="button" id="btnAgregarMedicamento_hc" class="btn btn-success btn-block shadow-sm">
                                                            <i class="fas fa-plus-circle"></i> Agregar a la Fórmula
                                                        </button>
                                                    </div>
                                                </div>

                                                <div class="table-responsive">
                                                    <table id="tablaFormula_hc" class="table table-bordered table-striped minimal">
                                                        <thead class="bg-gray-light">
                                                            <tr>
                                                                <th>Medicamento</th>
                                                                <th style="width: 110px;">Dosis *</th>
                                                                <th style="width: 130px;">Vía *</th>
                                                                <th style="width: 130px;">Frecuencia *</th>
                                                                <th style="width: 110px;">Duración *</th>
                                                                <th style="width: 85px;">Cant. total *</th>
                                                                <th>Indicaciones</th>
                                                                <th style="width: 50px;" class="text-center"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody id="cuerpoFormula_hc">
                                                            <tr id="filaVacia_hc">
                                                                <td colspan="8" class="text-center text-muted py-3">No se han recetado medicamentos en esta consulta aún.</td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>

                                                <datalist id="dlFrecuencias"><option value="cada 4 horas"><option value="cada 6 horas"><option value="cada 8 horas"><option value="cada 12 horas"><option value="cada 24 horas"><option value="una vez al día"><option value="en la noche"><option value="dosis única"><option value="si hay dolor o fiebre"></datalist>
                                                <datalist id="dlDuraciones"><option value="1 día"><option value="3 días"><option value="5 días"><option value="7 días"><option value="10 días"><option value="14 días"><option value="30 días"><option value="uso continuo"></datalist>
                                                <div class="row mt-3">
                                                    <div class="col-md-9 form-group">
                                                        <label><i class="fas fa-bars-staggered"></i> Indicaciones y recomendaciones generales</label>
                                                        <textarea name="observaciones_formula" class="form-control" rows="3" placeholder="Ej: Reposo por 3 días, tomar abundante líquido y signos de alarma..."></textarea>
                                                    </div>
                                                    <div class="col-md-3 form-group">
                                                        <label>Vigencia de la fórmula</label>
                                                        <select name="vigencia_formula" class="form-control">
                                                            <?php foreach (VIGENCIAS_FORMULA as $dias => $txt): ?><option value="<?= $dias ?>"><?= $txt ?></option><?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <small class="text-muted">La fórmula impresa lleva los datos del Decreto 780 de 2016: medicamento en denominación común, concentración y forma, vía, dosis, frecuencia, duración, cantidad total en números y letras, vigencia y firma con registro profesional.</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <?php endif; ?>

                            <?php if ($ver_formula): ?>
                            <div class="tab-pane fade" id="tab-ordenes" role="tabpanel">
                                <div class="card card-outline card-info shadow-sm">
                                    <div class="card-header"><h3 class="card-title"><i class="fas fa-vials text-info"></i> Órdenes de laboratorio, imágenes y procedimientos</h3></div>
                                    <div class="card-body">
                                        <div class="form-row align-items-end bg-light p-2 rounded border mb-3 mx-0">
                                            <div class="col-md-3 form-group mb-1">
                                                <label>Tipo</label>
                                                <select id="ordCategoria" class="form-control">
                                                    <?php foreach (CATEGORIAS_ORDEN as $c => $txt): ?><option value="<?= $c ?>"><?= $txt ?></option><?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6 form-group mb-1">
                                                <label>Examen o servicio <small class="text-muted">(busque en sus servicios o escriba)</small></label>
                                                <select id="ordServicio" class="form-control" style="width:100%">
                                                    <option value=""></option>
                                                    <?php
                                                    $stmtSrv = $pdo->prepare("SELECT codigo_cups, nombre_servicio FROM servicios WHERE clinica_id = ? AND estado = 1 ORDER BY nombre_servicio");
                                                    $stmtSrv->execute([$_SESSION['clinica']]);
                                                    foreach ($stmtSrv->fetchAll(PDO::FETCH_ASSOC) as $srv): ?>
                                                        <option value="<?= htmlspecialchars($srv['codigo_cups'] . '|' . $srv['nombre_servicio']) ?>"><?= htmlspecialchars($srv['codigo_cups'] . ' - ' . $srv['nombre_servicio']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-1 form-group mb-1">
                                                <label>Cant.</label>
                                                <input type="number" id="ordCantidad" class="form-control" min="1" max="99" value="1">
                                            </div>
                                            <div class="col-md-2 form-group mb-1">
                                                <button type="button" id="btnAgregarOrden" class="btn btn-info btn-block"><i class="fas fa-plus-circle"></i> Agregar</button>
                                            </div>
                                        </div>
                                        <table class="table table-sm table-bordered">
                                            <thead class="bg-gray-light"><tr><th style="width:18%">Tipo</th><th style="width:110px">CUPS</th><th>Descripción</th><th style="width:70px">Cant.</th><th>Observación</th><th style="width:45px"></th></tr></thead>
                                            <tbody id="cuerpoOrdenes"><tr class="fila-vacia"><td colspan="6" class="text-center text-muted">Sin órdenes en esta atención.</td></tr></tbody>
                                        </table>
                                        <small class="text-muted">Se imprime una orden por cada tipo (laboratorio, imágenes, procedimientos, otros).</small>
                                    </div>
                                </div>

                                <div class="card card-outline card-warning shadow-sm">
                                    <div class="card-header">
                                        <div class="custom-control custom-switch">
                                            <input type="checkbox" class="custom-control-input" id="chkRemitir" name="remitir" value="1">
                                            <label class="custom-control-label font-weight-bold" for="chkRemitir"><i class="fas fa-share-square text-warning"></i> Remitir al paciente a otro servicio o especialidad</label>
                                        </div>
                                    </div>
                                    <div class="card-body" id="bloqueRemision" hidden>
                                        <div class="form-row">
                                            <div class="col-md-8 form-group">
                                                <label>Servicio o especialidad de destino *</label>
                                                <input type="text" name="remision_destino" class="form-control" maxlength="150" placeholder="Ej: MEDICINA INTERNA, ORTOPEDIA, URGENCIAS, ENDODONCIA">
                                            </div>
                                            <div class="col-md-4 form-group">
                                                <label>Prioridad</label>
                                                <select name="remision_prioridad" class="form-control"><option value="NO PRIORITARIA">No prioritaria</option><option value="PRIORITARIA">Prioritaria</option></select>
                                            </div>
                                            <div class="col-md-12 form-group">
                                                <label>Motivo de la remisión *</label>
                                                <textarea name="remision_motivo" class="form-control" rows="2" placeholder="Qué se solicita al servicio de destino y por qué"></textarea>
                                            </div>
                                            <div class="col-md-12 form-group mb-0">
                                                <label>Observaciones</label>
                                                <textarea name="remision_observaciones" class="form-control" rows="2"></textarea>
                                            </div>
                                        </div>
                                        <small class="text-muted">La remisión impresa incluye el resumen de esta atención: motivo, enfermedad actual, signos vitales, examen físico, diagnósticos y manejo.</small>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($ver_anexos): ?>
                            <div class="tab-pane fade" id="tab-anexos" role="tabpanel">
                                <div class="bg-light p-3 rounded mb-4 border">
                                    <div class="row">
                                        <div class="col-md-4 form-group">
                                            <label for="tipo_archivo">Tipo de Documento</label>
                                            <select id="tipo_archivo" class="form-control text-uppercase">
                                                <option value="Laboratorio">Laboratorio Clínico</option>
                                                <option value="Imagenologia">Imagenología (Rx, Tac, Eco)</option>
                                                <option value="Odontologia">Registro Odontológico</option>
                                                <option value="Otros" selected>Otros Documentos / Historia Vieja</option>
                                            </select>
                                        </div>
                                        <div class="col-md-5 form-group">
                                            <label for="nombre_personalizado">Nombre o Descripción del Examen</label>
                                            <input type="text" id="nombre_personalizado" class="form-control" placeholder="Ej: Hemograma completo, Radiografía de Tórax">
                                        </div>
                                        <div class="col-md-3 form-group">
                                            <label for="archivo_adjunto">Seleccionar Archivo</label>
                                            <div class="custom-file">
                                                <input type="file" id="archivo_adjunto" class="custom-file-input" accept=".pdf,.jpg,.jpeg,.png">
                                                <label class="custom-file-label" for="archivo_adjunto" data-browse="Buscar">Elegir...</label>
                                            </div>
                                            <small class="text-muted">Formatos: PDF, JPG, PNG. Máx: 5MB</small>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <button type="button" id="btnSubirArchivo" class="btn btn-primary shadow-sm bg-indigo border-0">
                                            <i class="fas fa-cloud-upload-alt"></i> Adjuntar Documento
                                        </button>
                                    </div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table table-bordered table-striped table-hover m-0">
                                        <thead class="bg-dark text-white">
                                            <tr>
                                                <th>Fecha Registro</th>
                                                <th>Tipo</th>
                                                <th>Descripción del Documento</th>
                                                <th>Registrado Por</th>
                                                <th style="width: 120px;" class="text-center">Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody id="cuerpoAdjuntos"></tbody>
                                    </table>
                                </div>
                            </div>

                            <?php endif; ?>

                            <?php if ($es_odontologo):
                                // Se parte del odontograma de la última atención del paciente que lo tenga
                                $stmtOdAnt = $pdo->prepare("SELECT o.numero_diente, o.cara_diente, o.estado_diente, h.fecha_registro
                                                            FROM historias_odontogramas o JOIN historias_clinicas h ON h.id = o.historia_clinica_id
                                                            WHERE o.historia_clinica_id = (SELECT MAX(h2.id) FROM historias_clinicas h2
                                                                JOIN historias_odontogramas o2 ON o2.historia_clinica_id = h2.id WHERE h2.paciente_id = ?)");
                                $stmtOdAnt->execute([$datos['paciente_id']]);
                                $odAnterior = $stmtOdAnt->fetchAll(PDO::FETCH_ASSOC);
                                $odEstado = estadoOdontograma($odAnterior, denticionPorEdad($edad));
                                $odInicial = [['diente' => 0, 'cara' => 'denticion', 'estado' => $odEstado['denticion']]];
                                foreach ($odEstado['dientes'] as $d => $e) { $odInicial[] = ['diente' => $d, 'cara' => 'diente', 'estado' => $e]; }
                                foreach ($odEstado['caras'] as $d => $cs) { foreach ($cs as $c => $e) { $odInicial[] = ['diente' => $d, 'cara' => $c, 'estado' => $e]; } }
                            ?>
                            <div class="tab-pane fade" id="tab-odontograma" role="tabpanel">
                                <?php if ($odAnterior): ?>
                                <div class="alert alert-light border small py-2"><i class="fas fa-history text-info mr-1"></i>
                                    Se cargó el odontograma de la atención del <strong><?= date('d/m/Y', strtotime($odAnterior[0]['fecha_registro'])) ?></strong>. Actualícelo con los hallazgos de hoy.</div>
                                <?php endif; ?>

                                <div class="d-flex flex-wrap align-items-center mb-2" style="gap:10px">
                                    <strong class="small text-muted">DENTICIÓN:</strong>
                                    <div class="btn-group btn-group-sm btn-group-toggle" id="od-denticion">
                                        <?php foreach (['permanente' => 'Permanente', 'temporal' => 'Temporal', 'mixta' => 'Mixta'] as $v => $t): ?>
                                        <button type="button" class="btn btn-outline-secondary<?= $odEstado['denticion'] === $v ? ' active' : '' ?>" data-denticion="<?= $v ?>"><?= $t ?></button>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-danger ml-auto" id="od-limpiar"><i class="fas fa-eraser"></i> Limpiar todo</button>
                                </div>

                                <div class="card card-outline card-warning mb-3 shadow-sm">
                                    <div class="card-body p-2">
                                        <div class="small font-weight-bold text-secondary mb-1">1. Elija la convención · 2. Haga clic en la cara del diente (o en cualquier parte del diente para los símbolos del diente completo)</div>
                                        <div class="d-flex flex-wrap" id="od-paleta" style="gap:4px">
                                            <label class="btn btn-sm btn-outline-secondary mb-0 d-inline-flex align-items-center od-opcion" style="gap:4px">
                                                <input type="radio" name="dental_status" value="borrar" class="d-none"><i class="fas fa-eraser"></i> Borrar
                                            </label>
                                            <?php foreach (ODONTOGRAMA_ESTADOS as $codigo => $e): ?>
                                            <label class="btn btn-sm btn-outline-secondary mb-0 d-inline-flex align-items-center od-opcion<?= $codigo === 'caries' ? ' active' : '' ?>" style="gap:4px" title="<?= $e['tipo'] === 'cara' ? 'Se marca por cara' : 'Se marca en el diente completo' ?>">
                                                <input type="radio" name="dental_status" value="<?= $codigo ?>" class="d-none"<?= $codigo === 'caries' ? ' checked' : '' ?>><?= muestraEstadoSvg($codigo) ?> <?= htmlspecialchars($e['nombre']) ?>
                                            </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="border rounded bg-white p-2 shadow-sm text-center" id="od-editor" style="overflow-x:auto">
                                    <?= odontogramaSvg($odEstado, true) ?>
                                </div>
                                <div class="small text-muted mt-1"><span class="text-danger font-weight-bold">Rojo</span>: lesión o tratamiento por hacer · <span class="text-primary font-weight-bold">Azul</span>: tratamiento realizado. La cara superior es vestibular en la arcada superior y lingual en la inferior; mesial va hacia la línea media.</div>

                                <div class="table-responsive mt-3" id="od-indices"><?= indicesOdontogramaHtml(indicesOdontograma($odEstado)) ?></div>
                                <script>window.ODONTOGRAMA = { estados: <?= json_encode(ODONTOGRAMA_ESTADOS, JSON_UNESCAPED_UNICODE) ?>, filas: <?= json_encode(ODONTOGRAMA_FILAS) ?>, inicial: <?= json_encode($odInicial) ?> };</script>
                                <div class="form-group mt-4">
                                    <label><i class="fas fa-notes-medical"></i> Hallazgos Clínicos y Plan Odontológico General</label>
                                    <textarea name="observaciones_odontograma" class="form-control" rows="3" placeholder="Ej: Se observa caries penetrante en pieza 16 que requiere endodoncia. Profilaxis requerida..."></textarea>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if ($es_optometra): ?>
                            <div class="tab-pane fade" id="tab-vision" role="tabpanel">
                                <div class="alert alert-info shadow-sm mb-4">
                                    <h5><i class="icon fas fa-eye"></i> Historial y Examen de Visión</h5>
                                    Registre los parámetros de Agudeza Visual, Refracción y Examen Físico Ocular obtenidos en la consulta.
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="card card-outline card-info shadow-sm">
                                            <div class="card-header"><h3 class="card-title font-weight-bold">Agudeza Visual (AV)</h3></div>
                                            <div class="card-body">
                                                <div class="row">
                                                    <div class="col-6 form-group">
                                                        <label>AV Lejos (Ojo Derecho)</label>
                                                        <input type="text" class="form-control" name="av_lejos_od" placeholder="Ej: 20/20">
                                                    </div>
                                                    <div class="col-6 form-group">
                                                        <label>AV Lejos (Ojo Izquierdo)</label>
                                                        <input type="text" class="form-control" name="av_lejos_oi" placeholder="Ej: 20/30">
                                                    </div>
                                                    <div class="col-6 form-group">
                                                        <label>AV Cerca (Ojo Derecho)</label>
                                                        <input type="text" class="form-control" name="av_cerca_od" placeholder="Ej: 0.50 M">
                                                    </div>
                                                    <div class="col-6 form-group">
                                                        <label>AV Cerca (Ojo Izquierdo)</label>
                                                        <input type="text" class="form-control" name="av_cerca_oi" placeholder="Ej: 0.50 M">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="card card-outline card-info shadow-sm">
                                            <div class="card-header"><h3 class="card-title font-weight-bold">Presión Intraocular (PIO)</h3></div>
                                            <div class="card-body">
                                                <div class="row">
                                                    <div class="col-6 form-group">
                                                        <label>PIO Ojo Derecho (OD)</label>
                                                        <input type="text" class="form-control" name="presion_intraocular_od" placeholder="Ej: 15 mmHg">
                                                    </div>
                                                    <div class="col-6 form-group">
                                                        <label>PIO Ojo Izquierdo (OI)</label>
                                                        <input type="text" class="form-control" name="presion_intraocular_oi" placeholder="Ej: 16 mmHg">
                                                    </div>
                                                </div>
                                                <p class="text-muted small pt-2">Registre la presión calculada mediante tonometría.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="card card-outline card-primary shadow-sm mt-3">
                                    <div class="card-header"><h3 class="card-title font-weight-bold"><i class="fas fa-glasses"></i> Diagnóstico de Refracción</h3></div>
                                    <div class="card-body">
                                        <div class="table-responsive">
                                            <table class="table table-bordered table-striped text-center minimal">
                                                <thead>
                                                    <tr class="bg-light">
                                                        <th>Ojo</th>
                                                        <th>Esfera (Esf)</th>
                                                        <th>Cilindro (Cil)</th>
                                                        <th>Eje</th>
                                                        <th>Adición (Add)</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td class="font-weight-bold align-middle text-primary">OD (Derecho)</td>
                                                        <td><input type="text" class="form-control text-center" name="ref_esfera_od" placeholder="-1.50"></td>
                                                        <td><input type="text" class="form-control text-center" name="ref_cilindro_od" placeholder="-0.75"></td>
                                                        <td><input type="text" class="form-control text-center" name="ref_eje_od" placeholder="180°"></td>
                                                        <td><input type="text" class="form-control text-center" name="ref_adicion_od" placeholder="+2.00"></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="font-weight-bold align-middle text-info">OI (Izquierdo)</td>
                                                        <td><input type="text" class="form-control text-center" name="ref_esfera_oi" placeholder="-1.25"></td>
                                                        <td><input type="text" class="form-control text-center" name="ref_cilindro_oi" placeholder="-1.00"></td>
                                                        <td><input type="text" class="form-control text-center" name="ref_eje_oi" placeholder="15°"></td>
                                                        <td><input type="text" class="form-control text-center" name="ref_adicion_oi" placeholder="+2.00"></td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mt-3">
                                    <div class="col-md-6 form-group">
                                        <label><i class="fas fa-microscope text-secondary"></i> Examen con Lámpara de Hendidura</label>
                                        <textarea class="form-control" name="examen_lente_hendidura" rows="3" placeholder="Evaluación del segmento anterior (córnea, iris, cristalino)..."></textarea>
                                    </div>
                                    <div class="col-md-6 form-group">
                                        <label><i class="fas fa-eye-dropper text-secondary"></i> Examen de Fondo de Ojo</label>
                                        <textarea class="form-control" name="examen_fondo_ojo" rows="3" placeholder="Evaluación de retina, papila óptica, mácula y vasos retinales..."></textarea>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>

                    <div class="card-footer text-right">
                        <button type="submit" class="btn btn-success btn-lg shadow-sm">
                            <i class="fas fa-save"></i> Guardar y Finalizar Atención
                        </button>
                    </div>
                </div>
            </form>

        </div>
    </section>
</div>

<?php include 'layout/footer.php'; ?>