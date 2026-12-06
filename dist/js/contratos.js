$(document).ready(function () {
    const actionUrl = 'ajax/contrato_action.php';

    // Inicializar DataTables de Contratos con cruce de información completo
    const tabla = $('#tablaContratos').DataTable({
        "ajax": {
            "url": actionUrl,
            "type": "POST",
            "data": { "action": "listar" },
            "dataSrc": ""
        },
        "columns": [
            { "data": "numero_contrato", "className": "text-bold text-navy" },
            { "data": "nombre_eps" },
            { "data": "nombre_manual", "className": "text-muted" },
            { "data": "fecha_inicio" },
            { "data": "fecha_fin" },
            {
                "data": "estado",
                "render": function (data) {
                    return parseInt(data) === 1 
                        ? `<span class="badge badge-success"><i class="fas fa-check-circle"></i> Vigente</span>` 
                        : `<span class="badge badge-danger"><i class="fas fa-times-circle"></i> Finalizado</span>`;
                }
            },
            {
                "data": null,
                "orderable": false,
                "render": function (data, type, row) {
                    const esActivo = parseInt(row.estado) === 1;
                    const btnEstado = esActivo
                        ? `<button class="btn btn-secondary btn-sm btnStatusContrato" data-id="${row.id}" data-estado="0" title="Suspender Contrato"><i class="fas fa-lock"></i></button>`
                        : `<button class="btn btn-success btn-sm btnStatusContrato" data-id="${row.id}" data-estado="1" title="Reactivar Contrato"><i class="fas fa-lock-open"></i></button>`;

                    const btnSalud = `<button class="btn btn-info btn-sm btnSaludContrato" title="Datos de salud (factura electrónica)" data-id="${row.id}" data-numero="${$('<div>').text(row.numero_contrato).html()}" data-modalidad="${row.modalidad_pago}" data-cobertura="${row.cobertura_plan}" data-poliza="${$('<div>').text(row.numero_poliza || '').html()}"><i class="fas fa-notes-medical"></i></button>`;
                    return `<div class="text-center text-nowrap">${btnSalud} ${btnEstado}</div>`;
                }
            }
        ],
        "language": { "url": "https://cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json" }
    });

    // Datos de salud del contrato (modalidad de pago, cobertura, póliza)
    $(document).on('click', '.btnSaludContrato', function () {
        $('#saludContratoId').val($(this).attr('data-id'));
        $('#saludContratoNumero').text($(this).attr('data-numero'));
        $('#saludModalidad').val($(this).attr('data-modalidad'));
        $('#saludCobertura').val($(this).attr('data-cobertura'));
        $('#saludPoliza').val($(this).attr('data-poliza'));
        $('#modalSaludContrato').modal('show');
    });
    $('#formSaludContrato').on('submit', function (e) {
        e.preventDefault();
        $.post(actionUrl, $(this).serialize(), function (res) {
            Swal.fire(res.status === 'success' ? 'Listo' : 'Atención', res.message, res.status === 'success' ? 'success' : 'warning');
            if (res.status === 'success') {
                $('#modalSaludContrato').modal('hide');
                tabla.ajax.reload(null, false);
            }
        }, 'json');
    });

    // Envío del Formulario vía AJAX
    $('#formContrato').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: actionUrl,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    Swal.fire('¡Contrato Registrado!', res.message, 'success');
                    $('#modalContrato').modal('hide');
                    $('#formContrato')[0].reset();
                    tabla.ajax.reload(null, false);
                } else {
                    Swal.fire('Atención', res.message, 'warning');
                }
            }
        });
    });

    // Cambiar Estado del Contrato de Forma Inmediata
    $(document).on('click', '.btnStatusContrato', function () {
        const id = $(this).data('id');
        const nuevo = $(this).data('estado');

        $.ajax({
            url: actionUrl,
            type: 'POST',
            data: { action: 'estado', contrato_id: id, nuevo_estado: nuevo },
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    tabla.ajax.reload(null, false);
                }
            }
        });
    });
});