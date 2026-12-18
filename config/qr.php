<?php
/**
 * Código QR (ISO 18004), modo byte, corrección de errores M, versiones 1 a 20 (hasta 666 caracteres).
 * Devuelve la matriz de módulos: [fila][columna] => bool (true = negro).
 */
function qrMatriz(string $texto): array
{
    // Por versión: códigos de corrección por bloque y número de bloques (nivel M)
    $ecPorBloque = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26];
    $numBloques = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16];

    // ---------- Versión más pequeña donde cabe ----------
    for ($v = 1; $v <= 20; $v++) {
        $modulos = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $alin = intdiv($v, 7) + 2;
            $modulos -= (25 * $alin - 10) * $alin - 55;
            if ($v >= 7) {
                $modulos -= 36;
            }
        }
        $totalBytes = intdiv($modulos, 8);
        $datosBytes = $totalBytes - $ecPorBloque[$v] * $numBloques[$v];
        $bitsLargo = $v <= 9 ? 8 : 16;
        if (4 + $bitsLargo + 8 * strlen($texto) <= 8 * $datosBytes) {
            break;
        }
    }
    if ($v > 20) {
        throw new InvalidArgumentException('El texto es muy largo para el código QR.');
    }

    // ---------- Datos ----------
    $bits = '0100' . str_pad(decbin(strlen($texto)), $bitsLargo, '0', STR_PAD_LEFT);
    foreach (str_split($texto) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $bits .= str_repeat('0', min(4, 8 * $datosBytes - strlen($bits)));
    $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
    $datos = array_map('bindec', str_split($bits, 8));
    for ($relleno = 0xEC; count($datos) < $datosBytes; $relleno ^= 0xEC ^ 0x11) {
        $datos[] = $relleno;
    }

    // ---------- Reed-Solomon en GF(256) ----------
    $mult = function (int $x, int $y): int {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    };
    $ec = $ecPorBloque[$v];
    $divisor = array_fill(0, $ec - 1, 0);
    $divisor[] = 1;
    $raiz = 1;
    for ($i = 0; $i < $ec; $i++) {
        for ($j = 0; $j < $ec; $j++) {
            $divisor[$j] = $mult($divisor[$j], $raiz) ^ ($divisor[$j + 1] ?? 0);
        }
        $raiz = $mult($raiz, 2);
    }
    $n = $numBloques[$v];
    $cortos = $n - $totalBytes % $n;
    $largoCorto = intdiv($totalBytes, $n);
    $bloques = [];
    for ($i = 0, $k = 0; $i < $n; $i++) {
        $d = array_slice($datos, $k, $largoCorto - $ec + ($i < $cortos ? 0 : 1));
        $k += count($d);
        $resto = array_fill(0, $ec, 0);
        foreach ($d as $b) {
            $factor = $b ^ array_shift($resto);
            $resto[] = 0;
            foreach ($divisor as $j => $coef) {
                $resto[$j] ^= $mult($coef, $factor);
            }
        }
        $bloques[] = [$d, $resto];
    }
    $flujo = [];
    foreach ([0, 1] as $parte) {
        $max = max(array_map(fn($b) => count($b[$parte]), $bloques));
        for ($i = 0; $i < $max; $i++) {
            foreach ($bloques as $b) {
                if (isset($b[$parte][$i])) {
                    $flujo[] = $b[$parte][$i];
                }
            }
        }
    }

    // ---------- Figuras fijas ----------
    $tam = 17 + 4 * $v;
    $m = array_fill(0, $tam, array_fill(0, $tam, false));
    $fijo = $m;
    $pon = function (int $x, int $y, bool $negro) use (&$m, &$fijo) {
        $m[$y][$x] = $negro;
        $fijo[$y][$x] = true;
    };
    for ($i = 0; $i < $tam; $i++) {
        $pon(6, $i, $i % 2 === 0);
        $pon($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$tam - 4, 3], [3, $tam - 4]] as [$cx, $cy]) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $dist = max(abs($dx), abs($dy));
                if ($cx + $dx >= 0 && $cx + $dx < $tam && $cy + $dy >= 0 && $cy + $dy < $tam) {
                    $pon($cx + $dx, $cy + $dy, $dist !== 2 && $dist !== 4);
                }
            }
        }
    }
    if ($v > 1) {
        $cuantos = intdiv($v, 7) + 2;
        $paso = intdiv($v * 4 + $cuantos * 2 + 1, $cuantos * 2 - 2) * 2;
        $pos = [6];
        for ($i = 0, $p = $tam - 7; $i < $cuantos - 1; $i++, $p -= $paso) {
            array_splice($pos, 1, 0, [$p]);
        }
        foreach ($pos as $i => $cx) {
            foreach ($pos as $j => $cy) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $cuantos - 1) || ($i === $cuantos - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $pon($cx + $dx, $cy + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
    }
    $formato = function (int $mascara) use ($pon, $tam) {
        $resto = $mascara;   // nivel M = 00
        for ($i = 0; $i < 10; $i++) {
            $resto = ($resto << 1) ^ (($resto >> 9) * 0x537);
        }
        $b = ($mascara << 10 | $resto) ^ 0x5412;
        $bit = fn($i) => (bool) (($b >> $i) & 1);
        for ($i = 0; $i <= 5; $i++) {
            $pon(8, $i, $bit($i));
        }
        $pon(8, 7, $bit(6));
        $pon(8, 8, $bit(7));
        $pon(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $pon(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $pon($tam - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $pon(8, $tam - 15 + $i, $bit($i));
        }
        $pon(8, $tam - 8, true);
    };
    $formato(0);
    if ($v >= 7) {
        $resto = $v;
        for ($i = 0; $i < 12; $i++) {
            $resto = ($resto << 1) ^ (($resto >> 11) * 0x1F25);
        }
        $b = $v << 12 | $resto;
        for ($i = 0; $i < 18; $i++) {
            $negro = (bool) (($b >> $i) & 1);
            $pon($tam - 11 + $i % 3, intdiv($i, 3), $negro);
            $pon(intdiv($i, 3), $tam - 11 + $i % 3, $negro);
        }
    }

    // ---------- Datos en zigzag ----------
    $i = 0;
    $total = count($flujo) * 8;
    for ($der = $tam - 1; $der >= 1; $der -= 2) {
        if ($der === 6) {
            $der = 5;
        }
        for ($vert = 0; $vert < $tam; $vert++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $der - $j;
                $y = (($der + 1) & 2) === 0 ? $tam - 1 - $vert : $vert;
                if (!$fijo[$y][$x] && $i < $total) {
                    $m[$y][$x] = (bool) (($flujo[$i >> 3] >> (7 - ($i & 7))) & 1);
                    $i++;
                }
            }
        }
    }

    // ---------- Máscara con menor penalización ----------
    $mascaras = [
        fn($x, $y) => ($x + $y) % 2, fn($x, $y) => $y % 2, fn($x, $y) => $x % 3, fn($x, $y) => ($x + $y) % 3,
        fn($x, $y) => (intdiv($x, 3) + intdiv($y, 2)) % 2, fn($x, $y) => $x * $y % 2 + $x * $y % 3,
        fn($x, $y) => ($x * $y % 2 + $x * $y % 3) % 2, fn($x, $y) => (($x + $y) % 2 + $x * $y % 3) % 2,
    ];
    $mejor = null;
    $base = $m;
    foreach ($mascaras as $k => $f) {
        $m = $base;
        for ($y = 0; $y < $tam; $y++) {
            for ($x = 0; $x < $tam; $x++) {
                if (!$fijo[$y][$x] && $f($x, $y) === 0) {
                    $m[$y][$x] = !$m[$y][$x];
                }
            }
        }
        $formato($k);
        $puntos = qrPenalizacion($m, $tam);
        if ($mejor === null || $puntos < $mejor[0]) {
            $mejor = [$puntos, $m];
        }
    }
    return $mejor[1];
}

function qrPenalizacion(array $m, int $tam): int
{
    $puntos = $negros = 0;
    $lineas = [];
    for ($i = 0; $i < $tam; $i++) {
        $fila = implode('', array_map(fn($b) => $b ? '1' : '0', $m[$i]));
        $lineas[] = $fila;
        $lineas[] = implode('', array_map(fn($b) => $b ? '1' : '0', array_column($m, $i)));
        $negros += substr_count($fila, '1');
    }
    foreach ($lineas as $l) {
        preg_match_all('/0{5,}|1{5,}/', $l, $r);
        foreach ($r[0] as $tramo) {
            $puntos += strlen($tramo) - 2;
        }
        $puntos += 40 * (preg_match_all('/(?=10111010000)/', $l) + preg_match_all('/(?=00001011101)/', $l));
    }
    for ($y = 0; $y < $tam - 1; $y++) {
        for ($x = 0; $x < $tam - 1; $x++) {
            if ($m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) {
                $puntos += 3;
            }
        }
    }
    return $puntos + 10 * (int) floor(abs($negros * 20 - $tam * $tam * 10) / ($tam * $tam));
}
