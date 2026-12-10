$(document).ready(function () {
    if (!$('#paginaParticular').length || !$('#formParticular').length) return;

    const url = 'ajax/particular_action.php';
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    const pesos = (v) => '$ ' + Math.round(parseFloat(v || 0)).toLocaleString('es-CO');
    const metodos = { EFECTIVO: 'Efectivo', TARJETA: 'Tarjeta', TRANSFERENCIA: 'Transferencia' };

    // Buscadores
    $('#parPaciente').select2({
        theme: 'bootstrap4', placeholder: 'Buscar paciente por nombre o documento', allowClear: true, minimumInputLength: 2,
        ajax: { url: url, dataType: 'json', delay: 300, data: p => ({ action: 'buscar_pacientes', q: p.term }), processResults: d => ({ results: d.results || [] }) },
        language: { inputTooShort: () => 'Escriba al menos 2 letras o números', noResults: () => 'Sin resultados: use el botón "Nuevo"', searching: () => 'Buscando...' }
    });
    $('#parServicios').select2({ theme: 'bootstrap4', placeholder: 'Consulta, procedimiento u otro servicio' });
    $('#npMunicipio').select2({ theme: 'bootstrap4', dropdownParent: $('#modalNuevoPaciente') });

    function modo() { return $('input[name="modo"]:checked').val(); }

    function recalcular() {
        let total = 0;
        $('#parServicios option:selected').each(function () { total += parseFloat($(this).data('precio')) || 0; });
        $('#parTotal').text(pesos(total)).data('total', total);
        const efectivo = $('#parMetodo').val() === 'EFECTIVO';
        $('#bloqueRecibido').toggle(efectivo);
        const recibido = parseFloat($('#parRecibido').val()) || 0;
        if (efectivo && recibido > 0) {
            const cambio = recibido - total;
            $('#parCambio').prop('hidden', false).toggleClass('alert-danger', cambio < 0).toggleClass('alert-light', cambio >= 0)
                .html(cambio < 0 ? `<strong>Faltan ${pesos(-cambio)}</strong>` : `Cambio a devolver: <strong class="h5">${pesos(cambio)}</strong>`);
        } else {
            $('#parCambio').prop('hidden', true);
        }
    }

    function cargarCitas() {
        const pacienteId = $('#parPaciente').val();
        $('#parCita').html('<option value="">Seleccione primero el paciente</option>');
        if (!pacienteId) return;
        $.post(url, { action: 'citas_por_pagar', paciente_id: pacienteId }, function (res) {
            const citas = res.data || [];
            let html = citas.length ? '<option value="">Seleccione la cita...</option>' : '<option value="">El paciente no tiene citas pendientes de pago</option>';
            citas.forEach(c => { html += `<option value="${c.id}" data-servicio="${c.servicio_id || ''}">${esc(c.texto)}</option>`; });
            $('#parCita').html(html);
            if (citas.length === 1) {
                $('#parCita').val(String(citas[0].id)).trigger('change');
            }
        }, 'json');
    }

    $('#parPaciente').on('change', function () {
        const d = $(this).select2('data')[0];
        $('#parInfoPaciente').html(d && d.id ? (d.eps ? `Afiliado a <strong>${esc(d.eps)}</strong>; se le cobra como particular.` : 'Paciente particular.') : 'Busque por nombre o número de documento.');
        cargarCitas();
    });
    $('input[name="modo"]').on('change', function () {
        $('#bloqueAhora').prop('hidden', modo() !== 'ahora');
        $('#bloqueCita').prop('hidden', modo() !== 'cita');
    });
    $('#parCita').on('change', function () {
        const servicio = $(this).find(':selected').data('servicio');
        if (servicio) {
            $('#parServicios').val([String(servicio)]).trigger('change');
        }
    });
    $('#parServicios, #parMetodo').on('change', recalcular);
    $('#parRecibido').on('input', recalcular);

    // Paciente nuevo
    $('#formNuevoPaciente').on('submit', function (e) {
        e.preventDefault();
        $.post(url, $(this).serialize(), function (res) {
            if (res.status !== 'success') {
                Swal.fire('Atención', res.message, 'warning');
                return;
            }
            $('#modalNuevoPaciente').modal('hide');
            $('#formNuevoPaciente')[0].reset();
            const opcion = new Option(res.paciente.text, res.paciente.id, true, true);
            $('#parPaciente').append(opcion).trigger('change');
            toastr.success(res.message);
        }, 'json');
    });

    // Cobrar
    $('#formParticular').on('submit', function (e) {
        e.preventDefault();
        const total = $('#parTotal').data('total') || 0;
        if (!$('#parPaciente').val()) return Swal.fire('Atención', 'Seleccione o registre el paciente.', 'warning');
        if (!($('#parServicios').val() || []).length) return Swal.fire('Atención', 'Seleccione al menos un servicio.', 'warning');
        if (modo() === 'cita' && !$('#parCita').val()) return Swal.fire('Atención', 'Seleccione la cita que va a pagar.', 'warning');
        if (total <= 0) return Swal.fire('Atención', 'Los servicios elegidos no tienen precio particular. Configúrelo en Gestión servicios.', 'warning');

        Swal.fire({
            title: `Cobrar ${pesos(total)}`,
            text: `Medio de pago: ${metodos[$('#parMetodo').val()]}. Se emitirá la factura.`,
            icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, cobrar', cancelButtonText: 'Cancelar'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            const datos = $('#formParticular').serializeArray();
            datos.push({ name: 'action', value: 'cobrar' }, { name: 'paciente_id', value: $('#parPaciente').val() });
            $('#btnCobrar').prop('disabled', true);
            $.post(url, $.param(datos), function (res) {
                $('#btnCobrar').prop('disabled', false);
                if (res.status !== 'success') {
                    Swal.fire('No se pudo cobrar', res.message, 'error');
                    return;
                }
                const cambio = res.cambio !== null ? `<p class="h4 mt-2">Cambio: <strong>${pesos(res.cambio)}</strong></p>` : '';
                Swal.fire({
                    title: `Factura ${esc(res.numero)}`, icon: 'success',
                    html: `<p>${esc(res.message)}</p>${cambio}`,
                    showCancelButton: true, confirmButtonText: '<i class="fas fa-print"></i> Imprimir factura', cancelButtonText: 'Cerrar'
                }).then(function (r2) {
                    if (r2.isConfirmed) window.open('generar_pdf.php?id=' + res.factura_id, '_blank');
                });
                $('#parPaciente').val(null).trigger('change');
                $('#parServicios').val(null).trigger('change');
                $('#parMotivo, #parRecibido').val('');
                recalcular();
                cargarHoy();
            }, 'json').fail(function () {
                $('#btnCobrar').prop('disabled', false);
                Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error');
            });
        });
    });

    // Cobros de hoy
    function cargarHoy() {
        $.getJSON(url, { action: 'hoy' }, function (res) {
            if (res.status !== 'success') {
                $('#parHoy').html(`<tr><td colspan="7" class="text-center text-danger">${esc(res.message)}</td></tr>`);
                return;
            }
            $('#parTotales').html(Object.keys(metodos).map(k => `<div class="flex-fill p-2 text-center border-right"><small class="d-block text-muted">${metodos[k]}</small><strong>${pesos(res.totales[k])}</strong></div>`).join('')
                + `<div class="flex-fill p-2 text-center bg-light"><small class="d-block text-muted">Total del día</small><strong class="text-success">${pesos(res.total)}</strong></div>`);
            if (!res.data.length) {
                $('#parHoy').html('<tr><td colspan="7" class="text-center text-muted py-3">Aún no hay cobros particulares hoy.</td></tr>');
                return;
            }
            const colores = { 'En Sala': 'warning', 'En Consulta': 'info', 'Atendida': 'success', 'Asignada': 'secondary' };
            $('#parHoy').html(res.data.map(f => `<tr class="${f.estado === 'ANULADA' ? 'text-muted' : ''}">
                <td class="text-nowrap">${f.hora}</td>
                <td><strong>${esc(f.numero_factura)}</strong>${f.estado === 'ANULADA' ? ' <span class="badge badge-danger">Anulada</span>' : ''}
                    ${f.estado_dian === 'aceptado' ? '<small class="d-block text-success"><i class="fas fa-check"></i> DIAN</small>' : ''}</td>
                <td class="text-uppercase">${esc(f.paciente)}<small class="d-block text-muted text-normal">${esc(f.servicios || '')}</small></td>
                <td class="text-right">${pesos(f.total)}</td>
                <td><small>${metodos[f.metodo_pago] || esc(f.metodo_pago)}</small></td>
                <td>${f.estado_cita ? `<span class="badge badge-${colores[f.estado_cita] || 'light'}">${esc(f.estado_cita)}</span>` : ''}</td>
                <td><a href="generar_pdf.php?id=${f.id}" target="_blank" class="btn btn-xs btn-outline-secondary" title="Imprimir factura"><i class="fas fa-print"></i></a></td>
            </tr>`).join(''));
        });
    }
    $('#btnRefrescarHoy').on('click', cargarHoy);

    recalcular();
    cargarHoy();
});
