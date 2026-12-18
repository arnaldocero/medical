<?php
/** Consentimientos informados: ?cita=ID abre uno nuevo con el paciente y el profesional de esa cita. */
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('consentimientos.gestionar');
require_once 'config/db.php';
require_once 'config/consentimientos.php';

$clinica = intval($_SESSION['clinica']);
$sede = sedeActual();
$puedePlantillas = tienePermiso('formatos.administrar') || esRolMedico($_SESSION['rol']);
$stmt = $pdo->prepare('SELECT id, nombre, estado, actualizada FROM consentimiento_plantillas WHERE clinica_id = ? ORDER BY estado DESC, nombre');
$stmt->execute([$clinica]);
$plantillas = $stmt->fetchAll(PDO::FETCH_ASSOC);
$medicos = [];
if ($sede) {
    $stmt = $pdo->prepare('SELECT u.id, u.nombre FROM usuarios_clinicas u INNER JOIN asignacion_centros a ON a.usuario_id = u.id AND a.centro_id = ?
                           WHERE u.clinica_id = ? AND u.estado = 1 AND u.rol_id IN (' . listaSqlRoles(ROLES_MEDICOS) . ') AND ' . sqlMedicoAsistido('u.id') . ' ORDER BY u.nombre');
    $stmt->execute([$sede, $clinica]);
    $medicos = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
$cita = null;
if (!empty($_GET['cita'])) {
    $stmt = $pdo->prepare("SELECT cm.id, cm.paciente_id, cm.medico_id, CONCAT(p.nombre, ' · ', pd.documento_identidad) AS paciente FROM citas_medicas cm INNER JOIN usuarios_clinicas p ON p.id = cm.paciente_id
                           INNER JOIN pacientes_datos pd ON pd.usuario_id = p.id WHERE cm.id = ? AND cm.clinica_id = ? AND " . sqlEnSedes('cm.centro_id') . ' AND ' . sqlMedicoAsistido('cm.medico_id'));
    $stmt->execute([intval($_GET['cita']), $clinica]);
    $cita = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>
<link rel="stylesheet" href="plugins/select2/css/select2.min.css">
<link rel="stylesheet" href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css">
<style>.lienzoFirma { display: block; width: 100%; height: 200px; background: #fff; border: 2px dashed #6c757d; border-radius: 6px; touch-action: none; cursor: crosshair; }</style>
<div class="content-wrapper" id="paginaConsentimientos" data-yo="<?= intval($_SESSION['id']) ?>">
    <section class="content-header">
        <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center">
            <h1><i class="fas fa-file-signature text-success"></i> Consentimientos informados</h1>
            <?php if ($sede): ?><button class="btn btn-success" id="btnNuevoCons"><i class="fas fa-plus"></i> Nuevo consentimiento</button><?php endif; ?>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <?php if (!$sede): ?><div class="alert alert-warning">Está en "Todas las sedes". Cambie a una sede (menú superior) para crear un consentimiento.</div><?php endif; ?>
            <div class="card card-success card-outline card-outline-tabs">
                <div class="card-header p-0 border-bottom-0">
                    <ul class="nav nav-tabs" role="tablist">
                        <li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#conLista" role="tab">Documentos</a></li>
                        <?php if ($puedePlantillas): ?><li class="nav-item"><a class="nav-link" data-toggle="tab" href="#conPlantillas" role="tab">Plantillas</a></li><?php endif; ?>
                    </ul>
                </div>
                <div class="card-body tab-content">
                    <div class="tab-pane active" id="conLista" role="tabpanel">
                        <form class="form-row align-items-end" id="formFiltroCons" autocomplete="off">
                            <div class="form-group col-sm-5"><label for="conTexto">Paciente, documento o título</label><input type="text" class="form-control" id="conTexto" name="texto" maxlength="60"></div>
                            <div class="form-group col-sm-3"><label for="conEstado">Estado</label><select class="form-control" id="conEstado" name="estado"><option value="">Todos</option>
                                <?php foreach (ESTADOS_CONSENTIMIENTO as $k => $e): ?><option value="<?= $k ?>"><?= $e[0] ?></option><?php endforeach; ?></select></div>
                            <div class="form-group col-auto"><button class="btn btn-primary"><i class="fas fa-search"></i> Buscar</button></div>
                        </form>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="thead-light"><tr><th>Documento</th><th>Paciente</th><th>Profesional</th><th>Estado</th><th></th></tr></thead>
                                <tbody id="conFilas"><tr><td colspan="5" class="text-center text-muted py-3">Cargando...</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                    <?php if ($puedePlantillas): ?>
                    <div class="tab-pane" id="conPlantillas" role="tabpanel">
                        <button class="btn btn-success mb-3" id="btnNuevaPlantilla"><i class="fas fa-plus"></i> Nueva plantilla</button>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="thead-light"><tr><th>Plantilla</th><th>Último cambio</th><th></th></tr></thead>
                                <tbody>
                                <?php if (!$plantillas): ?><tr><td colspan="3" class="text-center text-muted py-3">Todavía no hay plantillas. Cree una: puede partir de un modelo.</td></tr><?php endif; ?>
                                <?php foreach ($plantillas as $p): ?>
                                    <tr class="<?= $p['estado'] ? '' : 'text-muted' ?>"><td><?= htmlspecialchars($p['nombre']) ?><?= $p['estado'] ? '' : ' (inactiva)' ?></td><td><?= date('d/m/Y', strtotime($p['actualizada'])) ?></td>
                                        <td class="text-right"><button class="btn btn-xs btn-outline-primary con-editar-pl" data-id="<?= $p['id'] ?>">Editar</button>
                                            <button class="btn btn-xs btn-outline-secondary con-estado-pl" data-id="<?= $p['id'] ?>"><?= $p['estado'] ? 'Desactivar' : 'Activar' ?></button></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="modalCons" role="dialog" aria-labelledby="tituloCons" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><form class="modal-content no-mayusculas" id="formCons" autocomplete="off" style="max-height: calc(100vh - 3.5rem);">
        <div class="modal-header"><h5 class="modal-title" id="tituloCons">Nuevo consentimiento</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <input type="hidden" name="cita_id" id="cnCita">
            <div class="form-row">
                <div class="form-group col-md-5"><label for="cnPaciente">Paciente</label><select class="form-control" id="cnPaciente" name="paciente_id" style="width: 100%;" required></select></div>
                <div class="form-group col-md-3"><label for="cnMedico">Profesional</label><select class="form-control" id="cnMedico" name="medico_id" required>
                    <?php if (count($medicos) !== 1): ?><option value="">Seleccione...</option><?php endif; ?>
                    <?php foreach ($medicos as $m): ?><option value="<?= $m['id'] ?>" <?= intval($m['id']) === intval($_SESSION['id']) ? 'selected' : '' ?>><?= htmlspecialchars($m['nombre']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group col-md-4"><label for="cnPlantilla">Plantilla</label><select class="form-control" id="cnPlantilla" required><option value="">Seleccione...</option>
                    <?php foreach ($plantillas as $p): if ($p['estado']): ?><option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['nombre']) ?></option><?php endif; endforeach; ?></select></div>
            </div>
            <?php if (!array_filter($plantillas, fn($p) => $p['estado'])): ?><div class="alert alert-info">Primero cree una plantilla en la pestaña Plantillas<?= $puedePlantillas ? '' : '. La crea el administrador o un médico' ?>.</div><?php endif; ?>
            <div id="cnTexto" hidden>
                <div class="form-group"><label for="cnTitulo">Título</label><input type="text" class="form-control" id="cnTitulo" name="titulo" maxlength="200" required></div>
                <div class="form-group mb-0"><label for="cnContenido">Texto que va a firmar el paciente</label>
                    <textarea class="form-control" id="cnContenido" name="contenido" rows="16" required></textarea>
                    <small class="form-text text-muted">Complete lo que está entre corchetes y ajuste lo propio de este paciente. Las líneas que empiezan con # son títulos.</small></div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-success">Guardar y continuar</button></div>
    </form></div>
</div>

<div class="modal fade" id="modalConsEnvio" tabindex="-1" role="dialog" aria-labelledby="tituloConsEnvio" aria-hidden="true">
    <div class="modal-dialog" role="document"><div class="modal-content no-mayusculas">
        <div class="modal-header"><h5 class="modal-title" id="tituloConsEnvio">Enviar enlace para firmar</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <p class="text-muted" id="ceAyuda"></p>
            <form id="formConsWhatsapp" class="form-group" autocomplete="off"><label for="ceTelefono">Celular con WhatsApp</label>
                <div class="input-group"><input type="tel" class="form-control" id="ceTelefono" maxlength="30" required><div class="input-group-append"><button class="btn btn-success"><i class="fab fa-whatsapp"></i> Abrir WhatsApp</button></div></div>
                <small class="form-text text-muted">Se abre con el mensaje escrito. Usted solo lo envía.</small></form>
            <form id="formConsCorreo" class="form-group" autocomplete="off"><label for="ceCorreo">Correo</label>
                <div class="input-group"><input type="email" class="form-control" id="ceCorreo" maxlength="150" required><div class="input-group-append"><button class="btn btn-primary"><i class="fas fa-envelope"></i> Enviar correo</button></div></div></form>
            <div class="form-group mb-0"><label for="ceUrl">Enlace</label>
                <div class="input-group"><input type="text" class="form-control" id="ceUrl" readonly><div class="input-group-append"><button type="button" class="btn btn-outline-secondary" id="ceCopiar">Copiar</button></div></div></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button></div>
    </div></div>
</div>

<div class="modal fade" id="modalConsFirma" tabindex="-1" role="dialog" aria-labelledby="tituloConsFirma" aria-hidden="true">
    <div class="modal-dialog" role="document"><form class="modal-content" id="formConsFirma">
        <div class="modal-header"><h5 class="modal-title" id="tituloConsFirma">Firmar como profesional</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <p>Declara que informó al paciente sobre el procedimiento, sus riesgos y sus alternativas, y que respondió sus preguntas.</p>
            <canvas class="lienzoFirma" id="cfLienzo" aria-label="Recuadro para firmar"></canvas>
            <button type="button" class="btn btn-link px-0" id="cfBorrar">Borrar y firmar de nuevo</button>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-success" id="cfAnterior">Usar mi firma anterior</button><button class="btn btn-success">Firmar</button></div>
    </form></div>
</div>

<?php if ($puedePlantillas): ?>
<div class="modal fade" id="modalConsPlantilla" tabindex="-1" role="dialog" aria-labelledby="tituloConsPl" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><form class="modal-content no-mayusculas" id="formConsPlantilla" autocomplete="off" style="max-height: calc(100vh - 3.5rem);">
        <div class="modal-header"><h5 class="modal-title" id="tituloConsPl">Plantilla</h5><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
        <div class="modal-body">
            <input type="hidden" name="id">
            <div class="form-row">
                <div class="form-group col-md-8"><label for="cpNombre">Nombre del procedimiento</label><input type="text" class="form-control" id="cpNombre" name="nombre" maxlength="150" required></div>
                <div class="form-group col-md-4" id="cpModeloBloque"><label for="cpModelo">Partir de un modelo</label><select class="form-control" id="cpModelo"><option value="">Ninguno</option>
                    <?php foreach (array_keys(MODELOS_CONSENTIMIENTO) as $n): ?><option><?= htmlspecialchars($n) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="form-group mb-1"><label for="cpContenido">Texto</label><textarea class="form-control" id="cpContenido" name="contenido" rows="18" required></textarea></div>
            <small class="text-muted d-block">Se llenan solos: <?php foreach (VARIABLES_CONSENTIMIENTO as $k => $n): ?><button type="button" class="btn btn-xs btn-light border mb-1 cp-variable" data-v="<?= $k ?>"><?= $n ?></button> <?php endforeach; ?></small>
            <small class="text-muted d-block">Empiece una línea con # para un título. Deje [ESCRIBA ...] donde el profesional deba completar algo en cada paciente: no se puede firmar sin completarlo.</small>
            <div class="alert alert-warning mt-2 mb-0">Los modelos son una guía. El profesional responsable debe revisar y completar los riesgos de cada procedimiento.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button><button class="btn btn-success">Guardar</button></div>
    </form></div>
</div>
<?php endif; ?>

<script>
window.CONSENTIMIENTOS = <?= json_encode(['estados' => ESTADOS_CONSENTIMIENTO, 'modelos' => $puedePlantillas ? MODELOS_CONSENTIMIENTO : [], 'cita' => $sede ? $cita : null], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<?php include 'layout/footer.php'; ?>
