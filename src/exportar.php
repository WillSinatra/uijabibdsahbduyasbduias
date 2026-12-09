<?php
// Exportación a PDF de los listados, balance anual en PDF e importación con plantilla y vista previa (CSV y XLSX).

/* ================= EXPORTAR PDF ================= */
// Campo de fecha principal de un recurso (para ?desde=&hasta=).
function crud_campo_fecha($def) {
    foreach (['fecha', 'inicio', 'fecha_solicitud', 'desde'] as $k)
        if (isset($def['fields'][$k]) && in_array($def['fields'][$k]['type'], ['date', 'datetime'], true) && empty($def['fields'][$k]['virtual'])) return $k;
    return null;
}
// Columnas visibles en pantalla (sin archivos ni imágenes).
function crud_cols_visibles($def) {
    $cols = isset($def['columns']) ? array_intersect_key(array_replace(array_flip($def['columns']), $def['fields']), array_flip($def['columns'])) : array_filter($def['fields'], fn($fd) => !empty($fd['list']));
    return array_filter($cols, fn($fd) => !in_array($fd['type'], ['image', 'file'], true) && (empty($fd['virtual']) || isset($fd['list_fn'])));
}

// GET /export/{recurso}/pdf: el listado con los filtros actuales y el encabezado de la Logia.
function p_export_pdf($recurso) {
    $defs = crud_defs();
    if (!isset($defs[$recurso])) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Essa listagem não existe.']); exit; }
    $def = $defs[$recurso];
    require_perm($def['perm'] ?? $recurso);
    $df = crud_campo_fecha($def);
    $okDate = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
    $desde = $okDate(get('desde')); $hasta = $okDate(get('hasta'));
    $tieneRango = $df && array_filter($def['filters'] ?? [], fn($fl) => $fl[0] === $df && $fl[1] === 'range');
    if ($df && ($desde !== '' || $hasta !== '') && $tieneRango) { $_GET["f_{$df}_desde"] = $desde; $_GET["f_{$df}_hasta"] = $hasta; $_GET['f_all'] = '1'; }
    [$where, $params] = crud_base_where($def);
    // Las tenidas de grado superior no se muestran (como en sus pantallas).
    if ($def['table'] === 'tenidas' && empty($def['grado_filter']) && !is_admin()) { $where[] = 'grado <= ?'; $params[] = user_grado(); }
    if ($df && !$tieneRango) {
        if ($desde !== '') { $where[] = "$df >= ?"; $params[] = $desde; }
        if ($hasta !== '') { $where[] = "$df <= ?"; $params[] = $hasta . 'T99'; }
    }
    [$sqlw, $params, $order, , , $fst, $chips] = crud_list_query($def, $where, $params);
    $data = rows("SELECT * FROM {$def['table']} $sqlw ORDER BY $order LIMIT 5000", $params);
    $cols = crud_cols_visibles($def);
    $head = array_map(fn($fd) => $fd['list_label'] ?? $fd['label'], array_values($cols));
    $body = [];
    foreach ($data as $r) $body[] = array_map(fn($k) => pdf_txt(field_display($cols[$k], $r[$k] ?? '', $r)), array_keys($cols));
    $align = []; foreach (array_values($cols) as $i => $fd) if (in_array($fd['type'], ['money', 'number'], true) || !empty($fd['decimal'])) $align[$i] = 'R';
    // Resumen de filtros para el subtítulo.
    $sub = [];
    if (get('q') !== '') $sub[] = 'Busca: «' . get('q') . '»';
    foreach ($def['filters'] ?? [] as $fl) {
        [$k, $type, ] = $fl; if (!isset($fst[$k])) continue;
        $lbl = $def['fields'][$k]['label'] ?? $k; $v = $fst[$k];
        $sub[] = $lbl . ': ' . match ($type) { 'eq' => $fl[3][$v] ?? $v, 'bool' => $v === '1' ? 'Sim' : 'Não', 'has' => $v === '1' ? 'Com dado' : 'Sem dado',
            'range' => ($v[0] ? fdate($v[0]) : '…') . ' a ' . ($v[1] ? fdate($v[1]) : '…'), default => (string) $v };
    }
    if ($df && !$tieneRango && ($desde !== '' || $hasta !== '')) $sub[] = ($def['fields'][$df]['label'] ?? 'Data') . ': ' . ($desde ? fdate($desde) : '…') . ' a ' . ($hasta ? fdate($hasta) : '…');
    foreach ($chips as [$l]) $sub[] = $l;
    $n = count($body);
    $sub[] = $n . ' ' . ($n === 1 ? def_singular($def) : def_plural($def)) . ($n >= 5000 ? ' (são exibidos os primeiros 5000)' : '');
    $pdf = pdf_doc($def['list_title'] ?? $def['title'], implode(' · ', $sub), count($head) > 5 ? 'L' : 'P');
    pdf_table($pdf, $head, $body, null, $align, 'Não há registros para estes filtros.');
    audit('exportar', $def['table'], null, 'PDF de ' . $recurso);
    pdf_send($pdf, str_replace('/', '-', $recurso));
}

// GET /logia/balance-anual/pdf?anio=: el balance del período elegido (clave del período o año).
function p_balance_pdf() {
    require_perm('logia/balance-anual');
    $ps = balance_periodos(); $a = get('anio'); $sel = null;
    if (isset($ps[$a])) $sel = $a;
    elseif (preg_match('/^\d{4}$/', $a)) foreach ($ps as $k => $x) if (str_starts_with($x['desde'], $a)) { $sel = $k; break; }
    if ($sel === null) { $sel = array_key_first($ps); foreach ($ps as $k => $x) if ($x['desde'] <= today() && today() <= $x['hasta']) { $sel = $k; break; } }
    $p = $ps[$sel];
    $pdf = pdf_doc('Balanço anual · ' . $p['nombre'], 'Período de ' . fdate($p['desde']) . ' a ' . fdate($p['hasta']));
    foreach (balance_data($p['desde'], $p['hasta']) as $s) {
        pdf_heading($pdf, $s['t']);
        if (!empty($s['stats'])) pdf_stats($pdf, array_map(fn($st) => [$st[0], is_array($st[1]) ? $st[1][1] : (string) $st[1]], $s['stats']));
        if (isset($s['head'])) pdf_table($pdf, $s['head'], array_map(fn($r) => array_map(fn($c) => is_array($c) ? $c[1] : (string) $c, $r), $s['rows']), null, $s['align'] ?? [], $s['empty']);
    }
    // Firmas del Venerable Maestro y del Secretario en funciones. La firma digitalizada sólo va en la versión oficial,
    // que pide quien tiene el permiso «Balance oficial con firmas» (?oficial=1); el resto descarga la copia con las líneas de firma vacías.
    $oficial = get('oficial') === '1';
    if ($oficial) require_perm('logia/balance-oficial');
    pdf_firmas($pdf, ['Venerável Mestre', 'Secretário'], $oficial);
    if (!$oficial) { $pdf->setFont(7); $pdf->setTextColor(120); $pdf->text($pdf->lm, $pdf->y + 2, 'Cópia sem assinaturas. A versão oficial assinada é emitida pelo Venerável Mestre ou pela Secretaria.'); $pdf->setTextColor(17); }
    audit('exportar', 'balance', null, ($oficial ? 'PDF oficial com assinaturas ' : 'PDF ') . $p['nombre']);
    pdf_send($pdf, 'balance-anual-' . $p['nombre'] . ($oficial ? '-oficial' : ''));
}

/* ================= IMPORTAR ================= */
function import_campos($def) { return array_filter($def['fields'], fn($fd) => !in_array($fd['type'], ['image', 'file', 'hermanos_multi', 'eleccion_resultados'], true) && empty($fd['virtual'])); }
function import_norm($s) {
    $s = mb_strtolower(trim(preg_replace('/\s*\*+\s*$/', '', (string) $s)));
    return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ã' => 'a', 'â' => 'a', 'à' => 'a', 'ê' => 'e', 'ô' => 'o', 'õ' => 'o', 'ç' => 'c']);
}
function import_dir() { $d = logia_data_dir() . '/tmp'; if (!is_dir($d)) @mkdir($d, 0775, true); return $d; }
// Borra vistas previas de más de 24 h.
function import_limpiar() { foreach (glob(import_dir() . '/import-*.json') ?: [] as $f) if (filemtime($f) < time() - 86400) @unlink($f); }

// Valor de ejemplo para la plantilla.
function import_ejemplo($k, $fd) {
    $txt = ['apellido' => 'Silva', 'nombres' => 'João Carlos', 'dni' => '30123456', 'matricula' => '1234', 'telefono' => '+55 11 95555-5555', 'otro_telefono' => '', 'profesion' => 'Contador',
        'calle' => 'Av. Paulista 1000', 'localidad' => 'São Paulo', 'partido' => 'São Paulo', 'cp' => '01310-100', 'piso' => '', 'depto' => '', 'titulo' => 'Título de exemplo', 'concepto' => 'Descrição de exemplo',
        'asunto' => 'Assunto de exemplo', 'nombre' => 'Nome de exemplo', 'item' => 'Malhete', 'propietario' => logia_sigla(), 'lugar' => 'Templo', 'ante' => 'Grande Loja', 'logia_origen' => 'Loja Exemplo n.º 1'];
    switch ($fd['type']) {
        case 'date': return date('d/m/Y');
        case 'datetime': return date('d/m/Y') . ' 20:00';
        case 'checkbox': return 'Não';
        case 'number': return (string) ($fd['default'] ?? 1);
        case 'money': return '1500.00';
        case 'email': return 'irmao@exemplo.com';
        case 'url': return 'https://www.exemplo.com';
        case 'color': return '#2563eb';
        case 'select': $o = $fd['options'] ?? []; return isset($fd['default'], $o[$fd['default']]) ? (string) $o[$fd['default']] : (string) (reset($o) ?: '');
        case 'estado_cat': return (string) ($fd['default'] ?? (catalogo($fd['cat'])[0]['nombre'] ?? ''));
        case 'cargo': return (string) (val('SELECT nombre FROM cargos ORDER BY orden LIMIT 1') ?: 'Secretário');
        case 'hermano': $h = row("SELECT apellido, nombres, matricula FROM hermanos WHERE estado = 'activo' ORDER BY apellido LIMIT 1"); return $h ? ($h['matricula'] ?: nombre_h($h)) : 'SILVA, João Carlos';
        default: return $txt[$k] ?? ($fd['type'] === 'textarea' ? 'Texto de exemplo' : 'Exemplo');
    }
}
// GET /{recurso}/importar/plantilla/{csv|xlsx}
// Los listados marcados «no_import» no ofrecen importación.
function import_disponible($def) {
    if (empty($def['no_import'])) return;
    http_response_code(404); render('error', ['title' => 'Não disponível', 'msg' => 'Esta listagem não permite importação.']); exit;
}
function p_import_plantilla($path, $def, $fmt) {
    require_perm($def['perm'] ?? $path, 'editar');
    import_disponible($def);
    $f = import_campos($def);
    $head = array_map(fn($fd) => $fd['label'] . (!empty($fd['req']) ? ' *' : ''), array_values($f));
    $ej = array_map(fn($k) => import_ejemplo($k, $f[$k]), array_keys($f));
    $name = 'modelo-' . str_replace('/', '-', $path);
    audit('plantilla', $def['table'], null, strtoupper($fmt) . ' de ' . $path);
    if ($fmt === 'xlsx') {
        $bin = xlsx_build($head, [$ej], mb_substr($def['title'], 0, 31));
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '.xlsx"');
        header('Content-Length: ' . strlen($bin));
        echo $bin; exit;
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $head, ';', '"', ''); fputcsv($o, $ej, ';', '"', '');
    exit;
}

// Lee un CSV o XLSX: [encabezados, filas]
function import_leer($tmp, $ext) {
    if ($ext === 'xlsx') { $rows = xlsx_read((string) file_get_contents($tmp)); }
    else {
        $txt = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($tmp));
        if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
        $first = strtok($txt, "\r\n") ?: '';
        $sep = substr_count($first, ';') >= substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $h = fopen('php://temp', 'r+'); fwrite($h, $txt); rewind($h);
        $rows = []; while (($r = fgetcsv($h, 0, $sep, '"', '')) !== false) $rows[] = $r;
        fclose($h);
    }
    $rows = array_values(array_filter($rows, fn($r) => array_filter((array) $r, fn($v) => trim((string) $v) !== '')));
    if (!$rows) throw new RuntimeException('O arquivo está vazio.');
    return [array_map('strval', array_shift($rows)), $rows];
}
// Número escrito a la manera local o como lo guarda Excel: «1.500,50», «1500,50», «1.500» (mil quinientos), «$ 1.500», «1500.5».
function import_numero($x): ?string {
    $v = str_replace(['$', ' ', "\u{00A0}", "\u{202F}"], '', trim((string) $x));
    if (str_contains($v, ',')) $v = str_replace(',', '.', str_replace('.', '', $v));       // coma decimal: los puntos son de miles
    elseif (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $v)) $v = str_replace('.', '', $v);       // sólo puntos de miles
    return is_numeric($v) ? $v : null;
}
// Hermano por matrícula, por «APELLIDO, Nombres», «Nombres Apellido» o por id.
function import_hermano($x) {
    static $ix = null;
    if ($ix === null) {
        $ix = ['id' => [], 'mat' => [], 'nom' => []];
        foreach (rows('SELECT id, apellido, nombres, matricula FROM hermanos') as $h) {
            $ix['id'][(int) $h['id']] = (int) $h['id'];
            if ($h['matricula'] !== null && $h['matricula'] !== '') $ix['mat'][import_norm($h['matricula'])] = (int) $h['id'];
            foreach (["{$h['apellido']}, {$h['nombres']}", "{$h['nombres']} {$h['apellido']}", "{$h['apellido']} {$h['nombres']}"] as $n) $ix['nom'][import_norm(preg_replace('/\s+/', ' ', $n))] = (int) $h['id'];
        }
    }
    $n = import_norm(preg_replace('/\s+/', ' ', $x));
    return $ix['mat'][$n] ?? $ix['nom'][$n] ?? (ctype_digit($x) ? ($ix['id'][(int) $x] ?? null) : null);
}
// Convierte y valida una fila. Devuelve [datos, errores].
function import_fila(array $fields, array $map, array $vals) {
    $r = []; $err = [];
    foreach ($map as $i => $k) {
        if (!$k) continue;
        $x = trim((string) ($vals[$i] ?? '')); $fd = $fields[$k]; $lbl = '«' . $fd['label'] . '»';
        if ($x === '') { $r[$k] = ''; continue; }
        switch ($fd['type']) {
            case 'date':
                if (is_numeric($x) && (float) $x > 1000) $x = gmdate('Y-m-d', (int) round(((float) $x - 25569) * 86400));
                elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $x, $m)) $x = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $x, $m)) $x = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $x, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) { $err[] = "$lbl: data inválida (use dd/mm/aaaa)."; break; }
                $r[$k] = $x; break;
            case 'datetime':
                if (is_numeric($x) && (float) $x > 1000) $x = gmdate('Y-m-d\TH:i', (int) round(((float) $x - 25569) * 86400));
                elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})(?:\s+(\d{1,2}):(\d{2}))?#', $x, $m)) $x = sprintf('%04d-%02d-%02dT%02d:%02d', $m[3], $m[2], $m[1], $m[4] ?? 0, $m[5] ?? 0);
                elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})[T ](\d{1,2}):(\d{2})#', $x, $m)) $x = sprintf('%s-%s-%sT%02d:%s', $m[1], $m[2], $m[3], $m[4], $m[5]);
                elseif (preg_match('#^\d{4}-\d{2}-\d{2}$#', $x)) $x .= 'T00:00';
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})T\d{2}:\d{2}$/', $x, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) { $err[] = "$lbl: data e hora inválidas (use dd/mm/aaaa hh:mm)."; break; }
                $r[$k] = $x; break;
            case 'checkbox':
                $n = import_norm($x);
                if (in_array($n, ['1', 'si', 'sim', 's', 'x', 'true', 'verdadero', 'yes'], true)) $r[$k] = 1;
                elseif (in_array($n, ['0', 'no', 'nao', 'n', 'false', 'falso'], true)) $r[$k] = 0;
                else $err[] = "$lbl: escreva Sim ou Não.";
                break;
            case 'select':
                $o = $fd['options'] ?? [];
                if (isset($o[$x])) { $r[$k] = $x; break; }
                $hit = array_search(import_norm($x), array_map('import_norm', $o), true);
                if ($hit === false) { $err[] = "$lbl: «" . mb_strimwidth($x, 0, 40, '…') . '» não é uma opção válida (' . mb_strimwidth(implode(', ', $o), 0, 120, '…') . ').'; break; }
                $r[$k] = $hit; break;
            case 'estado_cat':
                $o = catalogo_options($fd['cat']); $hit = array_search(import_norm($x), array_map('import_norm', $o), true);
                if ($hit === false) $err[] = "$lbl: «" . mb_strimwidth($x, 0, 40, '…') . '» não está no catálogo.'; else $r[$k] = $hit;
                break;
            case 'cargo':
                $o = cargos_options(); $hit = ctype_digit($x) && isset($o[(int) $x]) ? (int) $x : array_search(import_norm($x), array_map('import_norm', $o), true);
                if ($hit === false) $err[] = "$lbl: não existe o cargo «" . mb_strimwidth($x, 0, 40, '…') . '».'; else $r[$k] = $hit;
                break;
            case 'hermano':
                $h = import_hermano($x);
                if (!$h) $err[] = "$lbl: não encontramos o Irmão «" . mb_strimwidth($x, 0, 40, '…') . '» (use matrícula ou «SOBRENOME, Nomes»).'; else $r[$k] = $h;
                break;
            case 'number': case 'money':
                $v = import_numero($x);
                if ($v === null) { $err[] = "$lbl: tem que ser um número (por exemplo 1500,50 ou 1.500,50)."; break; }
                if ($fd['type'] === 'money') $v = number_format((float) $v, 2, '.', '');
                if ($fd['type'] === 'number' && isset($fd['min']) && (float) $v < $fd['min']) { $err[] = "$lbl: mínimo {$fd['min']}."; break; }
                $r[$k] = $v; break;
            case 'email':
                if (!filter_var($x, FILTER_VALIDATE_EMAIL)) $err[] = "$lbl: não é um e-mail válido."; else $r[$k] = mb_strtolower($x);
                break;
            case 'url':
                if (!filter_var($x, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $x)) $err[] = "$lbl: não é um link válido."; else $r[$k] = $x;
                break;
            case 'color':
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $x)) $err[] = "$lbl: use o formato #RRGGBB."; else $r[$k] = $x;
                break;
            default:
                if (!empty($fd['max']) && mb_strlen($x) > $fd['max']) $err[] = "$lbl: excede {$fd['max']} caracteres.";
                $r[$k] = mb_substr($x, 0, (int) ($fd['max'] ?? 5000));
        }
    }
    foreach ($fields as $k => $fd) {
        if ((!array_key_exists($k, $r) || $r[$k] === '') && isset($fd['default'])) $r[$k] = $fd['default'];
        if (!empty($fd['req']) && ($r[$k] ?? '') === '' && !preg_grep('/^«' . preg_quote($fd['label'], '/') . '»/u', $err)) $err[] = 'Falta «' . $fd['label'] . '».';
        if (array_key_exists($k, $r) && $r[$k] === '' && in_array($fd['type'], ['hermano', 'cargo', 'number', 'money'], true)) $r[$k] = null;
    }
    return [$r, $err];
}

// POST /{recurso}/importar/cargar (accion=cargar): sube el archivo, valida fila por fila y muestra la vista previa.
function p_import_cargar($path, $def) {
    require_perm($def['perm'] ?? $path, 'editar');
    import_disponible($def);
    if (!is_post()) redirect("$path/importar");
    csrf_check();
    if (post('accion') !== 'cargar') redirect("$path/importar");
    import_limpiar();
    $f = $_FILES['archivo'] ?? null; $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || !in_array($ext, ['csv', 'xlsx'], true)) { flash('Envie um arquivo .csv ou .xlsx válido.', 'err'); redirect("$path/importar"); }
    if ($f['size'] > 10 * 1048576) { flash('O arquivo excede 10 MB.', 'err'); redirect("$path/importar"); }
    try { [$head, $lines] = import_leer($f['tmp_name'], $ext); }
    catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); redirect("$path/importar"); }
    $fields = import_campos($def);
    $byName = []; foreach ($fields as $k => $fd) { $byName[import_norm($k)] = $k; $byName[import_norm($fd['label'])] = $k; }
    $map = []; $desconocidas = []; $usadas = [];
    foreach ($head as $i => $hname) {
        $k = $byName[import_norm($hname)] ?? null;
        if ($k && isset($usadas[$k])) $k = null; // columna repetida: vale la primera
        if ($k) $usadas[$k] = 1; elseif (trim($hname) !== '') $desconocidas[] = $hname;
        $map[$i] = $k;
    }
    $faltan = array_filter($fields, fn($fd, $k) => !empty($fd['req']) && !isset($usadas[$k]) && !isset($fd['default']), ARRAY_FILTER_USE_BOTH);
    $lines = array_slice($lines, 0, 5000);
    $items = []; $validas = [];
    if (!$faltan) foreach ($lines as $n => $vals) {
        [$data, $err] = import_fila($fields, $map, $vals);
        $items[] = ['n' => $n + 2, 'vals' => $vals, 'err' => $err];
        if (!$err) $validas[] = $data;
    }
    $tok = bin2hex(random_bytes(16));
    if ($validas) file_put_contents(import_dir() . "/import-$tok.json", json_encode(['path' => $path, 'uid' => (int) user()['id'], 'archivo' => (string) $f['name'], 'filas' => $validas,
        'errores' => count($items) - count($validas)], JSON_UNESCAPED_UNICODE));
    audit('vista_previa', $def['table'], null, "{$f['name']}: " . count($validas) . ' válidas, ' . (count($items) - count($validas)) . ' com erros');

    // Vista previa
    $cols = array_slice(array_keys(array_filter($map)), 0, 5);
    $h = '<div class="form-wrap imp-prev">';
    if ($faltan) $h .= '<div class="flash err">O arquivo não tem as colunas obrigatórias: ' . e(implode(', ', array_map(fn($fd) => $fd['label'], $faltan))) . '. Baixe o modelo para ver o formato.</div>';
    if ($desconocidas) $h .= '<div class="flash info">As colunas não reconhecidas são ignoradas: ' . e(implode(', ', array_slice($desconocidas, 0, 12))) . (count($desconocidas) > 12 ? '…' : '') . '.</div>';
    $nErr = count($items) - count($validas);
    $h .= '<div class="cards">' . card('Linhas lidas', (string) count($items), e($f['name'])) . card('Prontas para importar', (string) count($validas), 'São adicionadas ao confirmar', 'green')
        . card('Com erros', (string) $nErr, $nErr ? 'São ignoradas: corrija-as e envie o arquivo novamente' : 'Nenhuma', $nErr ? 'red' : '') . '</div>';
    if ($items) {
        $th = '<th>Linha</th><th>Estado</th>'; foreach ($map as $i => $k) if ($k && in_array($k, $cols, true)) $th .= '<th>' . e($fields[$k]['label']) . '</th>';
        $th .= '<th>Observações</th>';
        $tb = '';
        // Primero las filas con errores, para corregir rápido.
        usort($items, fn($a, $b) => [!$a['err'], $a['n']] <=> [!$b['err'], $b['n']]);
        foreach (array_slice($items, 0, 300) as $it) {
            $tb .= '<tr' . ($it['err'] ? ' class="imp-bad"' : '') . '><td class="num">' . $it['n'] . '</td><td>' . ($it['err'] ? '<span class="st-badge soft-red">Erro</span>' : '<span class="st-badge soft-green">OK</span>') . '</td>';
            foreach ($map as $i => $k) if ($k && in_array($k, $cols, true)) $tb .= '<td>' . e(mb_strimwidth((string) ($it['vals'][$i] ?? ''), 0, 40, '…')) . '</td>';
            $tb .= '<td class="wide">' . ($it['err'] ? '<ul class="imp-err">' . implode('', array_map(fn($x) => '<li>' . e($x) . '</li>', $it['err'])) . '</ul>' : '<span class="muted">—</span>') . '</td></tr>';
        }
        $h .= '<section class="card panel cl"><div class="table-scroll"><table class="cl-table"><thead><tr>' . $th . '</tr></thead><tbody>' . $tb . '</tbody></table></div>'
            . (count($items) > 300 ? '<p class="muted small" style="padding:10px 16px">São exibidas as primeiras 300 linhas de ' . count($items) . '.</p>' : '') . '</section>';
    }
    $h .= '<form method="post" action="' . e(url("$path/importar")) . '" class="form-actions">' . csrf_field() . '<input type="hidden" name="accion" value="confirmar"><input type="hidden" name="token" value="' . e($tok) . '">'
        . '<a class="btn ghost" href="' . e(url("$path/importar")) . '">' . icon('upload') . 'Enviar outro arquivo</a>'
        . '<button class="btn"' . ($validas ? '' : ' disabled') . '>' . icon('check') . 'Importar ' . count($validas) . ' linha' . (count($validas) === 1 ? '' : 's') . '</button></form></div>';
    render('page', ['title' => 'Pré-visualização da importação', 'html' => $h, 'actions' => '', 'crumb_trail' => [[$def['back'] ?? $path, $def['back_title'] ?? $def['title']], ["$path/importar", 'Importar']]]);
    exit;
}

// GET /{recurso}/importar: instrucciones y carga. POST accion=confirmar: guarda las filas válidas de la vista previa.
function crud_import($path, $def) {
    import_disponible($def);
    $back = $def['back'] ?? $path;
    if (is_post()) {
        csrf_check();
        if (post('accion') !== 'confirmar') { flash('Envie o arquivo para ver a pré-visualização antes de importar.', 'err'); redirect("$path/importar"); }
        $tok = preg_replace('/[^a-f0-9]/', '', (string) post('token'));
        $file = import_dir() . "/import-$tok.json";
        $d = $tok && is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!$d || $d['path'] !== $path || (int) $d['uid'] !== (int) user()['id']) { flash('A pré-visualização expirou ou não é sua. Envie o arquivo novamente.', 'err'); redirect("$path/importar"); }
        @unlink($file);
        $ok = 0;
        db()->beginTransaction();
        try {
            foreach ($d['filas'] as $r) {
                $row = ($def['fixed'] ?? []) + $r;
                $nid = insert($def['table'], $row);
                if (!empty($def['after_save'])) ($def['after_save'])($row, $nid, true);
                $ok++;
            }
            db()->commit();
        } catch (Throwable $ex) { db()->rollBack(); error_log($ex); flash('Não foi possível importar: ' . $ex->getMessage(), 'err'); redirect("$path/importar"); }
        audit('importar', $def['table'], null, "$ok importados de {$d['archivo']}" . ($d['errores'] ? ", {$d['errores']} linhas ignoradas por erros" : ''));
        flash("Importação concluída: $ok registro" . ($ok === 1 ? '' : 's') . ' adicionado' . ($ok === 1 ? '' : 's') . ($d['errores'] ? ". Foram ignoradas {$d['errores']} linhas com erros" : '') . '.');
        redirect($back);
    }
    $fields = import_campos($def);
    $req = array_keys(array_filter($fields, fn($fd) => !empty($fd['req'])));
    $h = '<div class="form-wrap"><section class="card panel form-sec"><div class="panel-head"><h3>Importar ' . e(def_plural($def)) . ' de um arquivo</h3></div><div class="sec-body">'
        . '<ol class="steps"><li>Baixe o modelo, que já tem as colunas e uma linha de exemplo:'
        . '<div class="imp-tpl"><a class="btn ghost" href="' . e(url("$path/importar/plantilla/xlsx")) . '">' . icon('sheet') . 'Modelo Excel (.xlsx)</a>'
        . '<a class="btn ghost" href="' . e(url("$path/importar/plantilla/csv")) . '">' . icon('file') . 'Modelo CSV</a></div></li>'
        . '<li>Preencha com seus dados (você pode apagar a linha de exemplo). Colunas aceitas:<p>' . implode(' ', array_map(fn($k) => '<code>' . e($fields[$k]['label']) . (in_array($k, $req, true) ? ' *' : '') . '</code>', array_keys($fields))) . '</p>'
        . '<p class="muted small">* obrigatórias. Datas no formato dd/mm/aaaa. Para um Irmão, use sua matrícula ou «SOBRENOME, Nomes». As opções das listas são escritas como aparecem na tela.</p></li>'
        . '<li>Envie o arquivo. Antes de salvar você verá uma pré-visualização com os erros de cada linha.</li></ol>'
        . '<form method="post" action="' . e(url("$path/importar/cargar")) . '" enctype="multipart/form-data" class="form" id="imp">' . csrf_field() . '<input type="hidden" name="accion" value="cargar">'
        . '<div class="file-pick"><label class="btn ghost">' . icon('upload') . '<span data-file-label>Selecionar arquivo .xlsx ou .csv</span><input type="file" class="vh" name="archivo" accept=".csv,.xlsx" required></label><span class="file-name muted small"></span></div>'
        . '</form></div></section><div class="form-actions"><a class="btn ghost" href="' . e(url($back)) . '">Voltar</a><button class="btn" form="imp">' . icon('eye') . 'Ver pré-visualização</button></div></div>';
    render('page', ['title' => 'Importar', 'html' => $h, 'actions' => '', 'crumb_parent' => [$back, $def['back_title'] ?? $def['title']]]);
}
