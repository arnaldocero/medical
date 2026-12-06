$(document).ready(function () {
    if (!$('#paginaFarmacia').length) return;

    const actionUrl = 'ajax/medicamento_action.php';
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    let ultimasAlertas = { vencidos: [], por_vencer: [], bajo_minimo: [] };

    const table = $('#tablaMedicamentos').DataTable({
        "ajax": { "url": actionUrl, "type": "POST", "data": { action: 'listar' } },
        "columns": [
            { "data": "nombre_generico", "render": (d, t, r) => `<b>${esc(d)}</b>` + (r.nombre_comercial ? `<small class="d-block text-muted">${esc(r.nombre_comercial)}</small>` : '') },
            { "data": "presentacion", "render": d => esc(d) },
            {
                "data": "stock_actual", "className": "text-center",
                "render": function (d, t, r) {
                    const vencido = parseInt(r.vencido) > 0 ? `<small class="d-block text-danger">${r.vencido} vencidas</small>` : '';
                    return `<span class="badge badge-light px-3 py-2 border">${d}</span>${vencido}`;
                }
            },
            {
                "data": "proximo_vencimiento",
                "render": (d, t, r) => d ? `${d.split('-').reverse().join('/')} <span class="badge badge-${r.vence_color}">${esc(r.vence_txt)}</span>` : '<span class="text-muted">—</span>'
            },
            {
                "data": null,
                "render": function (r) {
                    const disponible = parseInt(r.disponible), minimo = parseInt(r.stock_minimo);
                    if (disponible === 0) return '<span class="badge badge-danger"><i class="fas fa-times"></i> Agotado</span>';
                    if (disponible <= minimo) return '<span class="badge badge-warning"><i class="fas fa-exclamation-triangle"></i> Stock crítico</span>';
                    return '<span class="badge badge-success"><i class="fas fa-check"></i> Disponible</span>';
                }
            },
            {
                "data": null, "orderable": false, "className": "text-center text-nowrap",
                "render": r => {
                    const datos = `data-id="${r.id}" data-nombre="${esc(r.nombre_generico + ' ' + r.presentacion)}"`;
                    return `<button class="btn btn-sm btn-success btnEntradaMed" ${datos} title="Entrada por compra"><i class="fas fa-truck-loading"></i></button>
                            <button class="btn btn-sm btn-info btnLotesMed" ${datos} title="Lotes y vencimientos"><i class="fas fa-layer-group"></i></button>
                            <button class="btn btn-sm btn-dark btnKardexMed" ${datos} title="Kardex"><i class="fas fa-book"></i></button>`;
                }
            }
        ],
        "responsive": true,
        "language": { "url": "//cdn.datatables.net/plug-ins/1.10.24/i18n/Spanish.json" }
    });

    function cargarAlertas() {
        $.post(actionUrl, { action: 'alertas' }, function (res) {
            if (res.status !== 'success') return;
            ultimasAlertas = res;
            $('#alertaVencidos').text(res.vencidos.length);
            $('#alertaPorVencer').text(res.por_vencer.length);
            $('#alertaMinimo').text(res.bajo_minimo.length);
        }, 'json');
    }
    function refrescar() {
        table.ajax.reload(null, false);
        cargarAlertas();
    }
    cargarAlertas();

    $(document).on('click', '.verAlertas', function (e) {
        e.preventDefault();
        const tipo = $(this).data('tipo');
        const lista = ultimasAlertas[tipo] || [];
        const titulos = { vencidos: 'Lotes vencidos', por_vencer: 'Lotes por vencer', bajo_minimo: 'Medicamentos en o bajo el mínimo' };
        let html = '<p class="text-muted">No hay elementos en esta alerta.</p>';
        if (lista.length) {
            html = '<table class="table table-sm text-left"><tbody>' + lista.map(x => tipo === 'bajo_minimo'
                ? `<tr><td>${esc(x.nombre_generico)} <small class="text-muted">${esc(x.presentacion)}</small></td><td class="text-right">${x.stock_actual} / mín. ${x.stock_minimo}</td></tr>`
                : `<tr><td>${esc(x.nombre_generico)} <small class="text-muted">lote ${esc(x.numero_lote)}</small></td><td>${x.vence_txt}</td><td class="text-right">${x.cantidad_disponible} u.</td></tr>`
            ).join('') + '</tbody></table>';
        }
        Swal.fire({ title: titulos[tipo], html: html, width: 650 });
    });

    // Nuevo medicamento
    $('#formMedicamento').on('submit', function (e) {
        e.preventDefault();
        $.post(actionUrl, $(this).serialize(), function (res) {
            if (res.status === 'success') {
                Swal.fire('Guardado', res.message, 'success');
                $('#formMedicamento')[0].reset();
                refrescar();
            } else {
                Swal.fire('Atención', res.message, res.status === 'warning' ? 'warning' : 'error');
            }
        }, 'json');
    });

    // Entrada por compra
    $(document).on('click', '.btnEntradaMed', function () {
        $('#formEntrada')[0].reset();
        $('#entradaMedicamentoId').val($(this).data('id'));
        $('#entradaNombre').text($(this).data('nombre'));
        $('#modalEntrada').modal('show');
    });
    $('#formEntrada').on('submit', function (e) {
        e.preventDefault();
        $.post(actionUrl, $(this).serialize(), function (res) {
            if (res.status === 'success') {
                $('#modalEntrada').modal('hide');
                Swal.fire('Entrada registrada', res.message, 'success');
                refrescar();
            } else {
                Swal.fire('Atención', res.message, 'warning');
            }
        }, 'json');
    });

    // Lotes
    let medicamentoLotes = null;
    function cargarLotes() {
        $('#lotesCuerpo').html('<tr><td colspan="7" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i></td></tr>');
        $.post(actionUrl, { action: 'lotes', medicamento_id: medicamentoLotes }, function (res) {
            if (res.status !== 'success') {
                $('#lotesCuerpo').html(`<tr><td colspan="7" class="text-danger text-center">${esc(res.message)}</td></tr>`);
                return;
            }
            if (!res.lotes.length) {
                $('#lotesCuerpo').html('<tr><td colspan="7" class="text-center text-muted py-3">Sin lotes. Registre una entrada.</td></tr>');
                return;
            }
            $('#lotesCuerpo').html(res.lotes.map(l => {
                const vencido = l.fecha_vencimiento && l.estado_txt === 'Vencido' && parseInt(l.cantidad_disponible) > 0;
                const datos = `data-id="${l.id}" data-lote="${esc(l.numero_lote)}" data-vence="${l.fecha_vencimiento || ''}" data-disponible="${l.cantidad_disponible}"`;
                return `<tr class="${parseInt(l.cantidad_disponible) === 0 ? 'text-muted' : ''}">
                    <td><strong>${esc(l.numero_lote)}</strong></td>
                    <td>${l.vence_txt}</td>
                    <td><span class="badge badge-${l.estado_color}">${esc(l.estado_txt)}</span></td>
                    <td class="text-right">${l.cantidad_inicial}</td>
                    <td class="text-right"><strong>${l.cantidad_disponible}</strong></td>
                    <td><small>${esc(l.proveedor || '')}</small></td>
                    <td class="text-center text-nowrap">
                        <button class="btn btn-xs btn-outline-primary btnAjusteLote" ${datos} title="Ajuste de inventario"><i class="fas fa-balance-scale"></i></button>
                        <button class="btn btn-xs btn-outline-secondary btnEditarLote" ${datos} title="Corregir lote o vencimiento"><i class="fas fa-pen"></i></button>
                        ${vencido ? `<button class="btn btn-xs btn-danger btnBajaLote" ${datos} title="Dar de baja por vencimiento"><i class="fas fa-trash"></i> Baja</button>` : ''}
                    </td></tr>`;
            }).join(''));
        }, 'json');
    }
    $(document).on('click', '.btnLotesMed', function () {
        medicamentoLotes = $(this).data('id');
        $('#lotesNombre').text($(this).data('nombre'));
        $('#modalLotes').modal('show');
        cargarLotes();
    });
    function enviarLote(datos, exito) {
        $.post(actionUrl, datos, function (res) {
            Swal.fire(res.status === 'success' ? 'Listo' : 'Atención', res.message, res.status === 'success' ? 'success' : 'warning');
            if (res.status === 'success') {
                cargarLotes();
                refrescar();
            }
        }, 'json');
    }
    $(document).on('click', '.btnAjusteLote', function () {
        const id = $(this).data('id'), lote = $(this).data('lote');
        Swal.fire({
            title: `Ajuste del lote ${lote}`,
            html: `<select id="swAjusteSentido" class="form-control mb-2"><option value="-">Restar (pérdida, avería, conteo menor)</option><option value="+">Sumar (conteo mayor)</option></select>
                   <input id="swAjusteCantidad" type="number" min="1" class="form-control mb-2" placeholder="Cantidad">
                   <input id="swAjusteMotivo" type="text" class="form-control" placeholder="Motivo (ej: conteo físico del mes)">`,
            showCancelButton: true, confirmButtonText: 'Registrar ajuste', cancelButtonText: 'Cancelar',
            preConfirm: () => ({ sentido: $('#swAjusteSentido').val(), cantidad: $('#swAjusteCantidad').val(), motivo: $('#swAjusteMotivo').val() })
        }).then(r => { if (r.isConfirmed) enviarLote($.extend({ action: 'ajuste', lote_id: id }, r.value)); });
    });
    $(document).on('click', '.btnEditarLote', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Corregir lote',
            html: `<input id="swLoteNumero" type="text" class="form-control mb-2" value="${esc($(this).data('lote'))}" placeholder="Número de lote">
                   <input id="swLoteVence" type="date" class="form-control" value="${$(this).data('vence') || ''}">`,
            showCancelButton: true, confirmButtonText: 'Guardar', cancelButtonText: 'Cancelar',
            preConfirm: () => ({ numero_lote: $('#swLoteNumero').val(), fecha_vencimiento: $('#swLoteVence').val() })
        }).then(r => { if (r.isConfirmed) enviarLote($.extend({ action: 'editar_lote', lote_id: id }, r.value)); });
    });
    $(document).on('click', '.btnBajaLote', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: '¿Dar de baja el lote vencido?',
            text: `Se descontarán ${$(this).data('disponible')} unidades del lote ${$(this).data('lote')} y quedará registrado en el kardex.`,
            icon: 'warning', showCancelButton: true, confirmButtonText: 'Sí, dar de baja', cancelButtonText: 'Cancelar'
        }).then(r => { if (r.isConfirmed) enviarLote({ action: 'baja_vencido', lote_id: id }); });
    });

    // Kardex
    function cargarKardex() {
        const id = $('#kardexMedicamentoId').val(), desde = $('#kardexDesde').val(), hasta = $('#kardexHasta').val();
        $('#kardexCsv').attr('href', `${actionUrl}?action=kardex_csv&medicamento_id=${id}&desde=${desde}&hasta=${hasta}`);
        $('#kardexCuerpo').html('<tr><td colspan="8" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i></td></tr>');
        $('#kardexPie').empty();
        $.post(actionUrl, { action: 'kardex', medicamento_id: id, desde: desde, hasta: hasta }, function (res) {
            if (res.status !== 'success') {
                $('#kardexCuerpo').html(`<tr><td colspan="8" class="text-danger text-center">${esc(res.message)}</td></tr>`);
                return;
            }
            let html = `<tr class="table-secondary"><td colspan="6"><em>Saldo anterior al ${desde.split('-').reverse().join('/')}</em></td><td class="text-right"><strong>${res.saldo_anterior}</strong></td><td></td></tr>`;
            html += res.movimientos.map(m => `<tr>
                <td class="text-nowrap">${m.fecha_txt}</td>
                <td>${esc(m.tipo_txt)}${m.observacion ? `<small class="d-block text-muted">${esc(m.observacion)}</small>` : ''}</td>
                <td>${esc(m.documento || '')}</td>
                <td>${esc(m.numero_lote || '')}${m.vence_txt ? `<small class="d-block text-muted">vence ${m.vence_txt}</small>` : ''}</td>
                <td class="text-right text-success">${parseInt(m.entrada) ? m.entrada : ''}</td>
                <td class="text-right text-danger">${parseInt(m.salida) ? m.salida : ''}</td>
                <td class="text-right"><strong>${m.saldo}</strong></td>
                <td><small>${esc(m.usuario || 'Sistema')}</small></td></tr>`).join('');
            if (!res.movimientos.length) {
                html += '<tr><td colspan="8" class="text-center text-muted">Sin movimientos en el periodo.</td></tr>';
            }
            $('#kardexCuerpo').html(html);
            $('#kardexPie').html(`<tr><th colspan="4" class="text-right">Totales del periodo</th><th class="text-right text-success">${res.entradas}</th><th class="text-right text-danger">${res.salidas}</th><th colspan="2"></th></tr>`);
        }, 'json');
    }
    $(document).on('click', '.btnKardexMed', function () {
        $('#kardexMedicamentoId').val($(this).data('id'));
        $('#kardexNombre').text($(this).data('nombre'));
        $('#modalKardex').modal('show');
        cargarKardex();
    });
    $('#formKardex').on('submit', function (e) { e.preventDefault(); cargarKardex(); });
});
