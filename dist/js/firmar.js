// Página pública de firma (firmar.php). No usa el resto del sistema.
$(function () {
    const token = location.hash.slice(1);
    const $error = $('#error');
    const firma = RecuadroFirma(document.getElementById('lienzo'));
    let documento = '';
    window.addEventListener('hashchange', () => location.reload());   // abrieron otro enlace en esta misma pestaña

    function avisar(texto) {
        $error.text(texto).prop('hidden', !texto);
        if (texto) $error[0].scrollIntoView({ block: 'center' });
    }
    function pedir(datos, alTerminar, siFalla) {
        avisar('');
        const $b = $('button').prop('disabled', true);
        $.post('ajax/firmar_action.php', Object.assign({ t: token, documento: documento }, datos), null, 'json')
            .done(function (r) { $b.prop('disabled', false); if (r.status === 'success') return alTerminar(r); avisar(r.message); if (siFalla) siFalla(); })
            .fail(function () { $b.prop('disabled', false); avisar('No hay conexión. Revise su internet e intente de nuevo.'); })
            .always(() => $('#cargando').prop('hidden', true));
    }
    function mostrar(r, reciente) {
        $('#formDocumento').prop('hidden', true);
        $('#clinica').text(r.clinica);
        $('#titulo').text(r.titulo);
        $('#datos').text(`Paciente: ${r.paciente} · Profesional: ${r.medico} · ${r.sede}`);
        $('#documento').html(r.texto);     // HTML armado y escapado en el servidor
        $('#firmas').html(r.firmas);
        $('#contenido').prop('hidden', false);
        const pendiente = r.estado === 'pendiente';
        $('#btnImprimir').prop('hidden', pendiente);
        $('#formFirma').prop('hidden', !pendiente);
        if (!pendiente) {
            $('#listo').prop('hidden', !reciente).text(r.estado === 'rechazado' ? 'Quedó registrado que no acepta. Ya puede cerrar esta página.' : 'Documento firmado. Ya puede cerrar esta página.');
            document.title = r.titulo;
            window.scrollTo(0, 0);
            return;
        }
        if (r.menor) {
            $('#quien').val('representante');
            $('#bloqueQuien, #bloqueRepMotivo').prop('hidden', true);
            $('#avisoMenor').prop('hidden', false);
        }
        cambiarQuien();
        firma.limpiar();
    }
    function cambiarQuien() {
        const rep = $('#quien').val() === 'representante';
        $('#bloqueRepresentante').prop('hidden', !rep).find('input, select').prop('required', rep);
        $('#repMotivo').prop('required', rep && !$('#bloqueRepMotivo').prop('hidden'));
    }

    if (!token) { $('#cargando').prop('hidden', true); avisar('El enlace está incompleto. Ábralo de nuevo desde el mensaje que recibió.'); return; }
    pedir({ action: 'abrir' }, function (r) {
        if (!r.pide) return mostrar(r);
        $('#clinica').text(r.clinica);
        $('#formDocumento').prop('hidden', false);
        $('#documentoPaciente').trigger('focus');
    });
    $('#formDocumento').on('submit', function (e) {
        e.preventDefault();
        documento = $('#documentoPaciente').val();
        pedir({ action: 'abrir' }, mostrar);
    });

    $('#quien').on('change', cambiarQuien);
    $('#btnBorrar').on('click', firma.limpiar);
    $('#btnNoAcepto').on('click', () => { $('#bloqueRechazo').prop('hidden', false); $('#motivo').trigger('focus'); });
    $('#btnImprimir').on('click', () => window.print());
    // Al girar el celular cambia el tamaño del recuadro: se firma de nuevo
    let ancho = window.innerWidth;
    $(window).on('resize', function () { if (window.innerWidth !== ancho) { ancho = window.innerWidth; if (!$('#formFirma').prop('hidden')) firma.limpiar(); } });

    $('#formFirma').on('submit', function (e) {
        e.preventDefault();
        const boton = e.originalEvent && e.originalEvent.submitter;
        const decision = boton && boton.value === 'rechaza' ? 'rechaza' : 'acepta';
        if (!firma.hayFirma()) return avisar('Dibuje su firma en el recuadro.');
        const datos = { action: 'firmar', decision: decision, firma: firma.imagen() };
        $(this).serializeArray().forEach(c => { datos[c.name] = c.value; });
        pedir(datos, (r) => mostrar(r, true));
    });
});
