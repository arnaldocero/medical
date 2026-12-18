<?php
/**
 * Fórmula médica, órdenes y remisiones.
 *  - Fórmula: contenido mínimo del Decreto 780 de 2016, art. 2.5.3.10.16 (antes Decreto 2200 de 2005, art. 17):
 *    prestador, lugar y fecha, paciente y documento, número de historia clínica, tipo de usuario, medicamento en
 *    DCI, concentración y forma farmacéutica, vía, dosis y frecuencia, duración, cantidad total en números y
 *    letras, indicaciones, vigencia, nombre, firma y registro del prescriptor.
 *  - Órdenes (laboratorio, imágenes, procedimientos, otros) y remisiones (servicio destino, prioridad, motivo).
 */

const VIAS_ADMINISTRACION = ['Oral', 'Sublingual', 'Tópica', 'Oftálmica', 'Ótica', 'Nasal', 'Inhalada', 'Intramuscular', 'Intravenosa',
    'Subcutánea', 'Rectal', 'Vaginal', 'Transdérmica', 'Intradérmica', 'Bucal / enjuague'];
const VIGENCIAS_FORMULA = [30 => '30 días', 15 => '15 días', 60 => '60 días', 90 => '90 días (tratamiento crónico)'];
const CATEGORIAS_ORDEN = ['LABORATORIO' => 'Laboratorio clínico', 'IMAGENES' => 'Imágenes diagnósticas', 'PROCEDIMIENTO' => 'Procedimientos', 'OTRO' => 'Otros servicios'];

/** Número entero en letras (español), para la cantidad total de la fórmula. */
function numeroEnLetras(int $n): string
{
    if ($n === 0) return 'cero';
    if ($n < 0) return 'menos ' . numeroEnLetras(-$n);
    $u = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince',
          'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco',
          'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
    $d = [3 => 'treinta', 4 => 'cuarenta', 5 => 'cincuenta', 6 => 'sesenta', 7 => 'setenta', 8 => 'ochenta', 9 => 'noventa'];
    $c = [1 => 'ciento', 2 => 'doscientos', 3 => 'trescientos', 4 => 'cuatrocientos', 5 => 'quinientos', 6 => 'seiscientos', 7 => 'setecientos',
          8 => 'ochocientos', 9 => 'novecientos'];
    if ($n < 30) return $u[$n];
    if ($n < 100) return $d[intdiv($n, 10)] . ($n % 10 ? ' y ' . $u[$n % 10] : '');
    if ($n === 100) return 'cien';
    if ($n < 1000) return $c[intdiv($n, 100)] . ($n % 100 ? ' ' . numeroEnLetras($n % 100) : '');
    if ($n < 1000000) {
        $miles = intdiv($n, 1000);
        return ($miles === 1 ? 'mil' : numeroEnLetras($miles) . ' mil') . ($n % 1000 ? ' ' . numeroEnLetras($n % 1000) : '');
    }
    return (string) $n;
}

/** Texto de la posología a partir de sus partes (se guarda también en "dosificacion" para farmacia). */
function dosificacionTexto(string $dosis, string $via, string $frecuencia, string $duracion, string $indicaciones = ''): string
{
    $t = trim("$dosis vía " . mb_strtolower($via) . " $frecuencia durante $duracion");
    $indicaciones = trim($indicaciones);
    return $indicaciones !== '' ? "$t. " . mb_strtoupper(mb_substr($indicaciones, 0, 1)) . mb_substr($indicaciones, 1) : $t;
}

/**
 * Valida los renglones de la fórmula. Cada renglón: medicamento_id, cantidad, dosis, via, frecuencia, duracion,
 * indicaciones (opcional). Devuelve [renglones normalizados, mensaje de error o null].
 */
function renglonesFormulaDesdePost(array $items): array
{
    $vias = array_flip(VIAS_ADMINISTRACION);
    $salida = [];
    foreach ($items as $it) {
        $med = (int) ($it['medicamento_id'] ?? 0);
        $cant = (int) ($it['cantidad'] ?? 0);
        $dosis = mb_substr(trim($it['dosis'] ?? ''), 0, 60);
        $via = trim($it['via'] ?? '');
        $frec = mb_substr(trim($it['frecuencia'] ?? ''), 0, 60);
        $dur = mb_substr(trim($it['duracion'] ?? ''), 0, 60);
        $ind = mb_substr(trim($it['indicaciones'] ?? ''), 0, 300);
        if ($med <= 0) {
            continue;
        }
        if ($cant <= 0 || $cant > 9999 || $dosis === '' || $frec === '' || $dur === '' || !isset($vias[$via])) {
            return [[], 'Cada medicamento de la fórmula necesita cantidad total, dosis, vía, frecuencia y duración del tratamiento.'];
        }
        $salida[] = ['medicamento_id' => $med, 'cantidad' => $cant, 'dosis' => $dosis, 'via' => $via, 'frecuencia' => $frec, 'duracion' => $dur,
            'dosificacion' => dosificacionTexto($dosis, $via, $frec, $dur, $ind)];
    }
    return [$salida, null];
}

function vigenciaFormulaDesdePost($valor): int
{
    $v = (int) $valor;
    return isset(VIGENCIAS_FORMULA[$v]) ? $v : 30;
}

/** Inserta los renglones de una fórmula ya creada. */
function guardarRenglonesFormula(PDO $pdo, int $formulaId, array $renglones): void
{
    $stmt = $pdo->prepare("INSERT INTO formula_detalles (formula_id, medicamento_id, cantidad_solicitada, dosificacion, dosis, via_administracion, frecuencia, duracion)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($renglones as $r) {
        $stmt->execute([$formulaId, $r['medicamento_id'], $r['cantidad'], $r['dosificacion'], $r['dosis'], $r['via'], $r['frecuencia'], $r['duracion']]);
    }
}

/**
 * Órdenes desde el formulario de la atención: orden_items[i][categoria|codigo_cups|descripcion|cantidad|observacion].
 * Devuelve [ [categoria => [ítems]], error ].
 */
function ordenesDesdePost(array $items): array
{
    $porCategoria = [];
    foreach ($items as $it) {
        $desc = mb_substr(trim(preg_replace('/\s+/', ' ', $it['descripcion'] ?? '')), 0, 300);
        if ($desc === '') {
            continue;
        }
        $cat = $it['categoria'] ?? '';
        if (!isset(CATEGORIAS_ORDEN[$cat])) {
            return [[], 'Tipo de orden no válido.'];
        }
        $cups = strtoupper(trim($it['codigo_cups'] ?? ''));
        if ($cups !== '' && !preg_match('/^[0-9A-Z]{4,10}$/', $cups)) {
            return [[], "El código CUPS \"$cups\" no es válido."];
        }
        $cant = max(1, min(99, (int) ($it['cantidad'] ?? 1)));
        $porCategoria[$cat][] = ['codigo_cups' => $cups ?: null, 'descripcion' => mb_strtoupper($desc), 'cantidad' => $cant,
            'observacion' => mb_substr(trim($it['observacion'] ?? ''), 0, 300) ?: null];
    }
    return [$porCategoria, null];
}

/** Remisión desde el formulario: [datos o null, error]. */
function remisionDesdePost(array $post): array
{
    if (($post['remitir'] ?? '') !== '1') {
        return [null, null];
    }
    $destino = mb_strtoupper(mb_substr(trim($post['remision_destino'] ?? ''), 0, 150));
    $motivo = trim($post['remision_motivo'] ?? '');
    $prioridad = ($post['remision_prioridad'] ?? '') === 'PRIORITARIA' ? 'PRIORITARIA' : 'NO PRIORITARIA';
    if ($destino === '' || mb_strlen($motivo) < 5) {
        return [null, 'Para remitir al paciente indique el servicio o especialidad de destino y el motivo de la remisión.'];
    }
    return [['servicio_destino' => $destino, 'prioridad' => $prioridad, 'motivo' => $motivo,
        'observaciones' => trim($post['remision_observaciones'] ?? '') ?: null], null];
}

/** Guarda las órdenes (una por categoría) y la remisión de una atención. Devuelve los ids creados. */
function guardarOrdenesAtencion(PDO $pdo, int $clinicaId, ?int $centroId, int $historiaId, int $pacienteId, int $medicoId, array $ordenes, ?array $remision): array
{
    $cab = $pdo->prepare("INSERT INTO ordenes_medicas (clinica_id, centro_id, historia_clinica_id, paciente_id, medico_id, tipo, categoria, servicio_destino, prioridad, motivo, observaciones)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $det = $pdo->prepare("INSERT INTO orden_items (orden_id, codigo_cups, descripcion, cantidad, observacion) VALUES (?, ?, ?, ?, ?)");
    $ids = [];
    foreach ($ordenes as $cat => $items) {
        $cab->execute([$clinicaId, $centroId, $historiaId, $pacienteId, $medicoId, 'ORDEN', $cat, null, null, null, null]);
        $id = (int) $pdo->lastInsertId();
        foreach ($items as $i) {
            $det->execute([$id, $i['codigo_cups'], $i['descripcion'], $i['cantidad'], $i['observacion']]);
        }
        $ids[] = $id;
    }
    if ($remision) {
        $cab->execute([$clinicaId, $centroId, $historiaId, $pacienteId, $medicoId, 'REMISION', 'REMISION', $remision['servicio_destino'], $remision['prioridad'],
            $remision['motivo'], $remision['observaciones']]);
        $ids[] = (int) $pdo->lastInsertId();
    }
    return $ids;
}

/** Documentos imprimibles de una atención: ['formula' => id|null, 'ordenes' => [[id, tipo, categoria]]]. */
function documentosDeAtencion(PDO $pdo, int $historiaId): array
{
    $f = $pdo->prepare("SELECT id FROM formulas_medicas WHERE historia_clinica_id = ? ORDER BY id DESC LIMIT 1");
    $f->execute([$historiaId]);
    $o = $pdo->prepare("SELECT id, tipo, categoria, servicio_destino FROM ordenes_medicas WHERE historia_clinica_id = ? ORDER BY tipo, id");
    $o->execute([$historiaId]);
    return ['formula' => ($id = $f->fetchColumn()) ? (int) $id : null, 'ordenes' => $o->fetchAll(PDO::FETCH_ASSOC)];
}

/** Botones de impresión de los documentos de una atención (historial, aviso al guardar). */
function botonesDocumentosHtml(array $docs, string $clase = 'btn btn-xs btn-outline-success mr-1 mb-1'): string
{
    $h = '';
    if ($docs['formula']) {
        $h .= '<a href="imprimir_formula.php?id=' . $docs['formula'] . '" target="_blank" class="' . $clase . '"><i class="fas fa-prescription"></i> Fórmula</a>';
    }
    foreach ($docs['ordenes'] as $o) {
        $texto = $o['tipo'] === 'REMISION' ? 'Remisión: ' . $o['servicio_destino'] : 'Orden: ' . (CATEGORIAS_ORDEN[$o['categoria']] ?? $o['categoria']);
        $icono = $o['tipo'] === 'REMISION' ? 'fa-share-square' : 'fa-file-medical';
        $h .= '<a href="imprimir_orden.php?id=' . (int) $o['id'] . '" target="_blank" class="' . $clase . '"><i class="fas ' . $icono . '"></i> ' . htmlspecialchars($texto) . '</a>';
    }
    return $h;
}
