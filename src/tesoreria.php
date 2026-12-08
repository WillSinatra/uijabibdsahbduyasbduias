<?php
// v2.3 (Fase 2): cuenta corriente de cada Hermano, vistas del libro del Tesoro (lista, por cuenta, por mes) y comprobante de cada movimiento.

// Pestañas de un listado del motor CRUD, para las vistas a medida.
function crud_tabs_html($path, $def, $cur) {
    $h = '<nav class="seg-tabs">';
    foreach ($def['tabs'] ?? [] as $tab) { [$tl, $tv] = $tab; if (isset($tab[2]) && !can($tab[2])) continue; // pestaña con permiso propio
        $h .= '<a class="' . ($cur === $tv ? 'on' : '') . '" href="' . e(url($path) . ($tv !== '' ? '?vista=' . $tv : '')) . '">' . e($tl) . '</a>'; }
    return $h . '</nav>';
}
function imp_html($v) { return '<span class="' . ($v < 0 ? 'imp-neg' : '') . '">' . e(money($v)) . '</span>'; }
function fecha_ok($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)); }

/* ---------- GET /tesoreria/tesoro/hermano/{id} ---------- */
function p_tesoro_cuenta_hermano($hid) {
    // La cuenta propia exige «Detalle propio»; la de otro Hermano, «Detalle de todo» (matrices de permisos del Tesoro).
    if (!cuenta_puede_ver($hid)) require_perm(es_yo($hid) ? 'tesoreria/detalle_propio' : 'tesoreria/detalle_todo');
    $x = row('SELECT * FROM hermanos WHERE id = ?', [(int) $hid]);
    if (!$x) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse Irmão não existe no cadastro.']); return; }
    $mov = [];
    foreach (rows('SELECT * FROM cuotas WHERE hermano_id = ?', [$hid]) as $c)
        $mov[] = ['f' => $c['vencimiento'] ?: ($c['periodo'] . '-01'), 'tipo' => 'Débito', 'concepto' => trim($c['concepto'] . ' ' . $c['periodo']), 'debe' => (float) $c['monto'], 'haber' => 0.0, 'mid' => null, 'ord' => 0];
    foreach (rows('SELECT * FROM pagos WHERE hermano_id = ?', [$hid]) as $p)
        $mov[] = ['f' => $p['fecha'], 'tipo' => 'Pagamento', 'concepto' => $p['concepto'], 'debe' => 0.0, 'haber' => (float) $p['monto'], 'mid' => $p['movimiento_id'] ? (int) $p['movimiento_id'] : null, 'ord' => 1];
    usort($mov, fn($a, $b) => strcmp((string) $a['f'], (string) $b['f']) ?: $a['ord'] <=> $b['ord']);
    $s = 0; $td = 0; $th = 0; $body = []; $ultPago = null;
    foreach ($mov as $m) {
        $s += $m['haber'] - $m['debe']; $td += $m['debe']; $th += $m['haber'];
        if ($m['tipo'] === 'Pagamento') $ultPago = $m['f'];
        $body[] = [e(fdate($m['f'])), badge($m['tipo'], $m['tipo'] === 'Pagamento' ? 'green' : ''), e($m['concepto']),
            $m['debe'] ? e(money($m['debe'])) : '', $m['haber'] ? e(money($m['haber'])) : '', '<strong>' . imp_html($s) . '</strong>',
            $m['mid'] ? '<a class="ul" href="' . e(url('tesoreria/tesoro/' . $m['mid'] . '/archivo')) . '">Lançamento n.º ' . $m['mid'] . '</a>' : ''];
    }
    $body = array_reverse($body);
    // Movimientos del Tesoro asociados al Hermano que no son pagos de cuotas (no cambian su saldo de cuotas).
    $otros = rows("SELECT * FROM movimientos WHERE cuenta = 'tesoro' AND hermano_id = ? AND id NOT IN (SELECT movimiento_id FROM pagos WHERE movimiento_id IS NOT NULL) ORDER BY fecha DESC, id DESC", [$hid]);
    $ob = array_map(fn($m) => [e(fdate($m['fecha'])), e($m['caja']), e($m['categoria']), e($m['concepto']), imp_html(($m['tipo'] === 'egreso' ? -1 : 1) * (float) $m['monto']),
        '<a class="icon-btn sm" href="' . e(url('tesoreria/tesoro/' . $m['id'] . '/archivo')) . '" title="Ver lançamento e comprovante">' . icon($m['archivo'] ? 'paperclip' : 'arrow') . '</a>'], $otros);
    $h = '<div class="profile card"><div><h2>' . e(nombre_h($x)) . '</h2><p>' . grado_badge($x['grado']) . ' ' . situacion_badge($x['estado']) . '</p></div></div>'
        . '<div class="cards">' . card('Saldo', money($s), $s < 0 ? 'Débito pendente' : 'Em dia', $s < 0 ? 'red' : 'green') . card('Débitos', money($td), count(array_filter($mov, fn($m) => $m['tipo'] === 'Débito')) . ' débitos')
        . card('Pagamentos', money($th), $ultPago ? 'Último: ' . fdate($ultPago) : 'Sem pagamentos') . '</div>'
        . '<section class="card panel"><div class="panel-head"><h3>Conta corrente</h3></div>' . table_html(['Data', 'Tipo', 'Descrição', 'Débito', 'Crédito', 'Saldo', 'Lançamento'], $body, 'Sem débitos nem pagamentos.') . '</section>';
    if ($ob) $h .= '<section class="card panel"><div class="panel-head"><h3>Outros lançamentos da Tesouraria vinculados</h3><small class="muted">Não fazem parte do saldo de mensalidades</small></div>' . table_html(['Data', 'Conta', 'Categoria', 'Detalhe', 'Valor', ''], $ob) . '</section>';
    $acts = (can('tesoreria/administracion', 'editar') ? '<a class="btn" href="' . e(url('tesoreria/administracion?h=' . $hid)) . '">' . icon('plus') . 'Registrar pagamento</a>' : '')
        . (hermano_puede_ver($hid) ? '<a class="btn ghost" href="' . e(url("hermanos/$hid/detalle")) . '">' . icon('user') . 'Ficha</a>' : '');
    render('page', ['title' => 'Conta corrente', 'html' => $h, 'actions' => $acts, 'crumb_trail' => can('tesoreria/detalle_todo') ? [['tesoreria/tesoro?vista=hermano', 'Tesouraria · Por Irmão']] : [["hermanos/$hid/detalle", 'Minha ficha']]]);
}

/* ---------- GET /tesoreria/tesoro?vista=cuenta ---------- */
function tesoro_periodo() {
    $d = get('desde'); $h = get('hasta');
    if (!fecha_ok($d)) $d = date('Y') . '-01-01';
    if (!fecha_ok($h)) $h = today();
    if ($d > $h) [$d, $h] = [$h, $d];
    return [$d, $h];
}
function tesoro_periodo_form($vista, $d, $h) {
    return '<form method="get" class="inline-form periodo-form"><input type="hidden" name="vista" value="' . e($vista) . '"><label>De <input type="date" name="desde" value="' . e($d) . '"></label>'
        . '<label>Até <input type="date" name="hasta" value="' . e($h) . '"></label><button class="btn ghost">Aplicar</button></form>';
}
function tesoro_por_cuenta($path, $def) {
    [$d, $h] = tesoro_periodo();
    $sig = "CASE WHEN tipo = 'ingreso' THEN monto ELSE -monto END"; $cta = "COALESCE(NULLIF(caja, ''), 'Sem conta')";
    $ini = []; foreach (rows("SELECT $cta c, SUM($sig) s FROM movimientos WHERE cuenta = 'tesoro' AND fecha < ? GROUP BY $cta", [$d]) as $r) $ini[$r['c']] = (float) $r['s'];
    $per = []; foreach (rows("SELECT $cta c, SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE 0 END) i, SUM(CASE WHEN tipo = 'egreso' THEN monto ELSE 0 END) e, COUNT(*) n FROM movimientos WHERE cuenta = 'tesoro' AND fecha BETWEEN ? AND ? GROUP BY $cta", [$d, $h]) as $r) $per[$r['c']] = $r;
    $ctas = array_unique(array_merge(array_keys($ini), array_keys($per))); sort($ctas);
    $body = []; $T = ['ini' => 0, 'i' => 0, 'e' => 0];
    foreach ($ctas as $c) {
        $si = $ini[$c] ?? 0; $i = (float) ($per[$c]['i'] ?? 0); $e = (float) ($per[$c]['e'] ?? 0); $n = (int) ($per[$c]['n'] ?? 0);
        $T['ini'] += $si; $T['i'] += $i; $T['e'] += $e;
        $lnk = url($path) . '?' . http_build_query(['f_caja' => $c === 'Sem conta' ? '' : $c, 'f_fecha_desde' => $d, 'f_fecha_hasta' => $h]);
        $body[] = ['<strong>' . e($c) . '</strong>', imp_html($si), e(money($i)), e(money($e)), '<strong>' . imp_html($si + $i - $e) . '</strong>', $n ? '<a class="ul" href="' . e($lnk) . '">' . $n . ' lançamento' . ($n === 1 ? '' : 's') . '</a>' : '<span class="muted">—</span>'];
    }
    if ($body) $body[] = ['<strong>Total</strong>', '<strong>' . imp_html($T['ini']) . '</strong>', '<strong>' . e(money($T['i'])) . '</strong>', '<strong>' . e(money($T['e'])) . '</strong>', '<strong>' . imp_html($T['ini'] + $T['i'] - $T['e']) . '</strong>', ''];
    $html = crud_tabs_html($path, $def, 'cuenta') . '<div class="toolbar">' . tesoro_periodo_form('cuenta', $d, $h) . '</div>'
        . '<div class="cards">' . card('Saldo em ' . fdate(date('Y-m-d', strtotime("$d -1 day"))), money($T['ini'])) . card('Receitas do período', money($T['i']), '', 'green') . card('Despesas do período', money($T['e']), '', 'red') . card('Saldo em ' . fdate($h), money($T['ini'] + $T['i'] - $T['e']), '', 'blue') . '</div>'
        . '<section class="card panel"><div class="panel-head"><h3>Por conta · de ' . e(fdate($d)) . ' a ' . e(fdate($h)) . '</h3></div>' . table_html(['Conta', 'Saldo inicial', 'Receitas', 'Despesas', 'Saldo final', 'Detalhe'], $body, 'Não há lançamentos.') . '</section>';
    render('page', ['title' => $def['title'], 'html' => $html, 'actions' => '', 'crumb_trail' => []]);
}

/* ---------- GET /tesoreria/tesoro?vista=mes ---------- */
function tesoro_por_mes($path, $def) {
    $anios = array_map('intval', array_column(rows("SELECT DISTINCT substr(fecha, 1, 4) a FROM movimientos WHERE cuenta = 'tesoro' AND fecha IS NOT NULL AND fecha <> '' ORDER BY a DESC"), 'a'));
    $a = (int) get('anio') ?: (int) date('Y'); if (!in_array((int) date('Y'), $anios, true)) array_unshift($anios, (int) date('Y'));
    $sig = "CASE WHEN tipo = 'ingreso' THEN monto ELSE -monto END";
    $s = (float) val("SELECT COALESCE(SUM($sig), 0) FROM movimientos WHERE cuenta = 'tesoro' AND fecha < ?", ["$a-01-01"]); $s0 = $s;
    $m = []; foreach (rows("SELECT substr(fecha, 6, 2) m, SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE 0 END) i, SUM(CASE WHEN tipo = 'egreso' THEN monto ELSE 0 END) e, COUNT(*) n
        FROM movimientos WHERE cuenta = 'tesoro' AND fecha BETWEEN ? AND ? GROUP BY substr(fecha, 6, 2)", ["$a-01-01", "$a-12-31"]) as $r) $m[(int) $r['m']] = $r;
    $meses = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
    $body = []; $ti = 0; $te = 0;
    foreach ($meses as $n => $nom) {
        $i = (float) ($m[$n]['i'] ?? 0); $e = (float) ($m[$n]['e'] ?? 0); $c = (int) ($m[$n]['n'] ?? 0);
        if ("$a-" . sprintf('%02d', $n) > date('Y-m') && !$c) continue;
        $s += $i - $e; $ti += $i; $te += $e;
        $desde = sprintf('%04d-%02d-01', $a, $n); $hasta = date('Y-m-t', strtotime($desde));
        $body[] = [$c ? '<a class="ul" href="' . e(url($path) . '?' . http_build_query(['f_fecha_desde' => $desde, 'f_fecha_hasta' => $hasta])) . '">' . $nom . '</a>' : $nom,
            '<span class="num">' . $c . '</span>', e(money($i)), e(money($e)), imp_html($i - $e), '<strong>' . imp_html($s) . '</strong>'];
    }
    $body[] = ['<strong>Total ' . $a . '</strong>', '', '<strong>' . e(money($ti)) . '</strong>', '<strong>' . e(money($te)) . '</strong>', '<strong>' . imp_html($ti - $te) . '</strong>', ''];
    $cat = rows("SELECT COALESCE(NULLIF(categoria, ''), 'Sem categoria') c, SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE 0 END) i, SUM(CASE WHEN tipo = 'egreso' THEN monto ELSE 0 END) e
        FROM movimientos WHERE cuenta = 'tesoro' AND fecha BETWEEN ? AND ? GROUP BY COALESCE(NULLIF(categoria, ''), 'Sem categoria') ORDER BY 1", ["$a-01-01", "$a-12-31"]);
    $opts = ''; foreach ($anios as $y) $opts .= '<option' . ($y === $a ? ' selected' : '') . '>' . $y . '</option>';
    $html = crud_tabs_html($path, $def, 'mes') . '<div class="toolbar"><form method="get" class="inline-form"><input type="hidden" name="vista" value="mes"><label>Ano <select name="anio" data-autosubmit onchange="this.form.submit()">' . $opts . '</select></label></form></div>'
        . '<div class="cards">' . card('Saldo em 31/12/' . ($a - 1), money($s0)) . card("Receitas $a", money($ti), '', 'green') . card("Despesas $a", money($te), '', 'red') . card('Saldo ' . ($a < (int) date('Y') ? "em 31/12/$a" : 'atual'), money($s), '', 'blue') . '</div>'
        . '<section class="card panel"><div class="panel-head"><h3>Por mês · ' . $a . '</h3></div>' . table_html(['Mês', 'Lançamentos', 'Receitas', 'Despesas', 'Resultado', 'Saldo acumulado'], $body) . '</section>'
        . '<section class="card panel"><div class="panel-head"><h3>Por categoria · ' . $a . '</h3></div>' . table_html(['Categoria', 'Receitas', 'Despesas', 'Resultado'],
            array_map(fn($r) => [e($r['c']), e(money($r['i'])), e(money($r['e'])), imp_html($r['i'] - $r['e'])], $cat), 'Sem lançamentos no ano.') . '</section>';
    render('page', ['title' => $def['title'], 'html' => $html, 'actions' => '', 'crumb_trail' => []]);
}

/* ---------- GET|POST /tesoreria/tesoro/{id}/archivo ---------- */
// Un movimiento propio (del Hermano del usuario) se abre con «Detalle propio»; cualquier otro, incluidos los institucionales, con «Detalle de todo».
// El comprobante sigue la misma regla. Lo cambian quienes tienen «Editar».
function tesoro_mov_puede_ver($m) { return can('tesoreria/detalle_todo') || (!empty($m['hermano_id']) && es_yo($m['hermano_id']) && can('tesoreria/detalle_propio')); }
// Borra el comprobante si ningún otro movimiento lo usa (las transferencias y los pagos de varios Hermanos lo comparten).
function tesoro_archivo_borrar($a) {
    if (!$a || val('SELECT COUNT(*) FROM movimientos WHERE archivo = ?', [$a])) return;
    if (archivo_privado($a)) privado_borrar('tesoro', archivo_nombre($a));
    elseif (basename($a) === $a) @unlink(cfg('upload_dir') . '/' . $a);
}
function p_tesoro_archivo($id) {
    $m = row("SELECT * FROM movimientos WHERE id = ? AND cuenta = 'tesoro'", [(int) $id]);
    // Sin «Detalle de todo», un movimiento ajeno o inexistente da 403 (no se revela si existe).
    if (!$m || !tesoro_mov_puede_ver($m)) require_perm('tesoreria/detalle_todo');
    if (!$m) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse lançamento da Tesouraria não existe.']); return; }
    $self = "tesoreria/tesoro/$id/archivo"; $edit = can('tesoreria/editar');
    $a = (string) $m['archivo'];
    // Ver o descargar el comprobante guardado fuera de public/ (queda en Auditoría).
    if (!is_post() && (get('ver') || get('descargar'))) {
        if (!archivo_privado($a)) { if ($a) { audit(get('descargar') ? 'descargar' : 'ver', 'movimientos', $id, 'comprovante do lançamento n.º ' . (int) $id); archivo_entregar($a, 'tesoro', !get('descargar')); } http_response_code(404); render('error', ['title' => 'Sem comprovante', 'msg' => 'Este lançamento não tem comprovante.']); return; }
        $ext = strtolower(pathinfo(archivo_nombre($a), PATHINFO_EXTENSION));
        audit(get('descargar') ? 'descargar' : 'ver', 'movimientos', $id, 'comprovante do lançamento n.º ' . (int) $id);
        $orig = archivo_original($a);
        privado_enviar('tesoro', archivo_nombre($a), $orig !== archivo_nombre($a) ? $orig : 'comprovante-' . (int) $id . '.' . $ext, '', !get('descargar'));
    }
    if (is_post()) {
        csrf_check(); require_perm('tesoreria/editar');
        $acc = post('accion'); $old = $a;
        try {
            if ($acc === 'subir') {
                $f = privado_guardar('archivo', 'tesoro', ['pdf', 'jpg', 'jpeg', 'png'], 10, null, 'Tesoreria');
                if (!$f) throw new RuntimeException('Escolha o comprovante.');
                update('movimientos', ['archivo' => 'p:' . $f[0]], $id);
                audit('editar', 'movimientos', $id, ($old ? 'comprovante substituído' : 'comprovante adicionado') . ': ' . $f[1]);
                flash($old ? 'Comprovante substituído.' : 'Comprovante adicionado.');
            } elseif ($acc === 'quitar' && $old) {
                update('movimientos', ['archivo' => null], $id);
                audit('editar', 'movimientos', $id, 'comprovante removido'); flash('Comprovante removido.');
            } else $old = '';
            tesoro_archivo_borrar($old);
        } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
        redirect($self);
    }
    $imp = ($m['tipo'] === 'egreso' ? -1 : 1) * (float) $m['monto'];
    $verCta = $m['hermano_id'] && cuenta_puede_ver($m['hermano_id']);
    $items = info_item('Data', e(fdate($m['fecha']))) . info_item('Valor', '<strong>' . imp_html($imp) . '</strong> ' . badge($m['tipo'] === 'egreso' ? 'Despesa' : 'Receita', $m['tipo'] === 'egreso' ? 'red' : 'green'))
        . info_item('Conta', e($m['caja'])) . info_item('Categoria', e($m['categoria']))
        . info_item('Irmão', $m['hermano_id'] ? ($verCta ? '<a class="ul" href="' . e(url('tesoreria/tesoro/hermano/' . $m['hermano_id'])) . '">' . e(hermano_nombre($m['hermano_id'])) . '</a>' : e(hermano_nombre($m['hermano_id']))) : 'Lançamento institucional')
        . info_item('Detalhe', nl2br(e($m['concepto'])));
    $h = form_section('Lançamento n.º ' . (int) $id, '<div class="info-grid">' . $items . '</div>', 'wallet', '', false);
    if ($a) {
        $priv = archivo_privado($a);
        $u = url("$self?ver=1"); $ud = url("$self?descargar=1");
        $es_img = in_array(strtolower(pathinfo(archivo_nombre($a), PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true);
        $prev = $es_img ? '<a href="' . e($u) . '" target="_blank"><img class="comp-prev" src="' . e($u) . '" alt="Comprovante"></a>' : '<iframe class="comp-pdf" src="' . e($u) . '" title="Comprovante"></iframe>';
        $body = '<div class="full-row">' . $prev . '</div><div class="full-row row-acts"><a class="btn ghost" href="' . e($ud) . '"' . ($priv ? '' : ' target="_blank" download') . '>' . icon('download') . 'Baixar</a>'
            . ($edit ? '<form method="post" class="inline" onsubmit="return confirm(\'Remover o comprovante deste lançamento?\')">' . csrf_field() . '<input type="hidden" name="accion" value="quitar"><button class="btn ghost danger-text">' . icon('trash') . 'Remover</button></form>' : '') . '</div>';
    } else $body = '<p class="muted full-row">Este lançamento não tem comprovante.</p>';
    if ($edit) $body .= '<form method="post" enctype="multipart/form-data" class="full-row comp-up form-grid">' . csrf_field() . '<input type="hidden" name="accion" value="subir">'
        . form_fields_html(['archivo' => f($a ? 'Substituir por' : 'Anexar comprovante', 'file', ['req_new' => 1, 'accept' => ['pdf', 'jpg', 'jpeg', 'png'], 'help' => 'PDF, JPG/JPEG ou PNG. Máximo 10 MB. Pelo celular você pode tirar uma foto.'])], ['archivo'], [])
        . '<div><button class="btn">' . icon('upload') . ($a ? 'Substituir' : 'Anexar') . '</button></div></form>';
    $h .= form_section('Comprovante', $body, 'paperclip');
    $acts = $edit ? '<a class="btn ghost" href="' . e(url("tesoreria/tesoro/$id/editar")) . '">' . icon('edit') . 'Editar lançamento</a>' : '';
    $trail = can('tesoreria/ver_todo') ? [['tesoreria/tesoro', 'Tesouraria']] : ($verCta ? [['tesoreria/tesoro/hermano/' . $m['hermano_id'], 'Minha conta corrente']] : []);
    render('page', ['title' => 'Comprovante do lançamento', 'html' => '<div class="form-wrap info-wrap">' . $h . '</div>', 'actions' => $acts, 'crumb_trail' => $trail]);
}
