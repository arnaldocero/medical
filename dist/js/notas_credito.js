$(document).ready(function () {
    // Solo en el Historial de Facturas
    if (!$('#modalNotaCredito').length) return;

    const url = 'ajax/notas_credito_action.php';
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    const pesos = (v) => '$ ' + Math.round(Number(v) || 0).toLocaleString('es-CO');
    let factura = null;

    function recalcular() {
        let total = 0;
        if ($('#ncTipo').val() === 'total') {
            total = factura.saldo;
        } else {
            $('#ncLineas .nc-valor').each(function () { total += Number($(this).val()) || 0; });
        }
        $('#ncTotal').text(pesos(total));
        // Lo máximo que se puede devolver de lo que pagó el paciente (igual que en el servidor)
        const maximo = factura.contrato_id ? Math.min(factura.pagado, total) : Math.max(0, factura.pagado - (factura.saldo - total));
        $('#ncDevValor').val(maximo > 0 ? Math.round(maximo * 100) / 100 : '');
    }

    function pintarLineas() {
        const parcial = $('#ncTipo').val() === 'parcial';
        $('#ncLineas').html(factura.lineas.map(l => `
            <tr class="${Number(l.valor_disponible) <= 0 ? 'text-muted' : ''}">
                <td><code>${esc(l.codigo_cups)}</code> ${esc(l.nombre_servicio)}</td>
                <td class="text-right">${l.cantidad} × ${pesos(l.valor_unitario)}</td>
                <td class="text-right">${pesos(l.valor_acreditado)}</td>
                <td class="text-right font-weight-bold">${pesos(l.valor_disponible)}</td>
                <td>${parcial
                    ? `<input type="number" class="form-control form-control-sm" name="items[${l.id}][cantidad]" min="0" max="${l.cantidad_disponible}" value="0" ${Number(l.valor_disponible) <= 0 ? 'disabled' : ''}>`
                    : `<span class="small">${l.cantidad_disponible}</span>`}</td>
                <td>${parcial
                    ? `<input type="number" class="form-control form-control-sm nc-valor" name="items[${l.id}][valor]" min="0" max="${l.valor_disponible}" step="0.01" value="0" ${Number(l.valor_disponible) <= 0 ? 'disabled' : ''}>`
                    : `<span class="small">${pesos(l.valor_disponible)}</span>`}</td>
            </tr>`).join(''));
        recalcular();
    }

    // Nota por una glosa aceptada en Cartera: propone concepto, motivo y valores
    function proponerGlosa(g) {
        $('#ncGlosaBloque').prop('hidden', !g);
        $('#ncGlosa').val(g ? g.id : '').prop('checked', !!g);
        if (!g) return;
        const que = g.tipo === 'glosa' ? 'glosa' : 'devolución';
        $('#ncGlosaTexto').text(`Corresponde a la ${que} aceptada por ${pesos(g.aceptado - g.acreditado)} (${g.codigos})`);
        $('#formNotaCredito [name=motivo]').val(`Se acepta la ${que}${g.numero_registro ? ' ' + g.numero_registro : ''} de la EPS (${g.codigos})`);
        if (g.tipo === 'devolucion') { $('#ncConcepto').val('2').trigger('change'); return; }
        $('#ncConcepto').val('1');
        $('#ncTipo').val('parcial').prop('disabled', false);
        pintarLineas();
        factura.lineas.forEach(l => {
            const v = Math.min(Number(g.lineas[l.id]) || 0, Number(l.valor_disponible));
            $(`#ncLineas [name="items[${l.id}][valor]"]`).val(v);
            if (v > 0 && v === Number(l.valor_disponible)) $(`#ncLineas [name="items[${l.id}][cantidad]"]`).val(l.cantidad_disponible);
        });
        recalcular();
    }

    function abrirNota(id) {
        $('#formNotaCredito')[0].reset();
        $('#ncFacturaId').val(id);
        $.post(url, { action: 'factura', factura_id: id }, function (res) {
            if (res.status !== 'success') return Swal.fire('Atención', res.message, 'warning');
            factura = res.factura;
            $('#ncTipo').prop('disabled', false);
            $('#ncNumeroFactura').text(factura.numero_factura);
            $('#ncConcepto').html('<option value="">Seleccione...</option>' +
                Object.entries(res.conceptos).map(([k, v]) => `<option value="${k}">${k}. ${esc(v)}</option>`).join(''));
            $('#ncSaldo').val(pesos(factura.saldo) + ' de ' + pesos(factura.total));
            $('#ncNotasPrevias').html(factura.notas.length
                ? '<h6 class="mt-2">Notas crédito anteriores</h6><ul class="small mb-0">' + factura.notas.map(n =>
                    `<li><strong>${esc(n.numero_nota)}</strong> · ${pesos(n.total)} · ${esc(n.concepto_texto)} · ${esc(n.fecha_emision)} · ${esc(n.emitida_por || '')}</li>`).join('') + '</ul>'
                : '');
            $('#ncDevolucion').prop('hidden', !(factura.pagado > 0));
            $('#ncDevMedio').prop('required', factura.pagado > 0).trigger('change');
            pintarLineas();
            proponerGlosa(factura.glosa);
            $('#modalNotaCredito').modal('show');
        }, 'json');
    }
    $(document).on('click', '.btnNotaCredito', function () { abrirNota($(this).data('id')); });
    // Enlace desde Cartera: historial_facturas.php?nota=ID
    const pedida = new URLSearchParams(location.search).get('nota');
    if (pedida) {
        history.replaceState(null, '', 'historial_facturas.php');
        abrirNota(pedida);
    }

    // Anulación (concepto 2) siempre es total
    $('#ncConcepto').on('change', function () {
        if ($(this).val() === '2') { $('#ncTipo').val('total').prop('disabled', true); pintarLineas(); }
        else { $('#ncTipo').prop('disabled', false); }
    });
    $('#ncTipo').on('change', pintarLineas);
    $('#ncDevMedio').on('change', function () {
        $('#ncDevBloqueValor').prop('hidden', ['', 'NO'].includes($(this).val()));
    });
    $('#ncLineas').on('input', '.nc-valor', recalcular);

    $('#formNotaCredito').on('submit', function (e) {
        e.preventDefault();
        $('#ncTipo').prop('disabled', false);
        const datos = $(this).serialize() + '&action=emitir';
        if ($('#ncConcepto').val() === '2') $('#ncTipo').prop('disabled', true);
        Swal.fire({
            title: '¿Emitir la nota crédito?',
            html: `Se acreditarán <strong>${$('#ncTotal').text()}</strong> a la factura ${esc($('#ncNumeroFactura').text())}.<br>Una nota emitida no se puede modificar.`,
            icon: 'warning', showCancelButton: true, confirmButtonText: 'Sí, emitir', cancelButtonText: 'Revisar'
        }).then((r) => {
            if (!r.isConfirmed) return;
            const btn = $('#btnEmitirNC').prop('disabled', true);
            $.post(url, datos, function (res) {
                btn.prop('disabled', false);
                if (res.status === 'success') {
                    $('#modalNotaCredito').modal('hide');
                    Swal.fire({ title: 'Nota crédito emitida', text: res.message, icon: 'success', showCancelButton: true,
                                confirmButtonText: 'Imprimir nota', cancelButtonText: 'Cerrar' })
                        .then((p) => { if (p.isConfirmed) window.open('nota_credito_pdf.php?id=' + res.nota_id, '_blank'); location.reload(); });
                } else {
                    Swal.fire('Atención', res.message, 'warning');
                }
            }, 'json').fail(() => { btn.prop('disabled', false); Swal.fire('Error', 'No se pudo conectar con el servidor.', 'error'); });
        });
    });
});
