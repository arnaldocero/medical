$(document).ready(function() {

    // 1. Buscar la fórmula médica
    $('#formBuscarFormula').on('submit', function(e) {
        e.preventDefault();
        let busqueda = $('#inputBusqueda').val();

        $.ajax({
            url: 'ajax/farmacia_action.php?action=buscar_formula',
            method: 'POST',
            data: { busqueda: busqueda },
            dataType: 'json',
            success: function(response) {
                if(response.status === 'success') {
                    // Mapear datos generales de la fórmula
                    $('#hdnFormulaId').val(response.formula.formula_id);
                    $('#txtPaciente').text(response.formula.paciente_nombre);
                    $('#txtDocumento').text(response.formula.documento_identidad);
                    $('#txtDiagnostico').text(response.formula.diagnostico_cie10);
                    $('#txtFecha').text(response.formula.fecha_prescripcion);
                    $('#txtObservaciones').text(response.formula.observaciones || 'Sin observaciones.');

                    // Mapear tabla de medicamentos
                    let htmlRows = '';
                    let stockInsuficiente = false;

                    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
                    response.medicamentos.forEach(function(item) {
                        // Disponible = existencias sin vencer; se entrega primero el lote que vence antes (FEFO)
                        let badgeStock = item.alcanza
                            ? `<span class="badge badge-success">Disponible (${item.disponible} u. vigentes)</span>`
                            : `<span class="badge badge-danger">Insuficiente (${item.disponible} u. vigentes)</span>`;
                        if (!item.alcanza) {
                            stockInsuficiente = true;
                        }
                        const lotes = (item.lotes || []).map(l => `<small class="d-block text-muted">Lote ${esc(l.lote)}${l.vence ? ' · vence ' + l.vence : ''}: ${l.cantidad} u.</small>`).join('');
                        const comercial = item.nombre_comercial ? ` <small class="text-muted">(${esc(item.nombre_comercial)})</small>` : '';

                        htmlRows += `
                            <tr>
                                <td><strong>${esc(item.nombre_generico)}</strong>${comercial}<br><small class="text-muted">${esc(item.presentacion)}</small></td>
                                <td class="text-center"><span class="badge badge-primary" style="font-size:14px;">${item.cantidad_solicitada}</span></td>
                                <td>${esc(item.dosificacion)}</td>
                                <td>${badgeStock}${lotes}</td>
                            </tr>
                        `;
                    });

                    $('#tbodyMedicamentos').html(htmlRows);
                    
                    // Si no hay stock, deshabilitamos el botón de despacho para prevenir errores catastróficos
                    if(stockInsuficiente) {
                        $('#btnEntregarFormula').prop('disabled', true).addClass('btn-secondary').removeClass('btn-success');
                        toastr.error('Uno o más medicamentos no cuentan con stock suficiente para cubrir la receta.');
                    } else {
                        $('#btnEntregarFormula').prop('disabled', false).addClass('btn-success').removeClass('btn-secondary');
                    }

                    $('#panelDetalleFormula').removeClass('d-none');
                } else {
                    toastr.error(response.message);
                    $('#panelDetalleFormula').addClass('d-none');
                }
            }
        });
    });

    // 2. Procesar el despacho definitivo
    $('#btnEntregarFormula').on('click', function() {
        let formulaId = $('#hdnFormulaId').val();

        Swal.fire({
            title: '¿Confirmar la entrega?',
            text: 'Se descontarán del inventario los lotes indicados y quedará registrado en el kardex.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Sí, entregar',
            cancelButtonText: 'Cancelar'
        }).then(function (r) {
        if (!r.isConfirmed) return;
        $.ajax({
            url: 'ajax/farmacia_action.php?action=despachar_formula',
            method: 'POST',
            data: { formula_id: formulaId },
            dataType: 'json',
            success: function(response) {
                if(response.status === 'success') {
                    toastr.success(response.message);
                    $('#panelDetalleFormula').addClass('d-none');
                    $('#inputBusqueda').val('').focus();
                } else {
                    toastr.error(response.message);
                }
            }
        });
        });
    });
});