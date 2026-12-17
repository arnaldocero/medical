<?php
/**
 * Odontograma: catálogo de convenciones, dibujo de los dientes (SVG) e índices COP / ceo.
 *
 * Convención de color (la de uso académico en Colombia; la norma de historia clínica, Res. 1995 de 1999,
 * no fija colores): ROJO = lesión o tratamiento por hacer, AZUL = tratamiento realizado / en buen estado.
 *
 * Se guarda en historias_odontogramas una fila por hallazgo: cara_diente es la cara (vestibular, palatina,
 * lingual, mesial, distal, oclusal) o "diente" para los símbolos del diente completo. La dentición mostrada
 * se guarda como numero_diente = 0, cara_diente = 'denticion'. Cada atención guarda el odontograma completo.
 */

const ODONTOGRAMA_ESTADOS = [
    // Hallazgos de una cara (se pinta la cara)
    'caries'                => ['nombre' => 'Caries cavitacional',               'tipo' => 'cara',   'relleno' => '#dc3545', 'borde' => null,      'clase' => 'C'],
    'caries_nc'             => ['nombre' => 'Caries no cavitacional (mancha blanca)', 'tipo' => 'cara', 'relleno' => '#f5a5ad', 'borde' => null,  'clase' => 'Cnc'],
    'obturado'              => ['nombre' => 'Obturado / restaurado',             'tipo' => 'cara',   'relleno' => '#0d6efd', 'borde' => null,      'clase' => 'O'],
    'obturacion_defectuosa' => ['nombre' => 'Restauración defectuosa',           'tipo' => 'cara',   'relleno' => '#0d6efd', 'borde' => '#dc3545', 'clase' => 'C'],
    'sellante'              => ['nombre' => 'Sellante presente',                 'tipo' => 'cara',   'relleno' => '#9ec5fe', 'borde' => null,      'clase' => null],
    'sellante_indicado'     => ['nombre' => 'Sellante indicado',                 'tipo' => 'cara',   'relleno' => '#ffffff', 'borde' => '#dc3545', 'clase' => null],
    // Hallazgos del diente completo (se dibuja un símbolo)
    'ausente'               => ['nombre' => 'Ausente / perdido',                 'tipo' => 'diente', 'simbolo' => 'linea',     'color' => '#0d6efd', 'clase' => 'P'],
    'extraccion_indicada'   => ['nombre' => 'Extracción indicada',               'tipo' => 'diente', 'simbolo' => 'x',         'color' => '#dc3545', 'clase' => 'P'],
    'ausente_ortodoncia'    => ['nombre' => 'Extraído por ortodoncia',           'tipo' => 'diente', 'simbolo' => 'doble',     'color' => '#198754', 'clase' => 'Ort'],
    'corona'                => ['nombre' => 'Corona',                            'tipo' => 'diente', 'simbolo' => 'circulo',   'color' => '#0d6efd', 'clase' => 'O'],
    'corona_indicada'       => ['nombre' => 'Corona indicada',                   'tipo' => 'diente', 'simbolo' => 'circulo',   'color' => '#dc3545', 'clase' => null],
    'endodoncia'            => ['nombre' => 'Endodoncia realizada',              'tipo' => 'diente', 'simbolo' => 'triangulo', 'color' => '#0d6efd', 'clase' => 'O'],
    'endodoncia_indicada'   => ['nombre' => 'Endodoncia indicada',               'tipo' => 'diente', 'simbolo' => 'triangulo', 'color' => '#dc3545', 'clase' => null],
    'protesis'              => ['nombre' => 'Póntico (prótesis fija)',           'tipo' => 'diente', 'simbolo' => 'puente',    'color' => '#0d6efd', 'clase' => 'P'],
    'sin_erupcionar'        => ['nombre' => 'Sin erupcionar',                    'tipo' => 'diente', 'simbolo' => 'texto',     'color' => '#6c757d', 'clase' => 'X', 'texto' => 'SE'],
    'exfoliado'             => ['nombre' => 'Exfoliado (temporal)',              'tipo' => 'diente', 'simbolo' => 'linea',     'color' => '#6c757d', 'clase' => 'X'],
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

/**
 * Convierte filas de historias_odontogramas (o registros {diente, cara, estado}) al estado del odontograma:
 * ['denticion' => ..., 'caras' => [diente => [cara => estado]], 'dientes' => [diente => estado]].
 * Acepta los registros de versiones anteriores (ausente marcado por cara, cara "O", nombres en mayúscula).
 */
function estadoOdontograma(array $filas, string $denticionDefecto = 'permanente'): array
{
    $r = ['denticion' => $denticionDefecto, 'caras' => [], 'dientes' => []];
    foreach ($filas as $f) {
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
        if (ODONTOGRAMA_ESTADOS[$estado]['tipo'] === 'diente') {
            $r['dientes'][$diente] = $estado;
        } elseif (in_array($cara, ODONTOGRAMA_CARAS, true)) {
            $r['caras'][$diente][$cara] = $estado;
        }
    }
    return $r;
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
    $filas = [];
    if ($tieneDenticion || $estado['caras'] || $estado['dientes']) {
        $filas[] = [0, 'denticion', $estado['denticion']];
    }
    foreach ($estado['dientes'] as $diente => $e) {
        $filas[] = [$diente, 'diente', $e];
    }
    foreach ($estado['caras'] as $diente => $caras) {
        foreach ($caras as $cara => $e) {
            $filas[] = [$diente, $cara, $e];
        }
    }
    return $filas;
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
 * C = caries cavitacional o restauración defectuosa; Cnc = caries no cavitacional; O = obturado, corona
 * o endodoncia; P (o "e") = ausente, extracción indicada o póntico. No cuentan los extraídos por ortodoncia,
 * los sin erupcionar ni los exfoliados. COP = C + O + P; COP modificado suma las lesiones no cavitacionales.
 */
function indicesOdontograma(array $estado): array
{
    $vacio = ['sanos' => 0, 'C' => 0, 'Cnc' => 0, 'O' => 0, 'P' => 0, 'Ort' => 0];
    $res = ['COP' => $vacio, 'ceo' => $vacio];
    $orden = ['Ort', 'X', 'P', 'C', 'Cnc', 'O'];
    foreach (filasVisibles($estado['denticion']) as $nombreFila) {
        foreach (ODONTOGRAMA_FILAS[$nombreFila] as $d) {
            $clases = [];
            if (isset($estado['dientes'][$d])) {
                $clases[] = ODONTOGRAMA_ESTADOS[$estado['dientes'][$d]]['clase'];
            }
            foreach ($estado['caras'][$d] ?? [] as $e) {
                $clases[] = ODONTOGRAMA_ESTADOS[$e]['clase'];
            }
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

/** Símbolo del diente completo, dibujado sobre el diente de 40x40. */
function simboloDienteSvg(string $estado, bool $oculto = false): string
{
    $e = ODONTOGRAMA_ESTADOS[$estado];
    $c = $e['color'];
    $estilo = $oculto ? ' style="display:none"' : '';
    $g = '<g class="od-simbolo" data-estado="' . $estado . '"' . $estilo . ' fill="none" stroke="' . $c . '" stroke-width="3" stroke-linecap="round" pointer-events="none">';
    switch ($e['simbolo']) {
        case 'linea':     $g .= '<line x1="20" y1="-4" x2="20" y2="44"/>'; break;
        case 'doble':     $g .= '<line x1="16" y1="-4" x2="16" y2="44"/><line x1="24" y1="-4" x2="24" y2="44"/>'; break;
        case 'x':         $g .= '<line x1="1" y1="1" x2="39" y2="39"/><line x1="39" y1="1" x2="1" y2="39"/>'; break;
        case 'circulo':   $g .= '<circle cx="20" cy="20" r="22"/>'; break;
        case 'triangulo': $g .= '<polygon points="20,7 31,29 9,29"/>'; break;
        case 'puente':    $g .= '<line x1="-4" y1="20" x2="44" y2="20"/>'; break;
        case 'texto':     $g .= '<text x="20" y="27" text-anchor="middle" font-size="18" font-weight="bold" fill="' . $c . '" stroke="none">' . $e['texto'] . '</text>'; break;
    }
    return $g . '</g>';
}

/** Atributos de color de una cara según su hallazgo. */
function estiloCaraSvg(?string $estado): string
{
    if ($estado === null) {
        return 'fill="#ffffff" stroke="#6c757d" stroke-width="1"';
    }
    $e = ODONTOGRAMA_ESTADOS[$estado];
    return 'fill="' . $e['relleno'] . '" stroke="' . ($e['borde'] ?? '#6c757d') . '" stroke-width="' . ($e['borde'] ? '2.5' : '1') . '"';
}

/**
 * Un diente: 5 caras (la superior es vestibular en la arcada superior y lingual en la inferior; mesial va hacia
 * la línea media) y los símbolos del diente completo. En modo editable se incluyen todos los símbolos ocultos
 * para que la pantalla los muestre al marcar.
 */
function dienteSvg(int $d, array $estado, bool $editable): string
{
    $cuadrante = intdiv($d, 10);
    $superior = in_array($cuadrante, [1, 2, 5, 6], true);
    $mesialDerecha = in_array($cuadrante, [1, 4, 5, 8], true);   // mitad izquierda del dibujo: mesial hacia el centro
    $caras = [
        $superior ? 'vestibular' : 'lingual'  => '0,0 40,0 28,12 12,12',
        $superior ? 'palatina' : 'vestibular' => '0,40 40,40 28,28 12,28',
        $mesialDerecha ? 'distal' : 'mesial'  => '0,0 12,12 12,28 0,40',
        $mesialDerecha ? 'mesial' : 'distal'  => '40,0 28,12 28,28 40,40',
    ];
    $svg = '<g class="od-diente" data-diente="' . $d . '">';
    foreach ($caras as $cara => $puntos) {
        $e = $estado['caras'][$d][$cara] ?? null;
        $svg .= '<polygon class="od-cara" data-cara="' . $cara . '" points="' . $puntos . '" ' . estiloCaraSvg($e) . '><title>' . $d . ' ' . $cara . '</title></polygon>';
    }
    $e = $estado['caras'][$d]['oclusal'] ?? null;
    $svg .= '<rect class="od-cara" data-cara="oclusal" x="12" y="12" width="16" height="16" ' . estiloCaraSvg($e) . '><title>' . $d . ' oclusal / incisal</title></rect>';
    $actual = $estado['dientes'][$d] ?? null;
    foreach (ODONTOGRAMA_ESTADOS as $codigo => $info) {
        if ($info['tipo'] === 'diente' && ($editable || $codigo === $actual)) {
            $svg .= simboloDienteSvg($codigo, $codigo !== $actual);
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
    $paso = 46; $ancho = 16 * $paso + 24;
    $filas = $editable ? array_keys(ODONTOGRAMA_FILAS) : filasVisibles($estado['denticion']);
    $alto = count($filas) * 72 + 10;
    $svg = '<svg class="od-svg" viewBox="0 0 ' . $ancho . ' ' . $alto . '" xmlns="http://www.w3.org/2000/svg" style="width:100%;max-width:' . ($ancho + 40) . 'px;font-family:Arial,sans-serif">';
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
            $svg .= '<g transform="translate(' . $x . ',' . ($superior ? 16 : 4) . ')">' . dienteSvg($d, $estado, $editable) . '</g>';
        }
        $svg .= '</g>';
        $y += 72;
    }
    return $svg . '</svg>';
}

/** Muestra pequeña de una convención (para la leyenda y la paleta). */
function muestraEstadoSvg(string $codigo): string
{
    $e = ODONTOGRAMA_ESTADOS[$codigo];
    $interior = $e['tipo'] === 'cara'
        ? '<rect x="0" y="0" width="40" height="40" fill="#fff" stroke="#6c757d"/><rect x="10" y="10" width="20" height="20" ' . estiloCaraSvg($codigo) . '/>'
        : '<rect x="0" y="0" width="40" height="40" fill="#fff" stroke="#6c757d"/>' . simboloDienteSvg($codigo);
    return '<svg viewBox="-6 -6 52 52" width="26" height="26" xmlns="http://www.w3.org/2000/svg">' . $interior . '</svg>';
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

/** Leyenda de convenciones. */
function leyendaOdontogramaHtml(): string
{
    $h = '<div class="d-flex flex-wrap small od-leyenda" style="gap:4px 14px">';
    foreach (ODONTOGRAMA_ESTADOS as $codigo => $e) {
        $h .= '<span class="d-inline-flex align-items-center" style="gap:4px">' . muestraEstadoSvg($codigo) . htmlspecialchars($e['nombre']) . '</span>';
    }
    return $h . '</div>';
}

/** Vista de solo lectura: dibujo, índices y leyenda. */
function odontogramaSoloLecturaHtml(array $filas, string $denticionDefecto = 'permanente'): string
{
    $estado = estadoOdontograma($filas, $denticionDefecto);
    $etiqueta = ['permanente' => 'Dentición permanente', 'temporal' => 'Dentición temporal', 'mixta' => 'Dentición mixta'][$estado['denticion']];
    return '<div class="od-lectura"><div class="small text-muted mb-1">' . $etiqueta . '</div>' . odontogramaSvg($estado)
        . '<div class="table-responsive mt-2">' . indicesOdontogramaHtml(indicesOdontograma($estado)) . '</div>'
        . '<details class="mt-2"><summary class="small text-muted">Convenciones</summary><div class="mt-1">' . leyendaOdontogramaHtml() . '</div></details></div>';
}
