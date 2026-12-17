/**
 * Registro rápido de paciente (layout/modal_paciente_rapido.php). Al registrar dispara en document
 * 'pacienteRegistrado' con {id, text, eps}; cada pantalla decide cómo seleccionarlo.
 */
$(document).ready(function () {
    const $modal = $('#modalNuevoPaciente');
    if (!$modal.length || !$('#formNuevoPaciente').length) return;

    $('#npMunicipio, #npEps').select2({ theme: 'bootstrap4', dropdownParent: $modal });

    // Régimen: solo cuando se elige EPS (sin EPS el paciente queda como "Particular")
    $('#npEps').on('change', function () {
        const conEps = !!$(this).val();
        if (!$(this).prop('required')) {
            $('#npBloqueRegimen').prop('hidden', !conEps);
        }
        $('#npRegimen').prop('required', conEps);
        if (!conEps) $('#npRegimen').val('');
    });

    // Lo escrito en el buscador de la pantalla se pasa al formulario (documento si son números, si no nombre)
    $modal.on('show.bs.modal', function (e) {
        const texto = ($(e.relatedTarget).data('buscado') || '').toString().trim();
        if (texto) {
            /^\d+$/.test(texto) ? $('#npDoc').val(texto) : $('#npNombre').val(texto.toUpperCase());
        }
    });
    $modal.on('shown.bs.modal', function () {
        ($('#npDoc').val() ? $('#npNombre') : $('#npDoc')).trigger('focus');
    });

    $('#formNuevoPaciente').on('submit', function (e) {
        e.preventDefault();
        const $btn = $(this).find('[type=submit]').prop('disabled', true);
        const datos = $(this).serializeArray();
        const campoCentro = $modal.data('centro-campo');
        if (campoCentro) datos.push({ name: 'centro_id', value: $(campoCentro).val() || '' });
        datos.push({ name: 'origen', value: $('#paginaParticular').length ? 'particular' : 'agenda' });
        $.post('ajax/paciente_rapido.php', $.param(datos), function (res) {
            if (res.status !== 'success') {
                Swal.fire('Atención', res.message, 'warning');
                return;
            }
            $modal.modal('hide');
            $('#formNuevoPaciente')[0].reset();
            $('#npMunicipio, #npEps').val('').trigger('change');
            $(document).trigger('pacienteRegistrado', res.paciente);
            if (window.toastr) toastr.success(res.message); else Swal.fire('Listo', res.message, 'success');
        }, 'json').fail(function () {
            Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });
});
