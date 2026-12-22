$(document).ready(function() {

    // ==========================================
    // VARIABLES GLOBALES INTERNAS
    // ==========================================
    let datosOdontograma = [];
    let renglonHCIndex = 0;

    // ==========================================
    // 1. CÁLCULO DINÁMICO DEL IMC
    // ==========================================
    $('.vital-calc').on('input', function() {
        const peso = parseFloat($('#peso').val());
        const estatura = parseFloat($('#estatura').val());

        if (peso > 0 && estatura > 0) {
            const imc = peso / (estatura * estatura);
            $('#imc').val(imc.toFixed(2));
        } else {
            $('#imc').val('');
        }
    });

    // ==========================================
    // 2. LOGÍSTICA DE MEDICAMENTOS (HISTORIA CLÍNICA)
    // ==========================================
    
    // Vías de administración (Decreto 780 de 2016: la fórmula debe indicar la vía)
    const VIAS_HTML = '<option value="">Seleccione...</option>' + ['Oral', 'Sublingual', 'Tópica', 'Oftálmica', 'Ótica', 'Nasal', 'Inhalada', 'Intramuscular', 'Intravenosa',
        'Subcutánea', 'Rectal', 'Vaginal', 'Transdérmica', 'Intradérmica', 'Bucal / enjuague'].map(v => `<option value="${v}">${v}</option>`).join('');

    // Órdenes: buscar en los servicios de la clínica o escribir el examen
    const escOrd = (t) => $('<div>').text(t == null ? '' : String(t)).html();
    let ordIndex = 0;
    if ($('#ordServicio').length) {
        $('#ordServicio').select2({ theme: 'bootstrap4', tags: true, placeholder: 'Ej: HEMOGRAMA, RADIOGRAFÍA DE TÓRAX...', allowClear: true,
            createTag: p => { const t = $.trim(p.term); return t ? { id: '|' + t.toUpperCase(), text: t.toUpperCase() + ' (escrito)', newTag: true } : null; } });
        $('#btnAgregarOrden').on('click', function () {
            const v = $('#ordServicio').val();
            if (!v) { Swal.fire('Órdenes', 'Busque o escriba el examen o servicio.', 'warning'); return; }
            const [cups, desc] = [v.split('|')[0], v.split('|').slice(1).join('|')];
            const cat = $('#ordCategoria').val(), catTxt = $('#ordCategoria option:selected').text();
            const cant = Math.max(1, Math.min(99, parseInt($('#ordCantidad').val()) || 1));
            const i = ordIndex++;
            $('#cuerpoOrdenes .fila-vacia').remove();
            $('#cuerpoOrdenes').append(`<tr>
                <td><input type="hidden" name="orden_items[${i}][categoria]" value="${cat}">${escOrd(catTxt)}</td>
                <td><input type="text" name="orden_items[${i}][codigo_cups]" class="form-control form-control-sm" maxlength="10" value="${escOrd(cups)}"></td>
                <td><input type="hidden" name="orden_items[${i}][descripcion]" value="${escOrd(desc)}">${escOrd(desc)}</td>
                <td><input type="number" name="orden_items[${i}][cantidad]" class="form-control form-control-sm" min="1" max="99" value="${cant}"></td>
                <td><input type="text" name="orden_items[${i}][observacion]" class="form-control form-control-sm" maxlength="300" placeholder="Ej: en ayunas"></td>
                <td class="text-center"><button type="button" class="btn btn-danger btn-sm btn-quitar-orden"><i class="fas fa-trash"></i></button></td></tr>`);
            $('#ordServicio').val(null).trigger('change');
            $('#ordCantidad').val(1);
        });
        $(document).on('click', '.btn-quitar-orden', function () {
            $(this).closest('tr').remove();
            if (!$('#cuerpoOrdenes tr').length) $('#cuerpoOrdenes').html('<tr class="fila-vacia"><td colspan="6" class="text-center text-muted">Sin órdenes en esta atención.</td></tr>');
        });
        $('#chkRemitir').on('change', function () {
            $('#bloqueRemision').prop('hidden', !this.checked);
            $('[name=remision_destino], [name=remision_motivo]').prop('required', this.checked);
        });
    }

    // Inicializar buscador select2 de medicamentos para la HC
    $('#buscadorMedicamento_hc').select2({
        theme: 'bootstrap4',
        placeholder: 'Escribe el nombre del medicamento...',
        minimumInputLength: 2,
        ajax: {
            url: 'ajax/formula_action.php',
            dataType: 'json',
            data: function (params) {
                return { action: 'buscar_medicamentos', q: params.term };
            },
            processResults: function (data) {
                return { results: data.results };
            }
        }
    });

    // Agregar medicamentos a la tabla de la Historia Clínica
    $('#btnAgregarMedicamento_hc').on('click', function () {
        let medData = $('#buscadorMedicamento_hc').select2('data')[0];

        if (!medData || !medData.id) {
            Swal.fire('Validación', 'Seleccione un medicamento del catálogo.', 'warning');
            return;
        }

        // Remover fila vacía usando el ID correcto
        $('#filaVacia_hc').remove();

        let nuevaFila = `
            <tr id="renglon_hc_${renglonHCIndex}">
                <td>
                    <input type="hidden" name="med_items[${renglonHCIndex}][medicamento_id]" value="${medData.id}">
                    <strong>${medData.text}</strong>
                </td>
                <td><input type="text" name="med_items[${renglonHCIndex}][dosis]" class="form-control form-control-sm" maxlength="60" placeholder="1 tableta" required></td>
                <td><select name="med_items[${renglonHCIndex}][via]" class="form-control form-control-sm" required>${VIAS_HTML}</select></td>
                <td><input type="text" name="med_items[${renglonHCIndex}][frecuencia]" class="form-control form-control-sm" maxlength="60" list="dlFrecuencias" placeholder="cada 8 horas" required></td>
                <td><input type="text" name="med_items[${renglonHCIndex}][duracion]" class="form-control form-control-sm" maxlength="60" list="dlDuraciones" placeholder="5 días" required></td>
                <td><input type="number" name="med_items[${renglonHCIndex}][cantidad]" class="form-control form-control-sm" min="1" max="9999" required></td>
                <td><input type="text" name="med_items[${renglonHCIndex}][indicaciones]" class="form-control form-control-sm" maxlength="300" placeholder="Ej: después de las comidas"></td>
                <td class="text-center">
                    <button type="button" class="btn btn-danger btn-sm btn-eliminar-item-hc" data-id="${renglonHCIndex}">
                        <i class="fas fa-trash"></i>
                    </button>
                </td>
            </tr>
        `;

        $('#cuerpoFormula_hc').append(nuevaFila);
        renglonHCIndex++;

        // Resetear selectores de fármacos superiores
        $('#buscadorMedicamento_hc').val(null).trigger('change');
        $('#cuerpoFormula_hc tr:last input:first').trigger('focus');
    });

    // Evento para eliminar medicamentos de la tabla en HC
    $(document).on('click', '.btn-eliminar-item-hc', function () {
        let id = $(this).data('id');
        $(`#renglon_hc_${id}`).remove();

        if ($('#cuerpoFormula_hc tr').length === 0) {
            $('#cuerpoFormula_hc').html('<tr id="filaVacia_hc"><td colspan="8" class="text-center text-muted py-3">No se han recetado medicamentos en esta consulta aún.</td></tr>');
        }
    });

    // ==========================================
    // 3. ENVÍO ASÍNCRONO DEL FORMULARIO DE ATENCIÓN
    // ==========================================
    // Si un campo obligatorio está en una pestaña oculta, abrir esa pestaña para que el navegador lo muestre
    const formHC = document.getElementById('formHistoriaClinica');
    if (formHC) {
        formHC.addEventListener('invalid', function (ev) {
            const panel = $(ev.target).closest('.tab-pane');
            if (panel.length && !panel.hasClass('active')) {
                $('#hcTabs a[href="#' + panel.attr('id') + '"]').tab('show');
                setTimeout(() => ev.target.reportValidity(), 200);
            }
        }, true);
    }

    $('#formHistoriaClinica').submit(function(e) {
        e.preventDefault();

        // Validación: Verificar si el diagnóstico principal fue seleccionado
        if ($('#diagnostico_id').val() === '') {
            Swal.fire('Atención', 'Debe seleccionar un diagnóstico principal válido desde el buscador CIE-10.', 'warning');
            return;
        }

        Swal.fire({
            title: '¿Finalizar atención médica?',
            text: "Se guardará el registro clínico, diagnóstico y las recetas asociadas.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#28a745',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Sí, finalizar',
            cancelButtonText: 'Revisar de nuevo'
        }).then((result) => {
            if (result.isConfirmed) {
                const datosFormulario = $(this).serialize();

                $.ajax({
                    url: 'ajax/guardar_historia.php',
                    type: 'POST',
                    dataType: 'json',
                    data: datosFormulario,
                    success: function(res) {
                        if (res.status === 'success') {
                            const docs = res.documentos_html || '';
                            Swal.fire({
                                title: '¡Atención Guardada!',
                                html: res.message + (docs ? '<hr><p class="mb-2">Imprimir para entregar al paciente:</p><div>' + docs + '</div>' : ''),
                                icon: 'success',
                                confirmButtonText: docs ? 'Terminar' : 'Aceptar',
                                allowOutsideClick: !docs
                            }).then(() => {
                                window.location.href = 'panel_medico.php';
                            });
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    },
                    error: function() {
                        Swal.fire('Error', 'No se pudieron registrar los datos clínicos en el servidor.', 'error');
                    }
                });
            }
        });
    });

    // ==========================================
    // 4. BUSCADOR EN TIEMPO REAL CIE-10
    // ==========================================
    let timeoutCie10 = null;

    $('#buscar_cie10').on('keyup', function() {
        clearTimeout(timeoutCie10);
        const query = $(this).val().trim();
        const listaResultados = $('#resultados_cie10');

        if (query.length < 2) {
            listaResultados.hide().empty();
            $('#diagnostico_id').val('');
            return;
        }

        timeoutCie10 = setTimeout(function() {
            $.ajax({
                url: 'ajax/buscar_diagnostico.php',
                type: 'GET',
                dataType: 'json',
                data: { q: query },
                success: function(data) {
                    listaResultados.empty();
                    
                    if (data.length > 0) {
                        data.forEach(function(item) {
                            listaResultados.append(`
                                <button type="button" class="list-group-item list-group-item-action item-cie10" data-id="${item.id}" data-texto="${item.text}">
                                    ${item.text}
                                </button>
                            `);
                        });
                        listaResultados.show();
                    } else {
                        listaResultados.append(`<div class="list-group-item text-muted">No se encontraron diagnósticos.</div>`);
                        listaResultados.show();
                        $('#diagnostico_id').val('');
                    }
                }
            });
        }, 300);
    });

    $(document).on('click', '.item-cie10', function() {
        const id = $(this).data('id');
        const texto = $(this).data('texto');

        $('#buscar_cie10').val(texto);    
        $('#diagnostico_id').val(id);     
        $('#resultados_cie10').hide();    
    });

    // Diagnósticos relacionados (RIPS): mismo buscador CIE-10, uno por campo
    let timeoutCieRel = null;
    $(document).on('keyup', '.buscar-cie-rel', function () {
        const input = $(this);
        const destino = $(input.data('destino'));
        const lista = input.siblings('.resultados-cie-rel');
        const query = input.val().trim();
        clearTimeout(timeoutCieRel);
        destino.val('');
        if (query.length < 2) {
            lista.hide().empty();
            return;
        }
        timeoutCieRel = setTimeout(function () {
            $.getJSON('ajax/buscar_diagnostico.php', { q: query }, function (data) {
                lista.empty();
                if (!data.length) {
                    lista.append('<div class="list-group-item text-muted">No se encontraron diagnósticos.</div>');
                }
                data.forEach(function (item) {
                    lista.append($('<button type="button" class="list-group-item list-group-item-action item-cie-rel"></button>')
                        .text(item.text).attr('data-id', item.id));
                });
                lista.show();
            });
        }, 300);
    });
    $(document).on('click', '.item-cie-rel', function () {
        const grupo = $(this).closest('.form-group');
        const input = grupo.find('.buscar-cie-rel');
        $(input.data('destino')).val($(this).attr('data-id'));
        input.val($(this).text());
        grupo.find('.resultados-cie-rel').hide();
    });
    // Si el texto queda incompleto (no se eligió de la lista), se descarta al salir del campo
    $(document).on('blur', '.buscar-cie-rel', function () {
        const input = $(this);
        setTimeout(function () {
            if (!$(input.data('destino')).val()) {
                input.val('');
            }
        }, 250);
    });

    $(document).click(function(e) {
        if (!$(e.target).closest('.form-group').length) {
            $('#resultados_cie10').hide();
            $('.resultados-cie-rel').hide();
        }
    });

    // ==========================================
    // 5. GESTIÓN DE ANEXOS Y ARCHIVOS ADJUNTOS
    // ==========================================
    const pacienteId = $('input[name="paciente_id"]').val();
    const citaId = $('input[name="cita_id"]').val();

    // Cargar los archivos cargados previamente si el paciente los tiene
    if (pacienteId) {
        listarAdjuntosPaciente(pacienteId);
    }

    // Efecto visual para actualizar la caja de texto file-input de Bootstrap
    $(document).on('change', '#archivo_adjunto', function() {
        let fileName = $(this).val().split('\\').pop();
        $(this).next('.custom-file-label').addClass("selected").html(fileName);
    });

    // Acción asíncrona para cargar el archivo binario independiente del formulario general
    $('#btnSubirArchivo').on('click', function(e) {
        e.preventDefault();

        let fileInput = $('#archivo_adjunto')[0].files[0];
        let nombreDoc = $('#nombre_personalizado').val().trim();
        let tipoDoc = $('#tipo_archivo').val();

        if (!fileInput || nombreDoc === "") {
            Swal.fire('Validación', 'Por favor asigne un descripción al documento y seleccione un archivo válido.', 'warning');
            return;
        }

        let formData = new FormData();
        formData.append('action', 'subir_adjunto');
        formData.append('paciente_id', pacienteId);
        formData.append('historia_id', citaId); 
        formData.append('nombre_personalizado', nombreDoc);
        formData.append('tipo_archivo', tipoDoc);
        formData.append('archivo_adjunto', fileInput);

        $.ajax({
            url: 'ajax/adjuntos_action.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            contentType: false,
            processData: false,
            beforeSend: function() {
                $('#btnSubirArchivo').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Subiendo...');
            },
            success: function(res) {
                $('#btnSubirArchivo').prop('disabled', false).html('<i class="fas fa-cloud-upload-alt"></i> Adjuntar Documento');
                if (res.status === 'success') {
                    Swal.fire('¡Subido!', res.message, 'success');
                    $('#nombre_personalizado').val('');
                    $('#archivo_adjunto').val('').next('.custom-file-label').html('Elegir...');
                    listarAdjuntosPaciente(pacienteId); // Refrescar la tabla automáticamente
                } else {
                    Swal.fire('Atención', res.message, 'warning');
                }
            },
            error: function() {
                $('#btnSubirArchivo').prop('disabled', false).html('<i class="fas fa-cloud-upload-alt"></i> Adjuntar Documento');
                Swal.fire('Error', 'No se pudo conectar con el servidor de archivos.', 'error');
            }
        });
    });

    // Función para renderizar los archivos existentes
    function listarAdjuntosPaciente(pacienteId) {
        if (!pacienteId) return;
        
        $.ajax({
            url: 'ajax/adjuntos_action.php',
            type: 'POST',
            dataType: 'json',
            data: { action: 'listar_adjuntos', paciente_id: pacienteId },
            success: function(res) {
                if (res.status === 'success' && res.data.length > 0) {
                    let html = '';
                    res.data.forEach(function(item) {
                        html += `
                            <tr>
                                <td>${item.fecha}</td>
                                <td><span class="badge badge-secondary">${item.tipo}</span></td>
                                <td>${item.nombre}</td>
                                <td>${item.registrado_por}</td>
                                <td class="text-center">
                                    <div class="btn-group">
                                        <a href="${item.ruta}" target="_blank" class="btn btn-sm btn-info shadow-sm" title="Ver">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <button type="button" class="btn btn-sm btn-danger btnEliminarAdjunto shadow-sm" data-id="${item.id}" title="Eliminar">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        `;
                    });
                    $('#cuerpoAdjuntos').html(html);
                } else {
                    $('#cuerpoAdjuntos').html('<tr><td colspan="5" class="text-center text-muted py-3">El paciente no registra anexos previos.</td></tr>');
                }
            }
        });
    }

    // Acción para eliminar físicamente un anexo
    $(document).on('click', '.btnEliminarAdjunto', function() {
        let idAdjunto = $(this).data('id');
        let pacienteIdLocal = $('input[name="paciente_id"]').val();

        Swal.fire({
            title: '¿Eliminar documento?',
            text: "Esta acción removerá el archivo físico del historial.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: 'ajax/adjuntos_action.php',
                    type: 'POST',
                    dataType: 'json',
                    data: { action: 'eliminar_adjunto', id: idAdjunto },
                    success: function(res) {
                        if (res.status === 'success') {
                            Swal.fire('Eliminado', res.message, 'success');
                            listarAdjuntosPaciente(pacienteIdLocal); 
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    }
                });
            }
        });
    });

    // ==========================================
    // 5b. ANTECEDENTES (config/antecedentes.php)
    // ==========================================
    // En los grupos de lista, el detalle aparece al marcar SÍ
    $(document).on("change", ".ant-item input[type=radio]", function () {
        const $item = $(this).closest(".ant-item");
        const $det = $item.find("input.ant-detalle");
        if (this.value === "SI") { $det.show(); } else if ($det.val().trim() === "") { $det.hide(); }
    });
    // "Resto en NO": marca NO en los ítems del grupo que no tienen respuesta
    $(document).on("click", ".ant-todos-no", function () {
        $(this).closest(".ant-grupo").find(".ant-item").each(function () {
            if (!$(this).find("input[type=radio]:checked").length) {
                const $no = $(this).find("input[value=NO]");
                $no.prop("checked", true).closest("label").addClass("active");
            }
        });
    });

    // ==========================================
    // 6. ODONTOGRAMA (dibujo y convenciones en config/odontograma.php)
    // ==========================================
    if (window.ODONTOGRAMA && $('#od-editor').length) {
        const OD = window.ODONTOGRAMA;
        // dientes: [d] = lista de símbolos del diente completo; caras y bordes: [d][cara] = marca
        const od = { denticion: 'permanente', caras: {}, bordes: {}, dientes: {} };
        OD.inicial.forEach(r => {
            if (r.cara === 'denticion') od.denticion = r.estado;
            else if (r.cara === 'diente') (od.dientes[r.diente] = od.dientes[r.diente] || []).push(r.estado);
            else (OD.estados[r.estado].tipo === 'borde' ? (od.bordes[r.diente] = od.bordes[r.diente] || {}) : (od.caras[r.diente] = od.caras[r.diente] || {}))[r.cara] = r.estado;
        });
        const filasVisibles = { permanente: ['permanente_superior', 'permanente_inferior'], temporal: ['temporal_superior', 'temporal_inferior'],
            mixta: ['permanente_superior', 'temporal_superior', 'temporal_inferior', 'permanente_inferior'] };
        const orden = Object.keys(OD.estados);
        const exclusiva = d => (od.dientes[d] || []).find(e => OD.estados[e].exclusivo);

        function pintarCara($cara, estado) {
            const e = estado ? OD.estados[estado] : null;
            $cara.attr({ fill: e ? e.relleno : '#ffffff', stroke: e && e.borde ? e.borde : '#6c757d', 'stroke-width': e && e.borde ? 2.5 : 1 });
        }
        // Caras, lados y símbolos de un diente (los dibujos vienen de config/odontograma.php)
        function pintarDiente(d) {
            const $g = $('#od-editor .od-diente[data-diente="' + d + '"]');
            $g.find('.od-cara').each(function () { pintarCara($(this), (od.caras[d] || {})[$(this).data('cara')] || null); });
            $g.find('.od-simbolo').remove();
            let html = '';
            Object.keys(od.bordes[d] || {}).forEach(cara => {
                const lado = ['arriba', 'abajo', 'izq', 'der'].find(l => $g.attr('data-' + l) === cara);
                if (lado) html += OD.bordes[od.bordes[d][cara]][lado];
            });
            (od.dientes[d] || []).slice().sort((a, b) => orden.indexOf(a) - orden.indexOf(b)).forEach(e => { html += OD.simbolos[e]; });
            $g[0].insertAdjacentHTML('beforeend', html);
        }
        // Filas de la dentición elegida, en orden y sin huecos
        function mostrarFilas() {
            const visibles = filasVisibles[od.denticion];
            let y = 6;
            $('#od-editor .od-fila').each(function () {
                const ver = visibles.indexOf($(this).data('fila')) > -1;
                $(this).toggle(ver);
                if (ver) { this.setAttribute('transform', 'translate(0,' + y + ')'); y += 72; }
            });
            const svg = $('#od-editor svg')[0], vb = svg.getAttribute('viewBox').split(' ');
            svg.setAttribute('viewBox', vb[0] + ' ' + vb[1] + ' ' + vb[2] + ' ' + (y + 4));
            $('#od-denticion button').removeClass('active').filter('[data-denticion="' + od.denticion + '"]').addClass('active');
        }
        // Índices COP / ceo (misma regla que indicesOdontograma() en config/odontograma.php)
        function calcularIndices() {
            const vacio = () => ({ sanos: 0, C: 0, Cnc: 0, O: 0, P: 0, Ort: 0 });
            const res = { COP: vacio(), ceo: vacio() }, prioridad = ['Ort', 'X', 'P', 'C', 'Cnc', 'O'];
            filasVisibles[od.denticion].forEach(fila => OD.filas[fila].forEach(d => {
                const marcas = (od.dientes[d] || []).concat(Object.values(od.caras[d] || {}), Object.values(od.bordes[d] || {}));
                const clases = marcas.map(e => OD.estados[e].clase);
                const clase = prioridad.find(c => clases.indexOf(c) > -1) || 'sanos';
                if (clase !== 'X') res[d >= 51 ? 'ceo' : 'COP'][clase]++;
            }));
            Object.keys(res).forEach(k => {
                const v = res[k];
                v.total = v.C + v.O + v.P; v.total_modificado = v.total + v.Cnc;
                Object.keys(v).forEach(c => $('#od-indices tr[data-indice="' + k + '"] td[data-c="' + c + '"]').text(v[c]));
            });
        }
        function sincronizar() {
            const datos = [{ diente: 0, cara: 'denticion', estado: od.denticion }];
            Object.keys(od.dientes).forEach(d => od.dientes[d].forEach(e => datos.push({ diente: +d, cara: 'diente', estado: e })));
            [od.caras, od.bordes].forEach(g => Object.keys(g).forEach(d => Object.keys(g[d]).forEach(c => datos.push({ diente: +d, cara: c, estado: g[d][c] }))));
            $('#odontograma_json').val(JSON.stringify(datos));
            calcularIndices();
        }
        // Quita la marca de "el diente no está" cuando se registra algo en él
        function quitarExclusiva(d) {
            if (exclusiva(d)) delete od.dientes[d];
        }

        $('#od-paleta').on('click', '.od-opcion', function () {
            $('#od-paleta .od-opcion').removeClass('active');
            $(this).addClass('active').find('input').prop('checked', true);
        });
        $('#od-editor').on('click', '.od-cara', function () {
            const d = +$(this).closest('.od-diente').data('diente'), cara = $(this).data('cara');
            const estado = $('input[name="dental_status"]:checked').val() || 'caries';
            const info = OD.estados[estado];
            if (estado === 'borrar') {
                if (od.caras[d] && od.caras[d][cara]) delete od.caras[d][cara];
                else if (od.bordes[d] && od.bordes[d][cara]) delete od.bordes[d][cara];
                else delete od.dientes[d];
            } else if (info.tipo === 'diente') {
                const lista = od.dientes[d] || [];
                if (lista.indexOf(estado) > -1) {
                    od.dientes[d] = lista.filter(e => e !== estado);   // segundo clic lo quita
                } else if (info.exclusivo) {
                    od.dientes[d] = [estado]; delete od.caras[d]; delete od.bordes[d];   // el diente no está: nada más aplica
                } else {
                    quitarExclusiva(d);
                    od.dientes[d] = (od.dientes[d] || []).concat(estado);
                }
                if (od.dientes[d] && !od.dientes[d].length) delete od.dientes[d];
            } else {
                if (info.caras_permitidas.indexOf(cara) === -1) {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'info', timer: 3500, showConfirmButton: false,
                        title: `«${info.nombre}» se marca ${info.donde}.` });
                    return;
                }
                const grupo = info.tipo === 'borde' ? od.bordes : od.caras;
                grupo[d] = grupo[d] || {};
                if (grupo[d][cara] === estado) delete grupo[d][cara];
                else { grupo[d][cara] = estado; quitarExclusiva(d); }
            }
            pintarDiente(d);
            sincronizar();
        });
        $('#od-denticion').on('click', 'button', function () {
            od.denticion = $(this).data('denticion');
            mostrarFilas();
            sincronizar();
        });
        $('#od-limpiar').on('click', function () {
            Swal.fire({ title: '¿Limpiar el odontograma?', text: 'Se quitan todas las marcas de esta atención.', icon: 'warning', showCancelButton: true,
                confirmButtonText: 'Sí, limpiar', cancelButtonText: 'Cancelar' }).then(r => {
                if (!r.isConfirmed) return;
                od.caras = {}; od.bordes = {}; od.dientes = {};
                $('#od-editor .od-cara').each(function () { pintarCara($(this), null); });
                $('#od-editor .od-simbolo').remove();
                sincronizar();
            });
        });
        mostrarFilas();
        sincronizar();
    }
    // ==========================================
    // 7. INTERACTIVIDAD EXAMEN DE LA VISTA (NUEVO)
    // ==========================================
    
    // Autoformatear campos de refracción (Esfera, Cilindro, Adición) al perder el foco
    $('input[name^="ref_esfera_"], input[name^="ref_cilindro_"], input[name^="ref_adicion_"]').on('blur', function() {
        let valor = $(this).val().trim();
        if (valor === '') return;

        // Quitar espacios y estandarizar signos
        valor = valor.replace(/\s+/g, '');

        // Si es solo un número entero o decimal sin signo, asumimos positivo (+)
        if (!valor.startsWith('+') && !valor.startsWith('-')) {
            let num = parseFloat(valor);
            if (!isNaN(num)) {
                valor = (num >= 0 ? '+' : '') + num;
            }
        }

        // Forzar dos decimales si es un número válido (Ej: +1.5 -> +1.50)
        let signo = valor.charAt(0);
        let resto = valor.substring(1);
        let numero = parseFloat(resto);

        if (!isNaN(numero) && (signo === '+' || signo === '-')) {
            $(this).val(signo + numero.toFixed(2));
        }
    });

    // Validar y autoformatear el campo Eje agregando el símbolo de grados (°)
    $('input[name^="ref_eje_"]').on('blur', function() {
        let valor = $(this).val().trim().replace('°', '');
        if (valor === '') return;

        let numero = parseInt(valor, 10);
        if (!isNaN(numero)) {
            // Rango estándar del eje óptico: 0 a 180 grados
            if (numero < 0) numero = 0;
            if (numero > 180) numero = 180;
            $(this).val(numero + '°');
        }
    });

});