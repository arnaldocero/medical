// Modal "Inactivos" de Gestión Usuarios y Gestión Médicos (layout/modal_inactivos.php)
$(function () {
    const $modal = $('#modalInactivos');
    if (!$modal.length) return;

    $('#buscarInactivos').on('input', function () {
        const q = this.value.toLowerCase();
        $modal.find('tbody tr').each(function () { $(this).toggle($(this).text().toLowerCase().includes(q)); });
    });

    $modal.on('click', '.btnReactivar', function () {
        const $b = $(this);
        Swal.fire({
            title: '¿Reactivar a ' + $('<div>').text($b.data('nombre')).html() + '?', text: 'Volverá a entrar al sistema y contará en el límite de la clínica.',
            icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, reactivar', cancelButtonText: 'Cancelar'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $b.prop('disabled', true);
            $.post('ajax/reactivar_usuario.php', { tipo: $modal.data('tipo'), id: $b.data('id') }, null, 'json')
                .done(function (res) {
                    if (res.status === 'success') return Swal.fire('Reactivado', res.message, 'success').then(() => location.reload());
                    Swal.fire('No se pudo reactivar', res.message, 'warning');
                })
                .fail(xhr => Swal.fire('Error', (xhr.responseJSON || {}).message || 'No se pudo conectar con el servidor.', 'error'))
                .always(() => $b.prop('disabled', false));
        });
    });
});
