<?php
session_start();
require_once '../config/db.php';
require_once '../config/security.php';
require_once '../config/roles.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // Obtenemos el ID del usuario si viene en la petición (Modo Edición)
        $idUsuario = !empty($_POST['idUsuario']) ? $_POST['idUsuario'] : null;

        // --- PROTECCIÓN SEGÚN ACCIÓN DE USUARIO ---
        if ($idUsuario) {
            requerirPermisoAJAX(permisosUsuarios('editar'));
        } else {
            requerirPermisoAJAX(permisosUsuarios('crear'));
        }

        // --- SOLO PERSONAL DEL SISTEMA: médicos y pacientes se gestionan en sus propios módulos ---
        if (!esRolPersonal($_POST['rol_id'] ?? 0)) {
            echo json_encode(['status' => 'error', 'message' => 'Rol no permitido. Los médicos y pacientes se registran en Gestión Médicos y Gestión Pacientes.']);
            exit();
        }

        // --- El rol debe ser base o de esta clínica (no de otra) ---
        if (!rolDeClinica($pdo, $_POST['rol_id'])) {
            echo json_encode(['status' => 'error', 'message' => 'El rol seleccionado no existe.']);
            exit();
        }

        // --- Solo el Administrador puede asignar el rol Admin ---
        if (!puedeTocarRol($_POST['rol_id'])) {
            echo json_encode(['status' => 'error', 'message' => 'Solo el Administrador puede asignar el rol Admin.']);
            exit();
        }

        // Los usuarios nuevos quedan asignados a la sede de trabajo actual
        $sedeNuevo = $idUsuario ? null : sedeParaRegistrarAJAX();

        if ($idUsuario) {
            // El usuario a editar debe ser de la misma clínica y del personal del sistema
            $stmtActual = $pdo->prepare("SELECT rol_id FROM usuarios_clinicas WHERE id = ? AND clinica_id = ?");
            $stmtActual->execute([$idUsuario, $_SESSION['clinica']]);
            $rolActual = $stmtActual->fetchColumn();

            if ($rolActual === false || !esRolPersonal($rolActual) || !puedeTocarRol($rolActual) || !usuarioEnSedesVisibles($pdo, $idUsuario)) {
                echo json_encode(['status' => 'error', 'message' => 'Este usuario no se puede editar desde Gestión Usuarios.']);
                exit();
            }
            // El asistente de un médico tiene permisos fijos: otro rol no le daría más acceso y confundiría
            $stmtAsi = $pdo->prepare('SELECT medico_asistido_id FROM usuarios_clinicas WHERE id = ?');
            $stmtAsi->execute([$idUsuario]);
            if ($stmtAsi->fetchColumn() && intval($_POST['rol_id']) !== intval($rolActual)) {
                echo json_encode(['status' => 'error', 'message' => 'Es el asistente de un médico y su rol no se cambia. Desactívelo y cree un usuario nuevo con el otro rol.']);
                exit();
            }
        }

        $antesAud = $idUsuario ? filaAuditoria($pdo, 'SELECT u.nombre, u.usuario, u.email, u.rol_id, u.estado, p.tipo_documento, p.documento_identidad, p.telefono, p.direccion, p.cargo FROM usuarios_clinicas u LEFT JOIN perfiles_usuarios p ON p.usuario_id = u.id WHERE u.id = ?', [$idUsuario]) : null;

        // Usuario, correo y documento no se pueden repetir. Al editar solo se revisa lo que cambió,
        // para no impedir otros cambios en cuentas que ya estaban repetidas.
        foreach (['nombre', 'usuario', 'email', 'documento'] as $campo) {
            $_POST[$campo] = trim($_POST[$campo] ?? '');
        }
        $cambio = fn($campo, $columna) => !$antesAud || strcasecmp($_POST[$campo], trim((string) $antesAud[$columna])) !== 0;
        if ($_POST['nombre'] === '' || $_POST['usuario'] === '') {
            throw new Exception('Complete el nombre y el usuario.');
        }
        if (!$idUsuario && ($_POST['password'] ?? '') === '') {
            throw new Exception('Escriba la contraseña del usuario.');
        }
        if ($cambio('email', 'email') && !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Escriba un correo válido.');
        }
        // El inicio de sesión acepta usuario o correo, en todas las clínicas (los pacientes no inician sesión)
        $stmtRep = $pdo->prepare('SELECT clinica_id, estado FROM usuarios_clinicas WHERE (usuario = ? OR email = ?) AND id <> ? AND rol_id NOT IN (' . listaSqlRoles(ROLES_PACIENTES) . ') ORDER BY estado DESC LIMIT 1');
        $stmtDoc = $pdo->prepare('SELECT u.clinica_id, u.estado FROM perfiles_usuarios p INNER JOIN usuarios_clinicas u ON u.id = p.usuario_id WHERE p.documento_identidad = ? AND u.id <> ? LIMIT 1');
        foreach (['usuario' => ['usuario', 'El nombre de usuario'], 'email' => ['email', 'El correo'], 'documento' => ['documento_identidad', 'El documento']] as $campo => [$columna, $titulo]) {
            $valor = $_POST[$campo];
            if ($valor === '' || !$cambio($campo, $columna)) {
                continue;
            }
            $stmtX = $campo === 'documento' ? $stmtDoc : $stmtRep;
            $stmtX->execute($campo === 'documento' ? [$valor, intval($idUsuario)] : [$valor, $valor, intval($idUsuario)]);
            if ($rep = $stmtX->fetch(PDO::FETCH_ASSOC)) {
                $deQuien = intval($rep['clinica_id']) === intval($_SESSION['clinica']) && !intval($rep['estado']) ? 'lo tiene un usuario desactivado de su clínica. Reactívelo con el botón Inactivos o escriba otro.' : 'ya está en uso. Escriba otro.';
                throw new Exception("$titulo \"$valor\" $deQuien");
            }
        }

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->beginTransaction();

        // Tratamiento de valores opcionales para evitar cadenas vacías o nulas
        $cargo = !empty($_POST['cargo']) ? $_POST['cargo'] : null;
        $fecha_nacimiento = !empty($_POST['fecha_nacimiento']) ? $_POST['fecha_nacimiento'] : null;
        $genero = !empty($_POST['genero']) ? $_POST['genero'] : null;
        $tipo_doc = !empty($_POST['tipo_doc']) ? $_POST['tipo_doc'] : null;
        $documento = !empty($_POST['documento']) ? $_POST['documento'] : null;
        $telefono = !empty($_POST['telefono']) ? $_POST['telefono'] : null;
        $direccion = !empty($_POST['direccion']) ? $_POST['direccion'] : null;

        if ($idUsuario) {
            // --- MODO EDICIÓN (UPDATE) ---

            // 1. Actualizar datos esenciales de autenticación
            $sql1 = "UPDATE usuarios_clinicas SET rol_id = ?, nombre = ?, usuario = ?, email = ? WHERE id = ? AND clinica_id = ?";
            $stmt1 = $pdo->prepare($sql1);
            $stmt1->execute([$_POST['rol_id'], $_POST['nombre'], $_POST['usuario'], $_POST['email'], $idUsuario, $_SESSION['clinica']]);

            // 2. Password opcional (solo se actualiza si el usuario la escribió)
            if (!empty($_POST['password'])) {
                $passHash = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $sqlPass = "UPDATE usuarios_clinicas SET password = ? WHERE id = ? AND clinica_id = ?";
                $pdo->prepare($sqlPass)->execute([$passHash, $idUsuario, $_SESSION['clinica']]);
            }

            // 3. Actualización robusta del Perfil (¡Aquí estaba la falla!)
            // Verificamos si ya existe una fila en 'perfiles_usuarios' para este ID
            $checkPerfil = $pdo->prepare("SELECT COUNT(*) FROM perfiles_usuarios WHERE usuario_id = ?");
            $checkPerfil->execute([$idUsuario]);
            $perfilExiste = $checkPerfil->fetchColumn() > 0;

            if ($perfilExiste) {
                // Si existe, actualizamos los datos existentes
                $sql2 = "UPDATE perfiles_usuarios 
                         SET tipo_documento = ?, documento_identidad = ?, telefono = ?, direccion = ?, cargo = ?, fecha_nacimiento = ?, genero = ? 
                         WHERE usuario_id = ?";
                $stmt2 = $pdo->prepare($sql2);
                $stmt2->execute([$tipo_doc, $documento, $telefono, $direccion, $cargo, $fecha_nacimiento, $genero, $idUsuario]);
            } else {
                // Si por alguna razón la fila no existía en la base de datos, la creamos
                $sql2 = "INSERT INTO perfiles_usuarios (usuario_id, tipo_documento, documento_identidad, telefono, direccion, cargo, fecha_nacimiento, genero) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt2 = $pdo->prepare($sql2);
                $stmt2->execute([$idUsuario, $tipo_doc, $documento, $telefono, $direccion, $cargo, $fecha_nacimiento, $genero]);
            }

            $mensaje = 'Registro modificado exitosamente';

        } else {
            // --- MODO NUEVO (INSERT) ---
            $cupo = cupoClinica($pdo, 'usuarios', true);
            if (cupoLleno($cupo)) {
                $pdo->rollBack();
                echo json_encode(['status' => 'error', 'message' => mensajeCupoLleno($cupo, 'usuarios')]);
                exit();
            }
            $passHash = password_hash($_POST['password'], PASSWORD_DEFAULT);

            $sql1 = "INSERT INTO usuarios_clinicas (clinica_id, rol_id, nombre, usuario, email, password, estado, fecha_creacion) 
                     VALUES (?, ?, ?, ?, ?, ?, 1, NOW())";
            $stmt1 = $pdo->prepare($sql1);
            $stmt1->execute([$_SESSION['clinica'], $_POST['rol_id'], $_POST['nombre'], $_POST['usuario'], $_POST['email'], $passHash]);

            $idUsuarioCreado = $pdo->lastInsertId();
            asignarUsuarioASede($pdo, $idUsuarioCreado, $sedeNuevo);

            // Insertar datos del perfil
            $sql2 = "INSERT INTO perfiles_usuarios (usuario_id, tipo_documento, documento_identidad, telefono, direccion, cargo, fecha_nacimiento, genero) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt2 = $pdo->prepare($sql2);
            $stmt2->execute([$idUsuarioCreado, $tipo_doc, $documento, $telefono, $direccion, $cargo, $fecha_nacimiento, $genero]);

            $mensaje = 'Registro guardado exitosamente';
        }

        $pdo->commit();
        if ($idUsuario && !empty($_POST['password'])) {
            conservarSesionPropia(intval($idUsuario), $passHash);
        }
        $idAud = $idUsuario ?: $idUsuarioCreado;
        $despuesAud = filaAuditoria($pdo, 'SELECT u.nombre, u.usuario, u.email, u.rol_id, u.estado, p.tipo_documento, p.documento_identidad, p.telefono, p.direccion, p.cargo FROM usuarios_clinicas u LEFT JOIN perfiles_usuarios p ON p.usuario_id = u.id WHERE u.id = ?', [$idAud]);
        if (!empty($_POST['password'])) { $despuesAud['cambio_de_contrasena'] = 'sí'; }
        auditar($pdo, 'usuario', $idUsuario ? 'editar' : 'crear', $idAud, ($idUsuario ? 'Editó' : 'Creó') . " el usuario '{$despuesAud['usuario']}' ({$despuesAud['nombre']})", $antesAud, $despuesAud);
        echo json_encode(['status' => 'success', 'message' => $mensaje]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['status' => 'error', 'message' => mensajeErrorInterno($e)]);
    }
}