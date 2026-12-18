<?php
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('medico.panel');
require_once 'config/db.php';
if (!esRolMedico($_SESSION['rol'] ?? 0)) {
    header('Location: index.php');
    exit();
}

$stmt = $pdo->prepare('SELECT u.id, u.nombre, u.usuario, u.email, u.estado, p.tipo_documento, p.documento_identidad, p.telefono
                       FROM usuarios_clinicas u LEFT JOIN perfiles_usuarios p ON p.usuario_id = u.id
                       WHERE u.medico_asistido_id = ? AND u.clinica_id = ? ORDER BY u.estado DESC, u.nombre');
$stmt->execute([$_SESSION['id'], $_SESSION['clinica']]);
$asistentes = $stmt->fetchAll();
$hayActivo = $asistentes && intval($asistentes[0]['estado']) === 1;
$cupo = cupoClinica($pdo, 'usuarios');
$puedeAgregar = !$hayActivo && !cupoLleno($cupo);
$sedes = implode(', ', array_column(obtenerSedesUsuario($pdo), 'nombre_centro'));

include 'layout/header.php';
include 'layout/nav.php';
include 'layout/sidebar.php';
?>
<div class="content-wrapper" id="paginaMiAsistente">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-5"><h1><i class="fas fa-user-nurse text-info"></i> Mi asistente</h1></div>
                <div class="col-sm-7 text-sm-right">
                    <?php if ($asistentes && moduloActivo('caja')): ?><a href="caja.php" class="btn btn-outline-secondary"><i class="fas fa-cash-register"></i> Sus arqueos de caja</a><?php endif; ?>
                    <?php if (!$hayActivo): ?>
                        <?= htmlCupo($cupo, 'usuarios') ?>
                        <button class="btn btn-success" id="btnNuevoAsistente" <?= $puedeAgregar ? '' : 'disabled' ?>><i class="fas fa-plus"></i> Crear asistente</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="callout callout-info">
                <p class="mb-1">Su asistente agenda, recibe y cobra <strong>solo sus citas</strong>. No ve las de otros médicos, ni historias clínicas, ni fórmulas.</p>
                <p class="mb-0 text-muted small">Trabaja en sus mismas sedes (<?= htmlspecialchars($sedes) ?>) y cuenta como un usuario en el límite de la clínica.</p>
            </div>
            <?php if (!$asistentes): ?>
                <div class="card"><div class="card-body text-center text-muted py-5">Todavía no tiene asistente.</div></div>
            <?php endif; ?>
            <?php foreach ($asistentes as $a): $activo = intval($a['estado']) === 1; ?>
                <div class="card card-outline <?= $activo ? 'card-success' : 'card-secondary' ?>">
                    <div class="card-body"><div class="d-flex flex-wrap align-items-center justify-content-between">
                        <div>
                            <h5 class="mb-1"><?= htmlspecialchars($a['nombre']) ?>
                                <span class="badge badge-<?= $activo ? 'success' : 'secondary' ?>"><?= $activo ? 'Activo' : 'Inactivo' ?></span></h5>
                            <div class="text-muted">Usuario: <?= htmlspecialchars($a['usuario']) ?> · <?= htmlspecialchars($a['email'] ?? '') ?><?= $a['telefono'] ? ' · ' . htmlspecialchars($a['telefono']) : '' ?></div>
                        </div>
                        <div class="mt-2 mt-md-0">
                            <?php if ($activo): ?>
                                <button class="btn btn-warning btnEditarAsistente" data-asistente="<?= htmlspecialchars(json_encode($a, JSON_UNESCAPED_UNICODE)) ?>"><i class="fas fa-edit"></i> Editar o cambiar contraseña</button>
                                <button class="btn btn-outline-danger btnEstadoAsistente" data-action="desactivar" data-id="<?= $a['id'] ?>" data-nombre="<?= htmlspecialchars($a['nombre']) ?>"><i class="fas fa-user-slash"></i> Desactivar</button>
                            <?php else: ?>
                                <button class="btn btn-outline-success btnEstadoAsistente" <?= $puedeAgregar ? '' : 'disabled' ?> data-action="reactivar" data-id="<?= $a['id'] ?>" data-nombre="<?= htmlspecialchars($a['nombre']) ?>"><i class="fas fa-user-check"></i> Reactivar</button>
                            <?php endif; ?>
                        </div>
                    </div></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<div class="modal fade" id="modalAsistente" tabindex="-1" role="dialog" aria-labelledby="tituloAsistente" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="formAsistente" autocomplete="off">
            <div class="modal-header">
                <h5 class="modal-title" id="tituloAsistente">Crear asistente</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="guardar">
                <input type="hidden" name="id" id="asiId">
                <div class="form-group">
                    <label for="asiNombre">Nombre completo *</label>
                    <input type="text" class="form-control" name="nombre" id="asiNombre" maxlength="150" required>
                </div>
                <div class="form-row">
                    <div class="form-group col-4">
                        <label for="asiTipoDoc">Tipo doc. *</label>
                        <select class="form-control" name="tipo_doc" id="asiTipoDoc"><option value="CC">C.C.</option><option value="CE">C.E.</option><option value="Pasaporte">Pasaporte</option></select>
                    </div>
                    <div class="form-group col-8">
                        <label for="asiDocumento">Documento *</label>
                        <input type="text" class="form-control" name="documento" id="asiDocumento" maxlength="20" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-sm-7">
                        <label for="asiEmail">Correo *</label>
                        <input type="email" class="form-control" name="email" id="asiEmail" maxlength="100" required>
                    </div>
                    <div class="form-group col-sm-5">
                        <label for="asiTelefono">Teléfono</label>
                        <input type="text" class="form-control" name="telefono" id="asiTelefono" maxlength="20">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-sm-6">
                        <label for="asiUsuario">Usuario para entrar *</label>
                        <input type="text" class="form-control" name="usuario" id="asiUsuario" maxlength="50" autocomplete="off" required>
                    </div>
                    <div class="form-group col-sm-6">
                        <label for="asiPassword">Contraseña <span id="asiPasswordReq">*</span></label>
                        <input type="password" class="form-control" name="password" id="asiPassword" minlength="8" autocomplete="new-password">
                        <small class="text-muted" id="asiPasswordNota">Mínimo 8 caracteres.</small>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success">Guardar</button>
            </div>
        </form>
    </div>
</div>

<?php include 'layout/footer.php'; ?>
<script src="<?= versionArchivo('dist/js/mi_asistente.js') ?>"></script>
