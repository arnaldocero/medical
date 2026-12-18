$(document).ready(function () {
    const ajaxUrl = 'ajax/medicos_action.php';

    // 1. Inicialización de DataTable
    const tabla = $('#tablaMedicos').DataTable({
        "ajax": {
            "url": ajaxUrl,
            "type": "POST",
            "data": { "action": "listar" },
            "dataSrc": "" 
        },
        "columns": [
            {
                "data": "medico_nombre",
                "render": function (data, type, row) {
                    const bloqueo = parseInt(row.bloqueado) === 1
                        ? `<span class="badge badge-danger d-block mt-1" title="Bloqueada por intentos fallidos de inicio de sesión"><i class="fas fa-user-lock"></i> Bloqueada hasta ${row.bloqueado_hasta_txt}</span>`
                        : '';
                    return $('<div>').text(data).html() + bloqueo;
                }
            },
            { "data": "medico_email" },
            { "data": "usuario" },
            { "data": "licencia_medica" },
            { "data": "especialidad_nombre" },
            {
                "data": null,
                "orderable": false,
                "render": function (data, type, row) {
                    // SE CAMBIARON LAS CLASES PARA EVITAR COLISIONES CON OTROS MÓDULOS
                    const desbloquear = parseInt(row.bloqueado) === 1
                        ? `<button class="btn btn-success btn-sm btnDesbloquear shadow-sm" title="Desbloquear cuenta" data-id="${row.usuario_id}" data-nombre="${row.medico_nombre}"><i class="fas fa-unlock"></i></button>`
                        : '';
                    return desbloquear + `
                        <button class="btn btn-warning btn-sm btnEditarMedico shadow-sm"
                            data-id="${row.usuario_id}" 
                            data-nombre="${row.medico_nombre}"
                            data-email="${row.medico_email}"
                            data-user="${row.usuario}"
                            data-rol="${row.rol_id}"
                            data-licencia="${row.licencia_medica}"
                            data-tipodoc="${row.tipo_documento || 'CC'}"
                            data-documento="${row.numero_documento || ''}"
                            data-especialidad="${row.especialidad_id}"
                            data-universidad="${row.universidad_egreso || ''}"
                            data-experiencia="${row.anos_experiencia || 0}">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-info btn-sm btnAsignarSede shadow-sm" title="Sedes" data-id="${row.usuario_id}" data-nombre="${row.medico_nombre}">
                            <i class="fas fa-hospital"></i>
                        </button>
                        <button class="btn btn-danger btn-sm btnEliminarMedico shadow-sm" data-id="${row.usuario_id}">
                            <i class="fas fa-trash"></i>
                        </button>
                    `;
                }
            }
        ],
        "language": {
            "url": "https://cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json"
        }
    });

    // 2. Control de estado para ventana modal en modo Registro
    $('#btnNuevoMedico').on('click', function() {
        if ($('#formMedico').length) {
            $('#formMedico')[0].reset();
        }
        $('#actionMedico').val('registrar');
        $('#usuario_id').val('');
        $('#modalTitleMedico').html('<i class="fas fa-user-md"></i> Registrar Médico');
        $('#password').attr('required', true);
        $('#passHelp').addClass('d-none');
    });

    // 3. Carga de atributos en el modo Edición usando la clase aislada
    $('#tablaMedicos').on('click', '.btnEditarMedico', function () {
        const id = $(this).data('id');$('#actionMedico').val('editar');
        $('#usuario_id').val(id);
        $('#nombre').val($(this).data('nombre'));$('#email').val($(this).data('email'));$('#usuario').val($(this).data('user'));$('#rol_id').val($(this).data('rol'));$('#licencia_medica').val($(this).attr('data-licencia'));$('#tipo_documento_medico').val($(this).attr('data-tipodoc'));$('#numero_documento_medico').val($(this).attr('data-documento'));$('#especialidad_id').val($(this).data('especialidad'));$('#universidad_egreso').val($(this).data('universidad'));$('#anos_experiencia').val($(this).data('experiencia'));$('#password').attr('required', false).val('');
        $('#passHelp').removeClass('d-none');
        $('#modalTitleMedico').html('<i class="fas fa-user-edit"></i> Modificar Médico');
        
        $('#modalMedico').modal('show');
    });

    // 4. Envío de Formulario unificado vía Ajax
    $('#formMedico').on('submit', function (e) {
        e.preventDefault();

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    $('#modalMedico').modal('hide');
                    // Se recarga la página para actualizar también el cupo ("3 de 5 médicos")
                    Swal.fire('¡Éxito!', res.message, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Atención', res.message, 'warning');
                }
            },
            error: function (xhr) {
                Swal.fire('Error', 'No se pudo procesar la solicitud en el servidor.', 'error');
                console.error(xhr.responseText); 
            }
        });
    });

    // 5. Gestión de bajas de personal usando la clase aislada
    $('#tablaMedicos').on('click', '.btnEliminarMedico', function () {
        const id = $(this).data('id');

        Swal.fire({
            title: '¿Desactivar al médico?',
            text: "Dejará de entrar al sistema. Sus historias y citas se conservan, y puede reactivarlo desde Inactivos.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Sí, desactivar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: ajaxUrl,
                    type: 'POST',
                    data: { action: 'eliminar', usuario_id: id },
                    dataType: 'json',
                    success: function (res) {
                        if (res.status === 'success') {
                            Swal.fire('Desactivado', res.message, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    },
                    error: function(xhr) {
                        Swal.fire('Error', 'Error crítico al procesar la baja.', 'error');
                        console.error(xhr.responseText);
                    }
                });
            }
        });
    });
});