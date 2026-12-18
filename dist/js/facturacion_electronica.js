$(document).ready(function () {
    if (!$('#paginaFacturaElectronica').length) return;

    const url = 'ajax/facturacion_electronica_action.php';
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    const pesos = (v) => '$ ' + Math.round(parseFloat(v || 0)).toLocaleString('es-CO');
    const estados = {
        firmado: ['Firmada, sin enviar', 'primary'],
        pendiente: ['Sin enviar', 'secondary'], enviado: ['Enviada, esperando DIAN', 'info'], aceptado: ['Aceptada', 'success'],
        rechazado: ['Rechazada', 'danger'], error: ['No enviada', 'warning']
    };

    // Campos según el proveedor
    $('#fe_proveedor').on('change', function () {
        const v = $(this).val();
        $('#avisoSimulado').prop('hidden', v !== 'simulado');
        $('#avisoPropio').prop('hidden', v !== 'dian');
        $('.camposPropio').prop('hidden', v !== 'dian');
        $('.camposFiscales').prop('hidden', v === 'ninguno' || v === 'simulado');
        $('.camposProveedorReal').prop('hidden', ['ninguno', 'simulado', 'dian'].includes(v));
    });
    $('#fe_municipio').select2({ theme: 'bootstrap4', width: '100%' });

    // "No aplica" no se combina con otras responsabilidades
    $('[name="responsabilidades[]"]').on('change', function () {
        if (!this.checked) return;
        $('[name="responsabilidades[]"]').not(this).filter((i, el) => this.value === 'R-99-PN' || el.value === 'R-99-PN').prop('checked', false);
    });

    // Certificado digital
    $('#formCertificadoFE').on('submit', function (e) {
        e.preventDefault();
        const datos = new FormData(this);
        datos.append('action', 'subir_certificado');
        const boton = $(this).find('[type=submit]').prop('disabled', true);
        $.ajax({ url, type: 'POST', data: datos, processData: false, contentType: false, dataType: 'json' })
            .done(function (res) {
                Swal.fire(res.status === 'success' ? 'Listo' : 'Atención', res.message, res.status === 'success' ? 'success' : 'warning')
                    .then(() => { if (res.status === 'success' || res.guardado) location.reload(); });
            })
            .fail(() => Swal.fire('Error', 'No se pudo subir el certificado.', 'error'))
            .always(() => boton.prop('disabled', false));
    });
    $('#btnQuitarCertificado').on('click', function () {
        Swal.fire({ title: '¿Quitar el certificado?', text: 'La sede no podrá firmar documentos hasta subir otro.', icon: 'warning', showCancelButton: true,
            confirmButtonText: 'Sí, quitar', cancelButtonText: 'Cancelar' }).then((r) => {
            if (r.isConfirmed) $.post(url, { action: 'quitar_certificado' }, () => location.reload(), 'json');
        });
    });

    $('#formConfigFE').on('submit', function (e) {
        e.preventDefault();
        const datos = $(this).serializeArray();
        datos.push({ name: 'action', value: 'guardar_config' });
        datos.push({ name: 'envio_automatico', value: $('#fe_automatico').is(':checked') ? '1' : '0' });
        $.post(url, $.param(datos), function (res) {
            Swal.fire(res.status === 'success' ? 'Listo' : 'Atención', res.message, res.status === 'success' ? 'success' : 'warning')
                .then(() => { if (res.status === 'success') location.reload(); });
        }, 'json');
    });

    function buscar() {
        $('#cuerpoFE').html('<tr><td colspan="7" class="text-center py-4"><i class="fas fa-spinner fa-spin"></i> Cargando...</td></tr>');
        $.getJSON(url, { action: 'listar', desde: $('#fe_desde').val(), hasta: $('#fe_hasta').val() }, function (res) {
            if (res.status !== 'success') {
                $('#cuerpoFE').html(`<tr><td colspan="7" class="text-center text-danger py-4">${esc(res.message)}</td></tr>`);
                return;
            }
            if (!res.data.length) {
                $('#cuerpoFE').html('<tr><td colspan="7" class="text-center text-muted py-4">No hay facturas ni notas crédito en este periodo.</td></tr>');
                return;
            }
            $('#cuerpoFE').html(res.data.map(fila).join(''));
        });
    }

    function fila(d) {
        const esNota = d.tipo === 'nota_credito';
        const [txt, color] = estados[d.estado_dian] || estados.pendiente;
        const simulado = d.proveedor === 'simulado' ? ' <span class="badge badge-light border">simulado</span>' : '';
        const mensaje = d.mensaje && d.estado_dian !== 'aceptado' ? `<small class="d-block text-muted" style="max-width:320px; white-space:normal;">${esc(d.mensaje)}</small>` : '';
        const datos = `data-factura="${d.factura_id}" data-nota="${d.nota_id || ''}" data-numero="${esc(d.numero)}"`;
        const accion = d.propio ? (d.estado_dian === 'firmado' ? 'Volver a firmar' : 'Generar y firmar el XML') : `${d.intentos ? 'Reintentar' : 'Enviar'} a la DIAN`;
        const enviar = !d.puede_enviar ? ''
            : `<button class="btn btn-sm btn-info btnEnviarFE" ${datos} title="${accion}" aria-label="${accion}"><i class="fas ${d.propio ? 'fa-file-signature' : 'fa-paper-plane'}"></i></button>`;
        const xml = d.tiene_xml ? `<a class="btn btn-sm btn-outline-primary" href="${url}?action=xml&factura_id=${d.factura_id}&nota_id=${d.nota_id || ''}" title="Descargar XML firmado" aria-label="Descargar XML firmado"><i class="fas fa-file-code"></i></a>` : '';
        return `<tr>
            <td><span class="badge ${esNota ? 'badge-warning' : 'badge-primary'}">${esNota ? 'Nota crédito' : 'Factura'}</span> <strong>${esc(d.numero)}</strong></td>
            <td>${esc(d.fecha_txt)}</td>
            <td class="text-uppercase">${esc(d.paciente)}</td>
            <td class="text-right">${pesos(d.total)}</td>
            <td><span class="badge badge-${color}">${txt}</span>${simulado}${mensaje}</td>
            <td>${d.cufe ? `<code class="small" title="${esc(d.cufe)}">${esc(d.cufe.substring(0, 16))}…</code>` : '<small class="text-muted">—</small>'}</td>
            <td class="text-center text-nowrap">
                <button class="btn btn-sm btn-outline-secondary btnVerFE" ${datos} title="Ver documento"><i class="fas fa-eye"></i></button>
                ${xml}
                ${enviar}
            </td>
        </tr>`;
    }

    $('#formFiltroFE').on('submit', function (e) { e.preventDefault(); buscar(); });

    $(document).on('click', '.btnEnviarFE', function () {
        const boton = $(this).prop('disabled', true);
        $.post(url, { action: 'enviar', factura_id: boton.data('factura'), nota_id: boton.data('nota') || '' }, function (res) {
            const titulo = res.estado === 'firmado' ? 'Firmada, sin enviar' : (res.status === 'success' ? 'Aceptada' : 'No se pudo completar');
            Swal.fire(titulo, res.message, res.estado === 'firmado' ? 'info' : (res.status === 'success' ? 'success' : 'warning'));
            buscar();
        }, 'json').fail(function () {
            boton.prop('disabled', false);
            Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error');
        });
    });

    $(document).on('click', '.btnVerFE', function () {
        $('#feNumeroDoc').text($(this).data('numero'));
        $('#feResumen').html('<div class="text-center py-3"><i class="fas fa-spinner fa-spin"></i></div>');
        $('#feJson').text('');
        $('#modalDocumentoFE').modal('show');
        $.getJSON(url, { action: 'ver', factura_id: $(this).data('factura'), nota_id: $(this).data('nota') || '' }, function (res) {
            if (res.status !== 'success') {
                $('#feResumen').html(`<div class="alert alert-danger">${esc(res.message)}</div>`);
                return;
            }
            let html = '';
            if (res.registro) {
                const [txt, color] = estados[res.registro.estado] || estados.pendiente;
                html += `<div class="alert alert-${color === 'secondary' ? 'light' : color} small">
                    <strong>${txt}</strong> · proveedor ${esc(res.registro.proveedor)} · ambiente ${esc(res.registro.ambiente)} · intentos ${res.registro.intentos}<br>
                    ${res.registro.cufe ? 'CUFE/CUDE: <code>' + esc(res.registro.cufe) + '</code><br>' : ''}${esc(res.registro.mensaje || '')}</div>`;
            }
            if (res.errores.length) {
                html += '<div class="alert alert-warning small"><strong>Datos que faltan para enviarlo:</strong><ul class="mb-0">' + res.errores.map(e => `<li>${esc(e)}</li>`).join('') + '</ul></div>';
            }
            $('#feResumen').html(html || '<div class="alert alert-light small">Aún no se ha enviado. Este es el documento que recibirá el proveedor.</div>');
            $('#feJson').text(res.documento ? JSON.stringify(res.documento, null, 2) : '');
        });
    });

    buscar();
});
