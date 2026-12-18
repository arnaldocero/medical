$(function () {
    if (!$('#paginaMiAsistente').length) return;
    const url = 'ajax/mi_asistente_action.php';

    function enviar(datos, $boton) {
        $boton.prop('disabled', true);
        $.post(url, datos, null, 'json')
            .done(function (res) {
                if (res.status !== 'success') {
                    Swal.fire('No se pudo completar', res.message, 'warning');
                    return;
                }
                Swal.fire('Listo', res.message, 'success').then(() => location.reload());
            })
            .fail(xhr => Swal.fire('Error', (xhr.responseJSON || {}).message || 'No se pudo conectar con el servidor.', 'error'))
            .always(() => $boton.prop('disabled', false));
    }

    function abrir(a) {
        $('#formAsistente')[0].reset();
        $('#tituloAsistente').text(a ? 'Editar asistente' : 'Crear asistente');
        $('#asiId').val(a ? a.id : '');
        if (a) {
            $('#asiNombre').val(a.nombre);
            $('#asiTipoDoc').val(a.tipo_documento || 'CC');
            $('#asiDocumento').val(a.documento_identidad);
            $('#asiEmail').val(a.email);
            $('#asiTelefono').val(a.telefono);
            $('#asiUsuario').val(a.usuario);
        }
        $('#asiPassword').prop('required', !a);
        $('#asiPasswordReq').toggle(!a);
        $('#asiPasswordNota').text(a ? 'Déjela vacía para conservar la actual.' : 'Mínimo 8 caracteres.');
        $('#modalAsistente').modal('show');
    }

    $('#btnNuevoAsistente').on('click', () => abrir(null));
    $('.btnEditarAsistente').on('click', function () { abrir($(this).data('asistente')); });
    $('#formAsistente').on('submit', function (e) {
        e.preventDefault();
        enviar($(this).serialize(), $(this).find('[type="submit"]'));
    });
    $('.btnEstadoAsistente').on('click', function () {
        const $b = $(this), datos = { action: $b.data('action'), id: $b.data('id') };
        if (datos.action === 'reactivar') return enviar(datos, $b);
        Swal.fire({
            title: '¿Desactivar a su asistente?', text: $b.data('nombre') + ' dejará de entrar al sistema de inmediato.', icon: 'warning',
            showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Sí, desactivar', cancelButtonText: 'Cancelar'
        }).then(r => { if (r.isConfirmed) enviar(datos, $b); });
    });
});
