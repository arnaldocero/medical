$(document).ready(function() {

    // Función encargada de renderizar la tabla con filtros activos
    function cargarCitasControl() {
        const fecha = $('#filtroFecha').val();
        const centro_id = $('#filtroCentro').val();

        $('#divTablaCitasControl').html('<div class="p-4 text-center text-muted"><i class="fas fa-sync fa-spin"></i> Cargando agenda diaria...</div>');

        $.post('ajax/listar_citas_control.php', { fecha: fecha, centro_id: centro_id, paciente: $('#filtroPaciente').val() }, function(data) {
            $('#divTablaCitasControl').html(data);
        });
    }

    // Evento de clic en el botón de actualización o filtros
    $('#btnBuscarCitas').on('click', function() {
        cargarCitasControl();
    });

    $('#filtroPaciente').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cargarCitasControl(); } });
    $('#filtroPaciente').on('search', function () { if (!this.value) cargarCitasControl(); });
    $('#filtroFecha').on('change', function () { $('#filtroPaciente').val(''); cargarCitasControl(); });

    // Cargar la lista de manera automática al abrir la pantalla (solo en Control de Estados)
    if ($('#divTablaCitasControl').length) {
        cargarCitasControl();
    }

    // Evento Delegado: Detectar clics en botones de cambio de estado
    $(document).on('click', '.btnCambiarEstado', function() {
        const citaId = $(this).data('id');
        const nuevoEstado = $(this).data('estado');

        procesarCambio(citaId, nuevoEstado);
    });

    // --- Cancelar y reprogramar (ajax/cambios_cita_action.php) ---
    const urlCambios = 'ajax/cambios_cita_action.php';
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    let cambio = null;   // { id, accion }
    let consulta = 0;    // solo cuenta la última búsqueda de horas

    function abrirCambio(id, accion) {
        $.getJSON(urlCambios, { action: 'preparar', id: id }, function (res) {
            if (res.status !== 'success') return Swal.fire('Atención', res.message, 'warning');
            const impide = res['no_' + accion];
            if (impide) return Swal.fire('No se puede ' + accion, impide, 'info');
            const reprograma = accion === 'reprogramar';
            const c = res.cita;
            cambio = { id: id, accion: accion };
            $('#formCambioCita')[0].reset();
            $('#tituloCambioCita').text(reprograma ? 'Reprogramar cita' : 'Cancelar cita');
            $('#ccResumen').html(`<strong>${esc(c.paciente)}</strong><br>${esc(c.cuando)} con ${esc(c.medico)}, ${esc(c.sede)}` + (c.factura ? `<br><span class="text-success">Pagada, factura ${esc(c.factura)}. Conserva el pago.</span>` : ''));
            $('#ccReprogramar').prop('hidden', !reprograma).find('select, input').prop('required', reprograma).prop('disabled', !reprograma);
            $('#ccMedico').html(res.medicos.map(m => `<option value="${m.id}">${esc(m.nombre)}</option>`).join(''));
            if (res.medicos.some(m => Number(m.id) === c.medico_id)) $('#ccMedico').val(String(c.medico_id));
            $('#ccCambios').html(res.cambios.length ? '<strong>Cambios anteriores</strong>' + res.cambios.map(x => `<div>Era el ${esc(x.antes)}. ${esc(x.motivo)} (${esc(x.usuario || '')}, ${esc(x.fecha)})</div>`).join('') : '');
            $('#btnCambioCita').prop('disabled', false).attr('class', 'btn btn-' + (reprograma ? 'primary' : 'danger')).text(reprograma ? 'Reprogramar' : 'Cancelar la cita');
            cargarHoras();
            $('#modalCambioCita').modal('show');
        });
    }
    $(document).on('click', '.btnReprogramarCita', function () { abrirCambio($(this).data('id'), 'reprogramar'); });
    $(document).on('click', '.btnCancelarCita', function () { abrirCambio($(this).data('id'), 'cancelar'); });

    function cargarHoras() {
        const n = ++consulta;
        const fecha = $('#ccFecha').val();
        $('#ccSinHoras').prop('hidden', true);
        $('#ccHora').html('<option value="">' + (fecha ? 'Buscando...' : 'Elija la fecha') + '</option>');
        if (!fecha || !cambio) return;
        $.getJSON(urlCambios, { action: 'horas', id: cambio.id, medico_id: $('#ccMedico').val(), fecha: fecha }, function (res) {
            if (n !== consulta) return;
            if (res.status !== 'success') {
                $('#ccHora').html('<option value="">Sin horarios</option>');
                $('#ccSinHoras').text(res.message).prop('hidden', false);
                return;
            }
            $('#ccHora').html('<option value="">Seleccione...</option>' + res.horas.map(h => `<option value="${h.valor}">${h.formato}</option>`).join(''));
        });
    }
    $('#ccFecha, #ccMedico').on('change', cargarHoras);

    $('#formCambioCita').on('submit', function (e) {
        e.preventDefault();
        const $btn = $('#btnCambioCita').prop('disabled', true);
        $.post(urlCambios, $(this).serialize() + '&action=' + cambio.accion + '&id=' + cambio.id, function (res) {
            $btn.prop('disabled', false);
            if (res.status !== 'success') {
                Swal.fire('Atención', res.message, 'warning');
                if (cambio.accion === 'reprogramar') cargarHoras();
                return;
            }
            $('#modalCambioCita').modal('hide');
            Swal.fire(cambio.accion === 'reprogramar' ? 'Cita reprogramada' : 'Cita cancelada', res.message, 'success');
            cargarCitasControl();
        }, 'json').fail(function () {
            $btn.prop('disabled', false);
            Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error');
        });
    });

    // Función interna encargada de despachar la petición AJAX al procesador
    function procesarCambio(id, estado) {
        $.ajax({
            url: 'ajax/cambiar_estado_cita.php', // El procesador backend que construimos en el paso anterior
            type: 'POST',
            data: { id: id, estado: estado },
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    Swal.fire('¡Éxito!', res.message, 'success');
                    cargarCitasControl(); // Volver a refrescar el listado automáticamente
                } else {
                    Swal.fire('Error', res.message, 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error');
            }
        });
    }
});