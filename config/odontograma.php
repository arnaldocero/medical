<?php
/**
 * Odontograma: catálogo de convenciones, dibujo de los dientes (SVG) e índices COP / ceo.
 *
 * Convención de color (la de uso académico en Colombia; la norma de historia clínica, Res. 1995 de 1999,
 * no fija colores): ROJO = lesión o tratamiento por hacer, AZUL = lo que el diente ya tiene.
 *
 * Tres clases de marca:
 *  - 'cara':   pinta una de las 5 caras (caries, amalgama, resina, sellante, ICDAS...).
 *  - 'borde':  símbolo pegado a un lado del diente; solo en las caras de 'caras' (migración y diastema en
 *              mesial o distal; lesión y obturación cervical en vestibular, palatina o lingual).
 *  - 'diente': símbolo del diente completo (corona, endodoncia, extraído...). Un diente puede tener varios;
 *              los 'exclusivo' (el diente no está) quitan todo lo demás.
 *
 * Se guarda en historias_odontogramas una fila por hallazgo: cara_diente es la cara o "diente" para los
 * símbolos del diente completo. La dentición mostrada se guarda como numero_diente = 0, cara_diente = 'denticion'.
 * Cada atención guarda el odontograma completo. Los códigos nunca se renombran: hay historias guardadas con ellos.
 */

const OD_AZUL = '#0d6efd';
const OD_ROJO = '#dc3545';
const OD_VERDE = '#198754';
const OD_GRIS = '#6c757d';
const OD_LATERALES = ['mesial', 'distal'];
const OD_CERVICALES = ['vestibular', 'palatina', 'lingual'];

const ODONTOGRAMA_ESTADOS = [
    // ---------- Por cara: lo que hay que tratar ----------
    'caries'                => ['nombre' => 'Caries cavitacional',                    'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => OD_ROJO,   'borde' => null, 'clase' => 'C'],
    'caries_nc'             => ['nombre' => 'Caries no cavitacional (mancha blanca)', 'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => '#f5a5ad', 'borde' => null, 'clase' => 'Cnc'],
    'icdas_1'               => ['nombre' => 'ICDAS 1 · cambio visible en seco',       'tipo' => 'cara', 'grupo' => 'icdas',  'relleno' => '#fbe0e3', 'borde' => OD_ROJO, 'clase' => 'Cnc'],
    'icdas_2'               => ['nombre' => 'ICDAS 2 · cambio visible en húmedo',     'tipo' => 'cara', 'grupo' => 'icdas',  'relleno' => '#f5b3ba', 'borde' => OD_ROJO, 'clase' => 'Cnc'],
    'icdas_3'               => ['nombre' => 'ICDAS 3 · microcavidad en esmalte',      'tipo' => 'cara', 'grupo' => 'icdas',  'relleno' => '#ec7884', 'borde' => OD_ROJO, 'clase' => 'C'],
    'icdas_4'               => ['nombre' => 'ICDAS 4 · sombra oscura de dentina',     'tipo' => 'cara', 'grupo' => 'icdas',  'relleno' => '#e04454', 'borde' => OD_ROJO, 'clase' => 'C'],
    'icdas_5'               => ['nombre' => 'ICDAS 5 · cavidad con dentina visible',  'tipo' => 'cara', 'grupo' => 'icdas',  'relleno' => '#b81c2c', 'borde' => OD_ROJO, 'clase' => 'C'],
    'icdas_6'               => ['nombre' => 'ICDAS 6 · cavidad extensa',              'tipo' => 'cara', 'grupo' => 'icdas',  'relleno' => '#7a0d18', 'borde' => OD_ROJO, 'clase' => 'C'],
    'fractura'              => ['nombre' => 'Fractura',                               'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => 'url(#od-p-fractura)', 'borde' => OD_ROJO, 'clase' => null],
    'obturacion_temporal'   => ['nombre' => 'Obturación temporal',                    'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => 'url(#od-p-temporal)', 'borde' => OD_ROJO, 'clase' => 'C'],
    'amalgama_desadaptada'  => ['nombre' => 'Amalgama desadaptada',                   'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => OD_AZUL,   'borde' => OD_ROJO, 'clase' => 'O'],
    'resina_desadaptada'    => ['nombre' => 'Resina desadaptada',                     'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => OD_VERDE,  'borde' => OD_ROJO, 'clase' => 'O'],
    'sellante_indicado'     => ['nombre' => 'Sellante indicado',                      'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => '#ffffff', 'borde' => OD_ROJO, 'clase' => null],
    // ---------- Por cara: lo que ya tiene ----------
    'amalgama'              => ['nombre' => 'Amalgama',                               'tipo' => 'cara', 'grupo' => 'tiene',  'relleno' => OD_AZUL,   'borde' => null, 'clase' => 'O'],
    'resina'                => ['nombre' => 'Resina',                                 'tipo' => 'cara', 'grupo' => 'tiene',  'relleno' => OD_VERDE,  'borde' => null, 'clase' => 'O'],
    'sellante'              => ['nombre' => 'Sellante presente',                      'tipo' => 'cara', 'grupo' => 'tiene',  'relleno' => '#9ec5fe', 'borde' => null, 'clase' => null],
    // De versiones anteriores: se siguen mostrando en las historias, pero ya no se ofrecen
    'obturado'              => ['nombre' => 'Obturado (sin indicar material)',        'tipo' => 'cara', 'grupo' => 'tiene',  'relleno' => OD_AZUL,   'borde' => null, 'clase' => 'O', 'paleta' => false],
    'obturacion_defectuosa' => ['nombre' => 'Restauración defectuosa',                'tipo' => 'cara', 'grupo' => 'tratar', 'relleno' => OD_AZUL,   'borde' => OD_ROJO, 'clase' => 'C', 'paleta' => false],

    // ---------- Junto a un lado del diente ----------
    'diastema'              => ['nombre' => 'Diastema',            'tipo' => 'borde', 'grupo' => 'tratar', 'caras' => OD_LATERALES,  'simbolo' => 'parentesis', 'color' => OD_ROJO, 'clase' => null],
    'lesion_cervical'       => ['nombre' => 'Lesión cervical (abrasión o erosión)', 'tipo' => 'borde', 'grupo' => 'tratar', 'caras' => OD_CERVICALES, 'simbolo' => 'arco', 'color' => OD_ROJO, 'clase' => null],
    'migracion'             => ['nombre' => 'Migración',           'tipo' => 'borde', 'grupo' => 'tiene',  'caras' => OD_LATERALES,  'simbolo' => 'flecha',     'color' => OD_AZUL, 'clase' => null],
    'supernumerario'        => ['nombre' => 'Supernumerario',      'tipo' => 'borde', 'grupo' => 'tiene',  'caras' => OD_LATERALES,  'simbolo' => 'letra',      'color' => OD_AZUL, 'clase' => null, 'texto' => 'S'],
    'obturacion_cervical'   => ['nombre' => 'Obturación cervical', 'tipo' => 'borde', 'grupo' => 'tiene',  'caras' => OD_CERVICALES, 'simbolo' => 'arco',       'color' => OD_AZUL, 'clase' => 'O'],

    // ---------- Diente completo: lo que hay que tratar ----------
    'extraccion_indicada'   => ['nombre' => 'Exodoncia simple indicada',     'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'x',         'color' => OD_ROJO, 'clase' => 'P'],
    'exodoncia_quirurgica'  => ['nombre' => 'Exodoncia quirúrgica indicada', 'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'xq',        'color' => OD_ROJO, 'clase' => 'P'],
    'restos_radiculares'    => ['nombre' => 'Resto radicular',               'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'texto',     'color' => OD_ROJO, 'clase' => 'C', 'texto' => 'RR'],
    'rr_endodoncia'         => ['nombre' => 'Resto radicular con endodoncia', 'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'texto',    'color' => OD_ROJO, 'clase' => 'C', 'texto' => 'RRE'],
    'endodoncia_indicada'   => ['nombre' => 'Endodoncia indicada',           'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'triangulo', 'color' => OD_ROJO, 'clase' => null],
    'corona_indicada'       => ['nombre' => 'Corona indicada',               'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'circulo',   'color' => OD_ROJO, 'clase' => null],
    'incrustacion_indicada' => ['nombre' => 'Incrustación indicada',         'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'texto',     'color' => OD_ROJO, 'clase' => null, 'texto' => 'INC'],
    'pontico_indicado'      => ['nombre' => 'Póntico indicado',              'tipo' => 'diente', 'grupo' => 'tratar', 'simbolo' => 'puente',    'color' => OD_ROJO, 'clase' => 'P', 'exclusivo' => true],
    // ---------- Diente completo: lo que ya tiene ----------
    'diente_sano'           => ['nombre' => 'Diente sano',                   'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'chulo',     'color' => OD_VERDE, 'clase' => null],
    'corona'                => ['nombre' => 'Corona',                        'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'circulo',   'color' => OD_AZUL, 'clase' => 'O'],
    'endodoncia'            => ['nombre' => 'Endodoncia realizada',          'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'triangulo', 'color' => OD_AZUL, 'clase' => 'O'],
    'incrustacion'          => ['nombre' => 'Incrustación',                  'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'texto',     'color' => OD_AZUL, 'clase' => 'O', 'texto' => 'INC'],
    'extrusion'             => ['nombre' => 'Extrusión / intrusión',         'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'vertical',  'color' => OD_AZUL, 'clase' => null],
    'giroversion'           => ['nombre' => 'Giroversión',                   'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'giro',      'color' => OD_AZUL, 'clase' => null],
    'protesis'              => ['nombre' => 'Póntico (prótesis fija)',       'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'puente',    'color' => OD_AZUL, 'clase' => 'P', 'exclusivo' => true],
    'ausente'               => ['nombre' => 'Extraído / perdido',            'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'linea',     'color' => OD_AZUL, 'clase' => 'P', 'exclusivo' => true],
    'ausente_ortodoncia'    => ['nombre' => 'Extraído por ortodoncia',       'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'doble',     'color' => OD_VERDE, 'clase' => 'Ort', 'exclusivo' => true],
    'sin_erupcionar'        => ['nombre' => 'Sin erupcionar',                'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'texto',     'color' => OD_GRIS, 'clase' => 'X', 'texto' => 'SE', 'exclusivo' => true],
    'exfoliado'             => ['nombre' => 'Exfoliado (temporal)',          'tipo' => 'diente', 'grupo' => 'tiene', 'simbolo' => 'linea',     'color' => OD_GRIS, 'clase' => 'X', 'exclusivo' => true],
];

/** Grupos de la paleta, en el orden en que se muestran. */
const ODONTOGRAMA_GRUPOS = [
    'tratar' => ['Por tratar', 'text-danger'],
    'icdas'  => ['Caries según ICDAS', 'text-danger'],
    'tiene'  => ['Lo que ya tiene', 'text-primary'],
];

/** Filas del odontograma en el orden en que se dibujan (vista del profesional: derecha del paciente a la izquierda). */
const ODONTOGRAMA_FILAS = [
    'permanente_superior' => [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28],
    'temporal_superior'   => [55, 54, 53, 52, 51, 61, 62, 63, 64, 65],
    'temporal_inferior'   => [85, 84, 83, 82, 81, 71, 72, 73, 74, 75],
    'permanente_inferior' => [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38],
];

const ODONTOGRAMA_CARAS = ['vestibular', 'palatina', 'lingual', 'mesial', 'distal', 'oclusal'];

/** Nombres de versiones anteriores del odontograma → código actual. */
function normalizarEstadoOdontograma(string $estado): ?string
{
    $e = strtolower(trim($estado));
    $antiguos = ['caries' => 'caries', 'restaurado' => 'obturado', 'obturado' => 'obturado', 'corona' => 'corona', 'ausente' => 'ausente'];
    if (isset(ODONTOGRAMA_ESTADOS[$e])) {
        return $e;
    }
    return $antiguos[$e] ?? null;
}

function esDienteTemporal(int $d): bool
{
    return $d >= 51 && $d <= 85;
}

function dienteValido(int $d): bool
{
    foreach (ODONTOGRAMA_FILAS as $fila) {
        if (in_array($d, $fila, true)) {
            return true;
        }
    }
    return false;
}

/** Dentición sugerida por edad: temporal < 6 años, mixta de 6 a 12, permanente desde los 13. */
function denticionPorEdad(?int $edad): string
{
    if ($edad === null) {
        return 'permanente';
    }
    return $edad < 6 ? 'temporal' : ($edad <= 12 ? 'mixta' : 'permanente');
}

/** Caras donde se puede poner una marca ('diente' = cualquier parte del diente). */
function carasPermitidasOdontograma(string $codigo): array
{
    $e = ODONTOGRAMA_ESTADOS[$codigo];
    return $e['caras'] ?? ($e['tipo'] === 'diente' ? ['diente'] : ODONTOGRAMA_CARAS);
}

/**
 * Convierte filas de historias_odontogramas (o registros {diente, cara, estado}) al estado del odontograma:
 * ['denticion' => ..., 'caras' => [diente => [cara => estado]], 'bordes' => [diente => [cara => estado]],
 *  'dientes' => [diente => [estado, ...]]]. Acepta los registros de versiones anteriores.
 * Si un diente tiene una marca exclusiva (no está en la boca), se descarta todo lo demás de ese diente.
 */
function estadoOdontograma(array $filas, string $denticionDefecto = 'permanente'): array
{
    $r = ['denticion' => $denticionDefecto, 'caras' => [], 'bordes' => [], 'dientes' => []];
    foreach ($filas as $f) {
        if (!is_array($f)) {
            continue;
        }
        $diente = (int) ($f['numero_diente'] ?? $f['diente'] ?? 0);
        $cara = strtolower(trim((string) ($f['cara_diente'] ?? $f['cara'] ?? '')));
        $estadoTxt = trim((string) ($f['estado_diente'] ?? $f['estado'] ?? ''));
        if ($diente === 0 && $cara === 'denticion') {
            if (in_array($estadoTxt, ['permanente', 'temporal', 'mixta'], true)) {
                $r['denticion'] = $estadoTxt;
            }
            continue;
        }
        $estado = normalizarEstadoOdontograma($estadoTxt);
        if ($estado === null || !dienteValido($diente)) {
            continue;
        }
        $cara = ['o' => 'oclusal', 'v' => 'vestibular', 'p' => 'palatina', 'l' => 'lingual', 'm' => 'mesial', 'd' => 'distal'][$cara] ?? $cara;
        $tipo = ODONTOGRAMA_ESTADOS[$estado]['tipo'];
        if ($tipo === 'diente') {
            if (!in_array($estado, $r['dientes'][$diente] ?? [], true)) {
                $r['dientes'][$diente][] = $estado;
            }
        } elseif (in_array($cara, carasPermitidasOdontograma($estado), true)) {
            $r[$tipo === 'borde' ? 'bordes' : 'caras'][$diente][$cara] = $estado;
        }
    }
    foreach ($r['dientes'] as $d => $lista) {
        foreach ($lista as $e) {
            if (!empty(ODONTOGRAMA_ESTADOS[$e]['exclusivo'])) {
                $r['dientes'][$d] = [$e];
                unset($r['caras'][$d], $r['bordes'][$d]);
                break;
            }
        }
    }
    return $r;
}

/** Registros {diente, cara, estado} de un estado (lo que recibe la pantalla y lo que se guarda). */
function registrosOdontograma(array $estado): array
{
    $filas = [['diente' => 0, 'cara' => 'denticion', 'estado' => $estado['denticion']]];
    foreach ($estado['dientes'] as $d => $lista) {
        foreach ($lista as $e) {
            $filas[] = ['diente' => $d, 'cara' => 'diente', 'estado' => $e];
        }
    }
    foreach (['caras', 'bordes'] as $grupo) {
        foreach ($estado[$grupo] as $d => $caras) {
            foreach ($caras as $c => $e) {
                $filas[] = ['diente' => $d, 'cara' => $c, 'estado' => $e];
            }
        }
    }
    return $filas;
}

/** Filas a guardar a partir del JSON enviado por la pantalla (solo diente, cara y estado válidos). */
function filasOdontogramaDesdeJson(string $json): array
{
    $datos = json_decode($json, true);
    if (!is_array($datos)) {
        return [];
    }
    $estado = estadoOdontograma($datos);
    $tieneDenticion = false;
    foreach ($datos as $d) {
        if (is_array($d) && ($d['cara'] ?? '') === 'denticion') {
            $tieneDenticion = true;
        }
    }
    if (!$tieneDenticion && !$estado['caras'] && !$estado['bordes'] && !$estado['dientes']) {
        return [];
    }
    return array_map(fn($f) => [$f['diente'], $f['cara'], $f['estado']], registrosOdontograma($estado));
}

/** Filas que se muestran según la dentición. */
function filasVisibles(string $denticion): array
{
    return [
        'permanente' => ['permanente_superior', 'permanente_inferior'],
        'temporal'   => ['temporal_superior', 'temporal_inferior'],
        'mixta'      => ['permanente_superior', 'temporal_superior', 'temporal_inferior', 'permanente_inferior'],
    ][$denticion] ?? ['permanente_superior', 'permanente_inferior'];
}

/**
 * Índices COP (permanentes) y ceo (temporales) sobre los dientes de la dentición registrada.
 * C = caries cavitacional (ICDAS 3 a 6), restauración defectuosa, obturación temporal o resto radicular;
 * Cnc = caries no cavitacional (ICDAS 1 y 2); O = obturado (amalgama, resina, incrustación, corona, endodoncia);
 * P (o "e") = perdido, exodoncia indicada o póntico. No cuentan los extraídos por ortodoncia, los sin erupcionar
 * ni los exfoliados. Cada diente cuenta una vez, con la clase más grave. COP modificado suma los no cavitacionales.
 */
function indicesOdontograma(array $estado): array
{
    $vacio = ['sanos' => 0, 'C' => 0, 'Cnc' => 0, 'O' => 0, 'P' => 0, 'Ort' => 0];
    $res = ['COP' => $vacio, 'ceo' => $vacio];
    $orden = ['Ort', 'X', 'P', 'C', 'Cnc', 'O'];
    foreach (filasVisibles($estado['denticion']) as $nombreFila) {
        foreach (ODONTOGRAMA_FILAS[$nombreFila] as $d) {
            $marcas = array_merge($estado['dientes'][$d] ?? [], array_values($estado['caras'][$d] ?? []), array_values($estado['bordes'][$d] ?? []));
            $clases = array_map(fn($e) => ODONTOGRAMA_ESTADOS[$e]['clase'], $marcas);
            $clase = 'sanos';
            foreach ($orden as $c) {
                if (in_array($c, $clases, true)) {
                    $clase = $c;
                    break;
                }
            }
            if ($clase === 'X') {
                continue;
            }
            $res[esDienteTemporal($d) ? 'ceo' : 'COP'][$clase]++;
        }
    }
    foreach ($res as $k => $v) {
        $res[$k]['total'] = $v['C'] + $v['O'] + $v['P'];
        $res[$k]['total_modificado'] = $res[$k]['total'] + $v['Cnc'];
    }
    return $res;
}

/** Tramas de las caras (fractura, obturación temporal). $sufijo evita ids repetidos entre dibujos de la misma página. */
function defsOdontogramaSvg(string $sufijo = ''): string
{
    return '<defs>'
        . '<pattern id="od-p-temporal' . $sufijo . '" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">'
        . '<rect width="5" height="5" fill="#ffffff"/><line x1="1" y1="0" x2="1" y2="5" stroke="' . OD_ROJO . '" stroke-width="2"/></pattern>'
        . '<pattern id="od-p-fractura' . $sufijo . '" width="6" height="5" patternUnits="userSpaceOnUse">'
        . '<rect width="6" height="5" fill="#ffffff"/><path d="M0 4 L1.5 1 L3 4 L4.5 1 L6 4" fill="none" stroke="' . OD_ROJO . '" stroke-width="1.2"/></pattern>'
        . '</defs>';
}

/** Símbolo del diente completo, dibujado sobre el diente de 40x40. */
function simboloDienteSvg(string $estado): string
{
    $e = ODONTOGRAMA_ESTADOS[$estado];
    $c = $e['color'];
    $g = '<g class="od-simbolo" data-estado="' . $estado . '" fill="none" stroke="' . $c . '" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" pointer-events="none">';
    $texto = fn($t, $tam, $y) => '<text x="20" y="' . $y . '" text-anchor="middle" font-size="' . $tam . '" font-weight="bold" fill="' . $c . '" stroke="#ffffff" stroke-width="0.6" paint-order="stroke">' . $t . '</text>';
    switch ($e['simbolo']) {
        case 'linea':     $g .= '<line x1="20" y1="-4" x2="20" y2="44"/>'; break;
        case 'doble':     $g .= '<line x1="16" y1="-4" x2="16" y2="44"/><line x1="24" y1="-4" x2="24" y2="44"/>'; break;
        case 'x':         $g .= '<line x1="1" y1="1" x2="39" y2="39"/><line x1="39" y1="1" x2="1" y2="39"/>'; break;
        case 'xq':        $g .= '<line x1="1" y1="1" x2="39" y2="39"/><line x1="39" y1="1" x2="1" y2="39"/>' . str_replace('stroke-width="0.6"', 'stroke-width="2"', $texto('Qx', 11, 24)); break;
        case 'circulo':   $g .= '<circle cx="20" cy="20" r="22"/>'; break;
        case 'triangulo': $g .= '<polygon points="20,7 31,29 9,29"/>'; break;
        case 'puente':    $g .= '<line x1="-4" y1="20" x2="44" y2="20"/>'; break;
        case 'chulo':     $g .= '<polyline points="9,21 17,29 32,11"/>'; break;
        case 'vertical':  $g .= '<line x1="20" y1="-3" x2="20" y2="43" stroke-width="2.2"/><polyline points="15,3 20,-3 25,3" stroke-width="2.2"/><polyline points="15,37 20,43 25,37" stroke-width="2.2"/>'; break;
        case 'giro':      $g .= '<path d="M 8 9 A 16 13 0 1 1 6 26" stroke-width="2.2"/><polyline points="2,21 6,27 12,23" stroke-width="2.2"/>'; break;
        case 'texto':     $g .= $texto($e['texto'], strlen($e['texto']) > 2 ? 12 : 17, strlen($e['texto']) > 2 ? 25 : 26); break;
    }
    return $g . '</g>';
}

/** Símbolo pegado a un lado del diente ('arriba', 'abajo', 'izq', 'der'). */
function simboloBordeSvg(string $estado, string $lado): string
{
    $e = ODONTOGRAMA_ESTADOS[$estado];
    $c = $e['color'];
    $g = '<g class="od-simbolo" data-estado="' . $estado . '" fill="none" stroke="' . $c . '" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" pointer-events="none">';
    $izq = $lado === 'izq';
    switch ($e['simbolo']) {
        case 'flecha':       // hacia el lado al que migró el diente
            $g .= $izq ? '<line x1="34" y1="20" x2="3" y2="20"/><polyline points="10,14 3,20 10,26"/>' : '<line x1="6" y1="20" x2="37" y2="20"/><polyline points="30,14 37,20 30,26"/>';
            break;
        case 'parentesis':   // espacio con el diente vecino
            $g .= $izq ? '<path d="M 0 5 Q -6 20 0 35"/>' : '<path d="M 40 5 Q 46 20 40 35"/>';
            break;
        case 'letra':
            $g .= '<text x="' . ($izq ? 6 : 34) . '" y="24" text-anchor="middle" font-size="11" font-weight="bold" fill="' . $c . '" stroke="none">' . $e['texto'] . '</text>';
            break;
        case 'arco':         // borde cervical de la cara
            $g .= $lado === 'arriba' ? '<path d="M 5 3 Q 20 10 35 3"/>' : '<path d="M 5 37 Q 20 30 35 37"/>';
            break;
    }
    return $g . '</g>';
}

/** Atributos de color de una cara según su hallazgo. */
function estiloCaraSvg(?string $estado, string $sufijo = ''): string
{
    if ($estado === null) {
        return 'fill="#ffffff" stroke="#6c757d" stroke-width="1"';
    }
    $e = ODONTOGRAMA_ESTADOS[$estado];
    $relleno = str_replace(')', $sufijo . ')', $e['relleno']);
    return 'fill="' . (str_starts_with($e['relleno'], 'url(') ? $relleno : $e['relleno']) . '" stroke="' . ($e['borde'] ?? '#6c757d') . '" stroke-width="' . ($e['borde'] ? '2.5' : '1') . '"';
}

/** Qué cara queda en cada lado del dibujo de un diente. */
function ladosDiente(int $d): array
{
    $cuadrante = intdiv($d, 10);
    $superior = in_array($cuadrante, [1, 2, 5, 6], true);
    $mesialDerecha = in_array($cuadrante, [1, 4, 5, 8], true);   // mitad izquierda del dibujo: mesial hacia el centro
    return [
        'arriba' => $superior ? 'vestibular' : 'lingual',
        'abajo'  => $superior ? 'palatina' : 'vestibular',
        'izq'    => $mesialDerecha ? 'distal' : 'mesial',
        'der'    => $mesialDerecha ? 'mesial' : 'distal',
    ];
}

/**
 * Un diente: 5 caras (la superior es vestibular en la arcada superior y lingual en la inferior; mesial va hacia
 * la línea media), los símbolos de los lados y los del diente completo.
 */
function dienteSvg(int $d, array $estado, string $sufijo = ''): string
{
    $lados = ladosDiente($d);
    $puntos = ['arriba' => '0,0 40,0 28,12 12,12', 'abajo' => '0,40 40,40 28,28 12,28', 'izq' => '0,0 12,12 12,28 0,40', 'der' => '40,0 28,12 28,28 40,40'];
    $svg = '<g class="od-diente" data-diente="' . $d . '"';
    foreach ($lados as $lado => $cara) {
        $svg .= ' data-' . $lado . '="' . $cara . '"';
    }
    $svg .= '>';
    foreach ($lados as $lado => $cara) {
        $e = $estado['caras'][$d][$cara] ?? null;
        $svg .= '<polygon class="od-cara" data-cara="' . $cara . '" points="' . $puntos[$lado] . '" ' . estiloCaraSvg($e, $sufijo) . '><title>' . $d . ' ' . $cara . '</title></polygon>';
    }
    $e = $estado['caras'][$d]['oclusal'] ?? null;
    $svg .= '<rect class="od-cara" data-cara="oclusal" x="12" y="12" width="16" height="16" ' . estiloCaraSvg($e, $sufijo) . '><title>' . $d . ' oclusal / incisal</title></rect>';
    foreach ($estado['bordes'][$d] ?? [] as $cara => $e) {
        $svg .= simboloBordeSvg($e, array_search($cara, $lados, true));
    }
    foreach (array_keys(ODONTOGRAMA_ESTADOS) as $codigo) {   // en el orden del catálogo
        if (in_array($codigo, $estado['dientes'][$d] ?? [], true)) {
            $svg .= simboloDienteSvg($codigo);
        }
    }
    return $svg . '</g>';
}

/**
 * Odontograma completo en SVG. Con $editable se dibujan las 4 filas (la pantalla oculta las que no
 * corresponden a la dentición elegida); sin él, solo las de la dentición registrada.
 */
function odontogramaSvg(array $estado, bool $editable = false): string
{
    static $n = 0;
    $sufijo = $editable ? '' : '-' . ++$n;
    $estado += ['caras' => [], 'bordes' => [], 'dientes' => []];
    $paso = 46; $ancho = 16 * $paso + 24;
    $filas = $editable ? array_keys(ODONTOGRAMA_FILAS) : filasVisibles($estado['denticion']);
    $alto = count($filas) * 72 + 10;
    $svg = '<svg class="od-svg" viewBox="0 0 ' . $ancho . ' ' . $alto . '" xmlns="http://www.w3.org/2000/svg" style="width:100%;max-width:' . ($ancho + 40) . 'px;font-family:Arial,sans-serif">'
        . defsOdontogramaSvg($sufijo);
    $y = 6;
    foreach ($filas as $nombre) {
        $dientes = ODONTOGRAMA_FILAS[$nombre];
        $offset = (16 - count($dientes)) / 2 * $paso + 12;
        $superior = strpos($nombre, 'superior') !== false;
        $svg .= '<g class="od-fila" data-fila="' . $nombre . '" transform="translate(0,' . $y . ')">';
        foreach ($dientes as $i => $d) {
            $x = $offset + $i * $paso + 3;
            if ($i === count($dientes) / 2) {
                $svg .= '<line x1="' . ($x - 4) . '" y1="0" x2="' . ($x - 4) . '" y2="64" stroke="#adb5bd" stroke-dasharray="3,3"/>';
            }
            $numY = $superior ? 10 : 62;
            $svg .= '<text x="' . ($x + 20) . '" y="' . $numY . '" text-anchor="middle" font-size="11" font-weight="bold" fill="#343a40">' . $d . '</text>';
            $svg .= '<g transform="translate(' . $x . ',' . ($superior ? 16 : 4) . ')">' . dienteSvg($d, $estado, $sufijo) . '</g>';
        }
        $svg .= '</g>';
        $y += 72;
    }
    return $svg . '</svg>';
}

/** Muestra pequeña de una convención (para la leyenda y la paleta). */
function muestraEstadoSvg(string $codigo): string
{
    static $n = 0;
    $sufijo = '-m' . ++$n;
    $e = ODONTOGRAMA_ESTADOS[$codigo];
    $base = '<rect x="0" y="0" width="40" height="40" fill="#fff" stroke="#6c757d"/>';
    $interior = match ($e['tipo']) {
        'cara'   => defsOdontogramaSvg($sufijo) . $base . '<rect x="10" y="10" width="20" height="20" ' . estiloCaraSvg($codigo, $sufijo) . '/>',
        'borde'  => $base . simboloBordeSvg($codigo, in_array('mesial', $e['caras'], true) ? 'der' : 'arriba'),
        default  => $base . simboloDienteSvg($codigo),
    };
    return '<svg viewBox="-6 -6 52 52" width="26" height="26" xmlns="http://www.w3.org/2000/svg">' . $interior . '</svg>';
}

/** Dónde se marca, en palabras (ayuda de la paleta y aviso de cara no permitida). */
function dondeSeMarcaOdontograma(string $codigo): string
{
    $e = ODONTOGRAMA_ESTADOS[$codigo];
    if ($e['tipo'] === 'diente') {
        return 'en cualquier parte del diente';
    }
    return ($e['caras'] ?? null) === OD_LATERALES ? 'en la cara mesial o distal'
        : (($e['caras'] ?? null) === OD_CERVICALES ? 'en la cara vestibular, palatina o lingual' : 'en cualquiera de las 5 caras');
}

/** Paleta de la pantalla de la historia, agrupada. */
function paletaOdontogramaHtml(string $marcada = 'caries'): string
{
    $h = '<div class="d-flex flex-wrap align-items-center mb-1" style="gap:4px">'
        . '<label class="btn btn-sm btn-outline-secondary mb-0 d-inline-flex align-items-center od-opcion" style="gap:4px">'
        . '<input type="radio" name="dental_status" value="borrar" class="d-none"><i class="fas fa-eraser"></i> Borrar</label></div>';
    foreach (ODONTOGRAMA_GRUPOS as $grupo => [$titulo, $color]) {
        $h .= '<div class="small font-weight-bold ' . $color . ' mt-2 mb-1">' . $titulo . '</div><div class="d-flex flex-wrap" style="gap:4px">';
        foreach (ODONTOGRAMA_ESTADOS as $codigo => $e) {
            if ($e['grupo'] !== $grupo || ($e['paleta'] ?? true) === false) {
                continue;
            }
            $activa = $codigo === $marcada;
            $h .= '<label class="btn btn-sm btn-outline-secondary mb-0 d-inline-flex align-items-center od-opcion' . ($activa ? ' active' : '') . '" style="gap:4px" title="Se marca ' . dondeSeMarcaOdontograma($codigo) . '">'
                . '<input type="radio" name="dental_status" value="' . $codigo . '" class="d-none"' . ($activa ? ' checked' : '') . '>' . muestraEstadoSvg($codigo) . ' ' . htmlspecialchars($e['nombre']) . '</label>';
        }
        $h .= '</div>';
    }
    return $h;
}

/** Datos para el editor de la pantalla: catálogo, filas, marcas iniciales y los dibujos de cada símbolo. */
function datosEditorOdontograma(array $estado): array
{
    $simbolos = [];
    $bordes = [];
    foreach (ODONTOGRAMA_ESTADOS as $codigo => $e) {
        if ($e['tipo'] === 'diente') {
            $simbolos[$codigo] = simboloDienteSvg($codigo);
        } elseif ($e['tipo'] === 'borde') {
            foreach (['arriba', 'abajo', 'izq', 'der'] as $lado) {
                $bordes[$codigo][$lado] = simboloBordeSvg($codigo, $lado);
            }
        }
    }
    $estados = [];
    foreach (ODONTOGRAMA_ESTADOS as $codigo => $e) {
        $estados[$codigo] = $e + ['caras_permitidas' => carasPermitidasOdontograma($codigo), 'donde' => dondeSeMarcaOdontograma($codigo)];
    }
    return ['estados' => $estados, 'filas' => ODONTOGRAMA_FILAS, 'inicial' => registrosOdontograma($estado), 'simbolos' => $simbolos, 'bordes' => $bordes];
}

/** Tabla HTML con los índices COP y ceo. */
function indicesOdontogramaHtml(array $ind): string
{
    $h = '<table class="table table-sm table-bordered mb-0 text-center small od-indices"><thead class="thead-light"><tr><th class="text-left">Índice</th><th>Sanos</th><th>Cariados</th><th>No cavitacionales</th><th>Obturados</th><th>Perdidos / extracción indicada</th><th>Extraídos por ortodoncia</th><th>Total</th><th>Modificado</th></tr></thead><tbody>';
    foreach (['COP' => 'COP (permanentes)', 'ceo' => 'ceo (temporales)'] as $k => $titulo) {
        $v = $ind[$k];
        $h .= '<tr data-indice="' . $k . '"><th class="text-left">' . $titulo . '</th>';
        foreach (['sanos', 'C', 'Cnc', 'O', 'P', 'Ort'] as $c) {
            $h .= '<td data-c="' . $c . '">' . $v[$c] . '</td>';
        }
        $h .= '<td data-c="total" class="font-weight-bold">' . $v['total'] . '</td><td data-c="total_modificado">' . $v['total_modificado'] . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

/** Leyenda de convenciones. Con $estado, solo las que aparecen en ese odontograma. */
function leyendaOdontogramaHtml(?array $estado = null): string
{
    $usados = null;
    if ($estado !== null) {
        $usados = [];
        foreach (registrosOdontograma($estado + ['caras' => [], 'bordes' => [], 'dientes' => []]) as $f) {
            $usados[$f['estado']] = true;
        }
    }
    $h = '<div class="d-flex flex-wrap small od-leyenda" style="gap:4px 14px">';
    foreach (ODONTOGRAMA_ESTADOS as $codigo => $e) {
        if ($usados === null ? ($e['paleta'] ?? true) : isset($usados[$codigo])) {
            $h .= '<span class="d-inline-flex align-items-center" style="gap:4px">' . muestraEstadoSvg($codigo) . htmlspecialchars($e['nombre']) . '</span>';
        }
    }
    return $h . '</div>';
}

/** Vista de solo lectura: dibujo, índices y leyenda de las convenciones usadas. */
function odontogramaSoloLecturaHtml(array $filas, string $denticionDefecto = 'permanente'): string
{
    $estado = estadoOdontograma($filas, $denticionDefecto);
    $etiqueta = ['permanente' => 'Dentición permanente', 'temporal' => 'Dentición temporal', 'mixta' => 'Dentición mixta'][$estado['denticion']];
    $hayMarcas = $estado['caras'] || $estado['bordes'] || $estado['dientes'];
    return '<div class="od-lectura"><div class="small text-muted mb-1">' . $etiqueta . '</div>' . odontogramaSvg($estado)
        . '<div class="table-responsive mt-2">' . indicesOdontogramaHtml(indicesOdontograma($estado)) . '</div>'
        . ($hayMarcas ? '<div class="mt-2"><div class="small text-muted mb-1">Convenciones usadas</div>' . leyendaOdontogramaHtml($estado) . '</div>' : '') . '</div>';
}
