<?php
/**
 * Cargador mínimo de variables de entorno desde el archivo .env (sin Composer).
 *
 * Formato del .env:
 *   CLAVE=valor
 *   CLAVE="valor con espacios"
 *   CLAVE='valor literal con $ ! } etc.'
 *   # comentario
 *
 * Las variables definidas en el servidor (panel del hosting) tienen prioridad sobre el .env.
 */

if (!function_exists('cargarEnv')) {

    function cargarEnv($ruta) {
        if (!is_readable($ruta)) {
            return false;
        }

        foreach (file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
            $linea = trim($linea);
            if ($linea === '' || $linea[0] === '#' || strpos($linea, '=') === false) {
                continue;
            }

            list($clave, $valor) = explode('=', $linea, 2);
            $clave = trim($clave);
            $valor = trim($valor);

            // Quitar comillas envolventes (simples o dobles)
            $largo = strlen($valor);
            if ($largo >= 2 && ($valor[0] === '"' || $valor[0] === "'") && $valor[$largo - 1] === $valor[0]) {
                $valor = substr($valor, 1, -1);
            }

            // No sobrescribir variables ya definidas en el entorno del servidor
            if (getenv($clave) === false && !isset($_ENV[$clave])) {
                $_ENV[$clave] = $valor;
            }
        }
        return true;
    }

    /**
     * Lee una variable de entorno, con valor por defecto si no existe.
     */
    function env($clave, $porDefecto = null) {
        if (isset($_ENV[$clave])) {
            return $_ENV[$clave];
        }
        $valor = getenv($clave);
        return $valor === false ? $porDefecto : $valor;
    }

    /**
     * DSN de conexión a MySQL/MariaDB para cada puerto de DB_PORT, en orden.
     * DB_PORT es opcional; admite varios separados por coma (ej. "3307,3306") y se usa el primero que responda.
     */
    function dsnBaseDatos($conBase = true) {
        $puertos = array_values(array_filter(array_map('trim', explode(',', (string) env('DB_PORT', ''))), 'strlen')) ?: [''];
        return array_map(fn($p) => 'mysql:host=' . env('DB_HOST') . ($p !== '' ? ';port=' . intval($p) : '')
            . ($conBase ? ';dbname=' . env('DB_NAME') : '') . ';charset=' . env('DB_CHARSET', 'utf8mb4'), $puertos);
    }

    /**
     * Conexión PDO probando los puertos de DB_PORT en orden. El puerto que funcionó se recuerda en un archivo
     * temporal y se prueba primero la próxima vez (en Windows un puerto cerrado tarda ~2 s en responder).
     */
    function conexionBaseDatos($conBase = true, array $opciones = []) {
        $opciones += [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        $dsns = dsnBaseDatos($conBase);
        $cache = sys_get_temp_dir() . '/medical_db_puerto_' . md5(dirname(__DIR__) . env('DB_NAME'));
        $recordado = @file_get_contents($cache);
        if ($recordado !== false && count($dsns) > 1) {
            usort($dsns, fn($a, $b) => (strpos($b, $recordado) !== false) <=> (strpos($a, $recordado) !== false));
        }
        foreach ($dsns as $i => $dsn) {
            try {
                $pdo = new PDO($dsn, env('DB_USER'), env('DB_PASS', ''), $opciones);
                $GLOBALS['DB_PUERTO_ACTIVO'] = preg_match('/;port=(\d+)/', $dsn, $m) ? $m[1] : '';
                if (count($dsns) > 1 && $recordado !== ';port=' . $GLOBALS['DB_PUERTO_ACTIVO'] . ';') {
                    @file_put_contents($cache, ';port=' . $GLOBALS['DB_PUERTO_ACTIVO'] . ';');
                }
                return $pdo;
            } catch (PDOException $e) {
                if ($i === count($dsns) - 1) {
                    throw $e;
                }
            }
        }
    }

    // El .env vive en la raíz del proyecto (un nivel arriba de /config)
    cargarEnv(dirname(__DIR__) . '/.env');
}
