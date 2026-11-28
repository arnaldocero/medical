$(document).ready(function () {
    if (!$('#paginaRips').length) return;

    const url = 'ajax/generar_rips_action.php';
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    const pesos = (v) => '$ ' + Math.round(parseFloat(v || 0)).toLocaleString('es-CO');
    let documentoActual = null;

    function buscar() {
        $.ajax({
            url: url,
            type: 'GET',
            dataType: 'json',
            data: { action: 'listar', fecha_inicio: $('#fecha_inicio').val(), fecha_fin: $('#fecha_fin').val() },
            beforeSend: function () {
                $('#cuerpoRips').html('<tr><td colspan="7" class="text-center py-4"><i class="fas fa-spinner fa-spin fa-2x text-indigo"></i><br>Validando documentos...</td></tr>');
            },
            success: function (res) {
                if (res.status !== 'success') {
                    $('#cuerpoRips').html(`<tr><td colspan="7" class="text-center text-danger py-4">${esc(res.message)}</td></tr>`);
                    return;
                }
                if (!res.data.length) {
                    $('#cuerpoRips').html('<tr><td colspan="7" class="text-center text-muted py-4">No hay facturas ni notas crédito en este periodo.</td></tr>');
                    return;
                }
                $('#cuerpoRips').html(res.data.map(fila).join(''));
            },
            error: function () {
                $('#cuerpoRips').html('<tr><td colspan="7" class="text-center text-danger py-4">No se pudo consultar el servidor.</td></tr>');
            }
        });
    }

    function fila(d) {
        const esNota = !!d.nota_id;
        const tipo = esNota
            ? `<span class="badge badge-warning">Nota crédito</span> <strong>${esc(d.numero)}</strong><small class="d-block text-muted">Factura ${esc(d.factura)}</small>`
            : `<span class="badge badge-primary">Factura</span> <strong>${esc(d.numero)}</strong>` + (d.estado === 'ANULADA' ? ' <span class="badge badge-danger">ANULADA</span>' : '');
        let estado;
        if (parseInt(d.errores) > 0) {
            estado = `<span class="badge badge-danger"><i class="fas fa-times-circle"></i> ${d.errores} error(es)</span>`;
        } else {
            estado = '<span class="badge badge-success"><i class="fas fa-check-circle"></i> Listo</span>'
                + (parseInt(d.avisos) > 0 ? ` <span class="badge badge-warning">${d.avisos} aviso(s)</span>` : '');
        }
        if (d.generado) {
            estado += `<small class="d-block text-muted">Descargado ${esc(d.generado)}</small>`;
        }
        const cuv = d.cuv
            ? `<small class="text-success text-monospace" title="${esc(d.cuv)}"><i class="fas fa-shield-alt"></i> ${esc(d.cuv.substring(0, 12))}…</small>`
            : (d.generado ? `<button class="btn btn-outline-secondary btn-xs btnCuv" data-factura="${d.factura_id}" data-nota="${d.nota_id || ''}">Registrar CUV</button>` : '<small class="text-muted">—</small>');
        const datos = `data-factura="${d.factura_id}" data-nota="${d.nota_id || ''}" data-numero="${esc(d.numero)}"`;
        const descargar = parseInt(d.errores) > 0 ? '' : `<button class="btn btn-success btn-sm btnDescargar" ${datos} title="Descargar JSON"><i class="fas fa-download"></i></button>`;
        return `<tr>
            <td>${tipo}</td>
            <td>${esc(d.fecha_txt)}</td>
            <td class="text-uppercase">${esc(d.paciente)}</td>
            <td class="text-right">${pesos(d.total)}</td>
            <td>${estado}</td>
            <td>${cuv}</td>
            <td class="text-center text-nowrap">
                <button class="btn btn-info btn-sm btnValidar" ${datos} title="Ver validación y vista previa"><i class="fas fa-clipboard-check"></i></button>
                ${descargar}
            </td>
        </tr>`;
    }

    $('#formFiltroRips').on('submit', function (e) {
        e.preventDefault();
        buscar();
    });

    // Validación detallada
    $(document).on('click', '.btnValidar', function () {
        documentoActual = { factura_id: $(this).data('factura'), nota_id: $(this).data('nota') || '' };
        $('#ripsDocumento').text($(this).data('numero'));
        $('#ripsErrores, #ripsAvisos').empty();
        $('#ripsVistaPrevia').hide().text('');
        $('#btnDescargarDesdeModal').hide();
        $('#modalValidacionRips').modal('show');
        $.getJSON(url, $.extend({ action: 'validar' }, documentoActual), function (res) {
            if (res.status !== 'success') {
                $('#ripsErrores').html(`<div class="alert alert-danger">${esc(res.message)}</div>`);
                return;
            }
            if (res.errores.length) {
                $('#ripsErrores').html('<div class="alert alert-danger"><strong><i class="fas fa-times-circle"></i> Corrija estos datos para poder generar el RIPS:</strong><ul class="mb-0 mt-2">'
                    + res.errores.map(e => `<li>${esc(e)}</li>`).join('') + '</ul></div>');
            }
            if (res.avisos.length) {
                $('#ripsAvisos').html('<div class="alert alert-warning"><strong><i class="fas fa-exclamation-triangle"></i> Revise:</strong><ul class="mb-0 mt-2">'
                    + res.avisos.map(e => `<li>${esc(e)}</li>`).join('') + '</ul></div>');
            }
            if (res.json) {
                if (!res.avisos.length) {
                    $('#ripsAvisos').html('<div class="alert alert-success mb-2"><i class="fas fa-check-circle"></i> El RIPS cumple las validaciones del sistema.</div>');
                }
                $('#ripsVistaPrevia').text(res.json).show();
                $('#btnDescargarDesdeModal').show();
            }
        });
    });

    function descargar(doc) {
        const form = $('<form>', { action: url, method: 'POST' });
        form.append($('<input>', { type: 'hidden', name: 'action', value: 'descargar' }));
        form.append($('<input>', { type: 'hidden', name: 'csrf_token', value: $('meta[name=csrf-token]').attr('content') }));
        form.append($('<input>', { type: 'hidden', name: 'factura_id', value: doc.factura_id }));
        form.append($('<input>', { type: 'hidden', name: 'nota_id', value: doc.nota_id }));
        $('body').append(form);
        form.submit();
        form.remove();
        setTimeout(buscar, 1500);
    }
    $(document).on('click', '.btnDescargar', function () {
        descargar({ factura_id: $(this).data('factura'), nota_id: $(this).data('nota') || '' });
    });
    $('#btnDescargarDesdeModal').on('click', function () {
        if (documentoActual) descargar(documentoActual);
    });

    // CUV devuelto por el MUV
    $(document).on('click', '.btnCuv', function () {
        const doc = { factura_id: $(this).data('factura'), nota_id: $(this).data('nota') || '' };
        Swal.fire({
            title: 'Registrar CUV',
            text: 'Pegue el Código Único de Validación que entregó el MUV del Ministerio.',
            input: 'text',
            inputAttributes: { maxlength: 120, autocapitalize: 'off' },
            customClass: { input: 'no-mayusculas' },
            showCancelButton: true,
            confirmButtonText: 'Guardar',
            cancelButtonText: 'Cancelar'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post(url, $.extend({ action: 'registrar_cuv', cuv: r.value }, doc), function (res) {
                Swal.fire(res.status === 'success' ? 'Listo' : 'Atención', res.message, res.status === 'success' ? 'success' : 'warning');
                if (res.status === 'success') buscar();
            }, 'json');
        });
    });

    buscar();
});
