<?php
/**
 * Consentimientos informados con firma electrónica.
 *
 * Marco: Ley 23 de 1981 arts. 14 a 16 (consentimiento, advertir el riesgo, menores), Ley 527 de 1999 arts. 7, 8 y 12,
 * y Decreto 2364 de 2012 (firma electrónica: identificar al firmante y poder detectar cualquier cambio posterior).
 *
 * - El documento guarda la copia exacta que se firma. Cambiar la plantilla no cambia los documentos ya hechos.
 * - El enlace lleva un código secreto del que solo se guarda la huella; vence, y pide el documento del paciente.
 *   Crear un enlace nuevo anula el anterior.
 * - consentimiento_firmas no se puede modificar ni borrar. Su huella cubre el texto, la firma y la evidencia.
 */
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/clinica.php';
require_once __DIR__ . '/asistente.php';
require_once __DIR__ . '/impresion.php';
require_once __DIR__ . '/auditoria.php';

const DIAS_ENLACE_FIRMA = 7;
const MINUTOS_FIRMA_PANTALLA = 60;
const INTENTOS_DOCUMENTO = 5;

const ESTADOS_CONSENTIMIENTO = ['pendiente' => ['Sin firmar', 'warning'], 'firmado' => ['Firmado', 'success'], 'rechazado' => ['No aceptó', 'danger'],
    'revocado' => ['Revocado', 'danger'], 'anulado' => ['Anulado', 'secondary']];

const VARIABLES_CONSENTIMIENTO = ['{paciente}' => 'Nombre del paciente', '{documento}' => 'Documento del paciente', '{edad}' => 'Edad', '{medico}' => 'Profesional',
    '{especialidad}' => 'Especialidad', '{registro}' => 'Registro profesional', '{clinica}' => 'Clínica', '{sede}' => 'Sede', '{fecha}' => 'Fecha de hoy'];

const PARENTESCOS = ['Madre', 'Padre', 'Cónyuge o compañero(a)', 'Hijo(a)', 'Hermano(a)', 'Abuelo(a)', 'Tutor o representante legal', 'Otro'];

/** Estructuras para empezar una plantilla. Lo que va entre corchetes lo debe completar el profesional. */
const MODELOS_CONSENTIMIENTO = [
    'General' => "Yo, {paciente}, identificado(a) con {documento}, de {edad}, declaro que {medico} ({especialidad}) me explicó lo siguiente en {clinica}, sede {sede}.

# Procedimiento o tratamiento
[ESCRIBA en qué consiste, con palabras sencillas]

# Para qué se hace y qué beneficio se espera
[ESCRIBA el objetivo y el beneficio esperado]

# Riesgos y molestias
[ESCRIBA los riesgos frecuentes y los graves, aunque sean poco frecuentes]

# Riesgos propios de este paciente
[ESCRIBA los que dependen de su edad, enfermedades, alergias o medicamentos, o NINGUNO ADICIONAL]

# Otras opciones, y qué puede pasar si no se hace
[ESCRIBA las alternativas y las consecuencias de no hacerlo]

# Cuidados y señales de alarma
[ESCRIBA los cuidados posteriores y cuándo consultar]

# Derecho a cambiar de opinión
Sé que puedo retirar este consentimiento en cualquier momento antes del procedimiento, sin que eso afecte el resto de mi atención.",

    'Odontología: extracción dental' => "Yo, {paciente}, identificado(a) con {documento}, de {edad}, declaro que {medico} ({especialidad}) me explicó lo siguiente en {clinica}, sede {sede}.

# Procedimiento
Extracción del diente o dientes: [ESCRIBA el número de cada diente], con anestesia local.

# Para qué se hace
[ESCRIBA el motivo de la extracción]

# Riesgos y molestias
Dolor, inflamación, morado y dificultad para abrir la boca por unos días. Sangrado, infección o alveolitis (dolor fuerte por pérdida del coágulo). Fractura del diente o de su raíz, o daño a dientes o restauraciones vecinas. Con menor frecuencia, adormecimiento temporal o permanente del labio, la lengua o el mentón; comunicación con el seno maxilar; fractura del hueso, o reacción a la anestesia.

# Riesgos propios de este paciente
[ESCRIBA los que dependen de sus enfermedades, alergias o medicamentos, o NINGUNO ADICIONAL]

# Otras opciones, y qué puede pasar si no se hace
[ESCRIBA las alternativas, como endodoncia o restauración, y las consecuencias de no extraerlo]

# Cuidados y señales de alarma
[ESCRIBA los cuidados y cuándo consultar]

# Derecho a cambiar de opinión
Sé que puedo retirar este consentimiento en cualquier momento antes del procedimiento, sin que eso afecte el resto de mi atención.",
];

/** El texto todavía tiene partes de la plantilla sin completar. */
function consentimientoIncompleto(string $texto): bool
{
    return (bool) preg_match('/\[\s*ESCRIBA/iu', $texto) || (bool) preg_match('/\{[a-z]+\}/', $texto);
}

/** Reemplaza las variables de la plantilla con los datos del paciente, el profesional y la sede. */
function rellenarConsentimiento(PDO $pdo, string $texto, int $clinicaId, int $centroId, int $pacienteId, int $medicoId): string
{
    $p = pacienteImpresion($pdo, $pacienteId);
    $m = medicoImpresion($pdo, $medicoId);
    $s = sedeImpresion($pdo, $clinicaId, $centroId);
    return strtr($texto, [
        '{paciente}' => $p['nombre'] ?? '', '{documento}' => trim(($p['tipo_documento'] ?? '') . ' ' . ($p['documento_identidad'] ?? '')), '{edad}' => ($p['edad'] ?? '') . ' años',
        '{medico}' => $m['nombre'] ?? '', '{especialidad}' => ($m['especialidad'] ?? '') ?: 'profesional tratante', '{registro}' => $m['licencia_medica'] ?? '',
        '{clinica}' => $s['nombre_clinica'] ?? '', '{sede}' => $s['nombre_centro'] ?? '', '{fecha}' => date('d/m/Y'),
    ]);
}

/** SELECT base de los consentimientos, con paciente, profesional, sede y creador. */
function sqlConsentimiento(): string
{
    return 'SELECT c.*, p.nombre AS paciente, p.email, pd.tipo_documento, pd.documento_identidad, pd.fecha_nacimiento, pd.telefono_contacto, m.nombre AS medico, s.nombre_centro AS sede, cc.nombre_clinica AS clinica
            FROM consentimientos c INNER JOIN usuarios_clinicas p ON p.id = c.paciente_id INNER JOIN pacientes_datos pd ON pd.usuario_id = p.id
            INNER JOIN usuarios_clinicas m ON m.id = c.medico_id INNER JOIN centros_medicos s ON s.id = c.centro_id INNER JOIN clientes_clinicas cc ON cc.id = c.clinica_id';
}

/** Condición SQL: los de la clínica, en las sedes visibles y, si es un asistente, solo los de su médico. */
function sqlConsentimientoVisible(): string
{
    return 'c.clinica_id = ' . intval($_SESSION['clinica']) . ' AND ' . sqlEnSedes('c.centro_id') . ' AND ' . sqlMedicoAsistido('c.medico_id');
}

function consentimientoVisible(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(sqlConsentimiento() . ' WHERE c.id = ? AND ' . sqlConsentimientoVisible());
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Firmas del documento por parte ('paciente', 'profesional'). "integra": la huella coincide con lo guardado. */
function firmasConsentimiento(PDO $pdo, array $c): array
{
    $stmt = $pdo->prepare('SELECT * FROM consentimiento_firmas WHERE consentimiento_id = ?');
    $stmt->execute([$c['id']]);
    $r = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $f['integra'] = hash_equals($f['huella'], huellaConsentimiento($c, $f));
        $r[$f['parte']] = $f;
    }
    return $r;
}

/** SHA-256 de lo que se firma: el documento, quién firma, la imagen de la firma y la evidencia. */
function huellaConsentimiento(array $c, array $f): string
{
    return hash('sha256', json_encode([
        (int) $c['id'], (int) $c['clinica_id'], (int) $c['paciente_id'], (int) $c['medico_id'], $c['titulo'], $c['contenido'], $f['parte'], $f['decision'], $f['firmante_nombre'],
        $f['firmante_documento'], (string) $f['representa'], (string) $f['motivo'], $f['canal'], hash('sha256', $f['firma']), $f['fecha'], $f['ip'], $f['navegador'],
    ], JSON_UNESCAPED_UNICODE));
}

/** Guarda una firma con su evidencia y devuelve su huella. Dentro de una transacción. */
function guardarFirmaConsentimiento(PDO $pdo, array $c, array $f): string
{
    $f += ['decision' => 'acepta', 'representa' => null, 'motivo' => null, 'fecha' => date('Y-m-d H:i:s'),
        'ip' => substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45), 'navegador' => mb_substr(mb_scrub($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)];
    $f['huella'] = huellaConsentimiento($c, $f);
    $campos = ['parte', 'decision', 'firmante_nombre', 'firmante_documento', 'representa', 'motivo', 'canal', 'firma', 'fecha', 'ip', 'navegador', 'huella'];
    $pdo->prepare('INSERT INTO consentimiento_firmas (consentimiento_id, ' . implode(', ', $campos) . ') VALUES (?' . str_repeat(', ?', count($campos)) . ')')
        ->execute(array_merge([$c['id']], array_map(fn($k) => $f[$k], $campos)));
    return $f['huella'];
}

/** Valida la firma dibujada (PNG en data URI) y la devuelve limpia en base64. */
function firmaDibujada($dato): string
{
    $malo = new Exception('La firma no se recibió bien. Bórrela e intente de nuevo.');
    if (!is_string($dato) || strlen($dato) > 600000 || strncmp($dato, 'data:image/png;base64,', 22) !== 0) {
        throw new Exception('Dibuje la firma en el recuadro.');
    }
    $png = base64_decode(substr($dato, 22), true);
    $t = $png === false ? false : @getimagesizefromstring($png);
    if (!$t || $t[2] !== IMAGETYPE_PNG || $t[0] < 50 || $t[1] < 30 || $t[0] > 2000 || $t[1] > 1200) {
        throw $malo;
    }
    if (!function_exists('imagecreatefromstring')) {
        return base64_encode($png);
    }
    $img = @imagecreatefromstring($png);
    if (!$img) {
        throw $malo;
    }
    // Se redibuja sobre blanco: descarta cualquier dato oculto del archivo y permite ver si hay trazo
    $limpia = imagecreatetruecolor($t[0], $t[1]);
    imagefill($limpia, 0, 0, imagecolorallocate($limpia, 255, 255, 255));
    imagecopy($limpia, $img, 0, 0, 0, 0, $t[0], $t[1]);
    $tinta = 0;
    for ($x = 0; $x < $t[0]; $x += 2) {
        for ($y = 0; $y < $t[1]; $y += 2) {
            $tinta += ((imagecolorat($limpia, $x, $y) >> 8) & 255) < 128 ? 1 : 0;
        }
    }
    if ($tinta < 40) {
        throw new Exception('Dibuje la firma completa en el recuadro.');
    }
    ob_start();
    imagepng($limpia, null, 9);
    return base64_encode(ob_get_clean());
}

/* ------------------------------------------------------------------ Enlace de firma */

/** Crea un enlace nuevo (anula el anterior). canal: 'pantalla' (en la clínica) o 'enlace' (lo abre el paciente). */
function nuevoEnlaceFirma(PDO $pdo, int $id, string $canal): array
{
    $token = bin2hex(random_bytes(20));
    $expira = date('Y-m-d H:i:s', time() + ($canal === 'pantalla' ? MINUTOS_FIRMA_PANTALLA * 60 : DIAS_ENLACE_FIRMA * 86400));
    $pdo->prepare('UPDATE consentimientos SET token_hash = ?, token_canal = ?, token_expira = ?, token_intentos = 0 WHERE id = ?')->execute([hash('sha256', $token), $canal, $expira, $id]);
    // El código va después de "#": el navegador no lo envía al servidor ni a otras páginas, y no queda en sus registros
    return ['token' => $token, 'url' => urlBaseApp() . '/firmar.php#' . $token, 'expira' => $expira];
}

/**
 * Documento del enlace, si el código es válido y (por enlace) coincide el documento del paciente.
 * ['pide' => true] si falta el documento. Lanza Exception con el motivo si no se puede abrir. $bloquear: FOR UPDATE.
 */
function consentimientoPorToken(PDO $pdo, $token, $documento, bool $bloquear = false): array
{
    $noSirve = 'Este enlace no es válido o ya fue reemplazado por uno más nuevo. Pida otro a la clínica.';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{40}$/', $token)) {
        throw new Exception($noSirve);
    }
    $hash = hash('sha256', $token);
    if ($bloquear) {
        $pdo->prepare('SELECT id FROM consentimientos WHERE token_hash = ? FOR UPDATE')->execute([$hash]);
    }
    $stmt = $pdo->prepare(sqlConsentimiento() . ' WHERE c.token_hash = ?');
    $stmt->execute([$hash]);
    $c = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$c || $c['estado'] === 'anulado' || !cargarConfiguracionClinica($pdo, $c['clinica_id'])['habilitada']) {
        throw new Exception($noSirve);
    }
    if ($c['token_expira'] < date('Y-m-d H:i:s')) {
        throw new Exception('Este enlace venció. Pida otro a la clínica.');
    }
    if ($c['token_canal'] === 'enlace') {
        if ($c['token_intentos'] >= INTENTOS_DOCUMENTO) {
            throw new Exception('El enlace se bloqueó por varios intentos con un documento equivocado. Pida otro a la clínica.');
        }
        $limpio = fn($d) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', is_string($d) ? $d : ''));
        if ($limpio($documento) === '') {
            return ['pide' => true, 'clinica' => $c['clinica']];
        }
        if (!hash_equals($limpio($c['documento_identidad']), $limpio($documento))) {
            $pdo->prepare('UPDATE consentimientos SET token_intentos = token_intentos + 1 WHERE id = ?')->execute([$c['id']]);
            $quedan = INTENTOS_DOCUMENTO - $c['token_intentos'] - 1;
            throw new Exception('El número no coincide con el documento del paciente.' . ($quedan > 0 ? " Le quedan $quedan intento(s)." : ' El enlace se bloqueó: pida otro a la clínica.'));
        }
    }
    return $c;
}

/** Teléfono para WhatsApp (con indicativo, solo números) o null. Los celulares de Colombia llevan 57. */
function telefonoWhatsapp(string $telefono): ?string
{
    $n = preg_replace('/\D/', '', $telefono);
    if (strncmp($n, '00', 2) === 0) {
        $n = substr($n, 2);
    }
    if (preg_match('/^3\d{9}$/', $n)) {
        return "57$n";
    }
    return preg_match('/^[1-9]\d{10,14}$/', $n) ? $n : null;
}

/* ------------------------------------------------------------------ Documento en HTML */

/** Texto del documento: las líneas con "# " son títulos. */
function textoConsentimientoHtml(string $texto): string
{
    $html = '';
    foreach (preg_split('/\n\s*\n|\n(?=# )/', str_replace("\r", '', trim($texto))) as $bloque) {
        if (preg_match('/^# (.+?)(?:\n(.*))?$/su', trim($bloque), $m)) {
            $html .= '<h3>' . e_imp($m[1]) . '</h3>';
            $bloque = $m[2] ?? '';
        }
        if (trim($bloque) !== '') {
            $html .= '<p>' . nl2br(e_imp(trim($bloque))) . '</p>';
        }
    }
    return $html;
}

/** Firmas y evidencia para el impreso y la copia del paciente. */
function firmasConsentimientoHtml(array $c, array $firmas): string
{
    $celda = function (?array $f, string $rotulo) {
        if (!$f) {
            return '<td style="width:50%"><div style="height:85px"></div><div style="border-top:1px solid #111;padding-top:3px">' . $rotulo . '<br>Sin firmar</div></td>';
        }
        return '<td style="width:50%"><img src="data:image/png;base64,' . $f['firma'] . '" alt="Firma" style="height:85px;max-width:100%;object-fit:contain"><div style="border-top:1px solid #111;padding-top:3px"><b>'
            . e_imp($f['firmante_nombre']) . '</b><br>' . e_imp($f['firmante_documento']) . '<br>' . $rotulo . ($f['representa'] ? '<br>' . e_imp($f['representa']) : '') . '</div></td>';
    };
    $p = $firmas['paciente'] ?? null;
    $m = $firmas['profesional'] ?? null;
    $html = '';
    if ($p) {
        $html .= $p['decision'] === 'rechaza'
            ? '<p><b>NO ACEPTA el procedimiento.</b> ' . ($p['motivo'] ? 'Motivo: ' . e_imp($p['motivo']) . '. ' : '') . 'Declara que le explicaron las consecuencias de no hacerlo.</p>'
            : '<p><b>ACEPTA.</b> Declara que leyó y entendió el documento, que pudo hacer preguntas y que se las respondieron, y que acepta firmar por este medio electrónico.</p>';
    }
    if ($c['estado'] === 'revocado') {
        $html .= '<p><b>CONSENTIMIENTO REVOCADO el ' . date('d/m/Y h:i a', strtotime($c['fecha_cierre'])) . '.</b> ' . e_imp($c['motivo_cierre']) . '</p>';
    }
    $html .= '<table class="firmas"><tr>' . $celda($p, $p && $p['representa'] ? 'Representante de ' . e_imp($c['paciente']) : 'Paciente') . $celda($m, 'Profesional que informa') . '</tr></table>';
    $canales = ['pantalla' => 'en la clínica, en pantalla', 'enlace' => 'con el enlace enviado al paciente y su número de documento', 'sistema' => 'con su usuario del sistema'];
    foreach (['Paciente' => $p, 'Profesional' => $m] as $quien => $f) {
        if ($f) {
            $html .= '<p class="nota" style="overflow-wrap:anywhere"><b>' . $quien . ':</b> firmó el ' . date('d/m/Y h:i:s a', strtotime($f['fecha'])) . ' ' . $canales[$f['canal']] . ', desde la dirección IP ' . e_imp($f['ip'])
                . '. Huella SHA-256: ' . $f['huella'] . '. ' . ($f['integra'] ? 'El documento no ha cambiado desde la firma.' : '<b style="color:#b00">ATENCIÓN: el documento cambió después de la firma.</b>') . '</p>';
        }
    }
    return $html;
}
