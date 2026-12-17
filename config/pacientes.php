<?php
/**
 * Registro rápido de pacientes (caja Particular y Agenda) — una sola lógica para ambas pantallas.
 * El paciente no inicia sesión: se crea su usuario interno con clave aleatoria (sin usuario ni contraseña que digitar).
 * EPS y régimen (tipo de usuario RIPS): opcionales en modo particular o mixto, obligatorios en modo EPS.
 */
require_once __DIR__ . '/rips.php';
require_once __DIR__ . '/clinica.php';
require_once __DIR__ . '/sede.php';
require_once __DIR__ . '/auditoria.php';

/** EPS activas de la clínica [id => nombre]. */
function epsActivasClinica(PDO $pdo, int $clinicaId): array
{
    $stmt = $pdo->prepare("SELECT id, nombre FROM eps WHERE clinica_id = ? AND estado = 1 ORDER BY nombre");
    $stmt->execute([$clinicaId]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/**
 * Registra (o vincula a la sede, si el documento ya existe en la clínica) un paciente.
 * Devuelve ['status' => success|warning, 'message' => ..., 'paciente' => ['id', 'text', 'eps']].
 */
function registrarPacienteRapido(PDO $pdo, array $post, int $clinicaId, int $centroId, string $origen): array
{
    $tipoDoc = strtoupper(trim($post['tipo_documento'] ?? 'CC'));
    $documento = preg_replace('/\s+/', '', $post['documento_identidad'] ?? '');
    $nombre = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $post['nombre'] ?? '')));
    $nacimiento = $post['fecha_nacimiento'] ?? '';
    $genero = $post['genero'] ?? '';
    $telefono = trim($post['telefono_contacto'] ?? '');
    $municipio = trim($post['municipio_residencia'] ?? '');
    $zona = trim($post['zona_residencia'] ?? '02');
    $email = trim($post['email'] ?? '') ?: null;
    $epsId = (int) ($post['eps_id'] ?? 0) ?: null;
    $tipoUsuario = trim($post['tipo_usuario'] ?? '');
    $modo = modoFacturacion();
    $aviso = fn($m) => ['status' => 'warning', 'message' => $m];

    $fn = DateTime::createFromFormat('Y-m-d', $nacimiento);
    if (mb_strlen($nombre) < 5 || strlen($documento) < 4 || !$fn || $fn->format('Y-m-d') !== $nacimiento || $nacimiento > date('Y-m-d')
        || !in_array($genero, ['Masculino', 'Femenino', 'Otro'], true) || $telefono === '') {
        return $aviso('Complete nombre, documento, fecha de nacimiento, sexo y teléfono.');
    }
    if (!preg_match('/^[A-Za-z0-9-]{4,20}$/', $documento)) {
        return $aviso('El número de documento solo admite letras, números y guion.');
    }
    if (!codigoEnCatalogo($pdo, 'TipoIdPISIS', $tipoDoc) || !codigoEnCatalogo($pdo, 'Municipio', $municipio) || !codigoEnCatalogo($pdo, 'ZonaVersion2', $zona)) {
        return $aviso('Revise el tipo de documento, el municipio y la zona.');
    }
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $aviso('El correo no es válido.');
    }

    // EPS y régimen
    $eps = epsActivasClinica($pdo, $clinicaId);
    if ($epsId !== null && !isset($eps[$epsId])) {
        return $aviso('La EPS elegida no existe o está inactiva.');
    }
    if ($modo === 'eps' && $epsId === null) {
        return $aviso('Seleccione la EPS del paciente.');
    }
    if ($epsId === null) {
        $tipoUsuario = $tipoUsuario !== '' ? $tipoUsuario : '12';   // sin EPS: particular
    } elseif ($tipoUsuario === '' || $tipoUsuario === '12') {
        return $aviso('Con EPS, seleccione el régimen del paciente (contributivo, subsidiado...).');
    }
    if (!codigoEnCatalogo($pdo, 'RIPSTipoUsuarioVersion2', $tipoUsuario)) {
        return $aviso('El régimen (tipo de usuario) no es válido.');
    }

    // Si el documento ya existe en la clínica, se vincula a esta sede en vez de duplicarlo
    $stmt = $pdo->prepare("SELECT u.id, u.nombre, u.clinica_id, e.nombre AS eps FROM pacientes_datos pd
                           INNER JOIN usuarios_clinicas u ON u.id = pd.usuario_id LEFT JOIN eps e ON e.id = pd.eps_id
                           WHERE pd.documento_identidad = ? LIMIT 1");
    $stmt->execute([$documento]);
    $existe = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existe) {
        if ((int) $existe['clinica_id'] !== $clinicaId) {
            return $aviso('El documento ya está registrado.');
        }
        asignarUsuarioASede($pdo, (int) $existe['id'], $centroId);
        return ['status' => 'success', 'message' => "El paciente {$existe['nombre']} ya estaba registrado: quedó seleccionado y disponible en esta sede. Sus datos no se modificaron.",
            'paciente' => ['id' => (int) $existe['id'], 'text' => "{$existe['nombre']} · $tipoDoc $documento", 'eps' => $existe['eps']]];
    }

    $pdo->beginTransaction();
    try {
        $usuario = 'p' . $documento;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios_clinicas WHERE usuario = ?");
        $stmt->execute([$usuario]);
        if ((int) $stmt->fetchColumn() > 0) {
            $usuario .= '-' . random_int(100, 999);
        }
        $pdo->prepare("INSERT INTO usuarios_clinicas (clinica_id, rol_id, nombre, usuario, email, password, estado) VALUES (?, 9, ?, ?, ?, ?, 1)")
            ->execute([$clinicaId, $nombre, $usuario, $email, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $pacienteId = (int) $pdo->lastInsertId();
        asignarUsuarioASede($pdo, $pacienteId, $centroId);
        $pdo->prepare("INSERT INTO pacientes_datos (usuario_id, fecha_nacimiento, genero, documento_identidad, tipo_documento, tipo_usuario, telefono_contacto, direccion,
                                                   pais_residencia, municipio_residencia, zona_residencia, pais_origen, eps_id)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, '170', ?, ?, '170', ?)")
            ->execute([$pacienteId, $nacimiento, $genero, $documento, $tipoDoc, $tipoUsuario, $telefono, mb_strtoupper(trim($post['direccion'] ?? '')), $municipio, $zona, $epsId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $epsNombre = $epsId ? $eps[$epsId] : null;
    auditar($pdo, 'paciente', 'crear', $pacienteId, "Registró al paciente $nombre (documento $documento" . ($epsNombre ? ", EPS $epsNombre" : ', particular') . ") desde $origen");
    return ['status' => 'success', 'message' => 'Paciente registrado.', 'paciente' => ['id' => $pacienteId, 'text' => "$nombre · $tipoDoc $documento", 'eps' => $epsNombre]];
}
