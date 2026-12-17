<?php
/**
 * Antecedentes de la historia clínica (tabla historias_antecedentes, migración 013).
 *
 * Grupos "lista": cada ítem se responde SÍ / NO con detalle opcional.
 * Grupos "texto": un solo ítem "general" (SÍ = refiere, NO = no refiere) con el detalle.
 * Cada atención guarda los antecedentes completos y la siguiente parte de los últimos registrados.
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

/** Ítems de un grupo (los de texto tienen solo "general"). */
function itemsAntecedente(string $grupo): array
{
    $g = ANTECEDENTES_GRUPOS[$grupo];
    return $g['tipo'] === 'lista' ? $g['items'] : ['general' => $g['nombre']];
}

/** Filas de historias_antecedentes → [grupo][item] = ['presente' => 'SI'|'NO'|null, 'detalle' => string]. */
function antecedentesIndexados(array $filas): array
{
    $r = [];
    foreach ($filas as $f) {
        if (isset(ANTECEDENTES_GRUPOS[$f['grupo']]) && isset(itemsAntecedente($f['grupo'])[$f['item']])) {
            $r[$f['grupo']][$f['item']] = ['presente' => $f['presente'], 'detalle' => (string) $f['detalle']];
        }
    }
    return $r;
}

/** Antecedentes de la última atención del paciente que los tenga: ['fecha' => ..., 'datos' => indexados]. */
function ultimosAntecedentes(PDO $pdo, int $pacienteId): array
{
    $stmt = $pdo->prepare("SELECT a.grupo, a.item, a.presente, a.detalle, h.fecha_registro
                           FROM historias_antecedentes a JOIN historias_clinicas h ON h.id = a.historia_clinica_id
                           WHERE a.historia_clinica_id = (SELECT MAX(historia_clinica_id) FROM historias_antecedentes WHERE paciente_id = ?)");
    $stmt->execute([$pacienteId]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return ['fecha' => $filas[0]['fecha_registro'] ?? null, 'datos' => antecedentesIndexados($filas)];
}

/** Antecedentes de una atención. */
function antecedentesDeHistoria(PDO $pdo, int $historiaId): array
{
    $stmt = $pdo->prepare("SELECT grupo, item, presente, detalle FROM historias_antecedentes WHERE historia_clinica_id = ? ORDER BY id");
    $stmt->execute([$historiaId]);
    return antecedentesIndexados($stmt->fetchAll(PDO::FETCH_ASSOC));
}

/**
 * Valida lo enviado por el formulario (antecedentes[grupo][item][presente|detalle]).
 * Devuelve las filas a guardar: [grupo, item, presente|null, detalle|null]. Se descarta lo que no está en el catálogo
 * y los ítems sin respuesta ni detalle. Un detalle sin respuesta se guarda como SÍ.
 */
function filasAntecedentesDesdePost($post): array
{
    $filas = [];
    if (!is_array($post)) {
        return $filas;
    }
    foreach (ANTECEDENTES_GRUPOS as $grupo => $g) {
        foreach (itemsAntecedente($grupo) as $item => $nombre) {
            $v = $post[$grupo][$item] ?? null;
            if (!is_array($v)) {
                continue;
            }
            $presente = in_array($v['presente'] ?? '', ['SI', 'NO'], true) ? $v['presente'] : null;
            $detalle = mb_substr(trim((string) ($v['detalle'] ?? '')), 0, 1000);
            if ($presente === null && $detalle === '') {
                continue;
            }
            if ($presente === null) {
                $presente = 'SI';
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

/** Vista de solo lectura (historial): solo lo registrado, agrupado. */
function antecedentesSoloLecturaHtml(array $datos): string
{
    if (!$datos) {
        return '';
    }
    $h = '<table class="table table-sm table-bordered mb-0 small">';
    foreach (ANTECEDENTES_GRUPOS as $grupo => $g) {
        if (empty($datos[$grupo])) {
            continue;
        }
        $h .= '<tr class="table-active"><th colspan="3">' . htmlspecialchars($g['nombre']) . '</th></tr>';
        foreach (itemsAntecedente($grupo) as $item => $nombre) {
            if (!isset($datos[$grupo][$item])) {
                continue;
            }
            $v = $datos[$grupo][$item];
            $badge = $v['presente'] === 'SI' ? '<span class="badge badge-danger">SÍ</span>' : '<span class="badge badge-light border">NO</span>';
            if ($g['tipo'] === 'texto') {
                $badge = $v['presente'] === 'SI' ? '<span class="badge badge-danger">Refiere</span>' : '<span class="badge badge-light border">No refiere</span>';
            }
            $h .= '<tr><td style="width:40%">' . htmlspecialchars($g['tipo'] === 'texto' ? $g['nombre'] : $nombre) . '</td><td style="width:90px" class="text-center">' . $badge
                . '</td><td>' . nl2br(htmlspecialchars($v['detalle'])) . '</td></tr>';
        }
    }
    return $h . '</table>';
}
