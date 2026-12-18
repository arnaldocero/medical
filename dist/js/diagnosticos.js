$(document).ready(function () {
    const actionUrl = 'ajax/diagnostico_action.php';

    // Inicializar DataTables cargando inicialmente los registros por defecto
    const tabla = $('#tablaDiagnosticos').DataTable({
        "ajax": {
            "url": actionUrl,
            "type": "POST",
            "data": function(d) {
                // Inyectamos dinámicamente el valor del input personalizado en la petición AJAX
                d.action = "listar";
                d.search = $('#searchDiag').val();
            },
            "dataSrc": ""
        },
        "columns": [
            { "data": "codigo_cie", "className": "text-bold text-success" },
            { "data": "descripcion", "render": $.fn.dataTable.render.text() },
            { "data": "version" }
        ],
        "dom": "tpi", // Quitamos el buscador nativo de DataTables para usar el nuestro de alto rendimiento
        "language": { "url": "https://cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json" }
    });

    // Evento dinámico: Al escribir en la barra de búsqueda, recargamos la tabla vía AJAX
    let delayTimer;
    $('#searchDiag').on('keyup', function () {
        clearTimeout(delayTimer);
        // Esperamos 350ms después de que el usuario deje de escribir para no saturar el servidor (Debounce)
        delayTimer = setTimeout(function() {
            tabla.ajax.reload(null, false);
        }, 350);
    });

});
