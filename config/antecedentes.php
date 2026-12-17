<?php
/**
 * Antecedentes y exámenes de la historia clínica (tabla historias_antecedentes, migración 013).
 *
 * Dos catálogos con la misma estructura:
 *  - ANTECEDENTES_GRUPOS: en todas las atenciones.
 *  - EXAMEN_ODONTOLOGICO_GRUPOS: solo en las atenciones de odontología (formato con odontograma).
 *
 * Grupo "texto": un solo ítem "general" (SÍ = refiere, NO = no refiere) con el detalle.
 * Grupo "lista": varios ítems; cada ítem es SÍ / NO con detalle (por defecto), o:
 *   'opciones'   → se elige un valor de la lista (se guarda en detalle; presente queda vacío)
 *   'frecuencia' → SÍ / NO y "veces al día" (en detalle)
 *   'texto'      → solo texto libre (en detalle)
 * Cada atención guarda todo lo registrado y la siguiente atención parte de lo último registrado.
 */

const ANTECEDENTES_GRUPOS = [
    'patologicos' => ['nombre' => 'Patológicos', 'tipo' => 'lista', 'items' => [
        'hipertension'   => 'Hipertensión arterial',
        'diabetes'       => 'Diabetes',
        'cardiovascular' => 'Enfermedad cardiovascular',
        'respiratoria'   => 'Enfermedad respiratoria (asma, EPOC)',
        'renal'          => 'Enfermedad renal',
        'tiroidea'       => 'Enfermedad tiroidea',
        'cancer'         => 'Cáncer',
        'infecciosa'     => 'Enfermedad infecciosa (VIH, hepatitis, TB…)',
        'autoinmune'     => 'Enfermedad autoinmune',
        'mental'         => 'Salud mental',
        'otros'          => 'Otros',
    ]],
    'quirurgicos'     => ['nombre' => 'Quirúrgicos',              'tipo' => 'texto', 'ayuda' => 'Cirugías, año y motivo'],
    'traumatologicos' => ['nombre' => 'Traumatológicos',          'tipo' => 'texto', 'ayuda' => 'Fracturas, luxaciones, traumas'],
    'transfusionales' => ['nombre' => 'Transfusiones sanguíneas', 'tipo' => 'texto', 'ayuda' => 'Fecha, motivo y reacciones'],
    'alergicos'       => ['nombre' => 'Alérgicos',                'tipo' => 'texto', 'ayuda' => 'Medicamentos, alimentos, látex… y la reacción'],
    'farmacologicos'  => ['nombre' => 'Farmacológicos',           'tipo' => 'texto', 'ayuda' => 'Medicamentos que toma actualmente y dosis'],
    'hospitalarios'   => ['nombre' => 'Hospitalarios',            'tipo' => 'texto', 'ayuda' => 'Hospitalizaciones: fecha, motivo y lugar'],
    'familiares' => ['nombre' => 'Familiares', 'tipo' => 'lista', 'ayuda' => 'En el detalle, el parentesco', 'items' => [
        'hipertension'   => 'Hipertensión arterial',
        'diabetes'       => 'Diabetes',
        'cardiovascular' => 'Enfermedad cardiovascular',
        'cancer'         => 'Cáncer',
        'renal'          => 'Enfermedad renal',
        'mental'         => 'Salud mental',
        'otros'          => 'Otros',
    ]],
];

const EXAMEN_ODONTOLOGICO_GRUPOS = [
    'estomatologico' => ['nombre' => 'Examen estomatológico', 'tipo' => 'lista', 'ayuda' => 'SÍ = presenta alteración (descríbala)', 'items' => [
        'atm'                 => 'ATM (articulación temporomandibular)',
        'linea_media_facial'  => 'Línea media facial',
        'labio_superior'      => 'Labio superior',
        'labio_inferior'      => 'Labio inferior',
        'comisuras'           => 'Comisuras',
        'frenillo_labial_sup' => 'Frenillo labial superior',
        'frenillo_labial_inf' => 'Frenillo labial inferior',
        'frenillo_lingual'    => 'Frenillo lingual',
        'mucosa_oral'         => 'Mucosa oral / carrillos',
        'encia'               => 'Encía',
        'paladar_duro'        => 'Paladar duro',
        'paladar_blando'      => 'Paladar blando / úvula',
        'piso_boca'           => 'Piso de boca',
        'lengua'              => 'Lengua',
        'glandulas_salivares' => 'Glándulas salivares',
        'sistema_linfatico'   => 'Ganglios / sistema linfático',
    ]],
    'oclusal' => ['nombre' => 'Examen oclusal', 'tipo' => 'lista', 'items' => [
        'tipo_denticion'      => ['nombre' => 'Tipo de dentición', 'tipo' => 'opciones', 'opciones' => ['Temporal', 'Mixta', 'Permanente']],
        'clasificacion_angle' => ['nombre' => 'Clasificación de Angle', 'tipo' => 'opciones', 'opciones' => ['Clase I', 'Clase II división 1', 'Clase II división 2', 'Clase III', 'No aplica']],
        'perfil'              => ['nombre' => 'Perfil', 'tipo' => 'opciones', 'opciones' => ['Recto', 'Convexo', 'Cóncavo']],
        'mordida'             => ['nombre' => 'Mordida', 'tipo' => 'opciones', 'opciones' => ['Normal', 'Abierta', 'Profunda', 'Borde a borde']],
        'edentulo'            => ['nombre' => 'Edéntulo', 'tipo' => 'opciones', 'opciones' => ['No', 'Parcial superior', 'Parcial inferior', 'Parcial bimaxilar', 'Total superior', 'Total inferior', 'Total bimaxilar']],
        'linea_media_dental'  => 'Línea media dental desviada',
        'mordida_cruzada'     => 'Mordida cruzada',
        'apinamiento'         => 'Apiñamiento',
        'diente_incluido'     => 'Diente incluido',
        'diente_impactado'    => 'Diente impactado',
        'supernumerario'      => 'Supernumerario',
        'crecimiento'         => 'Alteración de crecimiento y desarrollo',
        'otros'               => ['nombre' => 'Otros', 'tipo' => 'texto'],
    ]],
    'habitos' => ['nombre' => 'Hábitos orales', 'tipo' => 'lista', 'items' => [
        'respirador_oral'   => 'Respirador oral',
        'succion_digital'   => 'Succión digital',
        'succion_labial'    => 'Succión labial',
        'bruxismo'          => 'Bruxismo',
        'lengua_protractil' => 'Lengua protráctil',
        'queilofagia'       => 'Queilofagia (morderse los labios)',
        'onicofagia'        => 'Onicofagia (morderse las uñas)',
        'tetero'            => 'Uso de tetero / chupo',
        'fumador'           => 'Fumador',
        'otros'             => ['nombre' => 'Otros', 'tipo' => 'texto'],
    ]],
    'higiene_oral' => ['nombre' => 'Higiene oral', 'tipo' => 'lista', 'items' => [
        'cepillado'       => ['nombre' => '¿Cepilla sus dientes?', 'tipo' => 'frecuencia'],
        'seda_dental'     => ['nombre' => '¿Usa seda dental?', 'tipo' => 'frecuencia'],
        'enjuague'        => ['nombre' => '¿Usa enjuague bucal?', 'tipo' => 'frecuencia'],
        'crema_fluor'     => '¿Usa crema dental con flúor?',
        'recomendaciones' => ['nombre' => 'Recomendaciones de higiene', 'tipo' => 'texto'],
    ]],
    'pulpar' => ['nombre' => 'Examen pulpar', 'tipo' => 'lista', 'ayuda' => 'En el detalle, el diente', 'items' => [
        'alteracion_vitalidad' => 'Alteración de la vitalidad',
        'sensibilidad'         => 'Sensibilidad',
        'dolor_percusion'      => 'Dolor a la percusión',
        'cambio_color'         => 'Cambio de color',
        'fistula'              => 'Fístula',
        'endodoncia_previa'    => 'Diente tratado endodónticamente',
        'otros'                => ['nombre' => 'Otros', 'tipo' => 'texto'],
    ]],
    'periodontal' => ['nombre' => 'Examen periodontal', 'tipo' => 'lista', 'items' => [
        'calculo'              => 'Cálculo dental',
        'placa'                => 'Placa bacteriana',
        'inflamacion_gingival' => 'Inflamación gingival',
        'sangrado'             => 'Sangrado al sondaje',
        'recesion'             => 'Recesión gingival',
        'bolsas'               => 'Bolsas periodontales',
        'movilidad'            => 'Movilidad dental',
        'perdida_osea'         => 'Pérdida ósea',
        'observaciones'        => ['nombre' => 'Observaciones', 'tipo' => 'texto'],
    ]],
];

/** Grupo de cualquiera de los dos catálogos (null si no existe). */
function grupoAntecedente(string $grupo): ?array
{
    return ANTECEDENTES_GRUPOS[$grupo] ?? EXAMEN_ODONTOLOGICO_GRUPOS[$grupo] ?? null;
}

/** Ítems normalizados de un grupo: [item => ['nombre', 'tipo' (sino|opciones|frecuencia|texto), 'opciones']]. */
function itemsAntecedente(string $grupo): array
{
    $g = grupoAntecedente($grupo);
    if (!$g) {
        return [];
    }
    if ($g['tipo'] === 'texto') {
        return ['general' => ['nombre' => $g['nombre'], 'tipo' => 'sino', 'opciones' => []]];
    }
    $r = [];
    foreach ($g['items'] as $item => $def) {
        $r[$item] = is_array($def)
            ? ['nombre' => $def['nombre'], 'tipo' => $def['tipo'], 'opciones' => $def['opciones'] ?? []]
            : ['nombre' => $def, 'tipo' => 'sino', 'opciones' => []];
    }
    return $r;
}

/** Filas de historias_antecedentes → [grupo][item] = ['presente' => 'SI'|'NO'|null, 'detalle' => string]. */
function antecedentesIndexados(array $filas): array
{
    $r = [];
    foreach ($filas as $f) {
        if (isset(itemsAntecedente($f['grupo'])[$f['item']])) {
            $r[$f['grupo']][$f['item']] = ['presente' => $f['presente'], 'detalle' => (string) $f['detalle']];
        }
    }
    return $r;
}

/**
 * Lo último registrado del paciente para un catálogo: ['fecha' => ..., 'datos' => indexados].
 * Se busca la última atención que tenga datos de ese catálogo (las de medicina general no traen examen odontológico).
 */
function ultimosAntecedentes(PDO $pdo, int $pacienteId, array $catalogo = ANTECEDENTES_GRUPOS): array
{
    $grupos = array_keys($catalogo);
    $marcas = implode(',', array_fill(0, count($grupos), '?'));
    $stmt = $pdo->prepare("SELECT a.grupo, a.item, a.presente, a.detalle, h.fecha_registro
                           FROM historias_antecedentes a JOIN historias_clinicas h ON h.id = a.historia_clinica_id
                           WHERE a.grupo IN ($marcas) AND a.historia_clinica_id = (
                               SELECT MAX(historia_clinica_id) FROM historias_antecedentes WHERE paciente_id = ? AND grupo IN ($marcas))");
    $stmt->execute(array_merge($grupos, [$pacienteId], $grupos));
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return ['fecha' => $filas[0]['fecha_registro'] ?? null, 'datos' => antecedentesIndexados($filas)];
}

/** Antecedentes y exámenes de una atención. */
function antecedentesDeHistoria(PDO $pdo, int $historiaId): array
{
    $stmt = $pdo->prepare("SELECT grupo, item, presente, detalle FROM historias_antecedentes WHERE historia_clinica_id = ? ORDER BY id");
    $stmt->execute([$historiaId]);
    return antecedentesIndexados($stmt->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Valida lo enviado por el formulario (antecedentes[grupo][item][presente|detalle]) contra un catálogo.
 * Devuelve las filas a guardar: [grupo, item, presente|null, detalle|null]. Se descarta lo que no está en el
 * catálogo, las opciones que no están en la lista y los ítems sin respuesta ni detalle.
 * En los ítems SÍ / NO, un detalle sin respuesta se guarda como SÍ.
 */
function filasAntecedentesDesdePost($post, array $catalogo = ANTECEDENTES_GRUPOS): array
{
    $filas = [];
    if (!is_array($post)) {
        return $filas;
    }
    foreach (array_keys($catalogo) as $grupo) {
        foreach (itemsAntecedente($grupo) as $item => $def) {
            $v = $post[$grupo][$item] ?? null;
            if (!is_array($v)) {
                continue;
            }
            $presente = in_array($v['presente'] ?? '', ['SI', 'NO'], true) ? $v['presente'] : null;
            $detalle = mb_substr(trim((string) ($v['detalle'] ?? '')), 0, 1000);
            switch ($def['tipo']) {
                case 'opciones':
                    if (!in_array($detalle, $def['opciones'], true)) {
                        continue 2;
                    }
                    $presente = null;
                    break;
                case 'texto':
                    if ($detalle === '') {
                        continue 2;
                    }
                    $presente = null;
                    break;
                case 'frecuencia':
                    $detalle = preg_match('/^\d{1,2}$/', $detalle) ? $detalle : '';
                    // no break: sigue la regla de SÍ / NO
                default:
                    if ($presente === null && $detalle === '') {
                        continue 2;
                    }
                    if ($presente === null) {
                        $presente = 'SI';
                    }
            }
            $filas[] = [$grupo, $item, $presente, $detalle !== '' ? $detalle : null];
        }
    }
    return $filas;
}

function guardarAntecedentes(PDO $pdo, int $historiaId, int $pacienteId, array $filas): void
{
    $stmt = $pdo->prepare("INSERT INTO historias_antecedentes (historia_clinica_id, paciente_id, grupo, item, presente, detalle) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($filas as [$grupo, $item, $presente, $detalle]) {
        $stmt->execute([$historiaId, $pacienteId, $grupo, $item, $presente, $detalle]);
    }
}

/** Texto de alergias para el aviso de la historia (null si no refiere o no hay dato). */
function alergiasPaciente(array $datos): ?string
{
    $a = $datos['alergicos']['general'] ?? null;
    if (!$a || $a['presente'] !== 'SI') {
        return null;
    }
    return $a['detalle'] !== '' ? $a['detalle'] : 'Refiere alergias (sin detalle)';
}

/**
 * Formulario de un catálogo para la historia clínica. Primero los grupos de lista (dos por fila) y luego los de
 * texto (tres por fila). Los valores vienen de lo último registrado.
 */
function formularioAntecedentesHtml(array $catalogo, array $datos): string
{
    $e = fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
    $orden = array_merge(array_filter($catalogo, fn($g) => $g['tipo'] === 'lista'), array_filter($catalogo, fn($g) => $g['tipo'] === 'texto'));
    $h = '<div class="row">';
    foreach ($orden as $grupo => $g) {
        $items = itemsAntecedente($grupo);
        $tieneSiNo = (bool) array_filter($items, fn($d) => in_array($d['tipo'], ['sino', 'frecuencia'], true));
        $h .= '<div class="' . ($g['tipo'] === 'lista' ? 'col-lg-6' : 'col-md-6 col-lg-4') . ' mb-3">'
            . '<div class="card card-outline card-secondary mb-0 h-100 ant-grupo" data-grupo="' . $grupo . '">'
            . '<div class="card-header py-1 px-2 d-flex align-items-center"><strong class="small text-uppercase">' . $e($g['nombre']) . '</strong>'
            . ($g['tipo'] === 'lista' && $tieneSiNo ? '<button type="button" class="btn btn-xs btn-outline-secondary ml-auto ant-todos-no" title="Marcar NO en los que estén vacíos">Resto en NO</button>' : '')
            . '</div><div class="card-body p-2">'
            . (!empty($g['ayuda']) ? '<div class="text-muted small mb-1">' . $e($g['ayuda']) . '</div>' : '');
        foreach ($items as $item => $def) {
            $v = $datos[$grupo][$item] ?? ['presente' => null, 'detalle' => ''];
            $base = "antecedentes[$grupo][$item]";
            $h .= '<div class="ant-item mb-1"><div class="d-flex align-items-center" style="gap:6px">';
            if ($g['tipo'] === 'lista') {
                $h .= '<span class="small flex-grow-1">' . $e($def['nombre']) . '</span>';
            }
            if ($def['tipo'] === 'opciones') {
                $h .= '<select class="form-control form-control-sm" style="max-width:190px" name="' . $base . '[detalle]"><option value="">—</option>';
                foreach ($def['opciones'] as $op) {
                    $h .= '<option' . ($v['detalle'] === $op ? ' selected' : '') . '>' . $e($op) . '</option>';
                }
                $h .= '</select></div>';
            } elseif ($def['tipo'] === 'texto') {
                $h .= '</div><input type="text" class="form-control form-control-sm mt-1" name="' . $base . '[detalle]" maxlength="1000" value="' . $e($v['detalle']) . '">';
            } else {
                $h .= '<div class="btn-group btn-group-toggle btn-group-sm" data-toggle="buttons">';
                $textos = $g['tipo'] === 'lista' ? ['NO' => 'NO', 'SI' => 'SÍ'] : ['NO' => 'No refiere', 'SI' => 'Refiere'];
                foreach ($textos as $val => $txt) {
                    $activo = $v['presente'] === $val;
                    $h .= '<label class="btn btn-outline-' . ($val === 'SI' ? 'danger' : 'secondary') . ($activo ? ' active' : '') . '">'
                        . '<input type="radio" name="' . $base . '[presente]" value="' . $val . '" autocomplete="off"' . ($activo ? ' checked' : '') . '> ' . $txt . '</label>';
                }
                $h .= '</div>';
                if ($def['tipo'] === 'frecuencia') {
                    $h .= '<input type="number" min="0" max="20" class="form-control form-control-sm" style="width:70px" name="' . $base . '[detalle]" value="' . $e($v['detalle']) . '" title="Veces al día" placeholder="Veces">';
                }
                $h .= '</div>';
                if ($def['tipo'] === 'sino' && $g['tipo'] === 'texto') {
                    $h .= '<textarea class="form-control form-control-sm mt-1 ant-detalle" name="' . $base . '[detalle]" rows="2" maxlength="1000" placeholder="' . $e($g['ayuda'] ?? '') . '">' . $e($v['detalle']) . '</textarea>';
                } elseif ($def['tipo'] === 'sino') {
                    $ph = $grupo === 'familiares' ? 'Parentesco y detalle' : ($grupo === 'pulpar' ? 'Diente(s) y detalle' : 'Detalle');
                    $ver = $v['presente'] === 'SI' || $v['detalle'] !== '';
                    $h .= '<input type="text" class="form-control form-control-sm mt-1 ant-detalle" name="' . $base . '[detalle]" maxlength="1000" value="' . $e($v['detalle']) . '" placeholder="' . $ph . '"' . ($ver ? '' : ' style="display:none"') . '>';
                }
            }
            $h .= '</div>';
        }
        $h .= '</div></div></div>';
    }
    return $h . '</div>';
}

/**
 * Vista de solo lectura (historial e impresión) de un catálogo. Si la atención tiene algún dato del catálogo se
 * muestran TODOS sus grupos e ítems (lo no registrado como "Sin dato"), como en el formato impreso de historia
 * clínica. Si no tiene ninguno, devuelve vacío (p. ej. el examen odontológico en medicina general).
 */
function antecedentesSoloLecturaHtml(array $datos, array $catalogo = ANTECEDENTES_GRUPOS): string
{
    if (!array_intersect_key($datos, $catalogo)) {
        return '';
    }
    $sinDato = '<span class="text-muted">Sin dato</span>';
    $h = '<table class="table table-sm table-bordered mb-0 small ant-lectura">';
    foreach ($catalogo as $grupo => $g) {
        $h .= '<tr class="table-active"><th colspan="3">' . htmlspecialchars($g['nombre']) . '</th></tr>';
        foreach (itemsAntecedente($grupo) as $item => $def) {
            $v = $datos[$grupo][$item] ?? null;
            $nombre = htmlspecialchars($g['tipo'] === 'texto' ? $g['nombre'] : $def['nombre']);
            if ($v === null) {
                $h .= '<tr><td style="width:40%">' . $nombre . '</td><td style="width:90px"></td><td>' . $sinDato . '</td></tr>';
                continue;
            }
            $valor = htmlspecialchars($v['detalle']);
            if ($def['tipo'] === 'opciones' || $def['tipo'] === 'texto') {
                $badge = '';
            } elseif ($g['tipo'] === 'texto') {
                $badge = $v['presente'] === 'SI' ? '<span class="badge badge-danger">Refiere</span>' : '<span class="badge badge-light border">No refiere</span>';
            } else {
                $badge = $v['presente'] === 'SI' ? '<span class="badge badge-danger">SÍ</span>' : '<span class="badge badge-light border">NO</span>';
                if ($def['tipo'] === 'frecuencia' && $v['detalle'] !== '') {
                    $valor = 'Veces al día: ' . $valor;
                }
            }
            $h .= '<tr><td style="width:40%">' . $nombre . '</td><td style="width:90px" class="text-center">' . $badge . '</td><td>' . nl2br($valor) . '</td></tr>';
        }
    }
    return $h . '</table>';
}
