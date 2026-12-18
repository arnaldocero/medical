// Cartera de EPS (cartera.php)
$(document).ready(function () {
    const $pagina = $('#paginaCartera');
    if (!$pagina.length) return;

    const url = 'ajax/cartera_action.php';
    const C = window.CARTERA;
    const hoy = $pagina.data('hoy');
    const puedeNotas = Number($pagina.data('notas')) === 1;
    const esc = (t) => $('<div>').text(t == null ? '' : String(t)).html().replace(/"/g, '&quot;');
    const pesos = (v) => { const n = Math.round(Number(v) || 0); return (n < 0 ? '-' : '') + '$' + Math.abs(n).toLocaleString('es-CO'); };
    const fecha = (f) => f ? String(f).slice(0, 10).split('-').reverse().join('/') : '';
    const redondear = (v) => Math.round(v * 100) / 100;
    const vacio = (cols, t) => `<tr><td colspan="${cols}" class="text-center text-muted py-3">${t}</td></tr>`;
    const cuantas = (n, una, varias) => `${n} ${n === 1 ? una : varias}`;

    function pedir(datos, alTerminar) {
        $.getJSON(url, datos, function (res) {
            if (res.status === 'success') return alTerminar(res);
            Swal.fire('Atención', res.message, 'warning');
        }).fail(() => Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error'));
    }
    function guardar(datos, alTerminar, $form) {
        const $btn = $form ? $form.find('button:not([type=button])').prop('disabled', true) : $();
        $.post(url, datos, function (res) {
            $btn.prop('disabled', false);
            if (res.status !== 'success') return Swal.fire('Atención', res.message, 'warning');
            alTerminar(res);
        }, 'json').fail(() => { $btn.prop('disabled', false); Swal.fire('Error', 'No se pudo comunicar con el servidor.', 'error'); });
    }
    function listo(res, modal) {
        if (modal) $(modal).modal('hide');
        Swal.fire('Guardado', res.message, 'success');
        cargar();
    }
    function pedirMotivo(titulo, datos) {
        Swal.fire({ title: titulo, input: 'text', inputPlaceholder: 'Motivo', inputAttributes: { maxlength: 300 }, icon: 'warning', showCancelButton: true,
            confirmButtonText: 'Sí, anular', cancelButtonText: 'Volver', inputValidator: (v) => (v || '').trim().length < 5 ? 'Escriba el motivo.' : undefined })
            .then((r) => { if (r.isConfirmed) guardar(Object.assign({ motivo: r.value }, datos), listo); });
    }

    /* ---------------------------------------------------------------- Pestañas */
    const cargas = { carResumen: cargarResumen, carFacturas: cargarFacturas, carRadicar: cargarRadicar, carGlosas: cargarGlosas, carPagos: cargarPagos };
    const cargar = () => cargas[$pagina.find('.tab-pane.active').attr('id')]();
    const irA = (id) => $pagina.find(`a[href="#${id}"]`).tab('show');
    $pagina.on('shown.bs.tab', 'a[data-toggle="tab"]', cargar);

    /* ---------------------------------------------------------------- Resumen */
    function cargarResumen() {
        pedir({ action: 'resumen' }, function (res) {
            const a = res.avisos;
            const avisos = [
                [a.glosas_vencidas, 'danger', 'glosa con el plazo de respuesta vencido', 'glosas con el plazo de respuesta vencido', 'carGlosas'],
                [a.glosas_pronto, 'warning', 'glosa por responder en 3 días hábiles o menos', 'glosas por responder en 3 días hábiles o menos', 'carGlosas'],
                [a.radicar_vencidas, 'danger', 'factura pasó los 22 días hábiles sin radicar', 'facturas pasaron los 22 días hábiles sin radicar', 'carRadicar'],
                [a.radicar_pronto, 'warning', 'factura por radicar en 5 días hábiles o menos', 'facturas por radicar en 5 días hábiles o menos', 'carRadicar'],
                [a.eps_vencidas, 'info', 'respuesta sin decisión de la EPS, ya fuera de su plazo', 'respuestas sin decisión de la EPS, ya fuera de su plazo', 'carGlosas'],
                [a.sin_nota, 'warning', 'glosa aceptada sin nota crédito', 'glosas aceptadas sin nota crédito', 'carGlosas'],
            ].filter(x => x[0] > 0);
            $('#carAvisos').html(avisos.length ? '<div class="list-group mb-3">' + avisos.map(x =>
                `<a href="#" class="list-group-item list-group-item-action list-group-item-${x[1]} py-2 car-ir" data-tab="${x[4]}">${cuantas(x[0], x[2], x[3])}</a>`).join('') + '</div>' : '');
            const tot = { edades: {}, saldo: 0, en_glosa: 0, sin_aplicar: 0 };
            $('#carResumenLista').html(res.eps.length ? res.eps.map(function (e) {
                C.edades.forEach(k => { tot.edades[k] = (tot.edades[k] || 0) + e.edades[k]; });
                ['saldo', 'en_glosa', 'sin_aplicar'].forEach(k => { tot[k] += e[k]; });
                return `<tr><td><a href="#" class="car-eps" data-eps="${e.eps_id}">${esc(e.eps)}</a><small class="d-block text-muted">${cuantas(e.facturas, 'factura', 'facturas')}</small></td>`
                    + C.edades.map(k => `<td class="text-right">${e.edades[k] ? pesos(e.edades[k]) : '-'}</td>`).join('')
                    + `<td class="text-right font-weight-bold">${pesos(e.saldo)}</td><td class="text-right ${e.en_glosa > 0 ? 'text-danger' : ''}">${e.en_glosa ? pesos(e.en_glosa) : '-'}</td>
                       <td class="text-right">${e.sin_aplicar ? pesos(e.sin_aplicar) : '-'}</td>
                       <td><a class="btn btn-xs btn-outline-secondary" target="_blank" href="cartera_pdf.php?tipo=estado&id=${e.eps_id}" title="Estado de cuenta para enviar a la EPS"><i class="fas fa-print"></i> Estado de cuenta</a></td></tr>`;
            }).join('') : vacio(12, 'Ninguna EPS le debe en esta sede.'));
            $('#carResumenTotal').html(res.eps.length > 1 ? `<tr class="font-weight-bold"><td>Total</td>${C.edades.map(k => `<td class="text-right">${pesos(tot.edades[k])}</td>`).join('')}
                <td class="text-right">${pesos(tot.saldo)}</td><td class="text-right">${pesos(tot.en_glosa)}</td><td class="text-right">${pesos(tot.sin_aplicar)}</td><td></td></tr>` : '');
        });
    }
    $pagina.on('click', '.car-ir', function (e) { e.preventDefault(); irA($(this).data('tab')); });
    $pagina.on('click', '.car-eps', function (e) { e.preventDefault(); $('#carFiltroEps').val($(this).data('eps')); $('#carFiltroTexto').val(''); irA('carFacturas'); });

    /* ---------------------------------------------------------------- Facturas */
    function cargarFacturas() {
        pedir($('#formFiltroCartera').serialize() + '&action=facturas', function (res) {
            $('#carFacturasLista').html((res.data.length ? res.data.map(f => `<tr>
                <td><a href="#" class="car-factura" data-id="${f.id}">${esc(f.numero_factura)}</a><small class="d-block text-muted">${fecha(f.fecha_emision)} · ${esc(f.paciente)}</small></td>
                <td>${esc(f.eps)}</td>
                <td>${f.fecha_radicacion ? esc(f.numero_radicado) + `<small class="d-block text-muted">${fecha(f.fecha_radicacion)} · ${cuantas(f.dias, 'día', 'días')}</small>` : '-'}</td>
                <td class="text-right">${pesos(f.neto)}</td><td class="text-right">${f.pagado ? pesos(f.pagado) : '-'}</td><td class="text-right font-weight-bold">${pesos(f.saldo)}</td>
                <td><span class="badge badge-${f.estado_color}">${esc(f.estado_texto)}</span>${f.limite ? `<small class="d-block ${f.limite_vencido ? 'text-danger' : 'text-muted'}">${f.limite_vencido ? 'El plazo para radicar venció el' : 'Radicar antes del'} ${fecha(f.limite)}</small>` : ''}
                    ${f.en_glosa > 0 ? `<small class="d-block text-danger">${pesos(f.en_glosa)} en discusión</small>` : ''}</td>
                <td class="text-right">${f.estado_radicacion === 'radicada' && f.saldo > 0 && !Number(f.devuelta) ? `<button class="btn btn-xs btn-outline-danger car-glosar" data-id="${f.id}">Registrar glosa</button>` : ''}</td></tr>`).join('')
                : vacio(8, 'No hay facturas con esos filtros.')) + (res.hay_mas ? vacio(8, 'Se muestran las primeras 500. Use los filtros para ver las demás.') : ''));
        });
    }
    $('#formFiltroCartera').on('submit', (e) => { e.preventDefault(); cargarFacturas(); });
    $('#carFiltroEps, #carFiltroTodas').on('change', cargarFacturas);

    $pagina.on('click', '.car-factura', function (e) {
        e.preventDefault();
        pedir({ action: 'factura', id: $(this).data('id') }, function (r) {
            const f = r.factura;
            const lista = (titulo, filas) => filas.length ? `<h6 class="mt-3">${titulo}</h6><table class="table table-sm mb-0"><tbody>${filas.join('')}</tbody></table>` : '';
            $('#tituloCarVer').text('Factura ' + f.numero_factura);
            $('#carVerCuerpo').html(`<p class="mb-2">${esc(f.paciente)} · ${esc(f.eps)} · ${esc(f.sede)}</p>
                <table class="table table-sm"><tbody>
                    <tr><td>Total de la factura</td><td class="text-right">${pesos(f.total)}</td></tr>
                    <tr><td>Vale para la EPS <small class="text-muted">sin notas crédito ni el pago del paciente</small></td><td class="text-right">${pesos(f.neto)}</td></tr>
                    <tr><td>Pagado por la EPS</td><td class="text-right">${pesos(f.pagado)}</td></tr>
                    <tr class="font-weight-bold"><td>Saldo</td><td class="text-right">${pesos(f.saldo)}</td></tr></tbody></table>
                <p class="mb-0">${f.fecha_radicacion ? `Radicado <strong>${esc(f.numero_radicado)}</strong> del ${fecha(f.fecha_radicacion)}. La EPS podía glosar hasta el ${fecha(f.fin_revision)}.` : esc(f.estado_texto) + '.'}</p>`
                + lista('Servicios', r.lineas.map(l => `<tr><td><code>${esc(l.codigo_cups)}</code> ${esc(l.nombre_servicio)}</td><td class="text-right">${pesos(l.valor_total)}</td></tr>`))
                + lista('Pagos', r.pagos.map(p => `<tr><td>${fecha(p.fecha)} · ${esc(p.referencia)}</td><td class="text-right">${pesos(p.valor)}</td></tr>`))
                + lista('Notas crédito', r.notas.map(n => `<tr><td>${fecha(n.fecha)} · ${esc(n.numero_nota)}</td><td class="text-right">${pesos(n.total)}</td></tr>`))
                + lista('Devoluciones y glosas', r.glosas.map(g => `<tr><td>${fecha(g.fecha_recepcion)} · ${g.tipo === 'glosa' ? 'Glosa' : 'Devolución'} · ${estadosGlosa[g.estado][0]}</td><td class="text-right">${pesos(g.valor)}</td></tr>`)));
            $('#carVerPie').html('<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>');
            $('#modalCarVer').modal('show');
        });
    });

    /* ---------------------------------------------------------------- Radicar */
    function cargarRadicar() {
        cargarPorRadicar();
        pedir({ action: 'radicaciones' }, function (res) {
            $('#carRadicaciones').html(res.data.length ? res.data.map(r => `<tr class="${r.estado === 'anulada' ? 'text-muted' : ''}">
                <td>${r.consecutivo}<small class="d-block text-muted">${fecha(r.creada)} · ${esc(r.sede)}</small></td><td>${esc(r.eps)}</td><td>${r.facturas}</td><td class="text-right">${pesos(r.valor)}</td>
                <td>${r.estado === 'anulada' ? 'Anulada' : (r.estado === 'radicada' ? `${esc(r.numero_radicado)}<small class="d-block text-muted">${fecha(r.fecha_radicacion)}</small>`
                    : '<span class="badge badge-warning">Falta el radicado</span>')}</td>
                <td class="text-right text-nowrap"><a class="btn btn-xs btn-outline-secondary" target="_blank" href="cartera_pdf.php?tipo=cuenta&id=${r.id}"><i class="fas fa-print"></i> Imprimir</a>
                    ${r.estado === 'anulada' ? '' : `<button class="btn btn-xs ${r.estado === 'preparada' ? 'btn-primary' : 'btn-outline-primary'} car-radicado" data-id="${r.id}" data-n="${r.consecutivo}" data-numero="${esc(r.numero_radicado)}" data-fecha="${r.fecha_radicacion || ''}">${r.estado === 'preparada' ? 'Registrar radicado' : 'Corregir'}</button>
                    <button class="btn btn-xs btn-outline-danger car-anular-rad" data-id="${r.id}" data-n="${r.consecutivo}">Anular</button>`}</td></tr>`).join('') : vacio(6, 'Todavía no hay cuentas de cobro.'));
        });
    }
    function cargarPorRadicar() {
        const eps = $('#carRadEps').val();
        $('#carRadDatos').prop('hidden', !eps);
        if (!eps) return;
        pedir({ action: 'por_radicar', eps_id: eps }, function (res) {
            $('#carRadTodas').prop('checked', false);
            $('#carRadLista').html(res.data.length ? res.data.map(f => `<tr><td><input type="checkbox" class="car-rad-check" name="facturas[]" value="${f.id}" data-valor="${f.neto}" aria-label="Elegir ${esc(f.numero_factura)}"></td>
                <td>${esc(f.numero_factura)}<small class="d-block text-muted">${fecha(f.fecha_emision)}</small></td><td>${esc(f.paciente)}</td>
                <td class="${f.limite_vencido ? 'text-danger' : ''}">${fecha(f.limite)}${f.limite_vencido ? '<small class="d-block">Pasó el plazo</small>' : ''}</td>
                <td>${f.cuv ? '<span class="text-success">Con CUV</span>' : '<span class="text-warning" title="Sin el RIPS validado la EPS puede no recibirla">Falta el CUV</span>'}</td>
                <td class="text-right">${pesos(f.neto)}</td></tr>`).join('') : vacio(6, 'No hay facturas por radicar a esta EPS.'));
            sumarRadicar();
        });
    }
    function sumarRadicar() {
        const $c = $('.car-rad-check:checked');
        $('#carRadCuantas').text($c.length);
        $('#carRadTotal').text(pesos($c.get().reduce((s, i) => s + Number($(i).data('valor')), 0)));
    }
    $('#carRadEps').on('change', cargarPorRadicar);
    $('#carRadTodas').on('change', function () { $('.car-rad-check').prop('checked', this.checked); sumarRadicar(); });
    $pagina.on('change', '.car-rad-check', sumarRadicar);
    $('#formRadicar').on('submit', function (e) {
        e.preventDefault();
        guardar($(this).serialize() + '&action=crear_radicacion', function (res) {
            $('#carRadNumero, #carRadObs').val('');
            cargarRadicar();
            Swal.fire({ title: 'Cuenta de cobro creada', text: res.message, icon: 'success', showCancelButton: true, confirmButtonText: 'Imprimir', cancelButtonText: 'Cerrar' })
                .then((r) => { if (r.isConfirmed) window.open('cartera_pdf.php?tipo=cuenta&id=' + res.id, '_blank'); });
        }, $(this));
    });
    $pagina.on('click', '.car-radicado', function () {
        const $f = $('#formCarRadicado');
        $('#tituloCarRadicado').text('Radicado de la cuenta ' + $(this).data('n'));
        $f.find('[name=id]').val($(this).data('id'));
        $('#crNumero').val($(this).attr('data-numero'));
        $('#crFecha').val($(this).data('fecha') || hoy);
        $('#modalCarRadicado').modal('show');
    });
    $('#formCarRadicado').on('submit', function (e) { e.preventDefault(); guardar($(this).serialize() + '&action=registrar_radicado', (r) => listo(r, '#modalCarRadicado'), $(this)); });
    $pagina.on('click', '.car-anular-rad', function () { pedirMotivo(`¿Anular la cuenta de cobro ${$(this).data('n')}?`, { action: 'anular_radicacion', id: $(this).data('id') }); });

    /* ---------------------------------------------------------------- Glosas */
    const estadosGlosa = { pendiente: ['Por responder', 'warning'], respondida: ['Esperando a la EPS', 'info'], ratificada: ['La EPS la mantiene', 'danger'], cerrada: ['Cerrada', 'success'] };

    function textoPlazo(g) {
        if (!g.turno) return '';
        const quien = g.turno === 'eps' ? 'La EPS' : 'Usted';
        const cuando = g.faltan < 0 ? `<span class="text-danger">venció el ${fecha(g.limite)}</span>` : (g.faltan === 0 ? '<span class="text-danger">vence hoy</span>'
            : `<span class="${g.faltan <= 3 && g.turno === 'clinica' ? 'text-danger' : ''}">hasta el ${fecha(g.limite)}</span>`);
        return `${quien}: ${cuando}${g.faltan > 0 ? `<small class="d-block text-muted">${cuantas(g.faltan, 'día hábil', 'días hábiles')}</small>` : ''}`;
    }
    function cargarGlosas() {
        pedir({ action: 'glosas', cual: $('#carGlosasTodas').is(':checked') ? 'todas' : 'abiertas' }, function (res) {
            $('#carGlosasLista').html(res.data.length ? res.data.map(function (g) {
                const b = (cls, color, t, que) => `<button class="btn btn-xs btn-${color} ${cls}" data-id="${g.id}" data-que="${que || ''}">${t}</button> `;
                return `<tr><td><a href="#" class="car-ver-glosa" data-id="${g.id}">${esc(g.numero_factura)}</a><small class="d-block text-muted">${esc(g.paciente)}</small></td>
                    <td>${esc(g.eps)}</td><td>${g.tipo === 'glosa' ? 'Glosa' : 'Devolución'}<small class="d-block text-muted">${fecha(g.fecha_recepcion)}${g.extemporanea ? ' · <span class="text-danger">fuera de plazo</span>' : ''}</small></td>
                    <td class="text-right">${pesos(g.valor)}</td><td class="text-right">${g.aceptado + g.conciliado ? pesos(g.aceptado + g.conciliado) : '-'}</td>
                    <td><span class="badge badge-${estadosGlosa[g.estado][1]}">${estadosGlosa[g.estado][0]}</span></td><td>${textoPlazo(g)}</td>
                    <td class="text-right text-nowrap">${g.estado === 'pendiente' ? b('car-tramite', 'primary', 'Responder', 'responder') + b('car-anular-glosa', 'outline-danger', 'Anular') : ''}
                        ${g.estado === 'respondida' ? b('car-tramite', 'primary', 'Decisión de la EPS', 'decidir') : ''}${g.estado === 'ratificada' ? b('car-tramite', 'primary', 'Conciliar', 'conciliar') : ''}
                        ${g.falta_nota > 0 && puedeNotas ? `<a class="btn btn-xs btn-warning" href="historial_facturas.php?nota=${g.factura_id}">Nota crédito por ${pesos(g.falta_nota)}</a>` : ''}
                        ${g.falta_nota > 0 && !puedeNotas ? `<small class="text-warning">Falta la nota crédito por ${pesos(g.falta_nota)}</small>` : ''}
                        ${g.fecha_respuesta ? `<a class="btn btn-xs btn-outline-secondary" target="_blank" href="cartera_pdf.php?tipo=glosa&id=${g.id}"><i class="fas fa-print"></i> Respuesta</a>` : ''}</td></tr>`;
            }).join('') : vacio(8, 'No hay glosas abiertas.'));
        });
    }
    $('#carGlosasTodas').on('change', cargarGlosas);
    $pagina.on('click', '.car-anular-glosa', function () { pedirMotivo('¿Anular este registro?', { action: 'anular_glosa', id: $(this).data('id') }); });

    $pagina.on('click', '.car-ver-glosa', function (e) {
        e.preventDefault();
        const id = $(this).data('id');
        pedir({ action: 'glosa', id: id }, function (r) {
            const g = r.glosa;
            $('#tituloCarVer').text(`${g.tipo === 'glosa' ? 'Glosa' : 'Devolución'} · Factura ${g.numero_factura}`);
            $('#carVerCuerpo').html(`<p>${esc(g.eps)} · radicado ${esc(g.numero_radicado)} del ${fecha(g.fecha_radicacion)}<br>Recibida el ${fecha(g.fecha_recepcion)}${g.numero_registro ? ', número ' + esc(g.numero_registro) : ''}.
                La EPS tenía hasta el ${fecha(g.fin_objecion)}${g.extemporanea ? ': <span class="text-danger">llegó fuera de plazo</span>' : ''}.</p>`
                + r.items.map(i => `<div class="border rounded p-2 mb-2">${cabezaItem(i)}
                    ${i.codigo_respuesta ? `<div class="mt-2"><strong>Respuesta ${i.codigo_respuesta}:</strong> ${esc(i.respuesta)}${i.justificacion ? `<br>${esc(i.justificacion)}` : ''}</div>` : ''}
                    <small class="text-muted">${[i.valor_aceptado ? 'Aceptado ' + pesos(i.valor_aceptado) : '', i.valor_levantado ? 'Levantado por la EPS ' + pesos(i.valor_levantado) : '', i.valor_conciliado ? 'Aceptado en conciliación ' + pesos(i.valor_conciliado) : ''].filter(Boolean).join(' · ')}</small></div>`).join('')
                + (g.acta_conciliacion ? `<p class="mb-0">Conciliada el ${fecha(g.fecha_conciliacion)}: ${esc(g.acta_conciliacion)}</p>` : ''));
            $('#carVerPie').html('<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>');
            $('#modalCarVer').modal('show');
        });
    });
    function cabezaItem(i) {
        return `<div class="d-flex justify-content-between"><div><strong>${i.codigo}</strong> ${esc(i.descripcion)}${i.nombre_servicio ? `<small class="d-block text-muted">${esc(i.codigo_cups)} ${esc(i.nombre_servicio)}</small>` : ''}
            ${i.detalle ? `<small class="d-block">La EPS dice: ${esc(i.detalle)}</small>` : ''}</div><strong class="text-nowrap ml-3">${pesos(i.valor)}</strong></div>`;
    }

    // Registrar
    let lineas = [];
    let fila = 0;
    const opcionesCodigo = '<option value=""></option>' + Object.entries(C.grupos).filter(g => g[0] !== 'DE').map(([g, n]) => `<optgroup label="${esc(n)}">`
        + Object.entries(C.codigos).filter(c => c[0].startsWith(g)).map(([c, t]) => `<option value="${c}">${c} · ${esc(t)}</option>`).join('') + '</optgroup>').join('');

    // Busca por código, descripción o grupo, sin importar tildes: "tarifa consulta"
    const plano = (t) => String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    function buscarCodigo(p, d) {
        const palabras = plano(p.term || '').split(/\s+/).filter(Boolean);
        if (!palabras.length) return d;
        if (!d.children) return null;
        const hijos = d.children.filter(h => { const t = plano(d.text + ' ' + h.text); return palabras.every(x => t.includes(x)); });
        return hijos.length ? $.extend({}, d, { children: hijos }) : null;
    }

    function agregarGlosa() {
        const n = fila++;
        const $f = $(`<div class="border rounded p-2 mb-2 cg-item"><div class="form-row">
            <div class="form-group col-md-5"><label for="cgL${n}">Servicio</label><select class="form-control cg-linea" id="cgL${n}" name="items[${n}][linea]" required>
                ${lineas.map(l => `<option value="${l.id}" data-max="${l.disponible}">${esc(l.codigo_cups)} ${esc(l.nombre_servicio)} (${pesos(l.disponible)})</option>`).join('')}</select></div>
            <div class="form-group col-md-7"><label for="cgC${n}">Código de la glosa</label><select class="form-control cg-codigo" id="cgC${n}" name="items[${n}][codigo]" style="width: 100%;">${opcionesCodigo}</select></div>
            <div class="form-group col-md-3 mb-0"><label for="cgV${n}">Valor glosado</label><input type="number" class="form-control cg-valor" id="cgV${n}" name="items[${n}][valor]" min="0" step="0.01" required></div>
            <div class="form-group col mb-0"><label for="cgD${n}">Lo que dice la EPS</label><input type="text" class="form-control" id="cgD${n}" name="items[${n}][detalle]" maxlength="1000"></div>
            <div class="form-group col-auto mb-0 align-self-end"><button type="button" class="btn btn-outline-danger cg-quitar" aria-label="Quitar"><i class="fas fa-trash"></i></button></div></div></div>`);
        $('#cgItems').append($f);
        $f.find('.cg-codigo').select2({ theme: 'bootstrap4', placeholder: 'Escriba el código o una palabra', matcher: buscarCodigo, language: { noResults: () => 'Sin resultados' }, dropdownParent: $('#modalCarGlosa'), width: '100%' });
        $('.cg-quitar').prop('hidden', $('.cg-item').length < 2);
    }
    function sumarGlosa() { $('#cgTotal').text(pesos($('.cg-valor').get().reduce((s, i) => s + (Number(i.value) || 0), 0))); }
    function tipoGlosa() {
        const dev = $('#cgTipo').val() === 'devolucion';
        $('#cgGlosa').prop('hidden', dev).find('select, input').prop('disabled', dev);
        $('#cgDevolucion').prop('hidden', !dev);
        $('#cgCausa').prop('required', dev);
    }
    $pagina.on('click', '.car-glosar', function () {
        pedir({ action: 'factura', id: $(this).data('id') }, function (r) {
            lineas = r.lineas.filter(l => Number(l.disponible) > 0);
            $('#formCarGlosa')[0].reset();
            $('#cgItems').empty();
            $('#tituloCarGlosa').text(`Registrar glosa · Factura ${r.factura.numero_factura} · debe ${pesos(r.factura.saldo)}`);
            $('#formCarGlosa [name=factura_id]').val(r.factura.id);
            $('#cgFecha').val(hoy).attr('min', r.factura.fecha_radicacion);
            agregarGlosa(); tipoGlosa(); sumarGlosa();
            $('#modalCarGlosa').modal('show');
        });
    });
    $('#cgAgregar').on('click', agregarGlosa);
    $('#cgTipo').on('change', tipoGlosa);
    $('#cgItems').on('click', '.cg-quitar', function () { $(this).closest('.cg-item').remove(); $('.cg-quitar').prop('hidden', $('.cg-item').length < 2); sumarGlosa(); })
        .on('input', '.cg-valor', sumarGlosa)
        .on('change', '.cg-codigo', function () { if (this.value.startsWith('SO61')) { $(this).closest('.cg-item').find('.cg-valor').val(0); sumarGlosa(); } });
    $('#formCarGlosa').on('submit', function (e) { e.preventDefault(); guardar($(this).serialize() + '&action=registrar_glosa', (r) => listo(r, '#modalCarGlosa'), $(this)); });

    // Responder, decisión de la EPS y conciliación
    const tramites = {
        responder: ['Responder', 'Fecha de la respuesta', ''],
        decidir: ['Decisión de la EPS', 'Fecha de la decisión', 'Escriba cuánto levantó la EPS en cada glosa. Lo que no levante queda en firme y se puede conciliar.'],
        conciliar: ['Conciliar', 'Fecha del acuerdo', 'Escriba cuánto acepta la clínica en cada glosa; el resto lo paga la EPS. Si subsanó y la EPS la levantó, deje 0.'],
    };
    $pagina.on('click', '.car-tramite', function () {
        const que = $(this).data('que');
        pedir({ action: 'glosa', id: $(this).data('id') }, function (r) {
            const g = r.glosa, t = tramites[que];
            const $f = $('#formCarTramite');
            $f[0].reset();
            $f.find('[name=id]').val(g.id);
            $f.find('[name=action]').val(que + '_glosa');
            $('#tituloCarTramite').text(`${t[0]} · Factura ${g.numero_factura}`);
            $('#ctFechaNombre').text(t[1]);
            $('#ctFecha').val(hoy);
            $('#ctAyuda').html(que === 'responder' ? `Plazo para responder: ${fecha(g.limite)}.` + (g.extemporanea ? ` <strong class="text-danger">La EPS la envió fuera de su plazo (${fecha(g.fin_objecion)}): puede responder "extemporánea".</strong>` : '') : esc(t[2]));
            $('#ctActaBloque').prop('hidden', que !== 'conciliar');
            $('#ctActa').prop('required', que === 'conciliar');
            $('#ctItems').html(r.items.map(function (i) {
                let campos;
                if (que === 'responder') {
                    const op = Object.entries(C.respuestas).filter(([k, v]) => v[1] === g.tipo && (g.extemporanea || !['RE9501', 'RE9502'].includes(k)) && (i.valor > 0 || v[2] !== 'parte'));
                    campos = `<div class="form-row mt-2"><div class="form-group col-md-8 mb-2"><label for="ctR${i.id}">Respuesta</label><select class="form-control ct-resp" id="ctR${i.id}" name="items[${i.id}][codigo]" required>
                            <option value="">Seleccione...</option>${op.map(([k, v]) => `<option value="${k}" data-acepta="${v[2]}">${k} · ${esc(v[0])}</option>`).join('')}</select></div>
                        <div class="form-group col-md-4 mb-2 ct-parte" hidden><label for="ctV${i.id}">Valor que acepta</label><input type="number" class="form-control" id="ctV${i.id}" name="items[${i.id}][valor]" min="0.01" max="${i.valor}" step="0.01"></div>
                        <div class="form-group col-12 mb-0"><label for="ctJ${i.id}">Justificación y soportes que envía</label><textarea class="form-control ct-just" id="ctJ${i.id}" name="items[${i.id}][justificacion]" rows="2" maxlength="2000" minlength="10" required></textarea></div></div>`;
                } else {
                    campos = `<div class="form-row mt-2 align-items-center"><label class="col-sm-7 mb-0" for="ctV${i.id}">${que === 'decidir' ? 'Valor que levantó la EPS' : 'Valor que acepta la clínica'} <small class="text-muted">de ${pesos(i.discusion)} en discusión</small></label>
                        <div class="col-sm-5"><input type="number" class="form-control" id="ctV${i.id}" name="items[${i.id}]" min="0" max="${i.discusion}" step="0.01" required value="${que === 'decidir' ? i.discusion : 0}"></div></div>`;
                }
                return `<div class="border rounded p-2 mb-2">${cabezaItem(i)}${que !== 'responder' && i.discusion <= 0 && i.valor > 0 ? '<small class="text-muted">Ya aceptada por la clínica.</small>' : campos}</div>`;
            }).join(''));
            $('#modalCarTramite').modal('show');
        });
    });
    $('#ctItems').on('change', '.ct-resp', function () {
        const acepta = $(this).find(':selected').data('acepta');
        const $caja = $(this).closest('.border');
        $caja.find('.ct-parte').prop('hidden', acepta !== 'parte').find('input').prop('required', acepta === 'parte');
        $caja.find('.ct-just').prop('required', acepta !== 'todo');
    });
    $('#formCarTramite').on('submit', function (e) { e.preventDefault(); guardar($(this).serialize(), (r) => listo(r, '#modalCarTramite'), $(this)); });

    /* ---------------------------------------------------------------- Pagos */
    let disponiblePago = null;   // null: pago nuevo (depende del valor escrito)

    function cargarPagos() {
        pedir({ action: 'pagos' }, function (res) {
            $('#carPagosLista').html(res.data.length ? res.data.map(p => `<tr class="${Number(p.anulado) ? 'text-muted' : ''}"><td>${fecha(p.fecha)}</td><td>${esc(p.eps)}</td>
                <td><a href="#" class="car-ver-pago" data-id="${p.id}">${esc(p.referencia)}</a>${Number(p.anulado) ? '<small class="d-block">Anulado</small>' : ''}</td>
                <td class="text-right">${pesos(p.valor)}</td><td class="text-right">${p.retenciones ? pesos(p.retenciones) : '-'}</td><td class="text-right">${pesos(p.aplicado)}</td>
                <td class="text-right ${p.sin_aplicar > 0 ? 'text-danger' : ''}">${p.sin_aplicar > 0 ? pesos(p.sin_aplicar) : '-'}</td>
                <td class="text-right text-nowrap">${p.sin_aplicar > 0 ? `<button class="btn btn-xs btn-primary car-aplicar" data-id="${p.id}" data-eps="${p.eps_id}" data-ref="${esc(p.referencia)}" data-resta="${p.sin_aplicar}">Aplicar a facturas</button> ` : ''}
                    ${Number(p.anulado) ? '' : `<button class="btn btn-xs btn-outline-danger car-anular-pago" data-id="${p.id}" data-ref="${esc(p.referencia)}">Anular</button>`}</td></tr>`).join('') : vacio(8, 'Todavía no hay pagos registrados.'));
        });
    }
    function facturasPago(eps) {
        $('#cpFacturas').html(vacio(5, eps ? 'Cargando...' : 'Elija la EPS para ver sus facturas.'));
        restaPago();
        if (!eps) return;
        pedir({ action: 'facturas', eps_id: eps }, function (res) {
            const f = res.data.filter(x => x.estado_radicacion === 'radicada' && x.saldo > 0).sort((a, b) => a.fecha_radicacion < b.fecha_radicacion ? -1 : (a.fecha_radicacion > b.fecha_radicacion ? 1 : a.id - b.id));
            $('#cpFacturas').html(f.length ? f.map(x => `<tr><td>${esc(x.numero_factura)}<small class="d-block text-muted">${esc(x.paciente)}</small></td><td>${fecha(x.fecha_radicacion)}</td><td class="text-right">${pesos(x.saldo)}</td>
                <td class="text-right ${x.en_glosa > 0 ? 'text-danger' : ''}">${x.en_glosa ? pesos(x.en_glosa) : '-'}${x.por_acreditar > 0 ? `<small class="d-block text-warning">${pesos(x.por_acreditar)} aceptados, falta la nota crédito</small>` : ''}</td>
                <td><input type="number" class="form-control form-control-sm cp-valor" name="facturas[${x.id}]" min="0" max="${x.saldo}" step="0.01" data-sugerido="${redondear(Math.max(0, x.saldo - x.en_glosa - x.por_acreditar))}" aria-label="Aplicar a ${esc(x.numero_factura)}"></td></tr>`).join('')
                : vacio(5, 'Esta EPS no tiene facturas radicadas con saldo.'));
            restaPago();
        });
    }
    function totalPago() { return disponiblePago !== null ? disponiblePago : redondear((Number($('#cpValor').val()) || 0) + (Number($('#cpRet').val()) || 0)); }
    function restaPago() {
        const r = redondear(totalPago() - $('.cp-valor').get().reduce((s, i) => s + (Number(i.value) || 0), 0));
        $('#cpResta').text(pesos(r)).toggleClass('text-danger', r < 0);
    }
    function abrirPago(titulo, id, disponible) {
        const $f = $('#formCarPago');
        $f[0].reset();
        disponiblePago = disponible;
        $f.find('[name=id]').val(id);
        $('#tituloCarPago').text(titulo);
        $('#cpDatos').prop('hidden', disponible !== null).find('input, select').prop('disabled', disponible !== null);
        $('#cpFecha').val(hoy);
        $('#modalCarPago').modal('show');
    }
    $('#btnNuevoPago').on('click', () => { abrirPago('Registrar pago de una EPS', '', null); facturasPago(''); });
    $pagina.on('click', '.car-aplicar', function () { abrirPago('Aplicar el pago ' + $(this).attr('data-ref'), $(this).data('id'), Number($(this).data('resta'))); facturasPago($(this).data('eps')); });
    $('#cpEps').on('change', function () { facturasPago(this.value); });
    $('#formCarPago').on('input', '.cp-valor, #cpValor, #cpRet', restaPago);
    $('#cpAuto').on('click', function () {
        let queda = totalPago();
        $('.cp-valor').each(function () { const v = Math.min(queda, Number($(this).data('sugerido'))); $(this).val(v > 0 ? redondear(v) : ''); queda = redondear(queda - Math.max(0, v)); });
        restaPago();
    });
    $('#formCarPago').on('submit', function (e) {
        e.preventDefault();
        guardar($(this).serialize() + '&action=' + (disponiblePago === null ? 'registrar_pago' : 'aplicar_pago'), (r) => listo(r, '#modalCarPago'), $(this));
    });
    $pagina.on('click', '.car-anular-pago', function () { pedirMotivo(`¿Anular el pago ${$(this).attr('data-ref')}?`, { action: 'anular_pago', id: $(this).data('id') }); });
    $pagina.on('click', '.car-ver-pago', function (e) {
        e.preventDefault();
        pedir({ action: 'pago', id: $(this).data('id') }, function (r) {
            const p = r.pago;
            $('#tituloCarVer').text('Pago ' + p.referencia);
            $('#carVerCuerpo').html(`<p>${esc(p.eps)} · ${fecha(p.fecha)} · registrado por ${esc(p.usuario)}${p.observaciones ? '<br>' + esc(p.observaciones) : ''}${Number(p.anulado) ? `<br><span class="text-danger">Anulado: ${esc(p.motivo_anulacion)}</span>` : ''}</p>
                <table class="table table-sm mb-0"><tbody>${r.facturas.length ? r.facturas.map(f => `<tr><td>${esc(f.numero_factura)} · ${esc(f.paciente)}</td><td class="text-right">${pesos(f.valor)}</td></tr>`).join('') : vacio(2, 'Todavía no se ha aplicado a ninguna factura de esta sede.')}</tbody></table>`);
            $('#carVerPie').html('<button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>');
            $('#modalCarVer').modal('show');
        });
    });

    cargarResumen();
});
