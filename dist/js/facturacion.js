$(document).ready(function () {
    const actionUrl = 'ajax/facturacion_action.php';
    let itemsFactura = []; // Array global para acumular los procedimientos en memoria

    // Inicialización segura de Select2 con soporte para Bootstrap 4
    if ($.fn.select2) {
        $('select.select2').select2({
            theme: 'bootstrap4',
            placeholder: '-- Seleccione una opción --',
            allowClear: true
        });
    } else {
        console.error("Error crítico: La librería Select2 no se cargó en el DOM antes de este script.");
    }

    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    const tieneContrato = () => $('#contrato_id').val() !== '';

    // Evento: Al cambiar el paciente, detectamos automáticamente su EPS y Contrato, y cargamos sus citas por facturar
    $('#paciente_id').on('change', function () {
        const pId = $(this).val();
        if (!pId) {
            limpiarContrato();
            $('#cita_id').html('<option value="">-- Seleccione primero el paciente --</option>');
            return;
        }

        $.ajax({
            url: actionUrl,
            type: 'POST',
            data: { action: 'obtener_cobertura_paciente', paciente_id: pId },
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    $('#contrato_id').val(res.data.contrato_id);
                    $('#manual_id').val(res.data.manual_id);
                    $('#txtContratoInfo').val(`${res.data.nombre_eps} (${res.data.nombre_manual})`);
                } else {
                    $('#contrato_id').val('');
                    $('#manual_id').val('');
                    $('#txtContratoInfo').val('Particular (Venta Directa)');
                }
                actualizarRecaudo();
                itemsFactura = [];
                renderizarTabla();
            },
            error: function (xhr, status, error) {
                console.error("Error obteniendo cobertura:", error);
            }
        });
        cargarCitasPendientes(pId);
    });

    function cargarCitasPendientes(pId) {
        $('#cita_id').html('<option value="">Cargando citas...</option>');
        $.post(actionUrl, { action: 'citas_pendientes', paciente_id: pId }, function (res) {
            let html = '<option value="">Sin cita (insumos, traslados u otros servicios)</option>';
            (res.data || []).forEach(function (c) {
                html += `<option value="${c.id}" data-servicio="${c.servicio_id || ''}">${esc(c.fecha_txt)} · ${esc(c.medico)} · ${esc(c.servicio || 'Sin servicio')} · ${esc(c.estado)}</option>`;
            });
            if (!(res.data || []).length) {
                html += '<option value="" disabled>El paciente no tiene citas pendientes de facturar en esta sede</option>';
            }
            $('#cita_id').html(html);
        }, 'json');
    }

    // Al elegir la cita se propone el servicio agendado
    $('#cita_id').on('change', function () {
        const servicio = $(this).find(':selected').data('servicio');
        if (servicio) {
            $('#servicio_id').val(String(servicio)).trigger('change');
            $('#txtCantidad').val('1');
        }
    });

    function actualizarRecaudo() {
        const conEps = tieneContrato();
        $('#bloqueRecaudo').toggle(conEps);
        $('.colAutorizacion').toggle(conEps);
        if (!conEps) {
            $('#concepto_recaudo').val('05');
        }
        $('#concepto_recaudo').trigger('change');
    }
    $('#concepto_recaudo').on('change', function () {
        const aplica = $(this).val() !== '05';
        $('#bloqueRecaudoValor').toggle(aplica);
        if (!aplica) {
            $('#valor_recaudo').val('0');
            $('#num_doc_recaudo').val('');
        }
    });

    // Evento: Botón Añadir Ítem
    $('#btnAgregarItem').on('click', function () {
        const sId = $('#servicio_id').val();
        const sText = $("#servicio_id option:selected").text();
        const tipo = $("#servicio_id option:selected").data('tipo') || 'consulta';
        const citaId = $('#cita_id').val();
        const citaTxt = citaId ? $('#cita_id option:selected').text() : '';
        const cantidad = parseInt($('#txtCantidad').val());
        const manualId = $('#manual_id').val();

        if (!sId) {
            Swal.fire('Atención', 'Seleccione un servicio o código CUPS.', 'warning');
            return;
        }
        if (isNaN(cantidad) || cantidad <= 0) {
            Swal.fire('Atención', 'Ingrese una cantidad válida mayor a 0.', 'warning');
            return;
        }
        if (tipo !== 'otro' && !citaId) {
            Swal.fire('Atención', 'Las consultas y los procedimientos se facturan sobre una cita del paciente: selecciónela en "Cita que se factura".', 'warning');
            return;
        }
        if (tipo === 'consulta' && cantidad !== 1) {
            Swal.fire('Atención', 'Una consulta se factura con cantidad 1 (una línea por cita).', 'warning');
            return;
        }
        if (tipo === 'consulta' && itemsFactura.some(i => i.cita_id === citaId && i.tipo === 'consulta')) {
            Swal.fire('Atención', 'Esa cita ya tiene una consulta en esta factura.', 'warning');
            return;
        }

        const existe = itemsFactura.find(i => i.servicio_id === sId && i.cita_id === citaId && i.tipo !== 'consulta');
        if (existe) {
            existe.cantidad += cantidad;
            renderizarTabla();
            $('#servicio_id').val('').trigger('change');
            $('#txtCantidad').val('1');
            return;
        }

        $.ajax({
            url: actionUrl,
            type: 'POST',
            data: { action: 'obtener_precio_servicio', servicio_id: sId, manual_id: manualId },
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    itemsFactura.push({
                        servicio_id: sId,
                        descripcion: sText,
                        tipo: tipo,
                        cita_id: citaId,
                        cita_txt: citaTxt,
                        num_autorizacion: '',
                        cantidad: cantidad,
                        precio: parseFloat(res.precio)
                    });
                    renderizarTabla();

                    $('#servicio_id').val('').trigger('change');
                    $('#txtCantidad').val('1');
                } else {
                    Swal.fire('Error', 'No se pudo recuperar el precio del servicio.', 'error');
                }
            }
        });
    });

    // Eliminar ítem de la grilla
    $(document).on('click', '.btnQuitar', function () {
        const index = $(this).data('index');
        itemsFactura.splice(index, 1);
        renderizarTabla();
    });

    $(document).on('input', '.txtAutorizacion', function () {
        itemsFactura[$(this).data('index')].num_autorizacion = $(this).val();
    });

    function renderizarTabla() {
        const tbody = $('#tablaConceptos tbody');
        tbody.empty();
        let granTotal = 0;
        const conEps = tieneContrato();

        if (itemsFactura.length === 0) {
            tbody.append(`<tr><td colspan="${conEps ? 6 : 5}" class="text-center text-muted">Ningún procedimiento añadido a esta orden</td></tr>`);
            $('#lblTotalFactura').text('$0.00');
            return;
        }

        itemsFactura.forEach((item, index) => {
            const itemTotal = item.cantidad * item.precio;
            granTotal += itemTotal;
            const cita = item.cita_txt ? `<small class="d-block text-muted"><i class="far fa-calendar-check"></i> ${esc(item.cita_txt)}</small>` : '';
            const autorizacion = conEps
                ? `<td><input type="text" class="form-control form-control-sm txtAutorizacion" maxlength="30" data-index="${index}" value="${esc(item.num_autorizacion)}"></td>`
                : '';

            tbody.append(`
                <tr>
                    <td>${esc(item.descripcion)}${cita}</td>
                    ${autorizacion}
                    <td class="text-center">${item.cantidad}</td>
                    <td>$ ${item.precio.toLocaleString('co-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                    <td class="text-bold text-navy">$ ${itemTotal.toLocaleString('co-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                    <td class="text-center">
                        <button type="button" class="btn btn-danger btn-sm btnQuitar" data-index="${index}">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </td>
                </tr>
            `);
        });

        $('#lblTotalFactura').text(`$ ${granTotal.toLocaleString('co-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`);
    }

    function limpiarContrato() {
        $('#contrato_id').val('');
        $('#manual_id').val('');
        $('#txtContratoInfo').val('Particular (Venta Directa)');
        actualizarRecaudo();
        itemsFactura = [];
        renderizarTabla();
    }

    // Evento Final: Enviar Factura a Guardar en Base de Datos
    $('#btnProcesarFactura').on('click', function () {
        const pId = $('#paciente_id').val();
        const resId = $('#dian_resolucion_id').val(); // NUEVO: Capturar resolución técnica DIAN

        if (!resId) {
            Swal.fire('Bloqueo Legal', 'No existe resolución DIAN activa. No se puede emitir el documento.', 'error');
            return;
        }
        if (!pId) {
            Swal.fire('Error', 'Debe seleccionar un paciente.', 'error');
            return;
        }
        if (itemsFactura.length === 0) {
            Swal.fire('Error', 'La factura no tiene ningún concepto asignado.', 'error');
            return;
        }
        if ($('#concepto_recaudo').val() !== '05' && !(parseFloat($('#valor_recaudo').val()) >= 1)) {
            Swal.fire('Error', 'Indique el valor del pago moderador (copago o cuota moderadora).', 'error');
            return;
        }

        Swal.fire({
            title: '¿Confirmar Factura?',
            text: "Se registrará la transacción y consumirá el consecutivo legal de la DIAN.",
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Sí, guardar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: actionUrl,
                    type: 'POST',
                    data: {
                        action: 'guardar_factura',
                        paciente_id: pId,
                        dian_resolucion_id: resId, // NUEVO: Pasado al backend PHP
                        contrato_id: $('#contrato_id').val(),
                        metodo_pago: $('#metodo_pago').val(),
                        concepto_recaudo: $('#concepto_recaudo').val(),
                        valor_recaudo: $('#valor_recaudo').val(),
                        metodo_recaudo: $('#metodo_recaudo').val(),
                        num_doc_recaudo: $('#num_doc_recaudo').val(),
                        detalles: itemsFactura.map(i => ({
                            servicio_id: i.servicio_id, cantidad: i.cantidad, cita_id: i.cita_id, num_autorizacion: i.num_autorizacion
                        }))
                    },
                    dataType: 'json',
                    success: function (res) {
                        if (res.status === 'success') {
                            Swal.fire('¡Factura Emitida!', res.message, 'success').then(() => {
                                // Forzar recarga limpia para actualizar el contador visual de la DIAN
                                location.reload();
                            });
                        } else {
                            Swal.fire('Error al procesar', res.message, 'warning');
                        }
                    },
                    error: function() {
                        Swal.fire('Error Crítico', 'No se pudo comunicar con el servidor.', 'error');
                    }
                });
            }
        });
    });

    // Modal Detalles Auditoría
    $(document).on('click', '.btnVerDetalles', function() {
        const facturaId = $(this).data('id');
        
        $('#modalFacturaCuerpo').html(`
            <div class="text-center p-4">
                <div class="spinner-border text-primary" role="status"></div>
                <p class="mt-2">Cargando auditoría de conceptos...</p>
            </div>
        `);
        
        $('#modalDetalleFactura').modal('show');
        
        $.ajax({
            url: 'ajax/facturacion_action.php',
            type: 'POST',
            data: { action: 'ver_detalle_linea', factura_id: facturaId },
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    $('#modalFacturaCuerpo').html(res.html);
                } else {
                    $('#modalFacturaCuerpo').html(`<div class="alert alert-warning">${res.message}</div>`);
                }
            },
            error: function(xhr, status, error) {
                console.error("Error en servidor:", xhr.responseText);
                $('#modalFacturaCuerpo').html('<div class="alert alert-danger">Error al procesar los detalles en el servidor.</div>');
            }
        });
    });
});