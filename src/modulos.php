<?php
// Vistas a medida de Hospitalía, Tesorería y Tenidas.

/* ================= HOSPITALÍA: acciones por Hermano ================= */
function acciones_por_hermano($path, $def) {
    $w = ['a.hermano_id IS NOT NULL']; $p = [];
    if (($q = get('q')) !== '') { $w[] = '(h.apellido LIKE ? OR h.nombres LIKE ? OR h.matricula LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
    $sorts = ['matricula' => 'h.matricula', 'grado' => 'h.grado', 'hermano' => 'h.apellido', 'situacion' => 'h.estado', 'acciones' => 'n'];
    [$sort, $dir] = sort_state($sorts, 'hermano', 'ASC');
    $sql = 'FROM acciones_filantropicas a JOIN hermanos h ON h.id = a.hermano_id WHERE ' . implode(' AND ', $w) . ' GROUP BY h.id, h.matricula, h.grado, h.apellido, h.nombres, h.estado';
    $all = rows("SELECT h.id, h.matricula, h.grado, h.apellido, h.nombres, h.estado, COUNT(a.id) n, MAX(a.fecha) ultima $sql ORDER BY {$sorts[$sort]} $dir, h.apellido", $p);
    if (get('export') === 'csv') csv_out('acoes-por-irmao', ['Matrícula', 'Grau', 'Irmão', 'Situação', 'Ações', 'Última'], array_map(fn($r) => [$r['matricula'], grado($r['grado']), nombre_h($r),
        estados_hermano()[$r['estado']] ?? $r['estado'], $r['n'], fdate($r['ultima'])], $all));
    $total = count($all);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = array_slice($all, $off, $per);
    $edit = can($def['perm'] ?? $path, 'editar');
    $tabs = crud_tabs_html($path, $def, get('vista') === 'lista' ? '' : get('vista'));
    $menu = '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>' . dd_per($per, $auto);
    $h = '<section class="card panel cl"><div class="cl-bar">' . $tabs . search_box('Buscar Irmão…') . '<div class="spacer"></div>'
        . ($edit ? '<a class="btn" href="' . e(url("$path/nuevo")) . '">' . icon('plus') . 'Adicionar ação filantrópica</a>' : '') . kebab($menu) . '</div>'
        . '<div class="table-scroll"><table class="cl-table"><thead><tr><th class="c-menu"></th>' . sort_th('Matrícula', 'matricula', $sort, $dir, 'num') . sort_th('Grau', 'grado', $sort, $dir)
        . sort_th('Irmão', 'hermano', $sort, $dir, 'wide') . sort_th('Ações', 'acciones', $sort, $dir, 'num') . sort_th('Situação', 'situacion', $sort, $dir) . '</tr></thead><tbody>';
    foreach ($list as $r) {
        $m = '<a href="' . e(url($path . '?f_hermano=' . $r['id'])) . '">' . icon('list') . 'Ver suas ações</a>'
            . ($edit ? '<a href="' . e(url("$path/nuevo?hermano_id=" . $r['id'])) . '">' . icon('plus') . 'Adicionar ação para este Irmão</a>' : '')
            . '<a href="' . e(url('hermanos/hoja-de-vida?id=' . $r['id'])) . '">' . icon('user') . 'Histórico Maçônico</a>';
        $h .= '<tr><td class="c-menu">' . row_menu($m) . '</td><td class="num">' . e($r['matricula']) . '</td><td>' . grado_badge($r['grado']) . '</td>'
            . '<td class="wide"><a class="h-link" href="' . e(url($path . '?f_hermano=' . $r['id'])) . '">' . e(nombre_h($r)) . '</a></td><td class="num">' . (int) $r['n'] . '</td>'
            . '<td class="nowrap">' . situacion_badge($r['estado']) . '</td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="6">' . empty_state(get('q') !== '' ? 'Não há Irmãos para esta busca' : 'Ainda não há ações associadas a um Irmão', 'users') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'Irmãos com ações filantrópicas') . '</section>';
    page($def['title'], $h);
}
/* ================= HERMANOS: listados de un Hermano por fila ================= */
// $def['hl'] = ['rows' => fn() => filas extra por Hermano, 'cols' => [[título, clave, clase, fn($r) => html]], 'only' => fn($r) => bool,
//   'sit' => 'activo' (filtro por defecto), 'add' => 'Agregar …', 'menu' => fn($r, $edit) => html, 'sort' => [clave, dir], 'noun' => 'Hermanos', 'link' => fn($r) => ruta]
function hermanos_list_page($path, $def) {
    $hl = $def['hl'];
    $all = rows('SELECT id, matricula, grado, apellido, nombres, estado FROM hermanos');
    if (!empty($hl['rows'])) { $extra = ($hl['rows'])(); foreach ($all as &$r) $r += $extra[$r['id']] ?? []; unset($r); }
    if (!empty($hl['only'])) $all = array_values(array_filter($all, $hl['only']));
    // Situación: por defecto la del listado; ?sit=todos la quita.
    $sitOpts = ['activo' => 'Ativos', 'inactivos' => 'Não ativos'];
    $sit = get('sit', $hl['sit'] ?? ''); if ($sit === 'todos') $sit = '';
    if ($sit === 'activo') $all = array_filter($all, fn($r) => $r['estado'] === 'activo');
    elseif ($sit === 'inactivos') $all = array_filter($all, fn($r) => $r['estado'] !== 'activo');
    elseif ($sit !== '' && isset(estados_hermano()[$sit])) $all = array_filter($all, fn($r) => $r['estado'] === $sit);
    if (($q = get('q')) !== '') { $nq = mb_strtolower($q); $all = array_filter($all, fn($r) => str_contains(mb_strtolower(nombre_h($r) . ' ' . $r['nombres'] . ' ' . $r['apellido'] . ' ' . $r['matricula']), $nq)); }
    $cols = array_merge([['Matrícula', 'matricula', 'num', fn($r) => e($r['matricula'])], ['Grau', 'grado', '', fn($r) => grado_badge($r['grado'])],
        ['Irmão', 'hermano', 'wide', fn($r) => '<a class="h-link" href="' . e(url(($hl['link'] ?? fn($r) => $path . '?f_hermano=' . $r['id'])($r))) . '">' . e(nombre_h($r)) . '</a>']], $hl['cols']);
    $keys = []; foreach ($cols as $c) if ($c[1]) $keys[$c[1]] = 1;
    [$sort, $dir] = sort_state($keys, $hl['sort'][0] ?? 'hermano', $hl['sort'][1] ?? 'ASC');
    $sv = fn($r) => $sort === 'hermano' ? mb_strtolower($r['apellido'] . ' ' . $r['nombres']) : ($sort === 'situacion' ? $r['estado'] : ($r[$sort . '_sort'] ?? $r[$sort] ?? ''));
    $all = array_values($all);
    usort($all, function ($a, $b) use ($sv, $dir) {
        $x = $sv($a); $y = $sv($b);
        $c = is_numeric($x) && is_numeric($y) ? $x <=> $y : strnatcasecmp((string) $x, (string) $y);
        if (!$c) $c = strnatcasecmp($a['apellido'] . $a['nombres'], $b['apellido'] . $b['nombres']);
        return $dir === 'ASC' ? $c : -$c;
    });
    if (get('export') === 'csv') csv_out(basename($path), array_column($cols, 0), array_map(fn($r) => array_map(fn($c) => trim(html_entity_decode(strip_tags($c[3]($r)))), $cols), $all));
    $total = count($all);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = array_slice($all, $off, $per);
    $edit = can($def['perm'] ?? $path, 'editar');
    $sitItems = '';
    foreach (['todos' => 'Todos'] + $sitOpts as $v => $l) {
        $on = ($v === 'todos' ? $sit === '' : $sit === $v);
        $sitItems .= '<a href="' . e(qsx(['sit' => $v, 'p' => null])) . '"><span class="chk-box ' . ($on ? 'on' : '') . '">' . ($on ? icon('check') : '') . '</span>' . e($l) . '</a>';
    }
    $menu = '<div class="dd-label">Filtros</div><details class="dd-sub"><summary>' . icon('filter') . '<span>Situação<small>' . e($sit !== '' ? ($sitOpts[$sit] ?? estados_hermano()[$sit] ?? $sit) : 'Todos') . '</small></span>' . icon('chevron', 'chev') . '</summary><div class="dd-subm">' . $sitItems . '</div></details>'
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>'
        . (!empty($hl['add']) ? '<a href="' . e(url($path . '?vista=registros')) . '">' . icon('list') . 'Ver todos os registros</a>' : '') . dd_per($per, $auto);
    $tabs = '';
    if (!empty($def['tabs'])) $tabs = crud_tabs_html($path, $def, get('vista') === 'lista' ? '' : get('vista'));
    $h = (!empty($def['header']) ? ($def['header'])() : '') . '<section class="card panel cl"><div class="cl-bar">' . $tabs . search_box('Buscar Irmão…') . '<div class="spacer"></div>'
        . (isset($def['toolbar']) ? ($def['toolbar'])($path, $edit) : '')
        . ($edit && !empty($hl['add']) ? '<a class="btn" href="' . e(url("$path/nuevo")) . '">' . icon('plus') . e($hl['add']) . '</a>' : '') . kebab($menu, $sit !== '' ? 1 : 0) . '</div>';
    $h .= filter_chips($sit !== '' ? [['Situação: ' . ($sitOpts[$sit] ?? estados_hermano()[$sit] ?? $sit), ['sit' => 'todos', 'p' => null]]] : [], ['sit' => 'todos', 'q' => null, 'p' => null]);
    $h .= '<div class="table-scroll"><table class="cl-table"><thead><tr><th class="c-menu"></th>';
    foreach ($cols as $c) $h .= sort_th($c[0], $c[1], $sort, $dir, $c[2]);
    $h .= '</tr></thead><tbody>';
    foreach ($list as $r) {
        $h .= '<tr><td class="c-menu">' . row_menu(($hl['menu'])($r, $edit)) . '</td>';
        foreach ($cols as $c) $h .= '<td class="' . e($c[2]) . '">' . $c[3]($r) . '</td>';
        $h .= '</tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="' . (count($cols) + 1) . '">' . empty_state(get('q') !== '' ? 'Não há Irmãos para esta busca' : ($hl['empty'] ?? 'Não há Irmãos para exibir'), 'users') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, $hl['noun'] ?? 'Irmãos') . '</section>';
    page($def['list_title'] ?? $def['title'], $h);
}
// Opciones del menú de fila comunes: historial, agregar para este Hermano, hoja de vida.
function hl_menu($path, $verTxt, $addTxt) {
    return function ($r, $edit) use ($path, $verTxt, $addTxt) {
        return ($verTxt ? '<a href="' . e(url($path . '?f_hermano=' . $r['id'])) . '">' . icon('list') . e($verTxt) . '</a>' : '')
            . ($edit && $addTxt ? '<a href="' . e(url("$path/nuevo?hermano_id=" . $r['id'])) . '">' . icon('plus') . e($addTxt) . '</a>' : '')
            . '<a href="' . e(url('hermanos/hoja-de-vida?id=' . $r['id'])) . '">' . icon('user') . 'Histórico Maçônico</a>';
    };
}
function hl_def_actividad() {
    return ['add' => 'Adicionar registro de atividade', 'menu' => hl_menu('hermanos/actividad', 'Ver histórico de atividade', 'Adicionar registro para este Irmão'),
        'cols' => [['Situação', 'situacion', 'nowrap', fn($r) => situacion_badge($r['estado'])]]];
}
function hl_def_cargos() {
    return ['sit' => 'activo', 'add' => 'Adicionar cargo', 'menu' => hl_menu('hermanos/cargos', 'Ver histórico de cargos', 'Atribuir cargo a este Irmão'),
        'rows' => function () {
            $o = [];
            foreach (rows("SELECT a.hermano_id, c.nombre, c.orden FROM cargo_asignaciones a JOIN cargos c ON c.id = a.cargo_id
                WHERE (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?) AND (a.desde IS NULL OR a.desde = '' OR a.desde <= ?) ORDER BY c.orden, c.nombre", [today(), today()]) as $a)
                $o[$a['hermano_id']]['cargos'][] = [$a['nombre'], (int) $a['orden']];
            foreach ($o as &$x) { $x['cargo'] = $x['cargos'][0][0]; $x['cargo_sort'] = sprintf('%04d', $x['cargos'][0][1]) . $x['cargo']; $x['cargo_aux'] = implode(', ', array_column(array_slice($x['cargos'], 1), 0)); }
            return $o;
        },
        'cols' => [['Cargo', 'cargo', '', fn($r) => !empty($r['cargo']) ? e($r['cargo']) : '<span class="muted">Sem cargo</span>'],
            ['Cargo auxiliar', 'cargo_aux', '', fn($r) => !empty($r['cargo_aux']) ? e($r['cargo_aux']) : '<span class="muted">—</span>'],
            ['Situação', 'situacion', 'nowrap', fn($r) => situacion_badge($r['estado'])]]];
}
function hl_def_especiales() {
    return ['add' => 'Adicionar membro especial', 'menu' => hl_menu('hermanos/miembros-especiales', 'Ver registros', 'Adicionar condição para este Irmão'),
        'only' => fn($r) => !empty($r['registros']), 'empty' => 'Ainda não há membros especiais', 'noun' => 'Irmãos',
        'rows' => function () {
            $o = [];
            foreach (rows('SELECT hermano_id, categoria FROM miembros_especiales ORDER BY desde') as $m) {
                $o[$m['hermano_id']]['registros'] = ($o[$m['hermano_id']]['registros'] ?? 0) + 1;
                if ($m['categoria'] && !in_array($m['categoria'], $o[$m['hermano_id']]['conds'] ?? [], true)) $o[$m['hermano_id']]['conds'][] = $m['categoria'];
            }
            foreach ($o as &$x) $x['condiciones'] = implode(', ', $x['conds'] ?? []);
            return $o;
        },
        'cols' => [['Condições vigentes', 'condiciones', '', fn($r) => !empty($r['conds'])
                ? implode(' ', array_map(fn($c) => '<span class="cond-badge">' . icon('award') . 'Membro ' . e($c) . '</span>', $r['conds'])) : '<span class="muted">Sem condição vigente</span>'],
            ['Registros', 'registros', 'num', fn($r) => (int) $r['registros']]]];
}
function hl_def_delegados() {
    return ['sit' => 'activo', 'add' => 'Adicionar delegado', 'menu' => hl_menu('hermanos/delegados', 'Ver histórico de delegações', 'Adicionar delegação para este Irmão'),
        'rows' => function () {
            $o = [];
            foreach (rows("SELECT hermano_id, tipo, ante FROM delegados WHERE (hasta IS NULL OR hasta = '' OR hasta >= ?) ORDER BY desde DESC", [today()]) as $d)
                $o[$d['hermano_id']]['dels'][] = trim(($d['tipo'] ? $d['tipo'] . ' · ' : 'Perante ') . $d['ante']);
            foreach ($o as &$x) $x['delegado'] = implode(' · ', $x['dels']);
            return $o;
        },
        'cols' => [['Delegado actual', 'delegado', '', fn($r) => !empty($r['delegado']) ? e($r['delegado']) : '<span class="muted">Sem delegação vigente</span>'],
            ['Situação', 'situacion', 'nowrap', fn($r) => situacion_badge($r['estado'])]]];
}
function hl_def_hoja() {
    return ['sit' => 'activo', 'sort' => ['matricula', 'DESC'], 'link' => fn($r) => 'hermanos/hoja-de-vida?id=' . $r['id'],
        'menu' => fn($r, $edit) => '<a href="' . e(url('hermanos/hoja-de-vida?id=' . $r['id'])) . '">' . icon('user') . 'Ver Histórico Maçônico</a>'
            . (can('hermanos/padron', 'editar') ? '<a href="' . e(url('hermanos/padron/' . $r['id'] . '/editar')) . '">' . icon('edit') . 'Editar dados</a>' : ''),
        'cols' => [['Situação', 'situacion', 'nowrap', fn($r) => situacion_badge($r['estado'])]]];
}

function situacion_badge($estado) {
    $l = estados_hermano()[$estado] ?? $estado;
    return '<span class="st-badge ' . ($estado === 'activo' ? 'soft-green' : ($estado === 'licencia' ? 'soft-amber' : 'soft-gray')) . '">' . e($estado === 'activo' ? 'Ativo' : $l) . '</span>';
}

/* ================= TESORERÍA: Administración ================= */
function p_tesoreria_catalogos() {
    require_perm('tesoreria/catalogos');
    $h = '<div class="hub narrow-hub"><div class="cat-grid two">';
    foreach (tes_catalogo_defs() as $slug => $c) {
        $n = (int) val('SELECT COUNT(*) FROM catalogos WHERE tipo = ?', [$c[0]]);
        $h .= '<a class="card cat-card" href="' . e(url("tesoreria/catalogos/$slug")) . '">' . icon($c[3]) . icon('arrow', 'go') . '<strong>' . e($slug === 'cuentas' ? 'Contas' : 'Categorias') . '</strong>'
            . '<span class="muted">' . e($c[2]) . '</span><footer><small class="muted">' . $n . ' registro' . ($n === 1 ? '' : 's') . '</small></footer></a>';
    }
    $h .= '</div><div class="form-actions"><a class="btn ghost" href="' . e(url('tesoreria/tesoro')) . '">Ir para Tesouraria' . icon('arrow-right') . '</a></div></div>';
    page('Administração', $h);
}

/* ================= TENIDAS ================= */
// Filtro de fecha por defecto (un año hacia atrás y uno hacia adelante); «f_all» lo quita.
function tenidas_rango($antes = '-1 year', $despues = '+1 year') {
    $d = get('f_fecha_desde'); $h = get('f_fecha_hasta');
    if ($d === '' && $h === '' && !get('f_all')) { $d = date('Y-m-d', strtotime($antes)); $h = date('Y-m-d', strtotime($despues)); }
    return [$d, $h];
}
// Hermanos activos convocados a una tenida de cierto grado
function convocados_por_grado() {
    $c = [1 => 0, 2 => 0, 3 => 0];
    foreach (rows("SELECT grado, COUNT(*) n FROM hermanos WHERE estado = 'activo' GROUP BY grado") as $r) if (isset($c[(int) $r['grado']])) $c[(int) $r['grado']] = (int) $r['n'];
    return $c;
}
// Respuestas a una convocatoria (las claves se conservan de versiones anteriores).
const RESPUESTAS = ['asistire' => ['Vou', 'soft-green', 'check'], 'no_asistire' => ['Não vou', 'soft-red', 'user-x'], 'tal_vez' => ['Talvez', 'soft-amber', 'help']];
function respuesta_badge($r) { return isset(RESPUESTAS[$r]) ? '<span class="st-badge ' . RESPUESTAS[$r][1] . '">' . e(RESPUESTAS[$r][0]) . '</span>' : '<span class="st-badge soft-gray">Sem resposta</span>'; }
// Hermanos activos que corresponden a una tenida de cierto grado (ese grado o superior).
function convocables_ids($grado) { return array_map('intval', array_column(rows("SELECT id FROM hermanos WHERE estado = 'activo' AND grado >= ?", [(int) $grado]), 'id')); }
// Convocados de una tenida: la lista guardada o, si la convocatoria es anterior a las listas, los activos de su grado.
function tenida_convocados_ids($t) {
    $ids = array_map('intval', array_column(rows('SELECT hermano_id FROM tenida_convocados WHERE tenida_id = ?', [$t['id']]), 'hermano_id'));
    return $ids ?: convocables_ids($t['grado']);
}
function tenida_visible($t) { return $t && (is_admin() || (int) $t['grado'] <= user_grado()); }
// Usuarios activos con un cargo vigente (ej. «Secretario»). Sin nadie en el cargo, los administradores.
function usuarios_con_cargo($cargo) {
    $ids = array_column(rows("SELECT DISTINCT u.id FROM usuarios u JOIN cargo_asignaciones a ON a.hermano_id = u.hermano_id JOIN cargos c ON c.id = a.cargo_id
        WHERE u.activo = 1 AND c.nombre = ? AND (a.desde IS NULL OR a.desde = '' OR a.desde <= ?) AND (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?)", [$cargo, today(), today()]), 'id');
    return $ids ?: array_column(rows("SELECT id FROM usuarios WHERE rol = 'admin' AND activo = 1"), 'id');
}

function p_convocatorias() {
    require_perm('tenidas/convocatorias');
    $path = 'tenidas/convocatorias'; $edit = can($path, 'editar');
    $u = user(); $hid = (int) ($u['hermano_id'] ?? 0); $mg = $hid ? (int) val('SELECT grado FROM hermanos WHERE id = ?', [$hid]) : 0;
    // Respuestas enviadas a la ruta anterior: se atienden igual que /tenidas/convocatorias/{id}/mi-respuesta.
    if (is_post()) { p_convocatoria_responder((int) post('id')); return; }
    [$d, $hh] = tenidas_rango();
    $w = []; $p = []; $chips = [];
    if ($d !== '') { $w[] = 't.fecha >= ?'; $p[] = $d; }
    if ($hh !== '') { $w[] = 't.fecha <= ?'; $p[] = $hh; }
    if ($d !== '' || $hh !== '') $chips[] = ['Data: ' . ($d ? fdate($d) : '…') . ' a ' . ($hh ? fdate($hh) : '…'), ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'p' => null]];
    if (($g = get('f_grado')) !== '' && isset(GRADOS[(int) $g])) { $w[] = 't.grado = ?'; $p[] = (int) $g; $chips[] = ['Grau: ' . grado($g), ['f_grado' => null, 'p' => null]]; }
    if (($q = get('q')) !== '') { $w[] = '(t.tipo LIKE ? OR t.orden_dia LIKE ? OR t.fecha LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
    if (!is_admin()) { $w[] = 't.grado <= ?'; $p[] = user_grado(); }
    $ts = rows('SELECT t.* FROM tenidas t ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY t.fecha DESC, t.hora DESC', $p);
    // Respuestas de los convocados de cada tenida (la lista guardada o, si no hay, los activos de su grado).
    $resp = []; $convs = [];
    if ($ts) {
        $ids = implode(',', array_map(fn($t) => (int) $t['id'], $ts));
        foreach (rows("SELECT r.tenida_id, r.hermano_id, r.respuesta, h.grado FROM tenida_respuestas r JOIN hermanos h ON h.id = r.hermano_id WHERE r.tenida_id IN ($ids)") as $r) $resp[$r['tenida_id']][(int) $r['hermano_id']] = $r;
        foreach (rows("SELECT tenida_id, hermano_id FROM tenida_convocados WHERE tenida_id IN ($ids)") as $r) $convs[$r['tenida_id']][(int) $r['hermano_id']] = 1;
    }
    $porGrado = [];
    foreach ($ts as &$t) {
        $cv = $convs[$t['id']] ?? ($porGrado[(int) $t['grado']] ??= array_flip(convocables_ids($t['grado'])));
        $s = ['m' => 0, 'c' => 0, 'a' => 0, 'aus' => 0, 'tal' => 0, 'resp' => 0];
        foreach ($resp[$t['id']] ?? [] as $h => $r) {
            if (!isset($cv[$h])) continue;
            $s['resp']++;
            if ($r['respuesta'] === 'asistire') $s[[1 => 'a', 2 => 'c', 3 => 'm'][(int) $r['grado']] ?? 'a']++;
            elseif ($r['respuesta'] === 'tal_vez') $s['tal']++; else $s['aus']++;
        }
        $s['sin'] = max(0, count($cv) - $s['resp']);
        $s['mia'] = !$hid ? 'na' : (!isset($cv[$hid]) ? 'no_conv' : ($resp[$t['id']][$hid]['respuesta'] ?? 'sin'));
        $t += $s;
    }
    unset($t);
    $miaLbl = fn($k) => match ($k) { 'asistire', 'no_asistire', 'tal_vez' => respuesta_badge($k),
        'sin' => '<span class="st-badge soft-amber">Não respondi</span>', 'no_conv' => '<span class="st-badge soft-gray">Você não foi convocado</span>', default => '<span class="muted">—</span>' };
    $sorts = ['fecha' => 'fecha', 'grado' => 'grado', 'mia' => 'mia', 'm' => 'm', 'c' => 'c', 'a' => 'a', 'aus' => 'aus', 'tal' => 'tal', 'sin' => 'sin'];
    [$sort, $dir] = sort_state($sorts, 'fecha');
    if ($sort !== 'fecha' || $dir !== 'DESC') usort($ts, fn($x, $y) => ($dir === 'ASC' ? 1 : -1) * (is_numeric($x[$sort]) ? $x[$sort] <=> $y[$sort] : strcmp((string) $x[$sort], (string) $y[$sort])) ?: strcmp($y['fecha'], $x['fecha']));
    if (get('export') === 'csv') csv_out('convocacoes', ['Data', 'Hora', 'Grau', 'Tipo', 'Mestres', 'Companheiros', 'Aprendizes', 'Não vão', 'Talvez', 'Sem resposta'],
        array_map(fn($t) => [fdate($t['fecha']), $t['hora'], grado($t['grado']), $t['tipo'], $t['m'], $t['c'], $t['a'], $t['aus'], $t['tal'], $t['sin']], $ts));
    $total = count($ts);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = array_slice($ts, $off, $per);
    $menu = ($edit && empty(crud_defs()[$path]['no_import']) ? '<div class="dd-label">Ações</div><a href="' . e(url("$path/importar")) . '">' . icon('upload') . 'Importar</a>' : '')
        . '<div class="dd-label">Filtros</div>' . dd_range('Filtrar por data', 'f_fecha', $d !== '' || $hh !== '' ? [$d, $hh] : null) . dd_filter('Filtrar por grau', 'f_grado', GRADOS, get('f_grado'))
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>'
        . '<a href="' . e(url("export/$path/pdf") . '?' . http_build_query(['desde' => $d, 'hasta' => $hh, 'q' => get('q')])) . '">' . icon('file') . 'Exportar PDF</a>' . dd_per($per, $auto);
    $qs = http_build_query(array_filter($_GET, 'is_string'));
    $h = '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar em Convocações…') . '<div class="spacer"></div>'
        . ($edit ? '<a class="btn" href="' . e(url("$path/nuevo")) . '">' . icon('plus') . 'Adicionar convocação</a>' : '') . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'f_grado' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table conv-table"><thead><tr><th class="c-menu"></th>' . sort_th('Data', 'fecha', $sort, $dir) . sort_th('Grau', 'grado', $sort, $dir)
        . sort_th('Minha resposta', 'mia', $sort, $dir) . sort_th('Mestres', 'm', $sort, $dir, 'num') . sort_th('Companheiros', 'c', $sort, $dir, 'num') . sort_th('Aprendizes', 'a', $sort, $dir, 'num')
        . sort_th('Não vão', 'aus', $sort, $dir, 'num') . sort_th('Talvez', 'tal', $sort, $dir, 'num') . sort_th('Sem resposta', 'sin', $sort, $dir, 'num') . '<th class="c-ico">Arquivo</th></tr></thead><tbody>';
    foreach ($list as $t) {
        $resp = fn($v) => '<form method="post" action="' . e(url("$path/{$t['id']}/mi-respuesta")) . '">' . csrf_field() . '<input type="hidden" name="accion" value="responder"><input type="hidden" name="respuesta" value="' . $v . '">'
            . '<input type="hidden" name="_back" value="' . e($path . ($qs ? "?$qs" : '')) . '"><button>' . icon(RESPUESTAS[$v][2]) . e(RESPUESTAS[$v][0]) . '</button></form>';
        $m = '<a href="' . e(url("$path/{$t['id']}")) . '">' . icon('eye') . 'Ver convocação e respostas</a>';
        if (in_array($t['mia'], ['sin', 'asistire', 'no_asistire', 'tal_vez'], true) && $t['fecha'] >= today()) foreach (array_keys(RESPUESTAS) as $rv) if ($t['mia'] !== $rv) $m .= $resp($rv);
        if ($t['orden_dia']) $m .= '<button type="button" data-open="dlg-t' . $t['id'] . '">' . icon('info') . 'Ver ordem do dia</button>';
        if ($t['archivo']) $m .= '<a href="' . e(archivo_ver_url('tenidas-convocatorias', $t['id'])) . '" target="_blank">' . icon('download') . 'Baixar convocação</a>';
        if ($edit) $m .= '<a href="' . e(url('tenidas/asistencia?id=' . $t['id'])) . '">' . icon('user-check') . 'Registrar presença</a><a href="' . e(url("$path/{$t['id']}/editar")) . '">' . icon('edit') . 'Editar</a>'
            . '<form method="post" action="' . e(url("$path/{$t['id']}/borrar")) . '" data-confirm="Excluir esta convocação? Não é possível desfazer.">' . csrf_field()
            . '<input type="hidden" name="_back" value="' . e($path . ($qs ? "?$qs" : '')) . '"><button class="danger-item">' . icon('trash') . 'Excluir</button></form>';
        $n = fn($v) => '<td class="num">' . (int) $v . '</td>';
        $h .= '<tr' . ($t['fecha'] >= today() ? ' class="next"' : '') . '><td class="c-menu">' . row_menu($m) . '</td><td class="nowrap"><a class="ul" href="' . e(url("$path/{$t['id']}")) . '"><strong>' . e(fdate($t['fecha'])) . '</strong></a></td><td>' . grado_badge($t['grado']) . '</td>'
            . '<td class="nowrap">' . $miaLbl($t['mia']) . '</td>' . $n($t['m']) . $n($t['c']) . $n($t['a']) . $n($t['aus']) . $n($t['tal']) . $n($t['sin'])
            . '<td class="c-ico">' . field_display(['type' => 'file', 'ver_url' => 'archivo/ver/tenidas-convocatorias/{id}'], $t['archivo'], $t) . '</td></tr>';
        if ($t['orden_dia']) $GLOBALS['_dlgs'] = ($GLOBALS['_dlgs'] ?? '') . '<dialog class="dlg" id="dlg-t' . $t['id'] . '"><h3>' . e(($t['tipo'] ?: 'Sessão') . ' · ' . fdate($t['fecha']) . ($t['hora'] ? ' ' . $t['hora'] : '')) . '</h3>'
            . '<p class="muted">Grau de ' . e(grado($t['grado'])) . '</p><div class="prose-lite">' . nl2br(e($t['orden_dia'])) . '</div><div class="dlg-actions"><button class="btn ghost" type="button" data-cerrar-dialog>Fechar</button></div></dialog>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="11">' . empty_state('Não há convocações para esta busca ou filtros', 'calendar') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'convocações') . '</section>' . ($GLOBALS['_dlgs'] ?? '');
    page('Convocações', $h);
}

function p_realizadas() {
    require_perm('tenidas/realizadas');
    $path = 'tenidas/realizadas'; $edit = can($path, 'editar');
    [$d, $hh] = tenidas_rango('-1 year', 'today');
    $w = ["t.estado = 'realizada'"]; $p = []; $chips = [];
    if ($d !== '') { $w[] = 't.fecha >= ?'; $p[] = $d; }
    if ($hh !== '') { $w[] = 't.fecha <= ?'; $p[] = $hh; }
    if ($d !== '' || $hh !== '') $chips[] = ['Data: ' . ($d ? fdate($d) : '…') . ' a ' . ($hh ? fdate($hh) : '…'), ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'p' => null]];
    if (($g = get('f_grado')) !== '' && isset(GRADOS[(int) $g])) { $w[] = 't.grado = ?'; $p[] = (int) $g; $chips[] = ['Grau: ' . grado($g), ['f_grado' => null, 'p' => null]]; }
    $tipos = catalogo_options('tipo_tenida');
    if (($tp = get('f_tipo')) !== '' && isset($tipos[$tp])) { $w[] = 't.tipo = ?'; $p[] = $tp; $chips[] = ['Tipo: ' . $tp, ['f_tipo' => null, 'p' => null]]; }
    if (($q = get('q')) !== '') { $w[] = '(t.tipo LIKE ? OR t.orden_dia LIKE ? OR t.acta LIKE ? OR t.fecha LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%"); }
    if (!is_admin()) { $w[] = 't.grado <= ?'; $p[] = user_grado(); }
    $from = 'FROM tenidas t LEFT JOIN (SELECT tenida_id, SUM(presente) n FROM asistencias GROUP BY tenida_id) a ON a.tenida_id = t.id WHERE ' . implode(' AND ', $w);
    $sorts = ['fecha' => 't.fecha', 'grado' => 't.grado', 'tipo' => 't.tipo', 'asistentes' => 'asistentes', 'visitantes' => 't.visitantes'];
    [$sort, $dir] = sort_state($sorts, 'fecha');
    $sel = "SELECT t.*, COALESCE(a.n, 0) asistentes $from ORDER BY {$sorts[$sort]} $dir, t.fecha DESC";
    if (get('export') === 'csv') csv_out('sessoes-realizadas', ['Data', 'Grau', 'Tipo', 'Presentes', 'Visitantes'], array_map(fn($t) => [fdate($t['fecha']), grado($t['grado']), $t['tipo'], $t['asistentes'], (int) $t['visitantes']], rows($sel, $p)));
    $total = (int) val("SELECT COUNT(*) $from", $p);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("$sel LIMIT $per OFFSET $off", $p);
    $menu = ($edit && empty(crud_defs()[$path]['no_import']) ? '<div class="dd-label">Ações</div><a href="' . e(url("$path/importar")) . '">' . icon('upload') . 'Importar</a>' : '')
        . '<div class="dd-label">Filtros</div>' . dd_range('Filtrar por data', 'f_fecha', $d !== '' || $hh !== '' ? [$d, $hh] : null) . dd_filter('Filtrar por grau', 'f_grado', GRADOS, get('f_grado'))
        . dd_filter('Filtrar por tipo', 'f_tipo', $tipos, get('f_tipo'))
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>'
        . '<a href="' . e(url("export/$path/pdf") . '?' . http_build_query(['desde' => $d, 'hasta' => $hh, 'q' => get('q'), 'f_grado' => get('f_grado')])) . '">' . icon('file') . 'Exportar PDF</a>' . dd_per($per, $auto);
    $qs = http_build_query(array_filter($_GET, 'is_string'));
    $h = '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar em Sessões Realizadas…') . '<div class="spacer"></div>'
        . ($edit ? '<a class="btn" href="' . e(url("$path/nuevo")) . '">' . icon('plus') . 'Adicionar sessão</a>' : '') . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'f_grado' => null, 'f_tipo' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table"><thead><tr><th class="c-menu"></th>' . sort_th('Data', 'fecha', $sort, $dir) . sort_th('Grau', 'grado', $sort, $dir)
        . sort_th('Tipo', 'tipo', $sort, $dir, 'wide') . sort_th('Presentes', 'asistentes', $sort, $dir, 'num') . sort_th('Visitantes', 'visitantes', $sort, $dir, 'num')
        . '<th class="c-ico">Ata</th><th class="c-ico">Livro de presença</th></tr></thead><tbody>';
    foreach ($list as $t) {
        $m = '<a href="' . e(url('tenidas/asistencia?id=' . $t['id'])) . '">' . icon('user-check') . ($edit ? 'Presença' : 'Ver presença') . '</a>'
            . '<a href="' . e(url('tenidas/libro?id=' . $t['id'])) . '">' . icon('download') . 'Livro de presença</a>'
            . (can('tenidas/resumen') ? '<a href="' . e(url('tenidas/resumen/' . $t['id'] . '/pdf')) . '">' . icon('file') . 'Resumo de presença (PDF)</a>' : '')
            . ($t['acta_archivo'] ? '<a href="' . e(archivo_ver_url('tenidas-realizadas-acta-archivo', $t['id'])) . '" target="_blank">' . icon('file') . 'Ver ata</a>' : '');
        if ($edit) $m .= '<a href="' . e(url("$path/{$t['id']}/editar")) . '">' . icon('edit') . 'Editar</a>'
            . '<form method="post" action="' . e(url("$path/{$t['id']}/borrar")) . '" data-confirm="Excluir esta sessão e sua presença? Não é possível desfazer.">' . csrf_field()
            . '<input type="hidden" name="_back" value="' . e($path . ($qs ? "?$qs" : '')) . '"><button class="danger-item">' . icon('trash') . 'Excluir</button></form>';
        $h .= '<tr><td class="c-menu">' . row_menu($m) . '</td><td class="nowrap"><strong>' . e(fdate($t['fecha'])) . '</strong></td><td>' . grado_badge($t['grado']) . '</td>'
            . '<td class="wide">' . e($t['tipo']) . '</td><td class="num">' . (int) $t['asistentes'] . '</td><td class="num">' . (int) $t['visitantes'] . '</td>'
            . '<td class="c-ico">' . field_display(['type' => 'file', 'ver_url' => 'archivo/ver/tenidas-realizadas-acta-archivo/{id}'], $t['acta_archivo'], $t) . '</td>'
            . '<td class="c-ico"><a class="icon-btn sm" href="' . e(url('tenidas/libro?id=' . $t['id'])) . '" title="Baixar livro de presença">' . icon('download') . '</a></td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="8">' . empty_state('Não há sessões realizadas para esta busca ou filtros', 'calendar') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'sessões') . '</section>';
    page('Realizadas', $h);
}

// Libro de asistencia de una tenida (CSV para Excel)
function p_tenida_libro() {
    require_perm('tenidas/realizadas');
    $t = row('SELECT * FROM tenidas WHERE id = ?', [(int) get('id')]);
    if (!tenida_visible($t)) { flash('Sessão não encontrada.', 'err'); redirect('tenidas/realizadas'); }
    $rs = rows('SELECT h.matricula, h.apellido, h.nombres, h.grado, a.presente, a.justificada FROM asistencias a JOIN hermanos h ON h.id = a.hermano_id WHERE a.tenida_id = ? ORDER BY h.grado DESC, h.apellido', [$t['id']]);
    audit('exportar', 'tenidas', $t['id'], 'livro de presença');
    csv_out('livro-presenca-' . $t['fecha'], ['Sessão', 'Matrícula', 'Irmão', 'Grau', 'Presença'], array_map(fn($r) => [fdate($t['fecha']) . ' · ' . $t['tipo'], $r['matricula'], nombre_h($r), grado($r['grado']),
        $r['presente'] ? 'Presente' : ($r['justificada'] ? 'Justificado' : 'Ausente')], $rs));
}

// Resumen: una tarjeta desplegable por tenida, con asistentes por grado y ceremonias del día.
function p_resumen_tenidas() {
    require_perm('tenidas/resumen');
    if (get('vista') === 'hermano') { p_resumen_por_hermano(); return; }
    $y = date('Y');
    $d = get('f_fecha_desde') ?: "$y-01-01"; $hh = get('f_fecha_hasta') ?: "$y-12-31";
    $w = ["t.estado = 'realizada'", 't.fecha >= ?', 't.fecha <= ?']; $p = [$d, $hh];
    if (!is_admin()) { $w[] = 't.grado <= ?'; $p[] = user_grado(); }
    $ts = rows('SELECT t.* FROM tenidas t WHERE ' . implode(' AND ', $w) . ' ORDER BY t.fecha DESC, t.id DESC', $p);
    $asis = []; $cer = [];
    if ($ts) {
        $ids = implode(',', array_map(fn($t) => (int) $t['id'], $ts));
        foreach (rows("SELECT a.tenida_id, h.id, h.apellido, h.nombres, h.grado FROM asistencias a JOIN hermanos h ON h.id = a.hermano_id WHERE a.presente = 1 AND a.tenida_id IN ($ids) ORDER BY h.apellido, h.nombres") as $r)
            $asis[$r['tenida_id']][(int) $r['grado']][] = $r;
        $tipos = ['iniciacion' => 'Iniciação', 'aumento' => 'Elevação', 'exaltacion' => 'Exaltação', 'afiliacion' => 'Filiação', 'regularizacion' => 'Regularização'];
        foreach (rows('SELECT i.fecha, i.tipo, h.apellido, h.nombres FROM incorporaciones i JOIN hermanos h ON h.id = i.hermano_id WHERE i.fecha BETWEEN ? AND ? ORDER BY h.apellido', [$d, $hh]) as $r)
            $cer[$r['fecha']][] = '<li><b>' . e($tipos[$r['tipo']] ?? ucfirst($r['tipo'])) . '</b> do Q∴ Ir∴ ' . e($r['apellido'] . ', ' . $r['nombres']) . '</li>';
    }
    $menu = '<div class="dd-label">Período</div>' . dd_range('Filtrar por data', 'f_fecha', [$d, $hh])
        . '<div class="dd-label">Visualização</div><a href="' . e(qsx(['vista' => 'hermano'])) . '">' . icon('users') . 'Presença por Irmão</a>';
    $h = '<div class="res-top"><span class="muted">' . e(fdate($d)) . ' a ' . e(fdate($hh)) . ' · ' . count($ts) . ' sessão' . (count($ts) === 1 ? '' : 's') . '</span><div class="spacer"></div>' . kebab($menu) . '</div>';
    $gn = [3 => 'Mestres', 2 => 'Companheiros', 1 => 'Aprendizes'];
    foreach ($ts as $i => $t) {
        $byG = $asis[$t['id']] ?? []; $n = array_sum(array_map('count', $byG));
        $cols = '';
        foreach ($gn as $g => $lbl) if (!empty($byG[$g]))
            $cols .= '<div class="res-col"><div class="res-gh"><span class="grado g' . $g . '">' . $lbl . '</span><span class="muted">' . count($byG[$g]) . '</span></div><ul>'
                . implode('', array_map(fn($x) => '<li>' . (hoja_link_ok($x['id']) ? '<a href="' . e(url(hoja_url($x['id']))) . '">' . e($x['apellido'] . ', ' . $x['nombres']) . '</a>' : e($x['apellido'] . ', ' . $x['nombres'])) . '</li>', $byG[$g])) . '</ul></div>';
        $h .= '<details class="card res-t"' . ($i === 0 ? ' open' : '') . '><summary><span class="res-chev">' . icon('chevron') . '</span><div class="res-head"><strong>Sessão de ' . e(fdate($t['fecha'])) . '</strong>'
            . '<span>' . grado_badge($t['grado']) . '<span class="muted">' . e(($t['tipo'] ?: 'Sessão') . ' · ' . $n . ' IIr∴') . '</span></span></div>'
            . '<a class="icon-btn sm" href="' . e(url('tenidas/resumen/' . $t['id'] . '/pdf')) . '" title="Resumo de presença em PDF" data-stop-prop>' . icon('file') . '</a>'
            . '<a class="icon-btn sm" href="' . e(url('tenidas/libro?id=' . $t['id'])) . '" title="Baixar livro de presença" data-stop-prop>' . icon('download') . '</a></summary>'
            . '<div class="res-body"><div class="res-kv"><small class="muted">Visitantes</small><b>' . (int) $t['visitantes'] . '</b></div>'
            . '<h4>Presentes do Quadro de Obreiros</h4>' . ($cols ? '<div class="res-cols">' . $cols . '</div>' : '<p class="muted">Não foi registrada presença nesta sessão. <a class="ul" href="' . e(url('tenidas/asistencia?id=' . $t['id'])) . '">Registrar</a></p>')
            . (!empty($cer[$t['fecha']]) ? '<h4>Cerimônias</h4><ul class="res-cer">' . implode('', $cer[$t['fecha']]) . '</ul>' : '')
            . ($t['acta'] ? '<h4>Ata</h4><p class="muted">' . nl2br(e($t['acta'])) . '</p>' : '') . '</div></details>';
    }
    if (!$ts) $h .= '<section class="card">' . empty_state('Não há sessões realizadas neste período', 'calendar') . '</section>';
    page('Resumo', $h);
}

/* ---------- Convocatoria: respuestas de los Hermanos ---------- */
// GET /tenidas/convocatorias/{id}: datos, contadores, mi respuesta y la lista de respuestas.
function p_convocatoria_ver($id) {
    require_perm('tenidas/convocatorias');
    $path = 'tenidas/convocatorias';
    $t = row('SELECT * FROM tenidas WHERE id = ?', [$id]);
    if (!tenida_visible($t)) { flash('Convocação não encontrada.', 'err'); redirect($path); }
    $edit = can($path, 'editar'); $hid = (int) (user()['hermano_id'] ?? 0);
    $conv = array_flip(tenida_convocados_ids($t));
    $resp = []; foreach (rows('SELECT * FROM tenida_respuestas WHERE tenida_id = ?', [$id]) as $r) $resp[(int) $r['hermano_id']] = $r;
    $ids = array_keys($conv + $resp);
    $hs = $ids ? rows('SELECT id, apellido, nombres, grado, estado, matricula FROM hermanos WHERE id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY grado DESC, apellido, nombres') : [];
    $cnt = ['asistire' => 0, 'no_asistire' => 0, 'tal_vez' => 0];
    foreach ($resp as $h => $r) if (isset($conv[$h], $cnt[$r['respuesta']])) $cnt[$r['respuesta']]++;
    $sin = count($conv) - array_sum($cnt);
    $abierta = $t['fecha'] >= today();
    $titulo = ($t['tipo'] ?: 'Sessão') . ' de ' . fdate($t['fecha']) . ($t['hora'] ? ' · ' . $t['hora'] . ' h' : '');

    $h = '<div class="form-wrap conv-det"><section class="card panel"><div class="panel-head"><h3>' . icon('calendar') . e($titulo) . '</h3>' . grado_badge($t['grado']) . '</div><div class="sec-body">'
        . ($t['orden_dia'] ? '<div class="prose-lite">' . nl2br(e($t['orden_dia'])) . '</div>' : '<p class="muted">Sem mensagem.</p>')
        . ($t['archivo'] ? '<p><a class="btn ghost" href="' . e(archivo_ver_url('tenidas-convocatorias', $t['id'])) . '" target="_blank">' . icon('download') . 'Baixar convocação</a></p>' : '') . '</div></section>';
    $h .= '<div class="cards k4">' . card('Vou', (string) $cnt['asistire'], 'de ' . count($conv) . ' convocados', 'green') . card('Não vou', (string) $cnt['no_asistire'], '', 'red')
        . card('Talvez', (string) $cnt['tal_vez']) . card('Sem resposta', (string) max(0, $sin)) . '</div>';

    // Mi respuesta
    if ($hid && isset($conv[$hid])) {
        $mia = $resp[$hid] ?? null;
        $opts = '';
        foreach (RESPUESTAS as $k => [$l, , $ic]) $opts .= '<label class="resp-opt"><input type="radio" name="respuesta" value="' . $k . '" required' . (($mia['respuesta'] ?? '') === $k ? ' checked' : '') . ($abierta ? '' : ' disabled') . '>'
            . '<span>' . icon($ic) . e($l) . '</span></label>';
        $body = ($mia ? '<p class="full-row">Você respondeu ' . respuesta_badge($mia['respuesta']) . ' <span class="muted small">' . e(hace($mia['fecha'])) . '</span></p>' : '')
            . '<div class="resp-opts full-row">' . $opts . '</div>'
            . form_fields_html(['comentario' => f('Comentário (opcional)', 'textarea', ['max' => 500, 'placeholder' => 'Por exemplo: chego depois das 21 h.'])], ['comentario'], ['comentario' => $mia['comentario'] ?? ''])
            . ($abierta ? '<div class="full-row"><button class="btn">' . icon('check') . ($mia ? 'Alterar minha resposta' : 'Enviar resposta') . '</button> <small class="help">Você pode alterá-la até o dia da sessão.</small></div>'
                : '<p class="muted full-row">A sessão já passou: não é possível alterar a resposta.</p>');
        if (!$abierta) $body = str_replace('<textarea ', '<textarea disabled ', $body);
        $h .= '<form method="post" action="' . e(url("$path/$id/mi-respuesta")) . '">' . csrf_field() . '<input type="hidden" name="accion" value="responder">'
            . form_section('Minha resposta', $body, 'user-check') . '</form>';
    } elseif ($hid) $h .= '<p class="muted">Você não está entre os convocados para esta sessão.</p>';

    // Lista de respuestas (los comentarios los ven quienes administran convocatorias y cada autor).
    $f = get('r'); $filtros = ['' => 'Todos'] + array_map(fn($x) => $x[0], RESPUESTAS) + ['sin' => 'Sem resposta'];
    if (!isset($filtros[$f])) $f = '';
    $tabs = '<nav class="seg-tabs">'; foreach ($filtros as $k => $l) $tabs .= '<a class="' . ($f === (string) $k ? 'on' : '') . '" href="' . e(qsx(['r' => (string) $k])) . '">' . e($l) . '</a>'; $tabs .= '</nav>';
    $body = [];
    foreach ($hs as $x) {
        $r = $resp[(int) $x['id']] ?? null; $rv = $r['respuesta'] ?? 'sin';
        if ($f !== '' && $f !== $rv) continue;
        $nota = !isset($conv[(int) $x['id']]) ? ' <span class="st-badge soft-gray">Não está mais entre os convocados</span>' : '';
        $com = $r && $r['comentario'] !== null && $r['comentario'] !== '' && ($edit || (int) $x['id'] === $hid) ? e($r['comentario']) : '<span class="muted">—</span>';
        $body[] = ['<strong>' . e(nombre_h($x)) . '</strong>' . $nota, grado_badge($x['grado']), respuesta_badge($r['respuesta'] ?? null), $com, $r ? e(fdatetime($r['fecha'])) : '<span class="muted">—</span>'];
    }
    $h .= '<section class="card panel"><div class="panel-head"><h3>Respostas</h3>' . $tabs . '</div>' . table_html(['Irmão', 'Grau', 'Resposta', 'Comentário', 'Data'], $body, 'Não há Irmãos nesta visualização.') . '</section>';

    $acc = '<a class="btn ghost" href="' . e(url($path)) . '">Voltar</a>';
    if (can('tenidas/resumen')) $acc .= '<a class="btn ghost" href="' . e(url("tenidas/resumen/$id/pdf")) . '">' . icon('file') . 'Resumo em PDF</a>';
    if ($edit) $acc .= '<form method="post" action="' . e(url("$path/$id/actualizar-todas")) . '" data-confirm="Os convocados serão recalculados com os Irmãos ativos de grau ' . e(grado($t['grado'])) . ' ou superior. As respostas já dadas são mantidas. Continuar?">'
        . csrf_field() . '<input type="hidden" name="accion" value="actualizar"><button class="btn ghost">' . icon('refresh') . 'Atualizar convocados</button></form>'
        . '<a class="btn ghost" href="' . e(url('tenidas/asistencia?id=' . $id)) . '">' . icon('user-check') . 'Registrar presença</a>'
        . '<a class="btn" href="' . e(url("$path/$id/editar")) . '">' . icon('edit') . 'Editar</a>';
    $h .= '<div class="form-actions">' . $acc . '</div></div>';
    render('page', ['title' => $titulo, 'html' => $h, 'actions' => '', 'crumb_trail' => [[$path, 'Convocações']]]);
}

// POST /tenidas/convocatorias/{id}/mi-respuesta (accion=responder): voy, no voy o tal vez, con comentario. Avisa al Secretario.
function p_convocatoria_responder($id) {
    require_perm('tenidas/convocatorias');
    $path = 'tenidas/convocatorias';
    if (!is_post()) redirect("$path/$id");
    csrf_check();
    $back = (string) post('_back');
    if (!preg_match('#^tenidas/convocatorias(/\d+)?(\?[\w=&%.+-]*)?$#', $back)) $back = "$path/$id";
    $t = row('SELECT * FROM tenidas WHERE id = ?', [$id]); $hid = (int) (user()['hermano_id'] ?? 0); $rv = post('respuesta');
    if (post('accion') !== 'responder' || !tenida_visible($t)) { flash('Convocação não encontrada.', 'err'); redirect($path); }
    if (!isset(RESPUESTAS[$rv])) { flash('Escolha Vou, Não vou ou Talvez.', 'err'); redirect($back); }
    if (!$hid || !in_array($hid, tenida_convocados_ids($t), true)) { flash('Você não está entre os convocados para esta sessão.', 'err'); redirect($back); }
    if ($t['fecha'] < today()) { flash('A sessão já passou: não é possível alterar a resposta.', 'err'); redirect($back); }
    $com = mb_substr(trim((string) post('comentario')), 0, 500);
    $prev = row('SELECT * FROM tenida_respuestas WHERE tenida_id = ? AND hermano_id = ?', [$id, $hid]);
    // Desde la lista (botones rápidos) no viene comentario: se conserva el anterior.
    if (!isset($_POST['comentario']) && $prev) $com = (string) $prev['comentario'];
    q('DELETE FROM tenida_respuestas WHERE tenida_id = ? AND hermano_id = ?', [$id, $hid]);
    insert('tenida_respuestas', ['tenida_id' => $id, 'hermano_id' => $hid, 'respuesta' => $rv, 'fecha' => now(), 'comentario' => $com]);
    $lbl = RESPUESTAS[$rv][0];
    audit('responder', 'tenidas', $id, $lbl . ($com !== '' ? ": $com" : '') . ($prev ? ' (antes: ' . (RESPUESTAS[$prev['respuesta']][0] ?? $prev['respuesta']) . ')' : ''));
    if (!$prev || $prev['respuesta'] !== $rv || (string) $prev['comentario'] !== $com) {
        $txt = nombre_h(user()) . ': ' . $lbl . ($com !== '' ? " — $com" : '');
        foreach (usuarios_con_cargo('Secretário') as $uid) if ((int) $uid !== (int) user()['id'])
            avisar('tenidas/convocatorias', 'respuesta', $uid, 'Resposta à convocação de ' . fdate($t['fecha']), $txt, 'Convocações', $prev ? 'Resposta alterada' : 'Nova resposta', "$path/$id");
    }
    flash('Resposta registrada: ' . $lbl . '.');
    redirect($back);
}

// POST /tenidas/convocatorias/{id}/actualizar-todas (accion=actualizar): recalcula los convocados según el grado; las respuestas se conservan.
function p_convocatoria_actualizar($id) {
    require_perm('tenidas/convocatorias', 'editar');
    $path = 'tenidas/convocatorias';
    if (!is_post()) redirect("$path/$id");
    csrf_check();
    $t = row('SELECT * FROM tenidas WHERE id = ?', [$id]);
    if (post('accion') !== 'actualizar' || !tenida_visible($t)) { flash('Convocação não encontrada.', 'err'); redirect($path); }
    $antes = array_map('intval', array_column(rows('SELECT hermano_id FROM tenida_convocados WHERE tenida_id = ?', [$id]), 'hermano_id'));
    $nuevos = convocables_ids($t['grado']);
    $alta = array_values(array_diff($nuevos, $antes)); $baja = array_values(array_diff($antes, $nuevos));
    db()->beginTransaction();
    q('DELETE FROM tenida_convocados WHERE tenida_id = ?', [$id]);
    foreach ($nuevos as $h) insert('tenida_convocados', ['tenida_id' => $id, 'hermano_id' => $h]);
    db()->commit();
    // Se avisa sólo a los recién agregados (si antes no había lista, todos ya habían sido avisados al crearla).
    if ($antes && $alta && $t['fecha'] >= today())
        foreach (rows('SELECT id FROM usuarios WHERE activo = 1 AND hermano_id IN (' . implode(',', $alta) . ')') as $u)
            avisar('tenidas/convocatorias', 'convocado', $u['id'], 'Nova convocação: sessão de ' . fdate($t['fecha']), (string) $t['orden_dia'], 'Convocações', 'Convocado', "$path/$id", convocatoria_vars($t, $id));
    audit('editar', 'tenidas', $id, 'Convocados recalculados: ' . count($nuevos) . ' (+' . count($alta) . ', -' . count($baja) . ')');
    flash('Convocados atualizados: ' . count($nuevos) . ' Irmãos' . ($antes ? ' (' . count($alta) . ' adicionados, ' . count($baja) . ' removidos)' : '') . '. As respostas já dadas são mantidas.');
    redirect("$path/$id");
}

// GET /tenidas/resumen/{id}/pdf: convocados, respuestas y asistencia de una tenida.
function p_tenida_resumen_pdf($id) {
    require_perm('tenidas/resumen');
    $t = row('SELECT * FROM tenidas WHERE id = ?', [$id]);
    if (!tenida_visible($t)) { flash('Sessão não encontrada.', 'err'); redirect('tenidas/resumen'); }
    $realizada = $t['estado'] === 'realizada';
    $guardados = array_map('intval', array_column(rows('SELECT hermano_id FROM tenida_convocados WHERE tenida_id = ?', [$id]), 'hermano_id'));
    // Una tenida realizada sin lista de convocados se resume con la asistencia tomada.
    $conv = array_flip($guardados ?: ($realizada ? [] : convocables_ids($t['grado'])));
    $resp = []; foreach (rows('SELECT * FROM tenida_respuestas WHERE tenida_id = ?', [$id]) as $r) $resp[(int) $r['hermano_id']] = $r;
    $asis = []; foreach (rows('SELECT * FROM asistencias WHERE tenida_id = ?', [$id]) as $a) $asis[(int) $a['hermano_id']] = $a;
    $ids = array_keys($conv + $asis + $resp);
    $hs = $ids ? rows('SELECT id, apellido, nombres, grado, matricula FROM hermanos WHERE id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY grado DESC, apellido, nombres') : [];
    $c = ['asistire' => 0, 'no_asistire' => 0, 'tal_vez' => 0]; $pres = 0; $just = 0; $aus = 0; $body = [];
    foreach ($hs as $x) {
        $i = (int) $x['id']; $r = $resp[$i]['respuesta'] ?? null; $a = $asis[$i] ?? null;
        if ($r && isset($c[$r]) && (isset($conv[$i]) || !$conv)) $c[$r]++;
        $as = !$realizada ? '—' : ($a && $a['presente'] ? 'Presente' : ($a && $a['justificada'] ? 'Justificado' : 'Ausente'));
        if ($realizada) { if ($as === 'Presente') $pres++; elseif ($as === 'Justificado') $just++; else $aus++; }
        $body[] = [(string) $x['matricula'], nombre_h($x), grado($x['grado']), isset(RESPUESTAS[$r]) ? RESPUESTAS[$r][0] : 'Sem resposta', $as,
            !empty($resp[$i]['comentario']) ? $resp[$i]['comentario'] : ''];
    }
    $nConv = count($conv) ?: count($hs);
    $pdf = pdf_doc('Resumo de presença', ($t['tipo'] ?: 'Sessão') . ' de ' . fdate($t['fecha']) . ($t['hora'] ? ' · ' . $t['hora'] . ' h' : '') . ' · Grau de ' . grado($t['grado'])
        . ($realizada ? '' : ' · Sessão ainda não realizada: são exibidas as respostas à convocação'));
    pdf_heading($pdf, 'Respostas à convocação');
    pdf_stats($pdf, [['Convocados', $nConv], ['Vou', $c['asistire']], ['Não vou', $c['no_asistire']], ['Talvez', $c['tal_vez']]]);
    if ($realizada) {
        pdf_heading($pdf, 'Presença');
        pdf_stats($pdf, [['Presentes', $pres], ['Justificados', $just], ['Ausentes', $aus], ['Visitantes', (int) $t['visitantes']],
            ['% de presença', $nConv ? number_format($pres * 100 / $nConv, 1, ',', '.') . '%' : '—'], ['Confirmaram e vieram', count(array_filter($hs, fn($x) => ($resp[(int) $x['id']]['respuesta'] ?? '') === 'asistire' && !empty($asis[(int) $x['id']]['presente'])))]]);
    }
    pdf_heading($pdf, 'Detalhe por Irmão');
    pdf_table($pdf, ['Matrícula', 'Irmão', 'Grau', 'Resposta', 'Presença', 'Comentário'], $body, null, [], 'Não há Irmãos convocados nem presença registrada.');
    if ($realizada && $t['acta']) { pdf_heading($pdf, 'Observações'); $pdf->setFont(9); $pdf->para($t['acta']); }
    audit('exportar', 'tenidas', $id, 'resumo de presença em PDF');
    pdf_send($pdf, 'resumo-sessao-' . $t['fecha']);
}

