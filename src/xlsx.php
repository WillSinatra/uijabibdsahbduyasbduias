<?php
// Planillas .xlsx sin extensiones: un ZIP mínimo (deflate con zlib) y el XML de una hoja.

/* ---------- ZIP ---------- */
function zip_build(array $files): string {
    $t = getdate();
    $dt = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
    $dd = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
    $out = ''; $cd = '';
    foreach ($files as $name => $data) {
        $z = gzdeflate($data, 6); $crc = crc32($data); $off = strlen($out);
        $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, $dt, $dd, $crc, strlen($z), strlen($data), strlen($name), 0) . $name . $z;
        $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, $dt, $dd, $crc, strlen($z), strlen($data), strlen($name), 0, 0, 0, 0, 0, $off) . $name;
    }
    return $out . $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($cd), strlen($out), 0);
}
// Devuelve [nombre => contenido] de un ZIP (métodos «store» y «deflate»).
function zip_entries(string $bin, int $maxTotal = 50000000): array {
    $eocd = strrpos($bin, "PK\x05\x06");
    if ($eocd === false) throw new RuntimeException('O arquivo não é uma planilha .xlsx válida.');
    $e = unpack('vdisk/vcdisk/vn/vtotal/Vsize/Voff', substr($bin, $eocd + 4, 16));
    $p = $e['off']; $files = []; $sum = 0;
    for ($i = 0; $i < $e['total']; $i++) {
        if (substr($bin, $p, 4) !== "PK\x01\x02") break;
        $c = unpack('vmade/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Voff', substr($bin, $p + 4, 42));
        $name = substr($bin, $p + 46, $c['nlen']);
        $p += 46 + $c['nlen'] + $c['elen'] + $c['clen'];
        $l = unpack('vnlen/velen', substr($bin, $c['off'] + 26, 4));
        $raw = substr($bin, $c['off'] + 30 + $l['nlen'] + $l['elen'], $c['csize']);
        $sum += $c['usize'];
        if ($sum > $maxTotal) throw new RuntimeException('A planilha é grande demais.');
        if ($c['method'] === 0) $files[$name] = $raw;
        elseif ($c['method'] === 8) { $d = @gzinflate($raw); if ($d !== false) $files[$name] = $d; }
    }
    return $files;
}

/* ---------- XLSX ---------- */
function xlsx_col($i) { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); } return $s; }
function xlsx_xml($s) { return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $s), ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
// Una hoja con encabezado en negrita y columnas con ancho según el contenido.
function xlsx_build(array $head, array $rows, string $sheet = 'Dados'): string {
    $all = array_merge([$head], $rows);
    $cols = '';
    foreach ($head as $i => $h) {
        $w = 10; foreach ($all as $r) $w = max($w, min(60, mb_strlen((string) ($r[$i] ?? '')) + 2));
        $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    }
    $data = '';
    foreach ($all as $ri => $r) {
        $data .= '<row r="' . ($ri + 1) . '">';
        foreach (array_values($r) as $ci => $v) {
            $ref = xlsx_col($ci) . ($ri + 1);
            $data .= '<c r="' . $ref . '" t="inlineStr"' . ($ri === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . xlsx_xml($v) . '</t></is></c>';
        }
        $data .= '</row>';
    }
    $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    return zip_build([
        '[Content_Types].xml' => $x . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => $x . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => $x . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . xlsx_xml(mb_substr($sheet, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => $x . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $x . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => $x . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols>' . $cols . '</cols><sheetData>' . $data . '</sheetData></worksheet>',
    ]);
}
// Primera hoja de un .xlsx como lista de filas (cada fila, lista de textos).
function xlsx_read(string $bin): array {
    $z = zip_entries($bin);
    $load = function ($name) use ($z) {
        if (!isset($z[$name])) return null;
        $prev = libxml_use_internal_errors(true);
        $x = simplexml_load_string($z[$name], 'SimpleXMLElement', LIBXML_NONET);
        libxml_use_internal_errors($prev);
        return $x ?: null;
    };
    $ss = [];
    if ($x = $load('xl/sharedStrings.xml')) foreach ($x->si as $si) {
        if (isset($si->t)) { $ss[] = (string) $si->t; continue; }
        $t = ''; foreach ($si->r as $r) $t .= (string) $r->t; $ss[] = $t;
    }
    // Hoja: la primera del libro, según sus relaciones.
    $path = null;
    $wb = $load('xl/workbook.xml'); $rels = $load('xl/_rels/workbook.xml.rels');
    if ($wb && $rels && isset($wb->sheets->sheet[0])) {
        $rid = (string) $wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        foreach ($rels->Relationship as $r) if ((string) $r['Id'] === $rid) { $t = ltrim((string) $r['Target'], '/'); $path = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t; }
    }
    if (!$path || !isset($z[$path])) foreach (array_keys($z) as $n) if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $n)) { $path = $n; break; }
    $sh = $path ? $load($path) : null;
    if (!$sh) throw new RuntimeException('Não encontramos uma aba com dados na planilha.');
    $out = [];
    foreach ($sh->sheetData->row as $row) {
        $r = []; $next = 0;
        foreach ($row->c as $c) {
            $ref = (string) $c['r']; $i = $next;
            if (preg_match('/^([A-Z]+)/', $ref, $m)) { $i = 0; foreach (str_split($m[1]) as $ch) $i = $i * 26 + (ord($ch) - 64); $i--; }
            $t = (string) $c['t'];
            if ($t === 's') $v = $ss[(int) $c->v] ?? '';
            elseif ($t === 'inlineStr') { $v = isset($c->is->t) ? (string) $c->is->t : ''; if (!isset($c->is->t)) foreach ($c->is->r as $rr) $v .= (string) $rr->t; }
            elseif ($t === 'b') $v = (string) $c->v === '1' ? 'Sim' : 'Não';
            else $v = (string) $c->v;
            while (count($r) < $i) $r[] = '';
            $r[$i] = $v; $next = $i + 1;
        }
        $out[] = $r;
    }
    // Sin filas vacías al final.
    while ($out && !array_filter(end($out), fn($v) => trim((string) $v) !== '')) array_pop($out);
    return $out;
}
