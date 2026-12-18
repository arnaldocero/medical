// Consentimientos informados (consentimientos.php)
$(document).ready(function () {
    const $pagina = $('#paginaConsentimientos');
    if (!$pagina.length) return;

    const url = 'ajax/consentimientos_action.php';
    const C = window.CONSENTIMIENTOS;
    const yo = Number($pagina.data('yo'));
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html().replace(/"/g, '&quot;');
    const fecha = (f) => f ? `${f.slice(8, 10)}/${f.slice(5, 7)}/${f.slice(0, 4)} ${f.slice(11, 16)}` : '';

    function responder(res, alTerminar) {
        if (res.status === 'success') return alTerminar(res);
        Swal.fire('Atención', res.message, 'warning');
    }
    const sinConexion = () => Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error');
    const pedir = (datos, f) => $.getJSON(url, datos, r => responder(r, f)).fail(sinConexion);
    function guardar(datos, f, $form) {
        const $b = $form ? $form.find('button').prop('disabled', true) : $();
        return $.post(url, datos, r => { $b.prop('disabled', false); responder(r, f); }, 'json').fail(() => { $b.prop('disabled', false); sinConexion(); });
    }

    /* ---------------------------------------------------------------- Lista */
    function cargar() {
        pedir($('#formFiltroCons').serialize() + '&action=listar', function (res) {
            $('#conFilas').html(res.data.length ? res.data.map(function (c) {
                const b = (cls, color, texto) => `<button class="btn btn-xs btn-${color} ${cls}" data-id="${c.id}">${texto}</button> `;
                const pendiente = c.estado === 'pendiente';
                const detalle = [];
                if (c.firmado) detalle.push(`${fecha(c.firmado)}, ${c.canal === 'enlace' ? 'por enlace' : 'en pantalla'}${c.representa ? ', firmó un representante' : ''}`);
                if (c.motivo_cierre) detalle.push(esc(c.motivo_cierre));
                if (pendiente && c.envio) { const [medio, destino, cuando] = c.envio.split('|'); detalle.push(`${medio === 'correo' ? 'Correo' : 'WhatsApp'} a ${esc(destino)}, ${fecha(cuando)}`); }
                if (['pendiente', 'firmado', 'rechazado'].includes(c.estado) && !c.firmado_medico) detalle.push('<span class="text-danger">Falta la firma del profesional</span>');
                return `<tr><td>${esc(c.titulo)}<small class="d-block text-muted">N.º ${c.id} · ${fecha(c.creado)} · ${esc(c.sede)}</small></td>
                    <td>${esc(c.paciente)}<small class="d-block text-muted">${esc(c.documento_identidad)}</small></td><td>${esc(c.medico)}</td>
                    <td><span class="badge badge-${C.estados[c.estado][1]}">${C.estados[c.estado][0]}</span>${detalle.map(d => `<small class="d-block">${d}</small>`).join('')}</td>
                    <td class="text-right">${pendiente ? b('con-pantalla', 'success', 'Firmar aquí') + b('con-enviar', 'primary', 'Enviar enlace') : ''}
                        ${Number(c.medico_id) === yo && !c.firmado_medico && ['pendiente', 'firmado', 'rechazado'].includes(c.estado) ? b('con-profesional', 'outline-success', 'Firmar como profesional') : ''}
                        <a class="btn btn-xs btn-outline-secondary" target="_blank" href="consentimiento_pdf.php?ver=1&id=${c.id}">Ver</a>
                        ${pendiente ? b('con-anular', 'outline-danger', 'Anular') : ''}${c.estado === 'firmado' ? b('con-revocar', 'outline-danger', 'Revocar') : ''}</td></tr>`;
            }).join('') + (res.data.length === 200 ? '<tr><td colspan="5" class="text-center text-muted">Se muestran los últimos 200. Use el buscador para ver otros.</td></tr>' : '')
                : '<tr><td colspan="5" class="text-center text-muted py-3">No hay consentimientos.</td></tr>');
        });
    }
    $('#formFiltroCons').on('submit', e => { e.preventDefault(); cargar(); });
    $('#conEstado').on('change', cargar);
    // Al volver de la pestaña de firma se ve el resultado
    document.addEventListener('visibilitychange', () => { if (!document.hidden) cargar(); });

    /* ---------------------------------------------------------------- Nuevo */
    $('#cnPaciente').select2({ theme: 'bootstrap4', dropdownParent: $('#modalCons'), width: '100%', placeholder: 'Escriba el nombre o el documento', minimumInputLength: 3,
        language: { inputTooShort: () => 'Escriba al menos 3 letras o números', noResults: () => 'No está registrado en esta sede', searching: () => 'Buscando...' },
        ajax: { url: url, delay: 300, dataType: 'json', data: p => ({ action: 'pacientes', q: p.term }), processResults: r => ({ results: r.results || [] }) } });

    function abrirNuevo(cita) {
        $('#formCons')[0].reset();
        $('#cnPaciente').empty();
        $('#cnTexto').prop('hidden', true);
        $('#cnCita').val(cita ? cita.id : '');
        if (cita) {
            $('#cnPaciente').append(new Option(cita.paciente, cita.paciente_id, true, true)).trigger('change');
            $('#cnMedico').val(cita.medico_id);
        }
        $('#modalCons').modal('show');
    }
    let textoOriginal = '';
    function preparar() {
        const d = { action: 'preparar', paciente_id: $('#cnPaciente').val(), medico_id: $('#cnMedico').val(), plantilla_id: $('#cnPlantilla').val() };
        if (!d.paciente_id || !d.medico_id || !d.plantilla_id) return;
        const llenar = () => pedir(d, function (r) {
            $('#cnTitulo').val(r.titulo);
            $('#cnContenido').val(r.contenido);
            textoOriginal = $('#cnContenido').val();
            $('#cnTexto').prop('hidden', false);
        });
        if ($('#cnTexto').prop('hidden') || $('#cnContenido').val() === textoOriginal) return llenar();
        Swal.fire({ title: '¿Cargar de nuevo la plantilla?', text: 'Se pierde lo que escribió en el texto.', icon: 'question', showCancelButton: true, confirmButtonText: 'Cargar', cancelButtonText: 'Dejar mi texto' })
            .then(r => { if (r.isConfirmed) llenar(); });
    }
    $('#btnNuevoCons').on('click', () => abrirNuevo(null));
    $('#cnPaciente, #cnMedico, #cnPlantilla').on('change', preparar);
    $('#formCons').on('submit', function (e) {
        e.preventDefault();
        if ($('#cnTexto').prop('hidden')) return Swal.fire('Atención', 'Elija el paciente, el profesional y la plantilla.', 'warning');
        guardar($(this).serialize() + '&action=crear', function (r) {
            $('#modalCons').modal('hide');
            cargar();
            Swal.fire({ title: r.message, text: '¿Cómo va a firmar el paciente?', icon: 'success', showCancelButton: true, showDenyButton: true, confirmButtonText: 'Aquí, en pantalla', denyButtonText: 'Enviarle el enlace', denyButtonColor: '#007bff', cancelButtonText: 'Después' })
                .then(x => { if (x.isConfirmed) firmarAqui(r.id); else if (x.isDenied) abrirEnvio(r.id); });
        }, $(this));
    });
    if (C.cita) { abrirNuevo(C.cita); history.replaceState(null, '', 'consentimientos.php'); }

    /* ---------------------------------------------------------------- Firma y envío */
    function firmarAqui(id) {
        const ventana = window.open('', '_blank');   // se abre ya, para que el navegador no la bloquee
        guardar({ action: 'enlace', canal: 'pantalla', id: id }, function (r) {
            if (ventana) { ventana.opener = null; ventana.location = r.url; } else { location.href = r.url; }
        }).always(r => { if (ventana && (!r || r.status !== 'success')) ventana.close(); });
    }
    let envio = null;
    function abrirEnvio(id) {
        guardar({ action: 'enlace', canal: 'enlace', id: id }, function (r) {
            envio = { id: id, token: r.token, mensaje: r.mensaje };
            $('#ceAyuda').text(`Para ${r.paciente}. Vence el ${fecha(r.expira).slice(0, 10)}. Los enlaces anteriores de este documento ya no sirven.`);
            $('#ceTelefono').val(r.telefono || '');
            $('#ceCorreo').val(r.email || '');
            $('#ceUrl').val(r.url);
            $('#modalConsEnvio').modal('show');
        });
    }
    $pagina.on('click', '.con-pantalla', function () { firmarAqui($(this).data('id')); });
    $pagina.on('click', '.con-enviar', function () { abrirEnvio($(this).data('id')); });
    $('#formConsCorreo').on('submit', function (e) {
        e.preventDefault();
        guardar({ action: 'enviar_correo', id: envio.id, token: envio.token, email: $('#ceCorreo').val() }, r => { Swal.fire('Enviado', r.message, 'success'); cargar(); }, $(this));
    });
    $('#formConsWhatsapp').on('submit', function (e) {
        e.preventDefault();
        const ventana = window.open('', '_blank');
        guardar({ action: 'registrar_whatsapp', id: envio.id, token: envio.token, telefono: $('#ceTelefono').val() }, function (r) {
            const destino = `https://wa.me/${r.destino}?text=${encodeURIComponent(envio.mensaje)}`;
            if (ventana) { ventana.opener = null; ventana.location = destino; } else { location.href = destino; }
            cargar();
        }, $(this)).always(r => { if (ventana && (!r || r.status !== 'success')) ventana.close(); });
    });
    $('#ceCopiar').on('click', function () {
        const campo = document.getElementById('ceUrl');
        campo.select();
        (navigator.clipboard ? navigator.clipboard.writeText(campo.value) : Promise.reject()).catch(() => document.execCommand('copy')).then(() => toastr.success('Enlace copiado'));
    });

    function pedirMotivo(titulo, texto, boton, datos) {
        Swal.fire({ title: titulo, text: texto, input: 'text', inputPlaceholder: 'Motivo', inputAttributes: { maxlength: 500 }, icon: 'warning', showCancelButton: true, confirmButtonText: boton, cancelButtonText: 'Volver',
            inputValidator: v => (v || '').trim().length < 5 ? 'Escriba el motivo.' : undefined })
            .then(r => { if (r.isConfirmed) guardar(Object.assign({ motivo: r.value }, datos), res => { Swal.fire('Listo', res.message, 'success'); cargar(); }); });
    }
    $pagina.on('click', '.con-anular', function () { pedirMotivo('¿Anular este consentimiento?', 'El enlace que se haya enviado deja de servir.', 'Sí, anular', { action: 'anular', id: $(this).data('id') }); });
    $pagina.on('click', '.con-revocar', function () { pedirMotivo('¿El paciente revoca su consentimiento?', 'El documento firmado se conserva con esta anotación.', 'Registrar revocatoria', { action: 'revocar', id: $(this).data('id') }); });

    /* ---------------------------------------------------------------- Firma del profesional */
    const firma = RecuadroFirma(document.getElementById('cfLienzo'));
    let porFirmar = 0;
    $pagina.on('click', '.con-profesional', function () { porFirmar = $(this).data('id'); $('#modalConsFirma').modal('show'); });
    $('#modalConsFirma').on('shown.bs.modal', firma.limpiar);
    $('#cfBorrar').on('click', firma.limpiar);
    const firmarProfesional = (datos) => guardar(Object.assign({ action: 'firmar_profesional', id: porFirmar }, datos), r => { $('#modalConsFirma').modal('hide'); Swal.fire('Listo', r.message, 'success'); cargar(); }, $('#formConsFirma'));
    $('#formConsFirma').on('submit', function (e) {
        e.preventDefault();
        if (!firma.hayFirma()) return Swal.fire('Atención', 'Dibuje su firma en el recuadro.', 'warning');
        firmarProfesional({ firma: firma.imagen() });
    });
    $('#cfAnterior').on('click', () => firmarProfesional({ usar_anterior: 1 }));

    /* ---------------------------------------------------------------- Plantillas */
    function abrirPlantilla(p) {
        const $f = $('#formConsPlantilla');
        $f[0].reset();
        $f.find('[name=id]').val(p ? p.id : '');
        $('#cpNombre').val(p ? p.nombre : '');
        $('#cpContenido').val(p ? p.contenido : '');
        $('#cpModeloBloque').prop('hidden', !!p);
        $('#tituloConsPl').text(p ? 'Editar plantilla' : 'Nueva plantilla');
        $('#modalConsPlantilla').modal('show');
    }
    $('#btnNuevaPlantilla').on('click', () => abrirPlantilla(null));
    $pagina.on('click', '.con-editar-pl', function () { pedir({ action: 'plantilla', id: $(this).data('id') }, r => abrirPlantilla(r.plantilla)); });
    $pagina.on('click', '.con-estado-pl', function () { guardar({ action: 'plantilla_estado', id: $(this).data('id') }, recargarPlantillas); });
    $('#cpModelo').on('change', function () { if (this.value) $('#cpContenido').val(C.modelos[this.value]); });
    $('.cp-variable').on('click', function () {
        const t = document.getElementById('cpContenido');
        t.setRangeText($(this).data('v'), t.selectionStart, t.selectionEnd, 'end');
        t.focus();
    });
    $('#formConsPlantilla').on('submit', function (e) { e.preventDefault(); guardar($(this).serialize() + '&action=plantilla_guardar', recargarPlantillas, $(this)); });
    function recargarPlantillas() { location.hash = 'conPlantillas'; location.reload(); }
    if (location.hash === '#conPlantillas') { $('a[href="#conPlantillas"]').tab('show'); history.replaceState(null, '', 'consentimientos.php'); }

    cargar();
});
