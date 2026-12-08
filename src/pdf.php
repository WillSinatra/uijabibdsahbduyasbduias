<?php
// Generador de PDF mínimo, sin dependencias: Helvetica, tablas con salto de página, logo JPG/PNG.
// Medidas en milímetros con origen arriba a la izquierda (como en pantalla).

class Pdf {
    public float $w; public float $h;
    public float $lm = 15, $rm = 15, $tm = 14, $bm = 16;
    public float $x = 0, $y = 0;
    public $header = null; public $footer = null;   // callables (Pdf $pdf)
    public int $page = 0;
    private float $k;
    private array $pages = [];
    private array $images = [];
    private string $font = 'F1'; private float $size = 10;
    private string $textColor = '0 0 0';

    // Anchos de Helvetica (1/1000 em) para WinAnsi 32..255.
    private const W = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
        1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
        333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,350,
        556,350,222,556,333,1000,556,556,333,1000,667,333,1000,350,611,350,350,222,222,333,333,350,556,1000,333,1000,500,333,944,350,500,667,
        278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,
        667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,
        556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500];

    public function __construct(string $orient = 'P') {
        $this->k = 72 / 25.4;
        [$this->w, $this->h] = $orient === 'L' ? [297, 210] : [210, 297];
    }
    public function contentWidth(): float { return $this->w - $this->lm - $this->rm; }
    public function bottom(): float { return $this->h - $this->bm; }

    public function addPage(): void {
        if ($this->page > 0 && $this->footer) ($this->footer)($this);
        $this->pages[] = ''; $this->page = count($this->pages);
        $this->x = $this->lm; $this->y = $this->tm;
        if ($this->header) ($this->header)($this);
    }
    // Salta de página si no entran $alto milímetros más. Devuelve true si saltó.
    public function ensure(float $alto): bool {
        if ($this->y + $alto <= $this->bottom()) return false;
        $this->addPage(); return true;
    }

    /* ---------- Texto ---------- */
    public static function enc($s): string {
        $s = strtr((string) $s, ['∴' => '.·.', '…' => '...', '→' => '->', '✓' => 'v', "\t" => ' ']);
        $s = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}]/u', '', $s) ?? '';
        // Lo que no existe en WinAnsi (Helvetica estándar): letras latinas sin su marca (Ł → L, ő → o); emoji y símbolos se omiten.
        $s = preg_replace_callback('/[^\x{0000}-\x{00FF}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2020}-\x{2022}\x{2026}\x{2030}\x{2039}\x{203A}\x{20AC}\x{2122}]/u', function ($m) {
            static $map = ['Ł' => 'L', 'ł' => 'l', 'Đ' => 'D', 'đ' => 'd'];
            if (isset($map[$m[0]])) return $map[$m[0]];
            $t = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $m[0]) : '';
            return preg_replace('/[^A-Za-z0-9]/', '', $t);
        }, $s) ?? $s;
        return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }
    public function setFont(float $size, bool $bold = false): void { $this->size = $size; $this->font = $bold ? 'F2' : 'F1'; }
    public function setTextColor(int $r, int $g = -1, int $b = -1): void {
        if ($g < 0) { $g = $r; $b = $r; }
        $this->textColor = sprintf('%.3F %.3F %.3F', $r / 255, $g / 255, $b / 255);
    }
    // Ancho en mm de un texto ya codificado en WinAnsi.
    public function width(string $enc): float {
        $u = 0; $n = strlen($enc);
        for ($i = 0; $i < $n; $i++) { $c = ord($enc[$i]); $u += $c >= 32 ? self::W[$c - 32] : 0; }
        if ($this->font === 'F2') $u *= 1.07; // Helvetica-Bold es un poco más ancha
        return $u * $this->size / 1000 / $this->k;
    }
    public function textWidth(string $utf8): float { return $this->width(self::enc($utf8)); }
    private function esc(string $s): string { return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', '\\r'], $s); }
    private function out(string $s): void { $this->pages[$this->page - 1] .= $s . "\n"; }

    // Texto en una línea con el renglón de base en $y.
    public function text(float $x, float $y, string $utf8): void {
        $this->out(sprintf('BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $this->textColor, $this->font, $this->size, $x * $this->k, ($this->h - $y) * $this->k, $this->esc(self::enc($utf8))));
    }
    // Celda de una línea: el texto se recorta con «…» si no entra. $align: L, C o R.
    public function cell(float $w, float $h, string $utf8, string $align = 'L', bool $fill = false, bool $border = false, float $pad = 1.5): void {
        if ($fill || $border) $this->rect($this->x, $this->y, $w, $h, $fill, $border);
        $enc = self::enc($utf8);
        $max = $w - 2 * $pad;
        if ($this->width($enc) > $max) { while ($enc !== '' && $this->width($enc . '...') > $max) $enc = substr($enc, 0, -1); $enc .= '...'; }
        $tw = $this->width($enc);
        $tx = $align === 'R' ? $this->x + $w - $pad - $tw : ($align === 'C' ? $this->x + ($w - $tw) / 2 : $this->x + $pad);
        $ty = $this->y + $h / 2 + 0.3 * $this->size / $this->k;
        if ($enc !== '') $this->out(sprintf('BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $this->textColor, $this->font, $this->size, $tx * $this->k, ($this->h - $ty) * $this->k, $this->esc($enc)));
        $this->x += $w;
    }
    // Parte un texto en renglones que entran en $w mm (con el tamaño actual).
    public function wrap(string $utf8, float $w): array {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', self::enc($utf8)) as $par) {
            $words = preg_split('/ +/', trim($par)); $line = '';
            foreach ($words as $word) {
                $try = $line === '' ? $word : "$line $word";
                if ($this->width($try) <= $w) { $line = $try; continue; }
                if ($line !== '') $out[] = $line;
                // Palabra más ancha que la celda: se corta.
                while ($this->width($word) > $w && strlen($word) > 1) {
                    $cut = strlen($word); while ($cut > 1 && $this->width(substr($word, 0, $cut)) > $w) $cut--;
                    $out[] = substr($word, 0, $cut); $word = substr($word, $cut);
                }
                $line = $word;
            }
            $out[] = $line;
        }
        return $out; // ya codificados en WinAnsi
    }
    // Bloque de texto con salto de renglón y de página.
    public function para(string $utf8, float $lh = 0, string $align = 'L', ?float $w = null): void {
        $w ??= $this->contentWidth(); $lh = $lh ?: $this->size / $this->k * 1.35;
        foreach ($this->wrap($utf8, $w) as $ln) {
            $this->ensure($lh);
            $tw = $this->width($ln);
            $tx = $align === 'R' ? $this->lm + $w - $tw : ($align === 'C' ? $this->lm + ($w - $tw) / 2 : $this->lm);
            $this->out(sprintf('BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $this->textColor, $this->font, $this->size, $tx * $this->k, ($this->h - ($this->y + $lh * .75)) * $this->k, $this->esc($ln)));
            $this->y += $lh;
        }
        $this->x = $this->lm;
    }
    // Renglones ya partidos dentro de una caja (sin salto de página).
    public function lines(float $x, float $y, float $w, array $encLines, float $lh, string $align = 'L', float $pad = 1.5): void {
        foreach ($encLines as $i => $ln) {
            if ($ln === '') continue;
            $tw = $this->width($ln);
            $tx = $align === 'R' ? $x + $w - $pad - $tw : ($align === 'C' ? $x + ($w - $tw) / 2 : $x + $pad);
            $this->out(sprintf('BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $this->textColor, $this->font, $this->size, $tx * $this->k, ($this->h - ($y + $lh * ($i + .75))) * $this->k, $this->esc($ln)));
        }
    }

    /* ---------- Dibujo ---------- */
    public function rect(float $x, float $y, float $w, float $h, bool $fill = true, bool $border = false, array $fillRgb = [243, 244, 246], array $lineRgb = [209, 213, 219]): void {
        $op = $fill && $border ? 'B' : ($fill ? 'f' : 'S');
        $this->out(sprintf('q %.3F %.3F %.3F rg %.3F %.3F %.3F RG 0.2 w %.2F %.2F %.2F %.2F re %s Q', $fillRgb[0] / 255, $fillRgb[1] / 255, $fillRgb[2] / 255,
            $lineRgb[0] / 255, $lineRgb[1] / 255, $lineRgb[2] / 255, $x * $this->k, ($this->h - $y) * $this->k, $w * $this->k, -$h * $this->k, $op));
    }
    public function line(float $x1, float $y1, float $x2, float $y2, array $rgb = [209, 213, 219], float $width = 0.2): void {
        $this->out(sprintf('q %.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S Q', $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255, $width, $x1 * $this->k, ($this->h - $y1) * $this->k, $x2 * $this->k, ($this->h - $y2) * $this->k));
    }

    /* ---------- Imágenes (JPEG y PNG de 8 bits, con o sin transparencia) ---------- */
    // Dibuja la imagen con alto $h (mm) y devuelve el ancho usado, o 0 si no se pudo leer.
    public function image(string $file, float $x, float $y, float $h): float {
        if (!is_file($file)) return 0;
        if (!isset($this->images[$file])) {
            $info = null;
            try { $info = $this->parseImage($file); } catch (Throwable $e) { $info = null; }
            if (!$info) return 0;
            $info['n'] = count($this->images) + 1;
            $this->images[$file] = $info;
        }
        $im = $this->images[$file];
        $w = $h * $im['w'] / $im['h'];
        $this->out(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /I%d Do Q', $w * $this->k, $h * $this->k, $x * $this->k, ($this->h - $y - $h) * $this->k, $im['n']));
        return $w;
    }
    private function parseImage(string $file): ?array {
        $d = file_get_contents($file);
        if (str_starts_with($d, "\xFF\xD8")) {
            $s = @getimagesize($file); if (!$s) return null;
            $cs = ($s['channels'] ?? 3) == 4 ? 'DeviceCMYK' : (($s['channels'] ?? 3) == 1 ? 'DeviceGray' : 'DeviceRGB');
            return ['w' => $s[0], 'h' => $s[1], 'cs' => "/$cs", 'bpc' => 8, 'filter' => 'DCTDecode', 'data' => $d];
        }
        if (str_starts_with($d, "\x89PNG\r\n\x1a\n")) return $this->parsePng($d);
        return null;
    }
    private function parsePng(string $d): ?array {
        $p = 8; $idat = ''; $pal = ''; $w = $h = $bpc = $ct = $il = 0;
        while ($p + 8 <= strlen($d)) {
            $len = unpack('N', substr($d, $p, 4))[1]; $type = substr($d, $p + 4, 4); $chunk = substr($d, $p + 8, $len); $p += 12 + $len;
            if ($type === 'IHDR') { $w = unpack('N', substr($chunk, 0, 4))[1]; $h = unpack('N', substr($chunk, 4, 4))[1]; $bpc = ord($chunk[8]); $ct = ord($chunk[9]); $il = ord($chunk[12]); }
            elseif ($type === 'PLTE') $pal = $chunk;
            elseif ($type === 'IDAT') $idat .= $chunk;
            elseif ($type === 'IEND') break;
        }
        if (!$w || !$h || $bpc > 8 || $il) return null;
        $colors = [0 => 1, 2 => 3, 3 => 1, 4 => 1, 6 => 3][$ct] ?? 0; if (!$colors) return null;
        $cs = $ct === 3 ? '[/Indexed /DeviceRGB ' . (strlen($pal) / 3 - 1) . ' <' . bin2hex($pal) . '>]' : ($colors === 1 ? '/DeviceGray' : '/DeviceRGB');
        if ($ct < 4) return ['w' => $w, 'h' => $h, 'cs' => $cs, 'bpc' => $bpc, 'filter' => 'FlateDecode', 'data' => $idat,
            'parms' => "/DecodeParms << /Predictor 15 /Colors $colors /BitsPerComponent $bpc /Columns $w >>"];
        // Con transparencia: se separa el canal alfa (requiere deshacer los filtros de cada renglón).
        if ($bpc !== 8 || $w * $h > 2000000) return null;
        $raw = @gzuncompress($idat); if ($raw === false) return null;
        $bpp = $colors + 1; $stride = $w * $bpp; $prev = array_fill(0, $stride, 0); $pos = 0; $col = ''; $alpha = '';
        for ($y = 0; $y < $h; $y++) {
            $f = ord($raw[$pos]); $cur = array_values(unpack('C*', substr($raw, $pos + 1, $stride))); $pos += $stride + 1;
            for ($i = 0; $i < $stride; $i++) {
                $a = $i >= $bpp ? $cur[$i - $bpp] : 0; $b = $prev[$i]; $c = $i >= $bpp ? $prev[$i - $bpp] : 0;
                switch ($f) {
                    case 1: $cur[$i] = ($cur[$i] + $a) & 255; break;
                    case 2: $cur[$i] = ($cur[$i] + $b) & 255; break;
                    case 3: $cur[$i] = ($cur[$i] + (($a + $b) >> 1)) & 255; break;
                    case 4: $pp = $a + $b - $c; $pa = abs($pp - $a); $pb = abs($pp - $b); $pc = abs($pp - $c);
                        $cur[$i] = ($cur[$i] + ($pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c))) & 255; break;
                }
            }
            $prev = $cur;
            for ($i = 0; $i < $stride; $i += $bpp) { $col .= pack('C*', ...array_slice($cur, $i, $colors)); $alpha .= chr($cur[$i + $colors]); }
        }
        return ['w' => $w, 'h' => $h, 'cs' => $cs, 'bpc' => 8, 'filter' => 'FlateDecode', 'data' => gzcompress($col), 'smask' => gzcompress($alpha)];
    }

    /* ---------- Salida ---------- */
    public function output(): string {
        if (!$this->pages) $this->addPage();
        if ($this->footer) ($this->footer)($this);
        $objs = []; // número => contenido
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $n = 5; $xobj = '';
        foreach ($this->images as $im) {
            $smask = '';
            if (isset($im['smask'])) {
                $objs[$n] = "<< /Type /XObject /Subtype /Image /Width {$im['w']} /Height {$im['h']} /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen($im['smask']) . " >>\nstream\n{$im['smask']}\nendstream";
                $smask = " /SMask $n 0 R"; $n++;
            }
            $objs[$n] = "<< /Type /XObject /Subtype /Image /Width {$im['w']} /Height {$im['h']} /ColorSpace {$im['cs']} /BitsPerComponent {$im['bpc']} /Filter /{$im['filter']}"
                . (isset($im['parms']) ? ' ' . $im['parms'] : '') . "$smask /Length " . strlen($im['data']) . " >>\nstream\n{$im['data']}\nendstream";
            $xobj .= "/I{$im['n']} $n 0 R "; $n++;
        }
        $res = '<< /Font << /F1 3 0 R /F2 4 0 R >>' . ($xobj ? " /XObject << $xobj>>" : '') . ' >>';
        $kids = []; $total = count($this->pages);
        foreach ($this->pages as $c) {
            $z = gzcompress(str_replace('{nb}', (string) $total, $c));
            $objs[$n] = '<< /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n$z\nendstream";
            $objs[$n + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>', $this->w * $this->k, $this->h * $this->k, $res, $n);
            $kids[] = ($n + 1) . ' 0 R'; $n += 2;
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $total . ' >>';
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        foreach ($objs as $i => $o) { $off[$i] = strlen($out); $out .= "$i 0 obj\n$o\nendobj\n"; }
        $xref = strlen($out); $max = max(array_keys($objs));
        $out .= 'xref' . "\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) $out .= sprintf("%010d 00000 n \n", $off[$i] ?? 0);
        $info = '(' . $this->esc(self::enc(cfg('app_name'))) . ')';
        return $out . "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info << /Producer $info >> >>\nstartxref\n$xref\n%%EOF";
    }
}

/* ================= Informes con el encabezado de la Logia ================= */
function logia_titulo() {
    $l = row('SELECT * FROM logia WHERE id = 1') ?: [];
    $tr = trim((string) ($l['tratamiento'] ?? '')); $nom = trim((string) ($l['nombre'] ?? '')) ?: 'Loja';
    // «Resp.·. Logia» + «Logia Acacia» no debe repetir «Logia».
    if ($tr !== '' && preg_match('/(\S+)$/u', $tr, $m) && mb_stripos($nom, $m[1] . ' ') === 0) $nom = mb_substr($nom, mb_strlen($m[1]) + 1);
    return trim($tr . ' ' . $nom . (!empty($l['numero']) ? ' N.º ' . $l['numero'] : ''));
}
// Documento con encabezado (logo, Logia, título, subtítulo) y pie (texto configurable y páginas) en cada hoja.
function pdf_doc(string $titulo, string $sub = '', string $orient = 'P'): Pdf {
    $pdf = new Pdf($orient);
    $l = row('SELECT * FROM logia WHERE id = 1') ?: [];
    $logo = !empty($l['logo']) && preg_match('/\.(jpe?g|png)$/i', $l['logo']) ? logo_ruta($l['logo']) : '';
    $nombre = logia_titulo();
    $linea2 = implode(' · ', array_filter([!empty($l['oriente']) ? 'Oriente de ' . $l['oriente'] : '', $l['rito'] ?? '', $l['jurisdiccion'] ?? '']));
    $generado = 'Gerado em ' . date('d/m/Y H:i');
    $pie = trim((string) setting('pie_documentos', ''));
    $pdf->header = function (Pdf $p) use ($logo, $nombre, $linea2, $titulo, $sub, $generado) {
        $x = $p->lm; $y = $p->tm;
        $lw = $logo ? $p->image($logo, $x, $y, 14) : 0;
        $tx = $x + ($lw ? $lw + 4 : 0);
        $p->setTextColor(17); $p->setFont(11.5, true); $p->text($tx, $y + 5, $nombre);
        $p->setTextColor(107); $p->setFont(8.5);
        if ($linea2) $p->text($tx, $y + 9.5, $linea2);
        $p->text($p->w - $p->rm - $p->textWidth($generado), $y + 5, $generado);
        $y += 18;
        $p->setTextColor(17); $p->setFont(15, true); $p->text($p->lm, $y + 4, $titulo); $y += 6;
        if ($sub !== '') { $p->setTextColor(90); $p->setFont(9); foreach ($p->wrap($sub, $p->contentWidth()) as $ln) { $y += 4.3; $p->text($p->lm, $y, mb_convert_encoding($ln, 'UTF-8', 'Windows-1252')); } }
        $y += 3; $p->line($p->lm, $y, $p->w - $p->rm, $y, [17, 17, 17], 0.4);
        $p->y = $y + 4; $p->x = $p->lm;
        $p->setTextColor(17); $p->setFont(9);
    };
    $pdf->footer = function (Pdf $p) use ($pie) {
        $y = $p->h - $p->bm + 6;
        $p->line($p->lm, $y - 4, $p->w - $p->rm, $y - 4);
        $p->setTextColor(120); $p->setFont(7.5);
        if ($pie !== '') { $p->x = $p->lm; $p->y = $y - 3; $p->cell($p->contentWidth() - 30, 4, preg_replace('/\s+/', ' ', $pie), 'L', false, false, 0); }
        $t = 'Página ' . $p->page . ' de {nb}';
        $p->text($p->w - $p->rm - $p->textWidth('Página ' . $p->page . ' de 00'), $y, $t);
    };
    $pdf->addPage();
    return $pdf;
}
// Anchos proporcionales al contenido (con mínimo y máximo por columna).
function pdf_widths(Pdf $pdf, array $head, array $rows, ?float $total = null): array {
    $total ??= $pdf->contentWidth();
    $wt = [];
    foreach ($head as $i => $h) {
        $m = mb_strlen((string) $h) * 1.1; $sum = 0; $n = 0;
        foreach (array_slice($rows, 0, 200) as $r) { $l = mb_strlen((string) ($r[$i] ?? '')); $m = max($m, min($l, 60)); $sum += min($l, 60); $n++; }
        $avg = $n ? $sum / $n : $m;
        // Nunca más angosta que el título de la columna (así no se parte la palabra).
        $wt[$i] = max(6, mb_strlen((string) $h) * 1.15 + 2, min(55, ($m + 2 * $avg) / 3 + 2));
    }
    $s = array_sum($wt) ?: 1;
    return array_map(fn($x) => $x * $total / $s, $wt);
}
// Tabla con encabezado repetido en cada hoja y renglones que se parten si no entran.
// $align: índice => 'L'|'C'|'R'. Celdas con texto plano.
function pdf_table(Pdf $pdf, array $head, array $rows, ?array $widths = null, array $align = [], string $vacio = 'Sem registros.'): void {
    $widths ??= pdf_widths($pdf, $head, $rows);
    $fs = count($head) > 7 ? 7.5 : 8.5; $lh = $fs * 0.42; $pad = 1.4;
    $drawHead = function () use ($pdf, $head, $widths, $fs, $lh, $pad, $align) {
        $pdf->setFont($fs, true);
        $lines = []; $max = 1;
        foreach ($head as $i => $h) { $lines[$i] = $pdf->wrap((string) $h, $widths[$i] - 2 * $pad); $max = max($max, count($lines[$i])); }
        $hh = $max * $lh + 2 * $pad;
        $pdf->ensure($hh + 6);
        $x = $pdf->lm;
        $pdf->rect($x, $pdf->y, array_sum($widths), $hh, true, false, [31, 41, 55]);
        $pdf->setTextColor(255);
        foreach ($head as $i => $h) { $pdf->lines($x, $pdf->y + $pad, $widths[$i], $lines[$i], $lh, $align[$i] ?? 'L', $pad); $x += $widths[$i]; }
        $pdf->setTextColor(17);
        $pdf->y += $hh;
    };
    $drawHead();
    if (!$rows) { $pdf->setFont($fs); $pdf->setTextColor(120); $pdf->x = $pdf->lm; $pdf->cell(array_sum($widths), 7, $vacio); $pdf->y += 7; $pdf->setTextColor(17); return; }
    $pdf->setFont($fs);
    foreach (array_values($rows) as $n => $r) {
        $lines = []; $max = 1;
        foreach ($head as $i => $_) { $lines[$i] = array_slice($pdf->wrap((string) ($r[$i] ?? ''), $widths[$i] - 2 * $pad), 0, 12); $max = max($max, count($lines[$i])); }
        $rh = $max * $lh + 2 * $pad;
        if ($pdf->y + $rh > $pdf->bottom()) { $pdf->addPage(); $drawHead(); $pdf->setFont($fs); }
        if ($n % 2) $pdf->rect($pdf->lm, $pdf->y, array_sum($widths), $rh, true, false, [246, 247, 249]);
        $x = $pdf->lm;
        foreach ($head as $i => $_) { $pdf->lines($x, $pdf->y + $pad, $widths[$i], $lines[$i], $lh, $align[$i] ?? 'L', $pad); $x += $widths[$i]; }
        $pdf->y += $rh;
        $pdf->line($pdf->lm, $pdf->y, $pdf->lm + array_sum($widths), $pdf->y, [229, 231, 235]);
    }
    $pdf->y += 2; $pdf->x = $pdf->lm;
}
// Indicadores en recuadros: [[etiqueta, valor], …]
function pdf_stats(Pdf $pdf, array $stats, int $cols = 4): void {
    if (!$stats) return;
    $gap = 2.5; $w = ($pdf->contentWidth() - ($cols - 1) * $gap) / $cols; $h = 12.5;
    foreach (array_chunk($stats, $cols) as $fila) {
        $pdf->ensure($h + 2);
        foreach ($fila as $i => [$l, $v]) {
            $x = $pdf->lm + $i * ($w + $gap);
            $pdf->rect($x, $pdf->y, $w, $h, true, true, [249, 250, 251]);
            $pdf->setTextColor(107); $pdf->setFont(7.5); $pdf->x = $x; $pdf->y += 1; $pdf->cell($w, 4.5, (string) $l); $pdf->y -= 1;
            $pdf->setTextColor(17); $pdf->setFont(11, true); $pdf->x = $x; $pdf->y += 5.5; $pdf->cell($w, 6, (string) $v); $pdf->y -= 5.5;
        }
        $pdf->y += $h + $gap;
    }
    $pdf->x = $pdf->lm; $pdf->setFont(9);
}
function pdf_heading(Pdf $pdf, string $t): void {
    $pdf->ensure(16);
    $pdf->y += 2; $pdf->setTextColor(17); $pdf->setFont(11.5, true);
    $pdf->x = $pdf->lm; $pdf->cell($pdf->contentWidth(), 6, $t, 'L', false, false, 0);
    $pdf->y += 7.5; $pdf->setFont(9);
}
// Envía el PDF para descargar y termina.
function pdf_send(Pdf $pdf, string $nombre): void {
    $bin = $pdf->output();
    $file = preg_replace('/[^a-z0-9._-]+/', '-', mb_strtolower(strtr($nombre, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ã' => 'a', 'õ' => 'o', 'ç' => 'c', 'â' => 'a', 'ê' => 'e', 'ô' => 'o', '/' => '-']))) . '-' . today() . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, no-store');
    echo $bin; exit;
}
// Texto plano a partir del HTML de una celda (badges, montos, enlaces).
function pdf_txt($html): string { return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8'))); }
