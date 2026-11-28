$(document).ready(function () {
    const actionUrl = 'ajax/servicio_action.php';

    // Inicializar DataTables enfocada en CUPS
    const tabla = $('#tablaServicios').DataTable({
        "ajax": {
            "url": actionUrl,
            "type": "POST",
            "data": { "action": "listar" },
            "dataSrc": ""
        },
        "columns": [
            { "data": "codigo_cups", "className": "text-bold" },
            { "data": "nombre_servicio" },
            {
                "data": "tipo_rips",
                "render": function (data, type, row) {
                    const nombres = { consulta: 'Consulta', procedimiento: 'Procedimiento', otro: 'Otro servicio' };
                    const falta = data === 'otro' ? !row.tipo_os : !row.cod_servicio;
                    return `<span class="badge badge-info">${nombres[data] || data}</span>`
                        + (data !== 'otro' && row.cod_servicio ? ` <small class="text-muted">REPS ${row.cod_servicio}</small>` : '')
                        + (falta ? '<small class="d-block text-danger"><i class="fas fa-exclamation-circle"></i> Falta clasificación RIPS</small>' : '');
                }
            },
            {
                "data": "precio_base",
                "className": "text-right",
                "render": function (data) { return '$ ' + parseFloat(data || 0).toLocaleString('es-CO'); }
            },
            { "data": "created_at" },
            {
                "data": "estado",
                "render": function (data) {
                    return parseInt(data) === 1 
                        ? `<span class="badge badge-success">Activo</span>` 
                        : `<span class="badge badge-danger">Inactivo</span>`;
                }
            },
            {
                "data": null,
                "orderable": false,
                "render": function (data, type, row) {
                    const esActivo = parseInt(row.estado) === 1;
                    const btnEstado = esActivo
                        ? `<button class="btn btn-secondary btn-sm btnStatusServicio" data-id="${row.id}" data-estado="0" title="Inactivar"><i class="fas fa-toggle-on"></i></button>`
                        : `<button class="btn btn-success btn-sm btnStatusServicio" data-id="${row.id}" data-estado="1" title="Activar"><i class="fas fa-toggle-off"></i></button>`;

                    return `
                        <button class="btn btn-warning btn-sm btnEditarServicio" data-id="${row.id}" data-cups="${row.codigo_cups}" data-nombre="${row.nombre_servicio}" data-fila='${JSON.stringify(row).replace(/'/g, "&#39;")}'><i class="fas fa-edit"></i></button>
                        ${btnEstado}
                        <button class="btn btn-danger btn-sm btnEliminarServicio" data-id="${row.id}"><i class="fas fa-trash"></i></button>
                    `;
                }
            }
        ],
        "language": { "url": "https://cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json" }
    });

    // Clasificación RIPS: muestra los campos según el tipo y filtra los servicios REPS por grupo
    function refrescarClasificacion() {
        const tipo = $('#tipo_rips').val();
        $('.soloAtencion').toggle(tipo !== 'otro');
        $('.soloProcedimiento').toggle(tipo === 'procedimiento');
        $('.soloOtro').toggle(tipo === 'otro');
        $('#cod_servicio').prop('required', tipo !== 'otro');
        $('#tipo_os').prop('required', tipo === 'otro');
        const grupo = $('#grupo_servicios').val();
        $('#cod_servicio option[data-grupo]').each(function () {
            const visible = String($(this).data('grupo')).padStart(2, '0') === grupo;
            $(this).prop('hidden', !visible).prop('disabled', !visible);
        });
        if ($('#cod_servicio option:selected').prop('disabled')) {
            $('#cod_servicio').val('');
        }
    }
    $('#tipo_rips, #grupo_servicios').on('change', refrescarClasificacion);

    // Resetear al abrir para nuevo registro
    $('#btnNuevoServicio').on('click', function() {
        $('#formServicio')[0].reset();
        $('#action').val('registrar');
        $('#servicio_id').val('');
        $('#modalTitle').html('<i class="fas fa-plus"></i> Nuevo Servicio CUPS');
        refrescarClasificacion();
    });

    // Cargar datos en el modal de Edición
    $(document).on('click', '.btnEditarServicio', function () {
        $('#action').val('editar');
        $('#servicio_id').val($(this).data('id'));
        $('#codigo_cups').val($(this).data('cups'));
        $('#nombre_servicio').val($(this).data('nombre'));
        const fila = JSON.parse($(this).attr('data-fila'));
        $('#codigo_cups').val(fila.codigo_cups);
        $('#precio_base').val(Math.round(parseFloat(fila.precio_base || 0)));
        $('#tipo_rips').val(fila.tipo_rips);
        $('#modalidad').val(fila.modalidad);
        $('#grupo_servicios').val(fila.grupo_servicios);
        $('#via_ingreso').val(fila.via_ingreso);
        $('#tipo_os').val(fila.tipo_os || '');
        refrescarClasificacion();
        $('#cod_servicio').val(fila.cod_servicio || '');
        $('#modalTitle').html('<i class="fas fa-edit"></i> Modificar Servicio CUPS');
        $('#modalServicio').modal('show');
    });

    // Envío del formulario (Crear/Editar)
    $('#formServicio').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: actionUrl,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    Swal.fire('¡Procesado!', res.message, 'success');
                    $('#modalServicio').modal('hide');
                    tabla.ajax.reload(null, false);
                } else {
                    Swal.fire('Advertencia', res.message, 'warning');
                }
            }
        });
    });

    // Intercambiar Estado (Activar/Inactivar)
    $(document).on('click', '.btnStatusServicio', function () {
        const id = $(this).data('id');
        const nuevo = $(this).data('estado');

        $.ajax({
            url: actionUrl,
            type: 'POST',
            data: { action: 'estado', servicio_id: id, nuevo_estado: nuevo },
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    tabla.ajax.reload(null, false);
                }
            }
        });
    });

    // Eliminar Servicio
    $(document).on('click', '.btnEliminarServicio', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: '¿Eliminar este servicio?',
            text: "Se borrará permanentemente si no tiene vínculos activos.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, borrar'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: actionUrl,
                    type: 'POST',
                    data: { action: 'eliminar', servicio_id: id },
                    dataType: 'json',
                    success: function (res) {
                        if (res.status === 'success') {
                            Swal.fire('Eliminado', res.message, 'success');
                            tabla.ajax.reload(null, false);
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    }
                });
            }
        });
    });
});