<?php
/**
 * Ambiente de DEMOSTRACIÓN para un CONSULTORIO que factura solo PARTICULAR (datos ficticios).
 *
 * Uso (desde la carpeta de la instalación de demo):
 *     php scripts/demo/crear_demo_consultorio.php --confirmar [--fecha=AAAA-MM-DD]
 *
 * --fecha es el día de la demostración (por defecto hoy): la agenda de la mañana (10:00 a 11:30)
 * queda en esa fecha y las atenciones ya cobradas, en los días hábiles anteriores.
 * Solo trabaja sobre una base cuyo nombre termine en "_demo": BORRA todo y lo vuelve a crear.
 * Para volver a la demo de IPS (varias sedes, EPS y farmacia): scripts/demo/crear_demo.php --confirmar
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo por consola.');
}
$op = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) {
        $op[$m[1]] = $m[2] ?? true;
    }
}
if (!isset($op['confirmar'])) {
    exit("Este script BORRA y vuelve a crear la base de demostración. Ejecútelo con --confirmar [--fecha=AAAA-MM-DD]\n");
}

$raiz = dirname(__DIR__, 2);
require_once $raiz . '/config/env.php';
date_default_timezone_set(env('APP_TIMEZONE', 'America/Bogota'));
$baseDatos = (string) env('DB_NAME', '');
if (!preg_match('/_demo$/', $baseDatos)) {
    exit("ABORTADO: la base configurada en .env ('$baseDatos') no termina en _demo.\n");
}
$fechaDemo = $op['fecha'] ?? date('Y-m-d');
$f = DateTime::createFromFormat('Y-m-d', $fechaDemo);
if (!$f || $f->format('Y-m-d') !== $fechaDemo || $fechaDemo < date('Y-m-d')) {
    exit("Fecha no válida: use --fecha=AAAA-MM-DD (hoy o un día futuro).\n");
}
$pdo = conexionBaseDatos(false);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$baseDatos` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$baseDatos`");
$pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");

function paso(string $t): void { echo "  · $t\n"; }
function ejecutarSql(PDO $pdo, string $archivo): int
{
    $delim = ';'; $buffer = ''; $n = 0;
    foreach (file($archivo, FILE_IGNORE_NEW_LINES) as $linea) {
        $t = trim($linea);
        if (preg_match('/^DELIMITER\s+(\S+)/i', $t, $m)) { $delim = $m[1]; continue; }
        if ($buffer === '' && ($t === '' || strpos($t, '--') === 0)) { continue; }
        $buffer .= $linea . "\n";
        if (substr(rtrim($t), -strlen($delim)) === $delim) {
            $sql = trim(substr(rtrim($buffer), 0, -strlen($delim)));
            if ($sql !== '') { $pdo->exec($sql); $n++; }
            $buffer = '';
        }
    }
    return $n;
}
function insertar(PDO $pdo, string $tabla, array $datos): int
{
    $cols = array_keys($datos);
    $pdo->prepare("INSERT INTO `$tabla` (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")")->execute(array_values($datos));
    return (int) $pdo->lastInsertId();
}
function dx(PDO $pdo, string $codigo): int
{
    $s = $pdo->prepare("SELECT id FROM diagnosticos WHERE codigo_cie = ?");
    $s->execute([$codigo]);
    return (int) ($s->fetchColumn() ?: insertar($pdo, 'diagnosticos', ['codigo_cie' => $codigo, 'descripcion' => $codigo, 'version' => 'CIE10', 'estado' => 1]));
}

echo "Demo de CONSULTORIO PARTICULAR en '$baseDatos' para el $fechaDemo\n";

// 1. Estructura y catálogos
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
foreach ($pdo->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()")->fetchAll(PDO::FETCH_COLUMN) as $tr) {
    $pdo->exec("DROP TRIGGER IF EXISTS `$tr`");
}
foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as [$tabla]) {
    $pdo->exec("DROP TABLE IF EXISTS `$tabla`");
}
ejecutarSql($pdo, $raiz . '/database/demo/esquema.sql');
ejecutarSql($pdo, $raiz . '/database/demo/referencia.sql');
if (is_file($raiz . '/database/demo/cie10.sql')) {
    ejecutarSql($pdo, $raiz . '/database/demo/cie10.sql');
}
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
paso('Estructura, permisos, catálogos SISPRO y CIE-10 cargados');

$demo = new DateTimeImmutable($fechaDemo);
$antes = function (int $habiles) use ($demo) {   // días hábiles antes del día de la demo
    $d = $demo; $n = 0;
    while ($n < $habiles) { $d = $d->modify('-1 day'); if ((int) $d->format('N') <= 5) { $n++; } }
    return $d->format('Y-m-d');
};
$clave = password_hash('Demo2026*', PASSWORD_DEFAULT);

// 2. Consultorio: solo particular, sin farmacia ni inventario
$clinica = insertar($pdo, 'clientes_clinicas', ['nit_empresa' => '900999002-5', 'nombre_clinica' => 'CONSULTORIO SAN RAFAEL (DEMO)', 'representante_legal' => 'DR. ANDRÉS RAMÍREZ',
    'telefono' => '6050000000', 'email_contacto' => 'consultorio@example.com', 'plan_contratado' => 'Basico', 'modo_facturacion' => 'particular',
    'modulos_inactivos' => 'farmacia,inventario', 'fecha_activacion' => date('Y-m-d', strtotime('-60 day')), 'fecha_vencimiento' => date('Y-m-d', strtotime('+5 year')), 'estado' => 1]);
$sede = insertar($pdo, 'centros_medicos', ['clinica_id' => $clinica, 'nombre_centro' => 'CONSULTORIO SAN RAFAEL', 'nit' => '900999002-5', 'codigo_habilitacion' => '080010999911',
    'telefono' => '6050000000', 'email' => 'consultorio@example.com', 'direccion' => 'CARRERA 53 # 76-120, CONSULTORIO 305', 'ciudad' => 'BARRANQUILLA', 'estado' => 1]);
$consultorio = insertar($pdo, 'consultorios', ['clinica_id' => $clinica, 'centro_id' => $sede, 'nombre_consultorio' => 'CONSULTORIO 305', 'tipo' => 'General', 'estado' => 1]);
$esp = insertar($pdo, 'especialidades', ['clinica_id' => $clinica, 'nombre' => 'MEDICINA GENERAL', 'descripcion' => 'MEDICINA GENERAL', 'estado' => 1]);
$usuario = function (string $nombre, string $login, int $rol) use ($pdo, $clinica, $clave, $sede) {
    $id = insertar($pdo, 'usuarios_clinicas', ['clinica_id' => $clinica, 'rol_id' => $rol, 'nombre' => $nombre, 'usuario' => $login, 'email' => $login . '@example.com', 'password' => $clave, 'estado' => 1]);
    insertar($pdo, 'asignacion_centros', ['clinica_id' => $clinica, 'usuario_id' => $id, 'centro_id' => $sede]);
    return $id;
};
$admin = $usuario('DR. ANDRÉS RAMÍREZ (DUEÑO)', 'demo.admin', 1);
$recep = $usuario('CAROLINA DÍAZ (ASISTENTE)', 'demo.recepcion', 3);
$medico = $usuario('DR. ANDRÉS RAMÍREZ', 'demo.medico', 7);
$datosMedico = insertar($pdo, 'datos_medicos', ['usuario_id' => $medico, 'tipo_documento' => 'CC', 'numero_documento' => '72300400', 'licencia_medica' => 'RM-08-4455',
    'especialidad' => (string) $esp, 'universidad_egreso' => 'UNIVERSIDAD DEMO', 'anos_experiencia' => 12, 'estado_medico' => 1]);
insertar($pdo, 'medico_especialidad', ['usuario_id' => $medico, 'especialidad_id' => $esp]);
foreach (['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'] as $d) {
    foreach ([['08:00', '12:30'], ['14:00', '18:00']] as [$ini, $fin]) {
        insertar($pdo, 'disponibilidad_medica', ['clinica_id' => $clinica, 'usuario_id' => $medico, 'especialidad_id' => $esp, 'centro_id' => $sede, 'consultorio_id' => $consultorio,
            'dia_semana' => $d, 'hora_inicio' => $ini, 'hora_fin' => $fin, 'duracion_cita' => 30, 'estado' => 1]);
    }
}
$formato = insertar($pdo, 'formatos_historia', ['clinica_id' => $clinica, 'nombre' => 'Historia Clínica General', 'descripcion' => 'Consulta de medicina general',
    'secciones' => '["signos_vitales","examen_fisico","plan_formula","anexos"]', 'es_predeterminado' => 1, 'estado' => 1, 'created_at' => date('Y-m-d H:i:s')]);
insertar($pdo, 'formato_campos', ['formato_id' => $formato, 'etiqueta' => 'ANTECEDENTES FAMILIARES', 'tipo' => 'parrafo', 'opciones' => null, 'obligatorio' => 0, 'orden' => 0, 'estado' => 1]);
insertar($pdo, 'formato_medicos', ['formato_id' => $formato, 'usuario_id' => $medico]);
// Odontóloga con su consultorio, agenda y formato con odontograma
$consultorioOdonto = insertar($pdo, 'consultorios', ['clinica_id' => $clinica, 'centro_id' => $sede, 'nombre_consultorio' => 'CONSULTORIO 306 ODONTOLOGÍA', 'tipo' => 'Especializado', 'estado' => 1]);
$espOdonto = insertar($pdo, 'especialidades', ['clinica_id' => $clinica, 'nombre' => 'ODONTOLOGÍA', 'descripcion' => 'ODONTOLOGÍA GENERAL', 'estado' => 1]);
$odonto = $usuario('DRA. SOFÍA HERRERA', 'demo.odontologa', 12);
insertar($pdo, 'datos_medicos', ['usuario_id' => $odonto, 'tipo_documento' => 'CC', 'numero_documento' => '32200300', 'licencia_medica' => 'RO-08-5678',
    'especialidad' => (string) $espOdonto, 'universidad_egreso' => 'UNIVERSIDAD DEMO', 'anos_experiencia' => 8, 'estado_medico' => 1]);
insertar($pdo, 'medico_especialidad', ['usuario_id' => $odonto, 'especialidad_id' => $espOdonto]);
foreach (['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'] as $d) {
    foreach ([['08:00', '12:30'], ['14:00', '18:00']] as [$ini, $fin]) {
        insertar($pdo, 'disponibilidad_medica', ['clinica_id' => $clinica, 'usuario_id' => $odonto, 'especialidad_id' => $espOdonto, 'centro_id' => $sede, 'consultorio_id' => $consultorioOdonto,
            'dia_semana' => $d, 'hora_inicio' => $ini, 'hora_fin' => $fin, 'duracion_cita' => 30, 'estado' => 1]);
    }
}
$formatoOdonto = insertar($pdo, 'formatos_historia', ['clinica_id' => $clinica, 'nombre' => 'Historia Clínica de Odontología', 'descripcion' => 'Consulta odontológica con odontograma',
    'secciones' => '["signos_vitales","examen_fisico","plan_formula","anexos","odontograma"]', 'es_predeterminado' => 0, 'estado' => 1, 'created_at' => date('Y-m-d H:i:s')]);
insertar($pdo, 'formato_campos', ['formato_id' => $formatoOdonto, 'etiqueta' => 'HIGIENE ORAL', 'tipo' => 'lista', 'opciones' => "BUENA\nREGULAR\nMALA", 'obligatorio' => 1, 'orden' => 0, 'estado' => 1]);
insertar($pdo, 'formato_medicos', ['formato_id' => $formatoOdonto, 'usuario_id' => $odonto]);
paso('Consultorio San Rafael: solo particular, farmacia e inventario apagados; médico (lunes a sábado) y odontóloga (lunes a viernes) con agenda');

// 3. Servicios con precio particular, resolución DIAN y factura electrónica simulada
$servicio = [];
foreach ([['890201', 'CONSULTA DE PRIMERA VEZ POR MEDICINA GENERAL', 'consulta', '328', null, 80000],
          ['890301', 'CONSULTA DE CONTROL O DE SEGUIMIENTO POR MEDICINA GENERAL', 'consulta', '328', null, 60000],
          ['895100', 'ELECTROCARDIOGRAMA DE RITMO O DE SUPERFICIE SOD', 'procedimiento', '328', null, 45000],
          ['890203', 'CONSULTA DE PRIMERA VEZ POR ODONTOLOGÍA GENERAL', 'consulta', '334', null, 70000],
          ['997310', 'CONTROL DE PLACA DENTAL', 'procedimiento', '334', null, 40000],
          ['INS-0001', 'KIT DE CURACIÓN BÁSICO', 'otro', null, '01', 15000]] as [$cups, $nombre, $tipo, $codServ, $tipoOs, $precio]) {
    $servicio[$cups] = insertar($pdo, 'servicios', ['clinica_id' => $clinica, 'codigo_cups' => $cups, 'nombre_servicio' => $nombre, 'tipo_rips' => $tipo, 'grupo_servicios' => '01',
        'cod_servicio' => $codServ, 'modalidad' => '01', 'via_ingreso' => '01', 'tipo_os' => $tipoOs, 'precio_base' => $precio, 'estado' => 1]);
}
$resolucion = insertar($pdo, 'dian_resoluciones', ['clinica_id' => $clinica, 'centro_id' => $sede, 'numero_resolucion' => '18760000002-DEMO', 'prefijo' => 'CSR', 'numero_inicial' => 1,
    'numero_final' => 5000, 'consecutivo_actual' => 0, 'fecha_resolucion' => date('Y') . '-01-01', 'vigencia_meses' => 24, 'fecha_vencimiento' => (date('Y') + 2) . '-01-01',
    'clave_tecnica' => 'fc8eac422eba16e22ffd8c6f94b3f40a6e38162c', 'estado' => 'activa']);
insertar($pdo, 'fe_configuracion', ['clinica_id' => $clinica, 'centro_id' => $sede, 'proveedor' => 'simulado', 'ambiente' => 'pruebas', 'envio_automatico' => 1, 'actualizado_por' => $admin]);
// Catálogo de medicamentos para recetar (el consultorio no dispensa: solo formula)
require_once $raiz . '/config/farmacia.php';
foreach ([['ACETAMINOFÉN', 'TABLETA 500 MG'], ['LOSARTÁN', 'TABLETA 50 MG'], ['AMOXICILINA', 'CÁPSULA 500 MG'], ['LORATADINA', 'TABLETA 10 MG'], ['OMEPRAZOL', 'CÁPSULA 20 MG']] as [$gen, $pres]) {
    $medicamento[$gen] = insertar($pdo, 'medicamentos', ['clinica_id' => $clinica, 'centro_id' => $sede, 'nombre_generico' => $gen, 'nombre_comercial' => null, 'presentacion' => $pres,
        'stock_actual' => 0, 'stock_minimo' => 0, 'estado' => 'activo']);
}
paso('6 servicios con precio particular (medicina y odontología), resolución DIAN de prueba y factura electrónica SIMULADA');

// EPS ficticias: en modo particular la EPS del paciente es opcional (se registra aunque se le cobre como particular)
foreach ([["EPS BIENESTAR (DEMO)", "EPSD01", "900999101-3"], ["EPS VIDA PLENA (DEMO)", "EPSD02", "900999102-1"]] as [$n, $cod, $nit]) {
    insertar($pdo, "eps", ["clinica_id" => $clinica, "nombre" => $n, "codigo_minsalud" => $cod, "nit" => $nit, "estado" => 1]);
}

// 4. Pacientes particulares (ficticios)
$paciente = [];
foreach ([['LUISA FERNANDA ACOSTA', 'CC', '1002000201', '1985-06-12', 'Femenino', '08001'], ['JORGE ELIÉCER MOLINA', 'CC', '1002000202', '1959-02-25', 'Masculino', '08001'],
          ['DANIELA PATRICIA CORTÉS', 'CC', '1002000203', '1998-10-03', 'Femenino', '08758'], ['HERNÁN DARÍO SALCEDO', 'CC', '1002000204', '1971-08-19', 'Masculino', '08001'],
          ['MARTINA GÓMEZ RIVERA', 'TI', '1002000205', (date('Y') - 9) . '-03-27', 'Femenino', '08001'], ['ÓSCAR IVÁN PEÑA', 'CC', '1002000206', '1990-12-01', 'Masculino', '08433'],
          ['ROSA ELENA BARRAZA', 'CC', '1002000207', '1948-05-30', 'Femenino', '08001']] as $i => [$nombre, $tipo, $doc, $nac, $genero, $mun]) {
    $id = $usuario($nombre, 'pac' . ($i + 1) . '.demo', 9);
    $pd = insertar($pdo, 'pacientes_datos', ['usuario_id' => $id, 'fecha_nacimiento' => $nac, 'genero' => $genero, 'tipo_sangre' => 'O+', 'documento_identidad' => $doc,
        'tipo_documento' => $tipo, 'tipo_usuario' => '12', 'telefono_contacto' => '301000020' . ($i + 1), 'direccion' => 'DIRECCIÓN DE EJEMPLO ' . ($i + 1),
        'pais_residencia' => '170', 'municipio_residencia' => $mun, 'zona_residencia' => '02', 'pais_origen' => '170', 'eps_id' => null]);
    $paciente[] = ['id' => $id, 'datos' => $pd, 'nombre' => $nombre];
}
paso('7 pacientes particulares ficticios');

// 5. Atenciones de días anteriores, cobradas como particular (con factura electrónica y RIPS listos)
$_SESSION = ['id' => $recep, 'nombre' => 'CAROLINA DÍAZ (ASISTENTE)', 'clinica' => $clinica, 'rol' => 3, 'sedes' => [$sede], 'centro' => $sede];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once $raiz . '/config/sede.php';
require_once $raiz . '/config/auditoria.php';
require_once $raiz . '/config/facturacion.php';
require_once $raiz . '/config/facturacion_electronica.php';
require_once $raiz . '/config/formulas.php';
$esOdontologia = fn(string $cups) => in_array($cups, ['890203', '997310'], true);
$cita = function (int $p, string $fecha, string $hora, string $cups, string $estado, string $motivo) use ($pdo, $clinica, $sede, $consultorio, $medico, $servicio, $odonto, $consultorioOdonto, $esOdontologia) {
    $odo = $esOdontologia($cups);
    return insertar($pdo, 'citas_medicas', ['clinica_id' => $clinica, 'paciente_id' => $p, 'medico_id' => $odo ? $odonto : $medico, 'centro_id' => $sede, 'consultorio_id' => $odo ? $consultorioOdonto : $consultorio,
        'servicio_id' => $servicio[$cups], 'fecha_cita' => $fecha, 'hora_inicio' => $hora, 'hora_fin' => date('H:i', strtotime($hora) + 1800), 'motivo_consulta' => $motivo,
        'valor_cita' => 0, 'estado' => $estado]);
};
foreach ([[0, 5, '09:00', ['890201', '895100'], 'PALPITACIONES OCASIONALES', 'R002', 'EFECTIVO'], [1, 4, '10:30', ['890301'], 'CONTROL DE HIPERTENSIÓN', 'I10X', 'TARJETA'],
          [2, 3, '15:00', ['890201'], 'DOLOR DE GARGANTA Y FIEBRE', 'J029', 'TRANSFERENCIA'], [3, 2, '08:30', ['890201', 'INS-0001'], 'HERIDA EN MANO IZQUIERDA', 'S610', 'EFECTIVO'],
          [6, 1, '11:00', ['890301'], 'CONTROL DE DIABETES', 'E119', 'EFECTIVO'], [5, 3, '09:30', ['890203', '997310'], 'DOLOR EN MOLAR INFERIOR', 'K021', 'TARJETA']] as [$k, $habiles, $hora, $cups, $motivo, $dxP, $metodo]) {
    $fecha = $antes($habiles);
    $c = $cita($paciente[$k]['id'], $fecha, $hora, $cups[0], 'Atendida', $motivo);
    $odo = $esOdontologia($cups[0]);
    $h = insertar($pdo, 'historias_clinicas', ['cita_id' => $c, 'paciente_id' => $paciente[$k]['id'], 'medico_id' => $odo ? $odonto : $medico, 'formato_id' => $odo ? $formatoOdonto : $formato, 'motivo_consulta' => $motivo,
        'enfermedad_actual' => $motivo, 'presion_arterial' => '125/80', 'frecuencia_cardiaca' => '76', 'temperatura' => '36.7', 'saturacion_oxigeno' => '98', 'peso' => 70, 'estatura' => 1.70,
        'imc' => 24.22, 'examen_physical' => 'SIN HALLAZGOS DE ALARMA', 'diagnostico_id' => dx($pdo, $dxP), 'finalidad' => '15', 'causa_atencion' => $dxP === 'S610' ? '26' : '38',
        'tipo_diagnostico' => '02', 'incapacidad' => 'NO', 'tratamiento' => 'MANEJO AMBULATORIO', 'fecha_registro' => "$fecha $hora:00"]);
    // Antecedentes de la atención (la próxima atención del paciente parte de ellos)
    $ant = [['alergicos', 'general', 'NO', null], ['quirurgicos', 'general', 'NO', null], ['transfusionales', 'general', 'NO', null], ['patologicos', 'diabetes', 'NO', null], ['patologicos', 'hipertension', 'NO', null]];
    if ($k === 1) {   // Jorge: hipertenso y alérgico a la penicilina
        $ant = [['patologicos', 'hipertension', 'SI', 'HTA DIAGNOSTICADA EN 2015, CONTROLADA'], ['patologicos', 'diabetes', 'NO', null], ['alergicos', 'general', 'SI', 'PENICILINA (URTICARIA GENERALIZADA)'],
                ['farmacologicos', 'general', 'SI', 'LOSARTÁN 50 MG CADA 12 HORAS'], ['quirurgicos', 'general', 'SI', 'COLECISTECTOMÍA 2010'], ['hospitalarios', 'general', 'SI', 'HOSPITALIZADO 2010 POR COLECISTITIS'],
                ['familiares', 'hipertension', 'SI', 'PADRE Y HERMANO'], ['familiares', 'diabetes', 'NO', null]];
    } elseif ($k === 6) {   // Rosa: diabética
        $ant = [['patologicos', 'diabetes', 'SI', 'DIABETES TIPO 2 DESDE 2018'], ['patologicos', 'hipertension', 'NO', null], ['alergicos', 'general', 'NO', null],
                ['farmacologicos', 'general', 'SI', 'METFORMINA 850 MG CON ALMUERZO Y CENA'], ['familiares', 'diabetes', 'SI', 'MADRE']];
    }
    foreach ($ant as [$grupo, $item, $presente, $detalle]) {
        insertar($pdo, 'historias_antecedentes', ['historia_clinica_id' => $h, 'paciente_id' => $paciente[$k]['id'], 'grupo' => $grupo, 'item' => $item, 'presente' => $presente, 'detalle' => $detalle]);
    }
    // Fórmula (Decreto 780 de 2016), órdenes y remisión de ejemplo
    $formulaDemo = [1 => [['LOSARTÁN', 60, '1 tableta', 'Oral', 'cada 12 horas', '30 días', ''], ['ACETAMINOFÉN', 10, '1 tableta', 'Oral', 'cada 8 horas si hay dolor', '3 días', '']],
                    2 => [['AMOXICILINA', 21, '1 cápsula', 'Oral', 'cada 8 horas', '7 días', 'completar el tratamiento aunque mejore'], ['ACETAMINOFÉN', 10, '1 tableta', 'Oral', 'cada 6 horas si hay fiebre', '3 días', '']]];
    if (isset($formulaDemo[$k])) {
        $idF = insertar($pdo, 'formulas_medicas', ['clinica_id' => $clinica, 'centro_id' => $sede, 'historia_clinica_id' => $h, 'paciente_id' => $paciente[$k]['datos'], 'medico_id' => $datosMedico,
            'diagnostico_cie10' => $dxP, 'observaciones' => $k === 1 ? 'DIETA BAJA EN SAL, CAMINAR 30 MINUTOS DIARIOS. CONTROL EN UN MES CON RESULTADOS.' : 'ABUNDANTES LÍQUIDOS. CONSULTAR SI LA FIEBRE DURA MÁS DE 3 DÍAS.',
            'vigencia_dias' => 30, 'estado' => 'PENDIENTE', 'fecha_prescripcion' => "$fecha $hora:00"]);
        guardarRenglonesFormula($pdo, $idF, array_map(fn($r) => ['medicamento_id' => $medicamento[$r[0]], 'cantidad' => $r[1], 'dosis' => $r[2], 'via' => $r[3], 'frecuencia' => $r[4],
            'duracion' => $r[5], 'dosificacion' => dosificacionTexto($r[2], $r[3], $r[4], $r[5], $r[6])], $formulaDemo[$k]));
    }
    $ordenesDemo = [1 => ['LABORATORIO' => [['903841', 'GLUCOSA EN SUERO', 1, 'EN AYUNAS'], ['903895', 'CREATININA EN SUERO', 1, null], ['903818', 'COLESTEROL TOTAL', 1, 'EN AYUNAS DE 12 HORAS']],
                           'PROCEDIMIENTO' => [['895100', 'ELECTROCARDIOGRAMA DE RITMO O DE SUPERFICIE', 1, null]]],
                    6 => ['LABORATORIO' => [[null, 'HEMOGLOBINA GLICOSILADA', 1, null]]],
                    5 => ['IMAGENES' => [[null, 'RADIOGRAFÍA PERIAPICAL DIENTE 36', 1, 'VALORAR COMPROMISO PULPAR']]]];
    $remisionDemo = $k === 6 ? ['servicio_destino' => 'MEDICINA INTERNA', 'prioridad' => 'NO PRIORITARIA', 'observaciones' => null,
        'motivo' => 'PACIENTE CON DIABETES TIPO 2 CON CONTROL METABÓLICO IRREGULAR. SE SOLICITA VALORACIÓN Y AJUSTE DEL MANEJO.'] : null;
    if (isset($ordenesDemo[$k]) || $remisionDemo) {
        $ords = array_map(fn($items) => array_map(fn($i) => ['codigo_cups' => $i[0], 'descripcion' => $i[1], 'cantidad' => $i[2], 'observacion' => $i[3]], $items), $ordenesDemo[$k] ?? []);
        foreach (guardarOrdenesAtencion($pdo, $clinica, $sede, $h, $paciente[$k]['id'], $odo ? $odonto : $medico, $ords, $remisionDemo) as $idO) {
            $pdo->prepare("UPDATE ordenes_medicas SET fecha_registro = ? WHERE id = ?")->execute(["$fecha $hora:00", $idO]);
        }
    }
    if ($odo) {   // odontograma de la atención odontológica anterior
        // Examen odontológico de esa atención
        foreach ([['estomatologico', 'encia', 'SI', 'ENCÍA INFLAMADA EN SECTOR POSTEROINFERIOR'], ['estomatologico', 'atm', 'NO', null], ['estomatologico', 'lengua', 'NO', null],
                  ['oclusal', 'tipo_denticion', null, 'Permanente'], ['oclusal', 'clasificacion_angle', null, 'Clase I'], ['oclusal', 'perfil', null, 'Recto'], ['oclusal', 'mordida', null, 'Normal'],
                  ['oclusal', 'edentulo', null, 'Parcial superior'], ['habitos', 'bruxismo', 'SI', 'NOCTURNO, REFIERE DOLOR MANDIBULAR AL DESPERTAR'], ['habitos', 'fumador', 'NO', null],
                  ['higiene_oral', 'cepillado', 'SI', '2'], ['higiene_oral', 'seda_dental', 'NO', null], ['higiene_oral', 'crema_fluor', 'SI', null],
                  ['higiene_oral', 'recomendaciones', null, 'USO DIARIO DE SEDA DENTAL Y CEPILLADO DESPUÉS DE CADA COMIDA'],
                  ['pulpar', 'sensibilidad', 'SI', '36 AL FRÍO'], ['pulpar', 'endodoncia_previa', 'SI', '16'],
                  ['periodontal', 'calculo', 'SI', 'SECTOR ANTEROINFERIOR'], ['periodontal', 'sangrado', 'SI', null], ['periodontal', 'movilidad', 'NO', null]] as [$grupo, $item, $presente, $detalle]) {
            insertar($pdo, 'historias_antecedentes', ['historia_clinica_id' => $h, 'paciente_id' => $paciente[$k]['id'], 'grupo' => $grupo, 'item' => $item, 'presente' => $presente, 'detalle' => $detalle]);
        }
        foreach ([[0, 'denticion', 'permanente'], [36, 'oclusal', 'icdas_5'], [36, 'distal', 'caries'], [46, 'oclusal', 'amalgama'], [18, 'diente', 'ausente'],
            [16, 'diente', 'corona'], [26, 'oclusal', 'resina'], [26, 'mesial', 'resina_desadaptada'], [13, 'vestibular', 'lesion_cervical'], [11, 'mesial', 'diastema'], [21, 'mesial', 'diastema'],
            [47, 'diente', 'restos_radiculares'], [35, 'oclusal', 'icdas_2'], [24, 'distal', 'migracion'],
            [16, 'diente', 'endodoncia'], [16, 'oclusal', 'amalgama'], [27, 'diente', 'corona'], [38, 'diente', 'exodoncia_quirurgica'], [25, 'oclusal', 'caries_nc'], [14, 'oclusal', 'sellante']] as [$diente, $cara, $estado]) {
            insertar($pdo, 'historias_odontogramas', ['historia_clinica_id' => $h, 'numero_diente' => $diente, 'cara_diente' => $cara, 'estado_diente' => $estado, 'observaciones' => null]);
        }
    }
    $pdo->beginTransaction();
    $f = emitirFactura($pdo, $clinica, $sede, ['paciente_id' => $paciente[$k]['id'], 'dian_resolucion_id' => $resolucion, 'contrato_id' => null, 'metodo_pago' => $metodo,
        'concepto_recaudo' => '05', 'valor_recaudo' => 0, 'detalles' => array_map(fn($s) => ['servicio_id' => $servicio[$s], 'cantidad' => 1, 'cita_id' => $c], $cups)]);
    $pdo->prepare("UPDATE facturas SET fecha_emision = ? WHERE id = ?")->execute(["$fecha " . date('H:i:s', strtotime($hora) - 600), $f['id']]);
    $pdo->prepare("UPDATE citas_medicas SET valor_cita = ? WHERE id = ?")->execute([$f['total'], $c]);
    $pdo->commit();
    $r = feEnviar($pdo, $f['id'], $clinica, null, $recep);
    if (!$r['ok']) {
        echo "    ! Factura electrónica {$f['numero']}: {$r['mensaje']}\n";
    }
}
paso('6 atenciones anteriores (con antecedentes, fórmulas, órdenes y una remisión; una odontológica con odontograma) cobradas (efectivo, tarjeta y transferencia) con factura electrónica y RIPS listos');

// 6. Agenda del día de la demostración: todos por pagar (se cobran antes de atenderlos)
$cita($paciente[4]['id'], $fechaDemo, '10:00', '890201', 'Asignada', 'TOS Y CONGESTIÓN NASAL');
$cita($paciente[1]['id'], $fechaDemo, '10:30', '890301', 'Asignada', 'CONTROL DE PRESIÓN ARTERIAL');
$cita($paciente[2]['id'], $fechaDemo, '11:00', '890201', 'Asignada', 'DOLOR ABDOMINAL');
$cita($paciente[0]['id'], $fechaDemo, '11:30', '890301', 'Asignada', 'LECTURA DE ELECTROCARDIOGRAMA');
$cita($paciente[3]['id'], $fechaDemo, '10:30', '890203', 'Asignada', 'SENSIBILIDAD DENTAL Y REVISIÓN');   // odontóloga
$cita($paciente[5]['id'], $fechaDemo, '11:00', '997310', 'Asignada', 'CONTROL DE PLACA (SEGUIMIENTO)');   // odontóloga
paso("Agenda del $fechaDemo: médico 10:00, 10:30, 11:00 y 11:30; odontóloga 10:30 y 11:00 (todas por pagar); horas libres para agendar en vivo");

$pdo->exec("TRUNCATE TABLE login_intentos");
echo "\nListo. Usuarios (contraseña Demo2026*): demo.recepcion (asistente), demo.medico (médico), demo.odontologa (odontóloga), demo.admin (dueño)\n";
