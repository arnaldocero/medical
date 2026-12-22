<?php
/**
 * Modal de registro rápido de paciente (caja Particular y Agenda). Requiere $pdo y la sesión.
 * Al registrar dispara en document el evento 'pacienteRegistrado' con {id, text, eps} (dist/js/paciente_rapido.js).
 * $npCentroCampo: selector jQuery del campo de sede de la pantalla (opcional, para cuando se trabaja en "todas las sedes").
 */
require_once __DIR__ . '/../config/pacientes.php';
$npModo = modoFacturacion();
$npEps = epsActivasClinica($pdo, (int) $_SESSION['clinica']);
?>
<div class="modal fade" id="modalNuevoPaciente" tabindex="-1" role="dialog" aria-hidden="true" data-centro-campo="<?= htmlspecialchars($npCentroCampo ?? '') ?>">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <form id="formNuevoPaciente" autocomplete="off">
                <div class="modal-header bg-success">
                    <h5 class="modal-title"><i class="fas fa-user-plus"></i> Paciente nuevo</h5>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="npTipoDoc">Tipo de documento *</label>
                            <select name="tipo_documento" id="npTipoDoc" class="form-control"><?= opcionesCatalogoRips($pdo, 'TipoIdPISIS', 'CC') ?></select>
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
                            <select name="municipio_residencia" id="npMunicipio" class="form-control" style="width:100%;" required><?= opcionesMunicipiosRips($pdo) ?></select>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="npZona">Zona *</label>
                            <select name="zona_residencia" id="npZona" class="form-control"><?= opcionesCatalogoRips($pdo, 'ZonaVersion2', '02', false) ?></select>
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
                    <div class="form-row border-top pt-2">
                        <div class="form-group col-md-6">
                            <label for="npEps">EPS <?= $npModo === 'eps' ? '*' : '<small class="text-muted">(opcional)</small>' ?></label>
                            <select name="eps_id" id="npEps" class="form-control" style="width:100%;" <?= $npModo === 'eps' ? 'required' : '' ?>>
                                <option value=""><?= $npModo === 'eps' ? 'Seleccione la EPS...' : 'Sin EPS (particular)' ?></option>
                                <?php foreach ($npEps as $id => $nombreEps): ?><option value="<?= (int) $id ?>"><?= htmlspecialchars($nombreEps) ?></option><?php endforeach; ?>
                            </select>
                            <?php if (!$npEps): ?><small class="text-muted">No hay EPS creadas: el administrador las registra en Área Financiera → Gestión EPS.</small><?php endif; ?>
                        </div>
                        <div class="form-group col-md-6" id="npBloqueRegimen" <?= $npModo === 'eps' ? '' : 'hidden' ?>>
                            <label for="npRegimen">Régimen (tipo de usuario) *</label>
                            <select name="tipo_usuario" id="npRegimen" class="form-control">
                                <option value="">Seleccione...</option>
                                <?php foreach (catalogoRips($pdo, 'RIPSTipoUsuarioVersion2') as $cod => $nom): if ($cod === '12') continue; ?>
                                    <option value="<?= htmlspecialchars($cod) ?>"><?= htmlspecialchars($nom) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <small class="text-muted">
                        <?= $npModo === 'eps' ? '' : 'Si el paciente tiene EPS puede registrarla aunque se le cobre como particular. ' ?>
                        No se le crea usuario ni contraseña. El resto de la ficha se completa luego en Gestión de pacientes.
                    </small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Registrar y seleccionar</button>
                </div>
            </form>
        </div>
    </div>
</div>
