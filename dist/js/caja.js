// Arqueo de caja (caja.php)
$(document).ready(function () {
    const $pagina = $('#paginaCaja');
    if (!$pagina.length) return;

    const url = 'ajax/caja_action.php';
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    const pesos = (v) => { const n = Math.round(Number(v) || 0); return (n < 0 ? '-' : '') + '$' + Math.abs(n).toLocaleString('es-CO'); };
    const medios = { EFECTIVO: 'Efectivo', TARJETA: 'Tarjeta', TRANSFERENCIA: 'Transferencia' };
    let cierre = null;   // { id, esperado }

    function textoDiferencia(d) {
        if (d === 0) return '<span class="text-success">Cuadra</span>';
        return d > 0 ? `<span class="text-info">Sobran ${pesos(d)}</span>` : `<span class="text-danger">Faltan ${pesos(-d)}</span>`;
    }

    function enviar($form, datos, alTerminar) {
        const $btn = $form.find('button').not('[data-dismiss]').prop('disabled', true);
        $.post(url, datos, function (res) {
            $btn.prop('disabled', false);
            if (res.status === 'success') return alTerminar(res);
            Swal.fire('Atención', res.message, 'warning');
        }, 'json').fail(() => { $btn.prop('disabled', false); Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error'); });
    }

    $('#formAbrirCaja').on('submit', function (e) {
        e.preventDefault();
        enviar($(this), $(this).serialize() + '&action=abrir', () => { location.href = $pagina.data('volver') || 'caja.php'; });
    });

    $('#btnMovimiento').on('click', () => { $('#formMovimiento')[0].reset(); $('#modalMovimiento').modal('show'); });
    $('#formMovimiento').on('submit', function (e) {
        e.preventDefault();
        enviar($(this), $(this).serialize() + '&action=movimiento', () => location.reload());
    });

    // Cierre
    $pagina.on('click', '.btnCerrarCaja', function () {
        $.getJSON(url, { action: 'detalle', id: $(this).data('id') }, function (res) {
            if (res.status !== 'success') return Swal.fire('Atención', res.message, 'warning');
            cierre = { id: res.caja.id, esperado: res.totales.esperado };
            $('#tituloCierre').text(`Cerrar la caja de ${res.caja.usuario}`);
            $('#cierreObs').val('');
            $('#cierreLineas').html(Object.keys(medios).map(m => `<tr data-medio="${m}">
                <td><label class="mb-0" for="contado${m}">${medios[m]}</label>${m === 'EFECTIVO' ? `<small class="d-block text-muted">Incluye la base de ${pesos(res.caja.base)}</small>` : ''}</td>
                <td class="text-right">${pesos(cierre.esperado[m])}</td>
                <td><input type="number" class="form-control cierre-contado" id="contado${m}" name="contado_${m.toLowerCase()}" ${m === 'EFECTIVO' ? 'min="0"' : ''} step="any" required value="${m !== 'EFECTIVO' && cierre.esperado[m] <= 0 ? cierre.esperado[m] : ''}"></td>
                <td class="text-right text-nowrap cierre-dif"></td></tr>`).join(''));
            calcularCierre();
            $('#modalCierre').modal('show');
        });
    });
    function calcularCierre() {
        let hay = false;
        $('#cierreLineas tr').each(function () {
            const v = $(this).find('input').val();
            const d = v === '' ? null : Math.round(Number(v) - cierre.esperado[$(this).data('medio')]);
            if (d) hay = true;
            $(this).find('.cierre-dif').html(d === null ? '' : textoDiferencia(d));
        });
        $('#cierreObs').prop('required', hay);
        $('#cierreObsAyuda').text(hay ? '(obligatorias: explique la diferencia)' : '(opcional)');
    }
    $('#cierreLineas').on('input', 'input', calcularCierre);
    $('#formCierre').on('submit', function (e) {
        e.preventDefault();
        enviar($(this), $(this).serialize() + '&action=cerrar&id=' + cierre.id, function (res) {
            $('#modalCierre').modal('hide');
            Swal.fire({ title: res.cuadra ? 'Caja cerrada' : 'Caja cerrada con diferencias', text: res.message, icon: res.cuadra ? 'success' : 'info',
                showCancelButton: true, confirmButtonText: '<i class="fas fa-print"></i> Imprimir arqueo', cancelButtonText: 'Listo' })
                .then(r => { if (r.isConfirmed) window.open('caja_pdf.php?id=' + res.id, '_blank'); location.reload(); });
        });
    });

    // Lista de arqueos
    function cargarLista() {
        $.getJSON(url, { action: 'lista', desde: $('#cajaDesde').val(), hasta: $('#cajaHasta').val() }, function (res) {
            const filas = res.data || [];
            const suma = { efectivo: 0, tarjeta: 0, transferencia: 0 };
            $('#cajaLista').html(filas.length ? filas.map(c => {
                Object.keys(suma).forEach(k => { suma[k] += c[k]; });
                const difs = c.diferencias ? Object.entries(c.diferencias).filter(([, d]) => d !== 0) : [];
                const resultado = c.abierta
                    ? `<span class="badge badge-${c.vencida ? 'danger' : 'primary'}">${c.vencida ? 'Sin cerrar' : 'Abierta'}</span>`
                    : (difs.length ? difs.map(([m, d]) => `<small class="d-block">${m}: ${textoDiferencia(d)}</small>`).join('') : '<span class="badge badge-success">Cuadra</span>');
                return `<tr><td>${esc(c.usuario)}<small class="d-block text-muted">${esc(c.sede)}</small></td><td><small class="d-block">${c.apertura}</small>${c.cierre ? `<small class="d-block text-muted">${c.cierre}</small>` : ''}</td>
                    <td class="text-right">${pesos(c.efectivo)}</td><td class="text-right">${pesos(c.tarjeta)}</td><td class="text-right">${pesos(c.transferencia)}</td>
                    <td class="text-right font-weight-bold">${pesos(c.efectivo + c.tarjeta + c.transferencia)}</td><td>${resultado}</td>
                    <td class="text-right text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="caja_pdf.php?id=${c.id}" target="_blank" title="Ver e imprimir" aria-label="Ver e imprimir"><i class="fas fa-print"></i></a>
                    ${c.abierta ? `<button class="btn btn-sm btn-outline-danger btnCerrarCaja" data-id="${c.id}"><i class="fas fa-lock"></i> Cerrar</button>` : ''}</td></tr>`;
            }).join('') : `<tr><td colspan="8" class="text-center text-muted py-3">${esc(res.message || 'No hay arqueos en esas fechas.')}</td></tr>`);
            $('#cajaListaTotal').html(filas.length > 1 ? `<tr class="bg-light"><th colspan="2">Total cobrado</th><th class="text-right">${pesos(suma.efectivo)}</th><th class="text-right">${pesos(suma.tarjeta)}</th>
                <th class="text-right">${pesos(suma.transferencia)}</th><th class="text-right">${pesos(suma.efectivo + suma.tarjeta + suma.transferencia)}</th><th colspan="2"></th></tr>` : '');
        });
    }
    $('#formFiltroCaja').on('submit', function (e) { e.preventDefault(); cargarLista(); });
    cargarLista();
});
