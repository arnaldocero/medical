<?php 
session_start();
// Seguridad: sesión activa (o "Recordarme") + permiso de la pantalla
require_once 'config/auth.php';
protegerPagina('infraestructura.centros');
if (!isset($_SESSION['id'])) { header("Location: login.php"); exit(); }

include 'layout/header.php'; 
include 'layout/nav.php'; 
include 'layout/sidebar.php'; 
require_once 'config/db.php';
require_once 'config/clinica.php';
$logo = logoClinica((int) $_SESSION['clinica']);

// --- CORRECCIÓN AQUÍ: Filtrar por la clínica del usuario de la sesión ---
$stmt = $pdo->prepare("SELECT * FROM centros_medicos WHERE clinica_id = ? ORDER BY id DESC");
$stmt->execute([$_SESSION['clinica']]);
$centros = $stmt->fetchAll();
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6"><h1>Centros de Atención</h1></div>
                <div class="col-sm-6 text-right">
                    <button class="btn btn-primary" data-toggle="modal" data-target="#modalCentro">
                        <i class="fas fa-hospital"></i> Nuevo Centro
                    </button>
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="card card-outline card-info">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-image"></i> Logo de la clínica</h3></div>
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-4 text-center">
                        <div id="logoVista" class="border rounded p-2 bg-white d-flex align-items-center justify-content-center" style="height:110px">
                            <?php if ($logo): ?><img src="<?= htmlspecialchars($logo) ?>" alt="Logo" style="max-height:95px;max-width:100%">
                            <?php else: ?><span class="text-muted small">Sin logo: los impresos muestran el nombre de la clínica</span><?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <p class="small text-muted mb-2">Sale en el encabezado de la historia clínica y de la factura. Imagen PNG o JPG de máximo 2 MB; se recomienda horizontal, de unos 600 × 200 px y con fondo blanco o transparente.</p>
                        <div class="input-group">
                            <div class="custom-file">
                                <input type="file" class="custom-file-input" id="logoArchivo" accept="image/png,image/jpeg">
                                <label class="custom-file-label" for="logoArchivo" data-browse="Buscar">Seleccione la imagen…</label>
                            </div>
                            <div class="input-group-append">
                                <button class="btn btn-info" id="btnSubirLogo"><i class="fas fa-upload"></i> Subir logo</button>
                                <button class="btn btn-outline-danger" id="btnQuitarLogo" <?= $logo ? '' : 'style="display:none"' ?>><i class="fas fa-trash"></i> Quitar</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <table id="tablaCentros" class="table table-bordered table-striped">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>NIT</th>
                            <th>Ciudad</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($centros as $c): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['nombre_centro']) ?></td>
                            <td><?= htmlspecialchars($c['nit']) ?>
                                <?php if (empty($c['codigo_habilitacion'])): ?>
                                    <small class="d-block text-danger"><i class="fas fa-exclamation-circle"></i> Sin código REPS</small>
                                <?php else: ?>
                                    <small class="d-block text-muted">REPS <?= htmlspecialchars($c['codigo_habilitacion']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($c['ciudad']) ?></td>
                            <td>
                                <?= $c['estado'] == 1 
                                    ? '<span class="badge badge-success">Activo</span>' 
                                    : '<span class="badge badge-danger">Inactivo</span>' ?>
                            </td>
                            <td>
                                <button class="btn btn-warning btn-sm btnEditarCentro" 
                                    data-id="<?= $c['id'] ?>" 
                                    data-nombre="<?= $c['nombre_centro'] ?>"
                                    data-nit="<?= $c['nit'] ?>"
                                    data-reps="<?= htmlspecialchars($c['codigo_habilitacion'] ?? '') ?>"
                                    data-ciudad="<?= $c['ciudad'] ?>"
                                    data-direccion="<?= $c['direccion'] ?>"
                                    data-email="<?= $c['email'] ?>"
                                    data-tel="<?= $c['telefono'] ?>">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn btn-danger btn-sm btnEliminarCentro" 
    data-id="<?= $c['id'] ?>" 
    data-nombre="<?= $c['nombre_centro'] ?>">
    <i class="fas fa-trash"></i>
</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<div class="modal fade" id="modalCentro">
    <div class="modal-dialog modal-lg">
        <form id="formCentro">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h4 class="modal-title">Registrar Centro Médico</h4>
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="idCentro" name="idCentro">
                    
                    <div class="row">
                        <div class="col-md-8">
                            <div class="form-group">
                                <label>Nombre del Centro</label>
                                <input type="text" name="nombre_centro" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>NIT</label>
                                <input type="text" name="nit" class="form-control" required placeholder="Ej: 900123456-7">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Código de habilitación REPS</label>
                                <input type="text" name="codigo_habilitacion" class="form-control" maxlength="12" pattern="\d{12}" inputmode="numeric" placeholder="12 dígitos">
                                <small class="text-muted">Código del prestador en el REPS (10 dígitos + 2 de la sede). Lo exige el RIPS.</small>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Email de Contacto</label>
                                <input type="email" name="email" class="form-control">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label>Teléfono</label>
                                <input type="text" name="telefono" class="form-control">
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Ciudad</label>
                                <input type="text" name="ciudad" class="form-control">
                            </div>
                        </div>
                        <div class="col-md-8">
                            <div class="form-group">
                                <label>Dirección</label>
                                <input type="text" name="direccion" class="form-control">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar Registro</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include 'layout/footer.php'; ?>

<script>
$(function () {
    // Logo de la clínica
    $('#logoArchivo').on('change', function () {
        $(this).next('.custom-file-label').text(this.files[0] ? this.files[0].name : 'Seleccione la imagen…');
    });
    function pintarLogo(r) {
        $('#logoVista').html(r.logo ? $('<img>', { src: r.logo, alt: 'Logo', style: 'max-height:95px;max-width:100%' })
            : '<span class="text-muted small">Sin logo: los impresos muestran el nombre de la clínica</span>');
        $('#btnQuitarLogo').toggle(!!r.logo);
    }
    function enviarLogo(datos) {
        $.ajax({ url: 'ajax/logo_clinica.php', type: 'POST', data: datos, processData: false, contentType: false, dataType: 'json' })
            .done(function (r) {
                if (r.status === 'success') { pintarLogo(r); $('#logoArchivo').val('').trigger('change'); }
                Swal.fire(r.status === 'success' ? 'Listo' : 'Atención', r.message, r.status === 'success' ? 'success' : 'warning');
            })
            .fail(function () { Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error'); });
    }
    $('#btnSubirLogo').on('click', function () {
        const archivo = $('#logoArchivo')[0].files[0];
        if (!archivo) { Swal.fire('Atención', 'Seleccione la imagen del logo.', 'warning'); return; }
        const fd = new FormData(); fd.append('action', 'subir'); fd.append('logo', archivo);
        enviarLogo(fd);
    });
    $('#btnQuitarLogo').on('click', function () {
        Swal.fire({ title: '¿Quitar el logo?', text: 'Los impresos mostrarán el nombre de la clínica.', icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, quitar', cancelButtonText: 'Cancelar' })
            .then(function (res) { if (res.isConfirmed) { const fd = new FormData(); fd.append('action', 'quitar'); enviarLogo(fd); } });
    });
    $("#tablaCentros").DataTable({
        "responsive": true, 
        "autoWidth": false,
        "language": { "url": "//cdn.datatables.net/plug-ins/1.10.20/i18n/Spanish.json" }
    });
});
</script>