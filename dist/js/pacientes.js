$(document).ready(function () {
    // 1. Inicializar DataTable con Responsividad y Control de Caché
    const tabla = $('#tablaPacientes').DataTable({
        "language": {
            "url": "https://cdn.datatables.net/plug-ins/1.13.5/i18n/es-ES.json"
        },
        "responsive": true, // Habilita la adaptación a móviles
        "autoWidth": false, // Evita que la tabla fuerce el ancho
        "scrollX": true     // Permite desplazamiento horizontal si hay demasiadas columnas
    });

    // Ubicación (RIPS): país, municipio y zona con buscador; municipio y zona solo para residentes en Colombia
    if ($.fn.select2) {
        $('.select2-rips').select2({ theme: 'bootstrap4', width: '100%', dropdownParent: $('#modalPaciente') });
    }
    function refrescarUbicacion() {
        const colombia = $('select[name="pais_residencia"]').val() === '170';
        $('.grupoColombia').toggle(colombia);
        $('select[name="municipio_residencia"], select[name="zona_residencia"]').prop('required', colombia);
        $('.select2-rips').trigger('change.select2');
    }
    $(document).on('change', 'select[name="pais_residencia"]', refrescarUbicacion);

    // 2. Abrir Modal en Modo CREACIÓN
    // Usamos delegación de eventos en 'document' para asegurar que funcione incluso si el DOM cambia
    $(document).on('click', '#btnNuevoPaciente', function () {
        console.log("Activado: Modal Nuevo Paciente"); 
        
        // Limpiamos el formulario solo si existe en el DOM
        if ($('#formPaciente').length) {
            $('#formPaciente')[0].reset();
        }
        $('#idPacienteEdit').val('');
        $('#idUsuarioEdit').val('');

        refrescarUbicacion();
        $('#modalTitlePaciente').text('Registrar Nuevo Paciente');
        $('#modalPaciente .modal-header').removeClass('bg-warning').addClass('bg-primary');
        $('#btnGuardar').removeClass('btn-warning').addClass('btn-primary').text('Guardar Registro');
        
        $('#inputPassword').attr('required', true).attr('placeholder', '');
        $('#labelPassword').text('Contraseña *');

        $('#modalPaciente').modal('show');
    });

    // 3. Abrir Modal en Modo EDICIÓN (Clase aislada para evitar Script Collision)
    $('#tablaPacientes').on('click', '.btnEditarPaciente', function (e) {
        e.preventDefault(); // Previene comportamientos por defecto del botón
        console.log("Activado: Modal Editar Paciente"); 
        
        if ($('#formPaciente').length) {
            $('#formPaciente')[0].reset();
        }

        const id = $(this).data('id');
        const uid = $(this).data('uid');

        $('#idPacienteEdit').val(id);
        $('#idUsuarioEdit').val(uid);

        $('#modalTitlePaciente').text('Modificar Información del Paciente');
        $('#modalPaciente .modal-header').removeClass('bg-primary').addClass('bg-warning');
        $('#btnGuardar').removeClass('btn-primary').addClass('btn-warning').text('Guardar Cambios');
        
        $('#inputPassword').removeAttr('required').attr('placeholder', 'Dejar en blanco para no modificar');
        $('#labelPassword').text('Contraseña (Opcional)');

        // Inyección de campos desde los data-attributes
        $('input[name="nombre"]').val($(this).data('nombre'));
        $('input[name="email"]').val($(this).data('email'));
        $('input[name="usuario"]').val($(this).data('user'));
        $('#rol_id_paciente').val($(this).data('rol'));
        $('#estado_paciente').val($(this).data('estado'));

        // attr (no .data()) para conservar ceros iniciales del documento
        $('input[name="documento_identidad"]').val($(this).attr('data-doc'));
        $('select[name="tipo_documento"]').val($(this).attr('data-tipodoc') || 'CC');
        $('select[name="tipo_usuario"]').val($(this).attr('data-tipousuario') || '');
        $('select[name="pais_residencia"]').val($(this).attr('data-paisres') || '170');
        $('select[name="municipio_residencia"]').val($(this).attr('data-municipio') || '');
        $('select[name="zona_residencia"]').val($(this).attr('data-zona') || '02');
        $('select[name="pais_origen"]').val($(this).attr('data-paisorigen') || '170');
        refrescarUbicacion();
        $('input[name="fecha_nacimiento"]').val($(this).data('fnac'));
        $('select[name="genero"]').val($(this).data('genero'));
        $('select[name="tipo_sangre"]').val($(this).data('sangre'));
        $('input[name="telefono_contacto"]').val($(this).data('tel'));
        $('select[name="eps_id"]').val($(this).data('eps'));
        $('input[name="direccion"]').val($(this).data('dir'));
        
        $('input[name="contacto_emergencia_nombre"]').val($(this).data('emernombre'));
        $('input[name="contacto_emergencia_telefono"]').val($(this).data('emertel'));

        $('#modalPaciente').modal('show');
    });

    // 4. Envío del Formulario (Crear o Editar)
    $('#formPaciente').on('submit', function (e) {
        e.preventDefault();

        const btn = $('#btnGuardar');
        const textoOriginal = btn.text();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Procesando...');

        const esEdicion = $('#idPacienteEdit').val() !== '';
        const actionUrl = esEdicion ? 'ajax/pacientes_action.php?action=editar' : 'ajax/pacientes_action.php?action=crear';

        $.ajax({
            url: actionUrl,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success') {
                    Swal.fire({
                        title: '¡Operación Exitosa!',
                        text: res.message,
                        icon: 'success'
                    }).then(() => {
                        location.reload();
                    });
                } else if (res.status === 'vincular') {
                    // El paciente existe en otra sede: ofrecer vincularlo a la sede actual
                    btn.prop('disabled', false).text(textoOriginal);
                    Swal.fire({
                        title: 'Paciente ya registrado',
                        text: res.message,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, vincular a esta sede',
                        cancelButtonText: 'Cancelar'
                    }).then((r) => {
                        if (!r.isConfirmed) return;
                        $.post('ajax/pacientes_action.php?action=vincular', { documento: res.documento }, function (v) {
                            Swal.fire(v.status === 'success' ? '¡Vinculado!' : 'Atención', v.message, v.status === 'success' ? 'success' : 'warning')
                                .then(() => { if (v.status === 'success') location.reload(); });
                        }, 'json');
                    });
                } else {
                    Swal.fire('Atención', res.message, 'warning');
                    btn.prop('disabled', false).text(textoOriginal);
                }
            },
            error: function () {
                Swal.fire('Error Técnico', 'Ocurrió un problema de red o de servidor.', 'error');
                btn.prop('disabled', false).text(textoOriginal);
            }
        });
    });

    // 5. Desactivar / Eliminar Paciente (Clase aislada)
    $('#tablaPacientes').on('click', '.btnEliminarPaciente', function () {
        const id = $(this).data('id');
        const uid = $(this).data('uid');
        const nombre = $(this).data('nombre');

        Swal.fire({
            title: `¿Eliminar a ${nombre}?`,
            text: "El paciente será desactivado del sistema para no romper su historial clínico.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Sí, desactivar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: 'ajax/pacientes_action.php?action=eliminar',
                    type: 'POST',
                    data: { id: id, usuario_id: uid },
                    dataType: 'json',
                    success: function (res) {
                        if (res.status === 'success') {
                            Swal.fire('Removido', res.message, 'success').then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    },
                    error: function () {
                        Swal.fire('Error Técnico', 'No se pudo procesar la baja del registro.', 'error');
                    }
                });
            }
        });
    });

    // 6. Cargar Historial Clínico
    $('#tablaPacientes').on('click', '.btnHistorial', function () {
        const paciente_id = $(this).data('id');
        const nombre = $(this).data('nombre');$('#lblNombrePacienteHistorial').text(nombre);
        $('#contenedorHistorial').html('<div class="text-center my-4"><i class="fas fa-spinner fa-spin fa-2x text-indigo"></i><p class="mt-2">Cargando historial médico...</p></div>');
        $('#modalHistorialClinico').modal('show');

        $.ajax({
            url: 'ajax/pacientes_action.php?action=obtener_historial',
            type: 'POST',
            data: { paciente_id: paciente_id },
            dataType: 'html',
            success: function (htmlResponse) {
                $('#contenedorHistorial').html(htmlResponse);
            },
            error: function () {
                $('#contenedorHistorial').html('<div class="alert alert-danger"><i class="fas fa-exclamation-triangle"></i> Error al recuperar registros médicos.</div>');
            }
        });
    });

    // 7. Imprimir o Exportar PDF
    $('#btnImprimirHistorial').on('click', function () {
        const nombrePaciente = $('#lblNombrePacienteHistorial').text();
        const contenidoHistorial = $('#contenedorHistorial').html();

        if (!contenidoHistorial || contenidoHistorial.includes('alert-info') || contenidoHistorial.includes('fa-spinner')) {
            Swal.fire('Atención', 'No hay registros clínicos para generar el documento.', 'warning');
            return;
        }

        const popup = window.open('', '_blank', 'width=900,height=750');
        popup.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Historia Clínica - ${nombrePaciente}</title>
                <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css">
                <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
                <style>
                    body { background-color: #fff !important; color: #000 !important; font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; padding: 25px; }
                    .card { border: 1px solid #ddd !important; box-shadow: none !important; margin-bottom: 20px !important; page-break-inside: avoid; }
                    .card-header { background-color: #f7f7f7 !important; border-bottom: 1px solid #ddd !important; }
                    .text-indigo { color: #6610f2 !important; }
                    .badge { border: 1px solid #000; color: #000 !important; background: transparent !important; }
                    .badge-success { background-color: #28a745 !important; color: #fff !important; border: none; }
                    .badge-danger { background-color: #dc3545 !important; color: #fff !important; border: none; }
                    .blockquote-footer { color: #333 !important; background-color: #f8f9fa !important; border: 1px solid #e9ecef; }
                    .card-teal { border-top: 3px solid #20c997 !important; }
                    .text-teal { color: #20c997 !important; }
                    .bg-teal { background-color: #20c997 !important; color: #fff !important; }
                    .od-svg { max-width: 100% !important; }
                    .ant-lectura td, .ant-lectura th { padding: 2px 6px !important; }
                    .table-active, .table-active > th { background-color: #e9ecef !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                    svg { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                    @media print {
                        .no-print { display: none !important; }
                        body { padding: 0; }
                    }
                </style>
            </head>
            <body>
                <div class="container-fluid">
                    <div class="row mb-4">
                        <div class="col-12 text-center">
                            <h2 class="font-weight-bold">REPORTE CONSOLIDADO DE HISTORIA CLÍNICA</h2>
                            <h4 class="text-secondary">Paciente: <strong>${nombrePaciente}</strong></h4>
                            <p class="small text-muted">Generado el: ${new Date().toLocaleDateString()} a las ${new Date().toLocaleTimeString()}</p>
                            <hr style="border-top: 2px solid #333;">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-12">${contenidoHistorial}</div>
                    </div>
                </div>
                <script>
                    window.onload = function() {
                        // Convenciones del odontograma desplegadas en el impreso
                        document.querySelectorAll("details").forEach(function (d) { d.open = true; });
                        setTimeout(function() {
                            window.print();
                            window.close();
                        }, 500);
                    };
                <\/script>
            </body>
            </html>
        `);
        popup.document.close();
    });
});