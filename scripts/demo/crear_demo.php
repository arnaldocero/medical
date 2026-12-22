<?php
/**
 * Crea (o reinicia) el AMBIENTE DE DEMOSTRACIÓN de Medical Creations con datos ficticios.
 *
 * Uso (desde la carpeta de la instalación de demo, por consola):
 *     php scripts/demo/crear_demo.php --confirmar
 *
 * - Solo trabaja sobre una base cuyo nombre termine en "_demo" (DB_NAME del .env de esa instalación):
 *   BORRA todas sus tablas y las vuelve a crear. Nunca usarlo con la base de producción.
 * - Carga la estructura (database/demo/esquema.sql), los catálogos (referencia.sql, cie10.sql si existe)
 *   y siembra una clínica de ejemplo con dos sedes, usuarios por cargo, pacientes, agenda de hoy,
 *   atenciones, facturas con factura electrónica SIMULADA, una nota crédito y RIPS listos.
 * - Las fechas son relativas al día en que se ejecuta: conviene correrlo la víspera de cada demostración.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo por consola.');
}
if (!in_array('--confirmar', $argv, true)) {
    exit("Este script BORRA y vuelve a crear la base de demostración. Ejecútelo con --confirmar\n");
}

$raiz = dirname(__DIR__, 2);
require_once $raiz . '/config/env.php';
cargarEnv($raiz . '/.env');
date_default_timezone_set(env('APP_TIMEZONE', 'America/Bogota'));

$baseDatos = (string) env('DB_NAME', '');
if (!preg_match('/_demo$/', $baseDatos)) {
    exit("ABORTADO: la base configurada en .env ('$baseDatos') no termina en _demo. Este script solo trabaja sobre la base de demostración.\n");
}
$pdo = conexionBaseDatos(false, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$baseDatos` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    // En hosting compartido la base se crea desde el panel; si ya existe, se sigue
}
$pdo->exec("USE `$baseDatos`");
$pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");

function paso(string $texto): void { echo "  · $texto\n"; }

/** Ejecuta un archivo .sql respetando DELIMITER (los triggers usan ;; dentro de BEGIN...END). */
function ejecutarSql(PDO $pdo, string $archivo): int
{
    $delim = ';';
    $buffer = '';
    $n = 0;
    foreach (file($archivo, FILE_IGNORE_NEW_LINES) as $linea) {
        $t = trim($linea);
        if (preg_match('/^DELIMITER\s+(\S+)/i', $t, $m)) {
            $delim = $m[1];
            continue;
        }
        if ($buffer === '' && ($t === '' || strpos($t, '--') === 0)) {
            continue;
        }
        $buffer .= $linea . "\n";
        if (substr(rtrim($t), -strlen($delim)) === $delim) {
            $sql = trim(substr(rtrim($buffer), 0, -strlen($delim)));
            if ($sql !== '') {
                $pdo->exec($sql);
                $n++;
            }
            $buffer = '';
        }
    }
    return $n;
}

echo "Ambiente de demostración en la base '$baseDatos'\n";

// ---------------------------------------------------------------- 1. Estructura y catálogos
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
foreach ($pdo->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_COLUMN) as $tr) {
    $pdo->exec("DROP TRIGGER IF EXISTS `$tr`");
}
foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$tabla]) {
    $pdo->exec("DROP TABLE IF EXISTS `$tabla`");
}
paso('Estructura: ' . ejecutarSql($pdo, $raiz . '/database/demo/esquema.sql') . ' instrucciones');
paso('Catálogos y permisos: ' . ejecutarSql($pdo, $raiz . '/database/demo/referencia.sql') . ' instrucciones');
if (is_file($raiz . '/database/demo/cie10.sql')) {
    paso('CIE-10: ' . ejecutarSql($pdo, $raiz . '/database/demo/cie10.sql') . ' instrucciones');
}
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
// Solo en la demo: la enfermera también maneja farmacia e inventario y recepción abre atenciones sin cita
$pdo->exec("INSERT IGNORE INTO rol_permisos (rol_id, permiso_id) SELECT 10, id FROM permisos WHERE slug IN ('farmacia.despachar', 'farmacia.medicamentos', 'inventario.articulos', 'inventario.movimientos')");
$pdo->exec("INSERT IGNORE INTO rol_permisos (rol_id, permiso_id) SELECT 3, id FROM permisos WHERE slug = 'citas.express'");

// ---------------------------------------------------------------- utilidades
function insertar(PDO $pdo, string $tabla, array $datos): int
{
    $cols = array_keys($datos);
    $pdo->prepare("INSERT INTO `$tabla` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")")
        ->execute(array_values($datos));
    return (int) $pdo->lastInsertId();
}
function dx(PDO $pdo, string $codigo): int
{
    $stmt = $pdo->prepare("SELECT id FROM diagnosticos WHERE codigo_cie = ? LIMIT 1");
    $stmt->execute([$codigo]);
    $id = $stmt->fetchColumn();
    if (!$id) {   // sin la tabla CIE-10 completa, se crea el diagnóstico que necesita la demo
        $id = insertar($pdo, 'diagnosticos', ['codigo_cie' => $codigo, 'descripcion' => DIAGNOSTICOS_DEMO[$codigo] ?? $codigo, 'version' => 'CIE10', 'estado' => 1]);
    }
    return (int) $id;
}
const DIAGNOSTICOS_DEMO = [
    'J00X' => 'Rinofaringitis aguda (resfriado común)', 'I10X' => 'Hipertensión esencial (primaria)', 'E119' => 'Diabetes mellitus no insulinodependiente, sin complicación',
    'K021' => 'Caries de la dentina', 'K051' => 'Gingivitis crónica', 'Z000' => 'Examen médico general', 'R51X' => 'Cefalea', 'E785' => 'Hiperlipidemia no especificada',
    'A09X' => 'Diarrea y gastroenteritis de presunto origen infeccioso', 'M545' => 'Lumbago no especificado',
];
$hoy = new DateTimeImmutable('today');
$dia = fn(int $offset) => $hoy->modify(($offset >= 0 ? '+' : '') . $offset . ' day')->format('Y-m-d');
// Las atenciones pasadas caen en días hábiles
$diaHabil = function (int $haciaAtras) use ($hoy) {
    $d = $hoy;
    $n = 0;
    while ($n < $haciaAtras) {
        $d = $d->modify('-1 day');
        if ((int) $d->format('N') <= 5) {
            $n++;
        }
    }
    return $d->format('Y-m-d');
};
$clave = password_hash('Demo2026*', PASSWORD_DEFAULT);

// ---------------------------------------------------------------- 2. Clínica, sedes y consultorios
$clinica = insertar($pdo, 'clientes_clinicas', ['nit_empresa' => '900999001-7', 'nombre_clinica' => 'IPS SALUD INTEGRAL DEMO', 'representante_legal' => 'GERENCIA DEMO',
    'telefono' => '6050000000', 'email_contacto' => 'gerencia@example.com', 'plan_contratado' => 'Alto', 'fecha_activacion' => $dia(-90),
    'fecha_vencimiento' => $hoy->modify('+5 years')->format('Y-m-d'), 'estado' => 1]);
$sedes = [];
foreach ([['SEDE CENTRO', '080010999901', 'CALLE 72 # 45-10'], ['SEDE NORTE', '080010999902', 'CARRERA 51B # 106-20']] as [$nombre, $reps, $dir]) {
    $sedes[] = insertar($pdo, 'centros_medicos', ['clinica_id' => $clinica, 'nombre_centro' => $nombre, 'nit' => '900999001-7', 'codigo_habilitacion' => $reps,
        'telefono' => '6050000000', 'email' => 'sede@example.com', 'direccion' => $dir, 'ciudad' => 'BARRANQUILLA', 'estado' => 1]);
}
[$sedeCentro, $sedeNorte] = $sedes;
$consultorio = [];
foreach ([[$sedeCentro, 'CONSULTORIO 101', 'General'], [$sedeCentro, 'CONSULTORIO 102 ODONTOLOGÍA', 'Especializado'], [$sedeNorte, 'CONSULTORIO N1', 'General']] as [$s, $n, $t]) {
    $consultorio[$n] = insertar($pdo, 'consultorios', ['clinica_id' => $clinica, 'centro_id' => $s, 'nombre_consultorio' => $n, 'tipo' => $t, 'estado' => 1]);
}
paso('Clínica "IPS SALUD INTEGRAL DEMO" con 2 sedes y 3 consultorios');

// ---------------------------------------------------------------- 3. Personal (contraseña de todos: Demo2026*)
$esp = [];
foreach (['MEDICINA GENERAL', 'ODONTOLOGÍA', 'PEDIATRÍA'] as $e) {
    $esp[$e] = insertar($pdo, 'especialidades', ['clinica_id' => $clinica, 'nombre' => $e, 'descripcion' => $e, 'estado' => 1]);
}
$usuario = function (string $nombre, string $login, int $rol, array $sedesUsuario) use ($pdo, $clinica, $clave) {
    $id = insertar($pdo, 'usuarios_clinicas', ['clinica_id' => $clinica, 'rol_id' => $rol, 'nombre' => $nombre, 'usuario' => $login,
        'email' => $login . '@example.com', 'password' => $clave, 'estado' => 1]);
    foreach ($sedesUsuario as $s) {
        insertar($pdo, 'asignacion_centros', ['clinica_id' => $clinica, 'usuario_id' => $id, 'centro_id' => $s]);
    }
    return $id;
};
$admin = $usuario('ADMINISTRADOR DEMO', 'demo.admin', 1, [$sedeCentro, $sedeNorte]);
$recep = $usuario('LAURA GÓMEZ (RECEPCIÓN)', 'demo.recepcion', 3, [$sedeCentro]);
$conta = $usuario('ANDRÉS PÉREZ (FACTURACIÓN)', 'demo.facturacion', 4, [$sedeCentro, $sedeNorte]);
$enfer = $usuario('PAOLA RUIZ (ENFERMERÍA Y FARMACIA)', 'demo.enfermeria', 10, [$sedeCentro]);
$medico = $usuario('DR. CARLOS MENDOZA', 'demo.medico', 7, [$sedeCentro, $sedeNorte]);
$odonto = $usuario('DRA. SOFÍA HERRERA', 'demo.odontologa', 12, [$sedeCentro]);
$datosMedico = [];   // la fórmula médica referencia datos_medicos.id (no el id del usuario)
foreach ([[$medico, '72100200', 'RM-08-1234', $esp['MEDICINA GENERAL']], [$odonto, '32200300', 'RO-08-5678', $esp['ODONTOLOGÍA']]] as [$u, $doc, $lic, $e]) {
    $datosMedico[$u] = insertar($pdo, 'datos_medicos', ['usuario_id' => $u, 'tipo_documento' => 'CC', 'numero_documento' => $doc, 'licencia_medica' => $lic, 'especialidad' => (string) $e,
        'universidad_egreso' => 'UNIVERSIDAD DEMO', 'anos_experiencia' => 8, 'estado_medico' => 1]);
    insertar($pdo, 'medico_especialidad', ['usuario_id' => $u, 'especialidad_id' => $e]);
}
// Agenda de lunes a viernes; el médico general también atiende en la sede norte los sábados
foreach (['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'] as $d) {
    // Jornada de mañana, tarde y noche (la noche permite hacer demostraciones en horario nocturno)
    foreach ([['07:00', '12:00'], ['14:00', '18:00'], ['18:00', '22:00']] as [$ini, $fin]) {
        insertar($pdo, 'disponibilidad_medica', ['clinica_id' => $clinica, 'usuario_id' => $medico, 'especialidad_id' => $esp['MEDICINA GENERAL'], 'centro_id' => $sedeCentro,
            'consultorio_id' => $consultorio['CONSULTORIO 101'], 'dia_semana' => $d, 'hora_inicio' => $ini, 'hora_fin' => $fin, 'duracion_cita' => 20, 'estado' => 1]);
        insertar($pdo, 'disponibilidad_medica', ['clinica_id' => $clinica, 'usuario_id' => $odonto, 'especialidad_id' => $esp['ODONTOLOGÍA'], 'centro_id' => $sedeCentro,
            'consultorio_id' => $consultorio['CONSULTORIO 102 ODONTOLOGÍA'], 'dia_semana' => $d, 'hora_inicio' => $ini, 'hora_fin' => $fin, 'duracion_cita' => 30, 'estado' => 1]);
    }
}
insertar($pdo, 'disponibilidad_medica', ['clinica_id' => $clinica, 'usuario_id' => $medico, 'especialidad_id' => $esp['MEDICINA GENERAL'], 'centro_id' => $sedeNorte,
    'consultorio_id' => $consultorio['CONSULTORIO N1'], 'dia_semana' => 'Sábado', 'hora_inicio' => '08:00', 'hora_fin' => '12:00', 'duracion_cita' => 20, 'estado' => 1]);

// Formatos de historia clínica
$formatoGeneral = insertar($pdo, 'formatos_historia', ['clinica_id' => $clinica, 'nombre' => 'Historia Clínica General', 'descripcion' => 'Consulta de medicina general',
    'secciones' => '["signos_vitales","examen_fisico","plan_formula","anexos"]', 'es_predeterminado' => 1, 'estado' => 1, 'created_at' => date('Y-m-d H:i:s')]);
$formatoOdonto = insertar($pdo, 'formatos_historia', ['clinica_id' => $clinica, 'nombre' => 'Historia Clínica de Odontología', 'descripcion' => 'Consulta odontológica con odontograma',
    'secciones' => '["signos_vitales","examen_fisico","plan_formula","anexos","odontograma"]', 'es_predeterminado' => 0, 'estado' => 1, 'created_at' => date('Y-m-d H:i:s')]);
insertar($pdo, 'formato_campos', ['formato_id' => $formatoOdonto, 'etiqueta' => 'HIGIENE ORAL', 'tipo' => 'lista', 'opciones' => "BUENA\nREGULAR\nMALA", 'obligatorio' => 1, 'orden' => 0, 'estado' => 1]);
insertar($pdo, 'formato_campos', ['formato_id' => $formatoGeneral, 'etiqueta' => 'ANTECEDENTES FAMILIARES', 'tipo' => 'parrafo', 'opciones' => null, 'obligatorio' => 0, 'orden' => 0, 'estado' => 1]);
insertar($pdo, 'formato_medicos', ['formato_id' => $formatoGeneral, 'usuario_id' => $medico]);
insertar($pdo, 'formato_medicos', ['formato_id' => $formatoOdonto, 'usuario_id' => $odonto]);
paso('Personal: administrador, recepción, facturación, enfermería, médico general y odontóloga, con agendas y formatos');

// ---------------------------------------------------------------- 4. Servicios, EPS, manual tarifario y contratos
$servicio = [];
foreach ([
    ['890201', 'CONSULTA DE PRIMERA VEZ POR MEDICINA GENERAL', 'consulta', '01', '328', null, 45000],
    ['890301', 'CONSULTA DE CONTROL O DE SEGUIMIENTO POR MEDICINA GENERAL', 'consulta', '01', '328', null, 35000],
    ['890203', 'CONSULTA DE PRIMERA VEZ POR ODONTOLOGÍA GENERAL', 'consulta', '01', '334', null, 50000],
    ['997310', 'CONTROL DE PLACA DENTAL', 'procedimiento', '01', '334', null, 30000],
    ['903841', 'GLUCOSA EN SUERO U OTRO FLUIDO DIFERENTE A ORINA', 'procedimiento', '02', '706', null, 12000],
    ['902210', 'HEMOGRAMA IV (HEMOGLOBINA HEMATOCRITO RECUENTO DE ERITROCITOS ÍNDICES ERITROCITARIOS LEUCOGRAMA RECUENTO DE PLAQUETAS E ÍNDICES PLAQUETARIOS) AUTOMATIZADO', 'procedimiento', '02', '706', null, 25000],
    ['INS-0001', 'KIT DE CURACIÓN BÁSICO', 'otro', '01', null, '01', 8000],
] as [$cups, $nombre, $tipo, $grupo, $codServ, $tipoOs, $precio]) {
    $servicio[$cups] = insertar($pdo, 'servicios', ['clinica_id' => $clinica, 'codigo_cups' => $cups, 'nombre_servicio' => $nombre, 'tipo_rips' => $tipo,
        'grupo_servicios' => $grupo, 'cod_servicio' => $codServ, 'modalidad' => '01', 'via_ingreso' => '02', 'tipo_os' => $tipoOs, 'precio_base' => $precio, 'estado' => 1]);
}
$manual = insertar($pdo, 'manuales', ['clinica_id' => $clinica, 'nombre_manual' => 'TARIFAS PACTADAS EPS 2026', 'tipo_base' => 'PROPIO', 'año_vigencia' => (int) date('Y'), 'estado' => 1]);
foreach (['890201' => 38000, '890301' => 30000, '890203' => 42000, '997310' => 25000, '903841' => 9500, '902210' => 21000, 'INS-0001' => 7000] as $cups => $valor) {
    insertar($pdo, 'manual_tarifas', ['manual_id' => $manual, 'servicio_id' => $servicio[$cups], 'valor' => $valor]);
}
$eps = [];
foreach ([['EPS BIENESTAR (DEMO)', 'EPSD01', '900999101-3'], ['EPS VIDA PLENA (DEMO)', 'EPSD02', '900999102-1'], ['SIN EPS / PARTICULAR', 'PART00', null]] as [$n, $cod, $nit]) {
    $eps[$cod] = insertar($pdo, 'eps', ['clinica_id' => $clinica, 'nombre' => $n, 'codigo_minsalud' => $cod, 'nit' => $nit, 'estado' => 1]);
}
$contrato = [];
foreach ([['EPSD01', 'CTO-DEMO-001', '04', '16', 'EVENTO CONTRIBUTIVO'], ['EPSD02', 'CTO-DEMO-002', '03', '17', 'CÁPITA SUBSIDIADO']] as [$cod, $num, $modalidad, $cobertura, $objeto]) {
    $contrato[$cod] = insertar($pdo, 'contratos', ['clinica_id' => $clinica, 'eps_id' => $eps[$cod], 'manual_id' => $manual, 'numero_contrato' => $num,
        'objeto_contrato' => "PRESTACIÓN DE SERVICIOS DE BAJA COMPLEJIDAD - $objeto", 'fecha_inicio' => date('Y') . '-01-01', 'fecha_fin' => date('Y') . '-12-31',
        'porcentaje_cobertura' => 100, 'modalidad_pago' => $modalidad, 'cobertura_plan' => $cobertura, 'numero_poliza' => null, 'estado' => 1]);
}
paso('7 servicios clasificados para el RIPS, manual tarifario y 2 contratos con EPS');

// Resolución DIAN de pruebas por sede y factura electrónica SIMULADA
$resolucion = [];
foreach ([[$sedeCentro, 'SEDC'], [$sedeNorte, 'SEDN']] as [$s, $prefijo]) {
    $resolucion[$s] = insertar($pdo, 'dian_resoluciones', ['clinica_id' => $clinica, 'centro_id' => $s, 'numero_resolucion' => '18760000001-DEMO', 'prefijo' => $prefijo,
        'numero_inicial' => 1, 'numero_final' => 5000, 'consecutivo_actual' => 0, 'fecha_resolucion' => date('Y') . '-01-01', 'vigencia_meses' => 24,
        'fecha_vencimiento' => (date('Y') + 2) . '-01-01', 'clave_tecnica' => 'fc8eac422eba16e22ffd8c6f94b3f40a6e38162c', 'estado' => 'activa']);
    insertar($pdo, 'fe_configuracion', ['clinica_id' => $clinica, 'centro_id' => $s, 'proveedor' => 'simulado', 'ambiente' => 'pruebas', 'envio_automatico' => 1, 'actualizado_por' => $admin]);
}

// Farmacia e inventario
// Farmacia por lotes: las existencias entran por el kardex (uno por vencer, uno vencido y uno bajo el mínimo, para las alertas)
require_once $raiz . '/config/farmacia.php';
$medicamento = [];
foreach ([
    ['ACETAMINOFÉN', 'DOLEX', 'TABLETA 500 MG', '19943251-1', [['AC2501', 25, 40], ['AC2604', 420, 160]]],
    ['LOSARTÁN', 'COZAAR', 'TABLETA 50 MG', '20004585-2', [['LS2611', 300, 120]]],
    ['METFORMINA', 'GLUCOPHAGE', 'TABLETA 850 MG', '19970524-3', [['MT2603', 240, 150]]],
    ['AMOXICILINA', 'AMOXIL', 'CÁPSULA 500 MG', '19904420-4', [['AM2410', -10, 12], ['AM2608', 280, 90]]],
    ['IBUPROFENO', 'ADVIL', 'TABLETA 400 MG', '19960322-5', [['IB2605', 200, 8]]],
    ['LORATADINA', 'CLARITYNE', 'TABLETA 10 MG', '19955811-6', [['LR2612', 365, 60]]],
] as [$gen, $com, $pres, $cum, $lotes]) {
    foreach ($sedes as $s) {
        $id = insertar($pdo, 'medicamentos', ['clinica_id' => $clinica, 'centro_id' => $s, 'nombre_generico' => $gen, 'nombre_comercial' => $com,
            'presentacion' => $pres, 'stock_actual' => 0, 'stock_minimo' => 10, 'codigo_barras' => null, 'codigo_cum' => $cum, 'estado' => 'activo']);
        $medicamento[$gen][$s] = $id;
        $fila = $pdo->query("SELECT * FROM medicamentos WHERE id = $id")->fetch();
        $pdo->beginTransaction();
        foreach ($lotes as [$lote, $diasVence, $cantidad]) {
            // Un lote "vencido" entra con fecha futura y luego se le pone su fecha real (así lo trae la demo)
            $loteId = farmaciaEntrada($pdo, $fila, $lote, $hoy->modify('+' . max($diasVence, 30) . ' day')->format('Y-m-d'), $cantidad, 350, 'DISTRIBUIDORA DEMO S.A.S.', 'FV-DEMO-' . $lote, 'ENTRADA', $admin);
            if ($diasVence < 0) {
                $pdo->exec("UPDATE medicamento_lotes SET fecha_vencimiento = '" . $dia($diasVence) . "' WHERE id = $loteId");
            }
        }
        $pdo->commit();
    }
}
foreach ([['INS-001', 'GUANTES DE NITRILO CAJA X 100', 'Insumos', 40, 10, '+300'], ['INS-002', 'TAPABOCAS QUIRÚRGICO CAJA X 50', 'Insumos', 25, 10, '+400'],
          ['INS-003', 'ALCOHOL ANTISÉPTICO 70% 700 ML', 'Insumos', 6, 8, '+120'], ['EQ-001', 'TENSIÓMETRO DIGITAL', 'Equipos', 3, 1, null],
          ['ASE-001', 'JABÓN QUIRÚRGICO GALÓN', 'Objetos de aseo', 4, 2, '+25']] as [$cod, $n, $cat, $stock, $min, $vence]) {
    insertar($pdo, 'articulos_inventario', ['clinica_id' => $clinica, 'centro_id' => $sedeCentro, 'codigo' => $cod, 'nombre' => $n, 'categoria' => $cat, 'descripcion' => null,
        'unidad_medida' => 'UNIDAD', 'stock_actual' => $stock, 'stock_minimo' => $min, 'precio_compra' => 0, 'precio_venta' => 0, 'proveedor' => 'DISTRIBUIDORA DEMO S.A.S.',
        'fecha_ingreso' => $dia(-20), 'fecha_vencimiento' => $vence ? $hoy->modify("$vence day")->format('Y-m-d') : null, 'estado' => 1]);
}
paso('Resoluciones DIAN de prueba, factura electrónica SIMULADA, farmacia e inventario');

// ---------------------------------------------------------------- 5. Pacientes (todos ficticios)
$paciente = [];
foreach ([
    ['MARÍA FERNANDA OSPINA', 'CC', '1001000101', '1987-03-14', 'Femenino', 'O+', 'EPSD01', '01', '08001', '02'],
    ['JOSÉ LUIS CANTILLO', 'CC', '1001000102', '1964-11-02', 'Masculino', 'A+', 'EPSD01', '01', '08001', '02'],
    ['ANA LUCÍA PERTUZ', 'CC', '1001000103', '1992-07-21', 'Femenino', 'B+', 'EPSD02', '04', '08758', '02'],
    ['PEDRO ANTONIO BARRIOS', 'CC', '1001000104', '1958-01-30', 'Masculino', 'O-', 'EPSD02', '04', '08433', '01'],
    ['VALENTINA ROJAS MEZA', 'TI', '1001000105', date('Y') - 12 . '-05-09', 'Femenino', 'A+', 'EPSD01', '02', '08001', '02'],
    ['CAMILO ANDRÉS SARMIENTO', 'CC', '1001000106', '1995-09-12', 'Masculino', 'O+', 'PART00', '12', '08001', '02'],
    ['GLORIA ESTELA MARTÍNEZ', 'CC', '1001000107', '1979-12-03', 'Femenino', 'AB+', 'PART00', '12', '08001', '02'],
    ['RICARDO JOSÉ VILLA', 'CE', '1001000108', '1983-04-18', 'Masculino', 'B-', 'PART00', '12', '08001', '02'],
] as $i => [$nombre, $tipoDoc, $doc, $nac, $genero, $sangre, $codEps, $tipoUsuario, $municipio, $zona]) {
    $id = $usuario($nombre, 'paciente' . ($i + 1) . '.demo', 5, [$sedeCentro]);
    $datosPaciente = insertar($pdo, 'pacientes_datos', ['usuario_id' => $id, 'fecha_nacimiento' => $nac, 'genero' => $genero, 'tipo_sangre' => $sangre, 'documento_identidad' => $doc,
        'tipo_documento' => $tipoDoc, 'tipo_usuario' => $tipoUsuario, 'telefono_contacto' => '300000010' . ($i + 1), 'direccion' => 'DIRECCIÓN DE EJEMPLO ' . ($i + 1),
        'pais_residencia' => '170', 'municipio_residencia' => $municipio, 'zona_residencia' => $zona, 'pais_origen' => $tipoDoc === 'CE' ? '862' : '170',
        'eps_id' => $eps[$codEps], 'contacto_emergencia_nombre' => 'CONTACTO DE EJEMPLO', 'contacto_emergencia_telefono' => '3000000000']);
    $paciente[] = ['id' => $id, 'datos' => $datosPaciente, 'eps' => $codEps, 'nombre' => $nombre];
}
// El paciente 1 también se atiende en la sede norte
insertar($pdo, 'asignacion_centros', ['clinica_id' => $clinica, 'usuario_id' => $paciente[0]['id'], 'centro_id' => $sedeNorte]);
paso('8 pacientes ficticios (5 con EPS, 3 particulares) con sus datos para el RIPS');

// ---------------------------------------------------------------- 6. Atenciones de días anteriores, con historia clínica
$cita = function (int $pac, int $med, int $sede, int $cons, string $cups, string $fecha, string $hora, string $estado, string $motivo) use ($pdo, $clinica, $servicio) {
    $fin = date('H:i', strtotime($hora) + 20 * 60);
    return insertar($pdo, 'citas_medicas', ['clinica_id' => $clinica, 'paciente_id' => $pac, 'medico_id' => $med, 'centro_id' => $sede, 'consultorio_id' => $cons,
        'servicio_id' => $servicio[$cups], 'fecha_cita' => $fecha, 'hora_inicio' => $hora, 'hora_fin' => $fin, 'motivo_consulta' => $motivo, 'valor_cita' => 0, 'estado' => $estado]);
};
$historia = function (int $citaId, int $pac, int $med, int $formato, string $fecha, string $hora, string $motivo, string $dxPrincipal, ?string $dxRel, string $finalidad,
                      string $causa, string $examen, string $plan) use ($pdo) {
    return insertar($pdo, 'historias_clinicas', ['cita_id' => $citaId, 'paciente_id' => $pac, 'medico_id' => $med, 'formato_id' => $formato, 'motivo_consulta' => $motivo,
        'enfermedad_actual' => $motivo, 'presion_arterial' => '120/80', 'frecuencia_cardiaca' => '72', 'temperatura' => '36.5', 'saturacion_oxigeno' => '98',
        'peso' => 68, 'estatura' => 1.68, 'imc' => 24.09, 'examen_physical' => $examen, 'diagnostico_id' => dx($pdo, $dxPrincipal),
        'finalidad' => $finalidad, 'causa_atencion' => $causa, 'tipo_diagnostico' => '02', 'diagnostico_rel1_id' => $dxRel ? dx($pdo, $dxRel) : null,
        'incapacidad' => 'NO', 'tratamiento' => $plan, 'fecha_registro' => "$fecha $hora:00"]);
};
$C101 = $consultorio['CONSULTORIO 101'];
$C102 = $consultorio['CONSULTORIO 102 ODONTOLOGÍA'];
$atenciones = [
    // [paciente, médico, consultorio, CUPS, días atrás, hora, motivo, dx, dx relacionado, finalidad, causa, formato]
    [0, $medico, $C101, '890201', 6, '08:00', 'CONTROL DE PRESIÓN ARTERIAL', 'I10X', 'E785', '16', '38', $formatoGeneral],
    [1, $medico, $C101, '890301', 5, '09:20', 'CONTROL DE DIABETES', 'E119', null, '16', '38', $formatoGeneral],
    [2, $medico, $C101, '890201', 4, '10:00', 'DOLOR DE CABEZA FRECUENTE', 'R51X', null, '15', '38', $formatoGeneral],
    [5, $medico, $C101, '890201', 3, '14:00', 'EXAMEN MÉDICO GENERAL PARA EMPRESA', 'Z000', null, '11', '40', $formatoGeneral],
    [6, $odonto, $C102, '890203', 2, '08:30', 'DOLOR EN MOLAR INFERIOR', 'K021', 'K051', '15', '38', $formatoOdonto],
    [3, $medico, $C101, '890201', 1, '15:00', 'DOLOR LUMBAR', 'M545', null, '15', '38', $formatoGeneral],
];
$historias = [];
foreach ($atenciones as $k => [$p, $med, $cons, $cups, $atras, $hora, $motivo, $dxP, $dxR, $fin, $causa, $formato]) {
    $fecha = $diaHabil($atras);
    $c = $cita($paciente[$p]['id'], $med, $sedeCentro, $cons, $cups, $fecha, $hora, 'Atendida', $motivo);
    $h = $historia($c, $paciente[$p]['id'], $med, $formato, $fecha, $hora, $motivo, $dxP, $dxR, $fin, $causa,
        'PACIENTE ALERTA, ORIENTADO, HIDRATADO. SIN HALLAZGOS DE ALARMA.', 'MANEJO AMBULATORIO Y CONTROL EN 30 DÍAS.');
    $historias[$k] = ['cita' => $c, 'historia' => $h, 'paciente' => $p, 'cups' => $cups, 'fecha' => $fecha];
}
// Odontograma de la atención odontológica
foreach ([[0, 'denticion', 'permanente'], [36, 'oclusal', 'icdas_5'], [36, 'distal', 'caries'], [46, 'oclusal', 'amalgama'], [18, 'diente', 'ausente'],
            [16, 'diente', 'corona'], [26, 'oclusal', 'resina'], [26, 'mesial', 'resina_desadaptada'], [13, 'vestibular', 'lesion_cervical'], [11, 'mesial', 'diastema'], [21, 'mesial', 'diastema'],
            [47, 'diente', 'restos_radiculares'], [35, 'oclusal', 'icdas_2'], [24, 'distal', 'migracion'],
            [16, 'diente', 'endodoncia'], [16, 'oclusal', 'amalgama'], [27, 'diente', 'corona'], [38, 'diente', 'exodoncia_quirurgica'], [25, 'oclusal', 'caries_nc'], [14, 'oclusal', 'sellante']] as [$diente, $cara, $estado]) {
    insertar($pdo, 'historias_odontogramas', ['historia_clinica_id' => $historias[4]['historia'], 'numero_diente' => $diente, 'cara_diente' => $cara, 'estado_diente' => $estado, 'observaciones' => null]);
}
// Fórmulas: una despachada (paciente 1) y una pendiente para mostrar el despacho (paciente 2)
require_once $raiz . '/config/formulas.php';
foreach ([[0, 'DESPACHADA', [['LOSARTÁN', 30, '1 tableta', 'cada 24 horas', '30 días', '']]], [1, 'PENDIENTE', [['METFORMINA', 60, '1 tableta', 'cada 12 horas', '30 días', 'con las comidas'], ['ACETAMINOFÉN', 10, '1 tableta', 'cada 8 horas si hay dolor', '3 días', '']]]] as [$k, $estado, $items]) {
    $h = $historias[$k];
    $formula = insertar($pdo, 'formulas_medicas', ['clinica_id' => $clinica, 'centro_id' => $sedeCentro, 'historia_clinica_id' => $h['historia'], 'vigencia_dias' => 30, 'paciente_id' => $paciente[$h['paciente']]['datos'], 'medico_id' => $datosMedico[$medico],
        'diagnostico_cie10' => $atenciones[$k][7], 'observaciones' => 'FÓRMULA DE EJEMPLO', 'estado' => $estado, 'entregado_por' => $estado === 'DESPACHADA' ? $enfer : null,
        'fecha_entrega' => $estado === 'DESPACHADA' ? $h['fecha'] . ' 11:00:00' : null]);
    foreach ($items as [$gen, $cant, $dosis, $frec, $dur, $ind]) {
        insertar($pdo, 'formula_detalles', ['formula_id' => $formula, 'medicamento_id' => $medicamento[$gen][$sedeCentro], 'cantidad_solicitada' => $cant,
            'cantidad_despachada' => $estado === 'DESPACHADA' ? $cant : 0, 'dosificacion' => dosificacionTexto($dosis, 'Oral', $frec, $dur, $ind),
            'dosis' => $dosis, 'via_administracion' => 'Oral', 'frecuencia' => $frec, 'duracion' => $dur]);
        if ($estado === 'DESPACHADA') {   // el despacho sale del kardex por lotes (FEFO)
            $pdo->beginTransaction();
            farmaciaSalidaFEFO($pdo, $medicamento[$gen][$sedeCentro], $cant, ['documento' => "FÓRMULA #$formula", 'formula_id' => $formula, 'usuario_id' => $enfer]);
            $pdo->commit();
        }
    }
}
paso('6 atenciones anteriores con historia clínica, odontograma y fórmulas (una pendiente de despacho)');

// ---------------------------------------------------------------- 7. Facturas, factura electrónica simulada, nota crédito y RIPS
// Sesión de consola del usuario de facturación: la usan sqlEnSedes() y auditar() del sistema
$_SESSION = ['id' => $conta, 'nombre' => 'ANDRÉS PÉREZ (FACTURACIÓN)', 'clinica' => $clinica, 'rol' => 4, 'sedes' => [$sedeCentro, $sedeNorte], 'centro' => $sedeCentro];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once $raiz . '/config/sede.php';
require_once $raiz . '/config/auditoria.php';
require_once $raiz . '/config/facturacion_electronica.php';

$tarifaEps = $pdo->prepare("SELECT valor FROM manual_tarifas WHERE manual_id = ? AND servicio_id = ?");
$facturar = function (int $k, array $extras = [], array $recaudo = ['05', 0, null]) use ($pdo, $clinica, $sedeCentro, $resolucion, $historias, $paciente, $contrato, $servicio, $manual, $tarifaEps, $conta) {
    $h = $historias[$k];
    $p = $paciente[$h['paciente']];
    $conContrato = isset($contrato[$p['eps']]);
    $lineas = array_merge([[$h['cups'], 1, $h['cita']]], $extras);
    $total = 0;
    foreach ($lineas as &$l) {
        if ($conContrato) {
            $tarifaEps->execute([$manual, $servicio[$l[0]]]);
            $l[3] = (float) $tarifaEps->fetchColumn();
        } else {
            $l[3] = (float) $pdo->query("SELECT precio_base FROM servicios WHERE id = " . $servicio[$l[0]])->fetchColumn();
        }
        $total += $l[1] * $l[3];
    }
    unset($l);
    $res = $resolucion[$sedeCentro];
    $pdo->exec("UPDATE dian_resoluciones SET consecutivo_actual = consecutivo_actual + 1 WHERE id = $res");
    $r = $pdo->query("SELECT prefijo, consecutivo_actual FROM dian_resoluciones WHERE id = $res")->fetch();
    $salud = $conContrato
        ? $pdo->query("SELECT modalidad_pago, cobertura_plan FROM contratos WHERE id = " . $contrato[$p['eps']])->fetch() + ['factura_sin_contrato' => null]
        : ['modalidad_pago' => '04', 'cobertura_plan' => '15', 'factura_sin_contrato' => '07'];
    $f = insertar($pdo, 'facturas', ['clinica_id' => $clinica, 'centro_id' => $sedeCentro, 'dian_resolucion_id' => $res, 'paciente_id' => $p['id'],
        'contrato_id' => $conContrato ? $contrato[$p['eps']] : null, 'numero_factura' => $r['prefijo'] . '-' . $r['consecutivo_actual'], 'fecha_emision' => $h['fecha'] . ' 17:30:00',
        'subtotal' => $total, 'descuento' => 0, 'total' => $total, 'metodo_pago' => $conContrato ? 'CREDITO_EPS' : 'EFECTIVO',
        'concepto_recaudo' => $recaudo[0], 'valor_recaudo' => $recaudo[1], 'num_doc_recaudo' => $recaudo[2],
        'modalidad_pago' => $salud['modalidad_pago'], 'cobertura_plan' => $salud['cobertura_plan'], 'factura_sin_contrato' => $salud['factura_sin_contrato'], 'estado' => 'EMITIDA']);
    foreach ($lineas as [$cups, $cant, $citaId, $valor]) {
        insertar($pdo, 'factura_detalles', ['factura_id' => $f, 'servicio_id' => $servicio[$cups], 'cita_id' => $citaId,
            'num_autorizacion' => $conContrato ? 'AUT-' . (10000 + $f) : null, 'cantidad' => $cant, 'valor_unitario' => $valor, 'valor_total' => $cant * $valor]);
    }
    auditar($pdo, 'factura', 'emitir', $f, "Emitió la factura {$r['prefijo']}-{$r['consecutivo_actual']} por $" . number_format($total, 0, ',', '.'));
    $envio = feEnviar($pdo, $f, $clinica, null, $conta);
    if (!$envio['ok']) {
        echo "    ! Factura electrónica de la factura $f: {$envio['mensaje']}\n";
    }
    return $f;
};
$f1 = $facturar(0, [['903841', 1, $historias[0]['cita']]], ['02', 4500, 'RC-0001']);   // EPS contributivo con cuota moderadora y laboratorio
$f2 = $facturar(1, [['902210', 1, $historias[1]['cita']]]);                              // EPS contributivo
$f3 = $facturar(2);                                                                        // EPS subsidiado (cápita)
$f4 = $facturar(3);                                                                        // Particular
$f5 = $facturar(4, [['997310', 1, $historias[4]['cita']]]);                              // Particular odontología
// Atención de ayer (paciente 4, EPS subsidiado) queda SIN facturar para mostrarla en vivo

// Nota crédito parcial: se devuelve el laboratorio de la primera factura
$det = $pdo->query("SELECT fd.id, fd.servicio_id, fd.valor_unitario FROM factura_detalles fd WHERE fd.factura_id = $f1 AND fd.servicio_id = {$servicio['903841']}")->fetch();
$nota = insertar($pdo, 'notas_credito', ['clinica_id' => $clinica, 'centro_id' => $sedeCentro, 'factura_id' => $f1, 'numero_nota' => 'NCSEDC-1', 'consecutivo' => 1,
    'concepto' => 1, 'tipo' => 'parcial', 'motivo' => 'LA MUESTRA DE LABORATORIO NO SE PROCESÓ; SE DEVUELVE EL VALOR DEL EXAMEN', 'subtotal' => $det['valor_unitario'],
    'total' => $det['valor_unitario'], 'usuario_id' => $conta, 'fecha_emision' => $historias[0]['fecha'] . ' 18:10:00', 'estado' => 'EMITIDA']);
insertar($pdo, 'notas_credito_detalles', ['nota_id' => $nota, 'factura_detalle_id' => $det['id'], 'servicio_id' => $det['servicio_id'], 'cantidad' => 1,
    'valor_unitario' => $det['valor_unitario'], 'valor_total' => $det['valor_unitario']]);
$pdo->exec("UPDATE facturas SET estado = 'NOTA PARCIAL' WHERE id = $f1");
feEnviar($pdo, $f1, $clinica, $nota, $conta);
paso('5 facturas (EPS y particulares) aceptadas con factura electrónica SIMULADA, 1 nota crédito y 1 atención por facturar');

// ---------------------------------------------------------------- 8. Agenda de hoy (para la ruta del paciente en vivo)
$cita($paciente[4]['id'], $medico, $sedeCentro, $C101, '890201', $dia(0), '20:00', 'En Sala', 'FIEBRE Y TOS DESDE HACE 2 DÍAS');
$cita($paciente[0]['id'], $medico, $sedeCentro, $C101, '890301', $dia(0), '20:20', 'Asignada', 'CONTROL DE PRESIÓN ARTERIAL');
$cita($paciente[7]['id'], $medico, $sedeCentro, $C101, '890201', $dia(0), '20:40', 'Asignada', 'MALESTAR GENERAL');
$cita($paciente[2]['id'], $odonto, $sedeCentro, $C102, '890203', $dia(0), '20:30', 'Asignada', 'LIMPIEZA Y REVISIÓN DENTAL');
$cita($paciente[1]['id'], $medico, $sedeCentro, $C101, '890301', $dia(1), '10:00', 'Asignada', 'CONTROL DE DIABETES Y LECTURA DE EXÁMENES');
paso('Agenda de hoy: 1 paciente en sala, 3 citas asignadas (médico y odontóloga) y 1 cita para mañana');

$pdo->exec("TRUNCATE TABLE login_intentos");
echo "\nListo. Ingrese con cualquiera de estos usuarios (contraseña Demo2026*):\n";
foreach (['demo.admin' => 'Administrador (todo)', 'demo.recepcion' => 'Recepción', 'demo.medico' => 'Médico general', 'demo.odontologa' => 'Odontóloga',
          'demo.enfermeria' => 'Enfermería y farmacia', 'demo.facturacion' => 'Facturación (contador)'] as $u => $rol) {
    echo str_pad("  $u", 22) . "$rol\n";
}
