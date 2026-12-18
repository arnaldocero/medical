<?php
/**
 * PDF sencillo para adjuntar en correos (hoja carta, letra Helvetica, medidas en puntos desde arriba a la izquierda).
 * No usa librerías externas. Los impresos de pantalla siguen usando el PDF del navegador.
 */
class PdfSimple
{
    public const ANCHO = 612;
    public const ALTO = 792;

    private array $paginas = [];
    private ?array $imagen = null;

    // Ancho de los caracteres 32 a 126 de Helvetica y Helvetica-Bold, en milésimas
    private const ANCHOS = [
        'F1' => '278 278 355 556 556 889 667 191 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 278 278 584 584 584 556 1015 667 667 722 722 667 611 778 722 278 500 667 556 833 722 778 667 778 722 667 611 722 667 944 667 667 611 278 278 278 469 556 333 556 556 500 556 556 278 556 556 222 222 500 222 833 556 556 556 556 333 500 278 556 500 722 500 500 500 334 260 334 584',
        'F2' => '278 333 474 556 556 889 722 238 333 333 389 584 278 333 278 278 556 556 556 556 556 556 556 556 556 556 333 333 584 584 584 611 975 722 722 722 722 667 611 778 722 278 556 722 611 833 722 778 667 778 722 667 611 722 667 944 667 667 611 333 278 333 584 556 333 556 611 556 611 556 333 611 611 278 278 556 278 889 611 611 611 611 389 556 333 611 556 778 556 556 500 389 280 389 584',
    ];

    public function __construct()
    {
        $this->nuevaPagina();
    }

    public function nuevaPagina(): void
    {
        $this->paginas[] = '';
    }

    private static function ansi(string $t): string
    {
        $anterior = mb_substitute_character();
        mb_substitute_character(0x3F);
        $r = mb_convert_encoding(preg_replace('/\s+/u', ' ', $t) ?? '', 'Windows-1252', 'UTF-8');
        mb_substitute_character($anterior);
        return $r;
    }

    public function anchoTexto(string $texto, float $tam, bool $negrita = false): float
    {
        static $tablas = [];
        $f = $negrita ? 'F2' : 'F1';
        $tablas[$f] ??= array_map('intval', explode(' ', self::ANCHOS[$f]));
        // Las letras con tilde miden lo mismo que sin ella
        $base = strtr(self::ansi($texto), mb_convert_encoding('áéíóúüñÁÉÍÓÚÜÑ', 'Windows-1252', 'UTF-8'), 'aeiouunAEIOUUN');
        $w = 0;
        foreach (str_split($base) as $c) {
            $w += $tablas[$f][ord($c) - 32] ?? 556;
        }
        return $w * $tam / 1000;
    }

    /** $alinear: 'I' desde $x, 'D' termina en $x, 'C' centrado en $x. $color: [r, g, b] de 0 a 1. */
    public function texto(float $x, float $y, string $texto, float $tam = 9, bool $negrita = false, string $alinear = 'I', array $color = [0, 0, 0]): void
    {
        if ($alinear !== 'I') {
            $x -= $this->anchoTexto($texto, $tam, $negrita) * ($alinear === 'D' ? 1 : 0.5);
        }
        $this->paginas[count($this->paginas) - 1] .= sprintf("BT %.3F %.3F %.3F rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $color[0], $color[1], $color[2],
            $negrita ? 'F2' : 'F1', $tam, $x, self::ALTO - $y, strtr(self::ansi($texto), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']));
    }

    /** Parte el texto en renglones que caben en $ancho. */
    public function renglones(string $texto, float $ancho, float $tam = 9, bool $negrita = false): array
    {
        $salida = [];
        $linea = '';
        foreach (preg_split('/\s+/u', trim($texto)) as $palabra) {
            while ($this->anchoTexto($palabra, $tam, $negrita) > $ancho) {   // sin espacios (CUFE, correos largos)
                $n = mb_strlen($palabra);
                while ($n > 1 && $this->anchoTexto(mb_substr($palabra, 0, $n), $tam, $negrita) > $ancho) {
                    $n--;
                }
                if ($linea !== '') {
                    $salida[] = $linea;
                    $linea = '';
                }
                $salida[] = mb_substr($palabra, 0, $n);
                $palabra = mb_substr($palabra, $n);
            }
            $prueba = $linea === '' ? $palabra : "$linea $palabra";
            if ($linea !== '' && $this->anchoTexto($prueba, $tam, $negrita) > $ancho) {
                $salida[] = $linea;
                $linea = $palabra;
            } else {
                $linea = $prueba;
            }
        }
        if ($linea !== '') {
            $salida[] = $linea;
        }
        return $salida;
    }

    /** Escribe varios renglones y devuelve la altura siguiente. */
    public function parrafo(float $x, float $y, float $ancho, string $texto, float $tam = 9, bool $negrita = false, array $color = [0, 0, 0]): float
    {
        foreach ($this->renglones($texto, $ancho, $tam, $negrita) as $r) {
            $this->texto($x, $y, $r, $tam, $negrita, 'I', $color);
            $y += $tam * 1.3;
        }
        return $y;
    }

    public function rectangulo(float $x, float $y, float $ancho, float $alto, array $color): void
    {
        $this->paginas[count($this->paginas) - 1] .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $color[0], $color[1], $color[2], $x, self::ALTO - $y - $alto, $ancho, $alto);
    }

    public function linea(float $x1, float $y1, float $x2, float $y2, array $color = [0.8, 0.8, 0.8], float $grosor = 0.6): void
    {
        $this->paginas[count($this->paginas) - 1] .= sprintf("%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $color[0], $color[1], $color[2], $grosor, $x1, self::ALTO - $y1, $x2, self::ALTO - $y2);
    }

    public function qr(float $x, float $y, float $lado, string $texto): void
    {
        require_once __DIR__ . '/qr.php';
        $m = qrMatriz($texto);
        $p = $lado / count($m);
        foreach ($m as $f => $fila) {
            for ($c = 0; $c < count($fila); $c++) {
                for ($n = 0; $c + $n < count($fila) && $fila[$c + $n]; $n++);
                if ($n) {
                    $this->rectangulo($x + $c * $p, $y + $f * $p, $n * $p, $p, [0, 0, 0]);
                    $c += $n;
                }
            }
        }
    }

    /** Logo (PNG o JPG) dentro de la caja indicada. Devuelve false si no se pudo usar. */
    public function logo(string $archivo, float $x, float $y, float $anchoMax, float $altoMax): bool
    {
        if (!function_exists('imagecreatefromstring') || !is_file($archivo) || !($img = @imagecreatefromstring((string) file_get_contents($archivo)))) {
            return false;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $r = min(1, 600 / $w, 300 / $h);
        $lienzo = imagecreatetruecolor(max(1, (int) ($w * $r)), max(1, (int) ($h * $r)));
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        imagecopyresampled($lienzo, $img, 0, 0, 0, 0, imagesx($lienzo), imagesy($lienzo), $w, $h);
        ob_start();
        imagejpeg($lienzo, null, 88);
        $this->imagen = [imagesx($lienzo), imagesy($lienzo), ob_get_clean()];
        $e = min($anchoMax / $w, $altoMax / $h);
        $this->paginas[count($this->paginas) - 1] .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Logo Do Q\n", $w * $e, $h * $e, $x, self::ALTO - $y - $h * $e);
        return true;
    }

    public function salida(string $titulo): string
    {
        $objetos = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objetos[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objetos[5] = '<< /Title (' . strtr(self::ansi($titulo), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ') /CreationDate (D:' . date('YmdHis') . ') >>';
        $recursos = '/Font << /F1 3 0 R /F2 4 0 R >>';
        $n = 6;
        if ($this->imagen) {
            [$w, $h, $jpg] = $this->imagen;
            $objetos[$n] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpg) . " >>\nstream\n$jpg\nendstream";
            $recursos .= " /XObject << /Logo $n 0 R >>";
            $n++;
        }
        $hojas = [];
        foreach ($this->paginas as $contenido) {
            $z = gzcompress($contenido, 9);
            $objetos[$n] = '<< /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n$z\nendstream";
            $objetos[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::ANCHO . ' ' . self::ALTO . "] /Resources << $recursos >> /Contents $n 0 R >>";
            $hojas[] = ($n + 1) . ' 0 R';
            $n += 2;
        }
        $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $hojas) . '] /Count ' . count($hojas) . ' >>';
        ksort($objetos);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $tabla = "0000000000 65535 f \n";
        foreach ($objetos as $i => $o) {
            $tabla .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "$i 0 obj\n$o\nendobj\n";
        }
        return $pdf . "xref\n0 $n\n$tabla" . "trailer\n<< /Size $n /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . strlen($pdf) . "\n%%EOF\n";
    }
}
