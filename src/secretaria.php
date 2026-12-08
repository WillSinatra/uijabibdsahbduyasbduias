<?php
// Secretaría: Administración (catálogos), Admisiones con aplomos y votaciones, incorporación de afiliados.

function p_secretaria_admin() {
    require_perm('secretaria/administracion');
    $cnt = []; foreach (rows('SELECT tipo, COUNT(*) n FROM catalogos GROUP BY tipo') as $r) $cnt[$r['tipo']] = (int) $r['n'];
    $h = '<div class="hub wide"><div class="cat-grid">';
    foreach (catalogo_defs() as $slug => $c) {
        $n = match ($c[0]) { null => $slug === 'tipos-situacion' ? count(estados_hermano()) : count(categorias_miembro_especial()), '@cargos' => (int) val('SELECT COUNT(*) FROM cargos'), default => $cnt[$c[0]] ?? 0 };
        $h .= '<a class="card cat-card" href="' . e(url("secretaria/administracion/$slug")) . '">' . icon($c[3]) . icon('arrow', 'go') . '<strong>' . e($c[1]) . '</strong><span class="muted">' . e($c[2]) . '</span>'
            . '<footer><small class="muted">' . $n . ' registro' . ($n === 1 ? '' : 's') . '</small>' . ($c[0] === null ? '<small class="muted">' . icon('lock') . 'Somente leitura</small>' : '') . '</footer></a>';
    }
    $h .= '</div><div class="form-actions"><a class="btn ghost" href="' . e(url('secretaria/admisiones')) . '">Ir para Admissões' . icon('arrow-right') . '</a><a class="btn ghost" href="' . e(url('secretaria/afiliaciones')) . '">Ir para Filiações' . icon('arrow-right') . '</a></div></div>';
    page('Administração', $h);
}
// Catálogos fijos (los define el sistema porque otras secciones dependen de sus valores)
function p_catalogo_ro($slug) {
    require_perm('secretaria/administracion');
    $c = catalogo_defs()[$slug];
    $items = $slug === 'tipos-situacion' ? array_values(estados_hermano()) : array_values(categorias_miembro_especial());
    $h = '<section class="card panel cl"><div class="cl-bar"><p class="muted ro-note">' . icon('lock') . 'Este catálogo é definido pelo sistema: ' . ($slug === 'tipos-situacion' ? 'os estados são usados em Atividade, Quadro de Obreiros e Calendário.' : 'as categorias são usadas em Membros especiais e no Quadro de Obreiros.') . '</p></div>'
        . '<table class="cl-table"><thead><tr><th class="c-menu"></th><th>Nome</th></tr></thead><tbody>';
    foreach ($items as $i) $h .= '<tr><td class="c-menu"></td><td>' . e($i) . '</td></tr>';
    $h .= '</tbody></table>' . list_foot(count($items), count($items), 1, 1, 100, 'registros') . '</section>';
    render('page', ['title' => $c[1], 'html' => $h, 'actions' => '', 'crumb_trail' => [['secretaria/administracion', 'Administração']]]);
}

/* ---------- Admisiones ---------- */
const APLOMO_ESTADOS = ['Não atribuída' => 'soft-gray', 'Atribuída' => 'soft-blue', 'Realizada' => 'soft-green'];
const APLOMO_OPINIONES = ['Favorável' => 'soft-green', 'Desfavorável' => 'soft-red', 'Com ressalvas' => 'soft-amber'];
const VOTACION_RESULTADOS = ['Aprovada' => 'soft-green', 'Rejeitada' => 'soft-red', 'Adiada' => 'soft-amber'];

function p_admisiones() {
    require_perm('secretaria/admisiones');
    $def = crud_defs()['secretaria/admisiones']; $edit = can('secretaria/admisiones', 'editar');
    $w = []; $p = []; $chips = [];
    if (($q = get('q')) !== '') { $w[] = '(a.apellido LIKE ? OR a.nombres LIKE ? OR a.dni LIKE ? OR a.boletin LIKE ? OR a.email LIKE ?)'; array_push($p, ...array_fill(0, 5, "%$q%")); }
    $ests = catalogo_options('sit_admision');
    if (($s = get('f_estado')) !== '') { $w[] = 'a.estado = ?'; $p[] = $s; $chips[] = ['Estado: ' . $s, ['f_estado' => null, 'p' => null]]; }
    if (($d = get('f_fecha_desde')) !== '') { $w[] = 'a.fecha_solicitud >= ?'; $p[] = $d; }
    if (($hh = get('f_fecha_hasta')) !== '') { $w[] = 'a.fecha_solicitud <= ?'; $p[] = $hh; }
    if ($d !== '' || $hh !== '') $chips[] = ['Solicitação: ' . ($d ? fdate($d) : '…') . ' a ' . ($hh ? fdate($hh) : '…'), ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'p' => null]];
    $from = 'FROM admisiones a ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '');
    $sorts = ['candidato' => 'a.apellido', 'solicitud' => "COALESCE(a.fecha_solicitud, '')", 'boletin' => 'a.boletin', 'estado' => 'a.estado'];
    [$sort, $dir] = sort_state($sorts, 'solicitud');
    if (get('export') === 'csv') {
        $cols = array_filter($def['fields'], fn($fd) => !in_array($fd['type'], ['file', 'image'], true));
        audit('exportar', 'admisiones');
        csv_out('admisiones', array_map(fn($fd) => $fd['label'], $cols), array_map(fn($r) => array_map(fn($k) => html_entity_decode(strip_tags(field_display($cols[$k], $r[$k] ?? ''))), array_keys($cols)),
            rows("SELECT a.* $from ORDER BY {$sorts[$sort]} $dir", $p)));
    }
    $total = (int) val("SELECT COUNT(*) $from", $p);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("SELECT a.* $from ORDER BY {$sorts[$sort]} $dir, a.id DESC LIMIT $per OFFSET $off", $p);
    $ids = array_column($list, 'id') ?: [0]; $in = implode(',', array_map('intval', $ids));
    $apl = []; foreach (rows("SELECT * FROM admision_aplomos WHERE admision_id IN ($in) ORDER BY numero") as $r) $apl[$r['admision_id']][] = $r;
    $vot = []; foreach (rows("SELECT * FROM admision_votaciones WHERE admision_id IN ($in) ORDER BY numero") as $r) $vot[$r['admision_id']][] = $r;
    // Información: cantidad por estado
    $porEst = []; foreach (rows('SELECT estado, COUNT(*) n FROM admisiones GROUP BY estado') as $r) $porEst[$r['estado']] = (int) $r['n'];
    $info = '<li><span>Candidatos</span><b>' . array_sum($porEst) . '</b></li>';
    foreach ($ests as $e) $info .= '<li><span>' . estado_badge('sit_admision', $e) . '</span><b>' . ($porEst[$e] ?? 0) . '</b></li>';
    $info .= '<li><span>Sindicâncias pendentes</span><b>' . (int) val("SELECT COUNT(*) FROM admision_aplomos ap JOIN admisiones a ON a.id = ap.admision_id WHERE ap.estado <> 'Realizada'") . '</b></li>';
    $menu = ($edit ? '<div class="dd-label">Ações</div><a href="' . e(url('secretaria/admisiones/importar')) . '">' . icon('upload') . 'Importar</a>' : '')
        . '<div class="dd-label">Filtros</div>' . dd_filter('Filtrar por estado', 'f_estado', $ests, get('f_estado')) . dd_range('Filtrar por data de solicitação', 'f_fecha', $d !== '' || $hh !== '' ? [$d, $hh] : null)
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>' . dd_per($per, $auto);
    $h = '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar candidatos…') . '<div class="spacer"></div>'
        . '<button class="btn ghost" type="button" data-open="dlg-info">' . icon('info') . 'Informações</button>'
        . ($edit ? '<a class="btn" href="' . e(url('secretaria/admisiones/nuevo')) . '">' . icon('plus') . 'Adicionar candidato</a>' : '') . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_estado' => null, 'f_fecha_desde' => null, 'f_fecha_hasta' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table adm-table"><thead><tr><th class="c-menu"></th>' . sort_th('Candidato', 'candidato', $sort, $dir) . sort_th('Solicitação', 'solicitud', $sort, $dir)
        . sort_th('Boletim', 'boletin', $sort, $dir) . '<th>Sindicâncias</th><th>Votações</th>' . sort_th('Estado', 'estado', $sort, $dir) . '</tr></thead><tbody>';
    $qsHidden = '<input type="hidden" name="_back" value="' . e('secretaria/admisiones' . (($_SERVER['QUERY_STRING'] ?? '') ? '?' . $_SERVER['QUERY_STRING'] : '')) . '">';
    foreach ($list as $r) {
        $m = '';
        if ($edit) $m .= '<a href="' . e(url("secretaria/admisiones/{$r['id']}/editar")) . '">' . icon('edit') . 'Editar</a><a href="' . e(url('secretaria/admisiones/proceso?id=' . $r['id'])) . '">' . icon('clipboard') . 'Sindicâncias e votações</a>'
            . ($r['estado'] !== 'Iniciado' ? '<a href="' . e(url('secretaria/iniciar?id=' . $r['id'])) . '">' . icon('user-check') . 'Passar ao cadastro</a>' : '');
        if ($r['archivo']) $m .= '<a href="' . e(archivo_ver_url('secretaria-admisiones', $r['id'])) . '" target="_blank">' . icon('file') . 'Ver solicitação</a>';
        if ($edit) $m .= '<form method="post" action="' . e(url("secretaria/admisiones/{$r['id']}/borrar")) . '" onsubmit="return confirm(\'Excluir este candidato e suas sindicâncias? Não é possível desfazer.\')">' . csrf_field() . $qsHidden . '<button class="danger-item">' . icon('trash') . 'Excluir</button></form>';
        $ap = '';
        foreach ($apl[$r['id']] ?? [] as $a) $ap .= '<div class="proc-line"><b>Sindicância ' . (int) $a['numero'] . '</b><span class="muted">' . ($a['fecha'] ? e(fdate($a['fecha'])) : 'Sem data') . '</span><span class="st-badge ' . (APLOMO_ESTADOS[$a['estado']] ?? 'soft-gray') . '">' . e($a['estado']) . '</span></div>'
            . '<div class="proc-sub">' . ($a['hermano_id'] ? '<span class="muted small">' . e(hermano_nombre($a['hermano_id'])) . '</span>' : '') . '<span class="st-badge ' . (APLOMO_OPINIONES[$a['opinion']] ?? 'soft-gray') . '">' . e($a['opinion'] ?: 'Sem parecer registrado') . '</span></div>';
        $vo = '';
        foreach ($vot[$r['id']] ?? [] as $v) $vo .= '<div class="proc-line"><b>Votação ' . (int) $v['numero'] . '</b><span class="muted">' . ($v['fecha'] ? e(fdate($v['fecha'])) : 'Sem data') . '</span><span class="st-badge ' . (VOTACION_RESULTADOS[$v['resultado']] ?? 'soft-gray') . '">' . e($v['resultado'] ?: 'Pendente') . '</span></div>';
        $h .= '<tr><td class="c-menu">' . row_menu($m) . '</td><td class="nowrap"><strong class="up">' . e(mb_strtoupper($r['apellido'] . ', ' . $r['nombres'])) . '</strong></td><td class="nowrap">' . e(fdate($r['fecha_solicitud'])) . '</td>'
            . '<td>' . e(mb_strtoupper((string) $r['boletin'])) . '</td><td>' . ($ap ?: '<span class="muted">Sem sindicâncias</span>') . '</td><td>' . ($vo ?: '<span class="muted">Sem votações</span>') . '</td><td>' . estado_badge('sit_admision', $r['estado']) . '</td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="7">' . empty_state(get('q') || $chips ? 'Não há candidatos para esta busca ou filtros' : 'Ainda não há candidatos', 'user-plus') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'candidatos') . '</section>'
        . '<dialog class="dlg" id="dlg-info"><h3>Informações</h3><ul class="info-list">' . $info . '</ul><div class="dlg-actions"><button class="btn" type="button" onclick="this.closest(\'dialog\').close()">Fechar</button></div></dialog>';
    page('Admissões', $h);
}

function p_admision_proceso() {
    require_perm('secretaria/admisiones', 'editar');
    $a = row('SELECT * FROM admisiones WHERE id = ?', [(int) get('id')]);
    if (!$a) { flash('Candidato não encontrado.', 'err'); redirect('secretaria/admisiones'); }
    $self = 'secretaria/admisiones/proceso?id=' . $a['id'];
    if (is_post()) {
        csrf_check();
        $acc = post('accion'); $rid = (int) post('rid');
        if ($acc === 'add_aplomo') {
            $n = (int) val('SELECT COALESCE(MAX(numero), 0) FROM admision_aplomos WHERE admision_id = ?', [$a['id']]) + 1;
            insert('admision_aplomos', ['admision_id' => $a['id'], 'numero' => $n, 'estado' => 'Não atribuída']);
        } elseif ($acc === 'save_aplomo') {
            $old = row('SELECT * FROM admision_aplomos WHERE id = ? AND admision_id = ?', [$rid, $a['id']]);
            if ($old) {
                $hid = (int) post('hermano_id') ?: null; $est = isset(APLOMO_ESTADOS[post('estado')]) ? post('estado') : 'Não atribuída';
                if ($hid && $est === 'Não atribuída') $est = 'Atribuída';
                $op = isset(APLOMO_OPINIONES[post('opinion')]) ? post('opinion') : null;
                update('admision_aplomos', ['hermano_id' => $hid, 'fecha' => post('fecha') ?: null, 'estado' => $est, 'opinion' => $op], $rid);
                audit('editar', 'admision_aplomos', $rid, json_encode(['candidato' => nombre_h($a), 'numero' => $old['numero'], 'estado' => $est], JSON_UNESCAPED_UNICODE));
                if ($hid && $hid !== (int) $old['hermano_id'] && ($uid = val('SELECT id FROM usuarios WHERE hermano_id = ? AND activo = 1', [$hid])))
                    avisar('secretaria/admisiones', 'aplomo', $uid, 'Foi atribuída a você a sindicância ' . $old['numero'] . ' de ' . nombre_h($a), 'Combine a entrevista com a Secretaria.', 'Admissões', 'Sindicância atribuída', 'mis-aplomos');
            }
        } elseif ($acc === 'del_aplomo') q('DELETE FROM admision_aplomos WHERE id = ? AND admision_id = ?', [$rid, $a['id']]);
        elseif ($acc === 'add_votacion') {
            $n = (int) val('SELECT COALESCE(MAX(numero), 0) FROM admision_votaciones WHERE admision_id = ?', [$a['id']]) + 1;
            insert('admision_votaciones', ['admision_id' => $a['id'], 'numero' => $n, 'fecha' => today()]);
        } elseif ($acc === 'save_votacion') {
            update('admision_votaciones', ['fecha' => post('fecha') ?: null, 'resultado' => isset(VOTACION_RESULTADOS[post('resultado')]) ? post('resultado') : null], (int) val('SELECT id FROM admision_votaciones WHERE id = ? AND admision_id = ?', [$rid, $a['id']]));
            audit('editar', 'admision_votaciones', $rid, json_encode(['candidato' => nombre_h($a), 'resultado' => post('resultado')], JSON_UNESCAPED_UNICODE));
        } elseif ($acc === 'del_votacion') q('DELETE FROM admision_votaciones WHERE id = ? AND admision_id = ?', [$rid, $a['id']]);
        flash('Alterações salvas.'); redirect($self);
    }
    $maestros = []; foreach (rows("SELECT id, apellido, nombres FROM hermanos WHERE estado = 'activo' AND grado = 3 ORDER BY apellido, nombres") as $x) $maestros[$x['id']] = nombre_h($x);
    $opt = fn($name, $opts, $v, $blank = 'Selecionar…') => select_html($name, $opts, $v, '', $blank !== null) ;
    $hdr = '<section class="card prof-head slim"><div class="prof-info"><h2>' . e(mb_strtoupper($a['apellido'] . ', ' . $a['nombres'])) . '</h2><dl class="kv">'
        . '<div><dt>Solicitação</dt><dd>' . e(fdate($a['fecha_solicitud']) ?: '—') . '</dd></div><div><dt>Boletim</dt><dd>' . e($a['boletin'] ?: '—') . '</dd></div>'
        . '<div><dt>Padrinho</dt><dd>' . e($a['padrino_id'] ? hermano_nombre($a['padrino_id']) : '—') . '</dd></div><div><dt>Estado</dt><dd>' . estado_badge('sit_admision', $a['estado']) . '</dd></div></dl></div>'
        . '<a class="btn ghost" href="' . e(url("secretaria/admisiones/{$a['id']}/editar")) . '">' . icon('edit') . 'Editar ficha</a></section>';
    $form = fn($acc, $rid, $inner) => '<form method="post" class="proc-row">' . csrf_field() . '<input type="hidden" name="rid" value="' . (int) $rid . '">' . $inner . '</form>';
    $ap = '';
    foreach (rows('SELECT * FROM admision_aplomos WHERE admision_id = ? ORDER BY numero', [$a['id']]) as $r)
        $ap .= $form('save_aplomo', $r['id'], '<b class="proc-n">Sindicância ' . (int) $r['numero'] . '</b>'
            . '<label><span>Sindicante</span>' . $opt('hermano_id', $maestros, $r['hermano_id']) . '</label><label><span>Data</span><input type="date" name="fecha" value="' . e($r['fecha']) . '"></label>'
            . '<label><span>Estado</span>' . select_html('estado', array_combine(array_keys(APLOMO_ESTADOS), array_keys(APLOMO_ESTADOS)), $r['estado'], '', false) . '</label>'
            . '<label><span>Parecer</span>' . select_html('opinion', array_combine(array_keys(APLOMO_OPINIONES), array_keys(APLOMO_OPINIONES)), $r['opinion'], '') . '</label>'
            . '<div class="proc-act"><button class="btn" name="accion" value="save_aplomo">' . icon('save') . 'Salvar</button><button class="icon-btn sm bordered" name="accion" value="del_aplomo" title="Excluir" onclick="return confirm(\'Excluir esta sindicância?\')">' . icon('trash') . '</button></div>');
    $vo = '';
    foreach (rows('SELECT * FROM admision_votaciones WHERE admision_id = ? ORDER BY numero', [$a['id']]) as $r)
        $vo .= $form('save_votacion', $r['id'], '<b class="proc-n">Votação ' . (int) $r['numero'] . '</b><label><span>Data</span><input type="date" name="fecha" value="' . e($r['fecha']) . '"></label>'
            . '<label><span>Resultado</span>' . select_html('resultado', array_combine(array_keys(VOTACION_RESULTADOS), array_keys(VOTACION_RESULTADOS)), $r['resultado'], '') . '</label>'
            . '<div class="proc-act"><button class="btn" name="accion" value="save_votacion">' . icon('save') . 'Salvar</button><button class="icon-btn sm bordered" name="accion" value="del_votacion" title="Excluir" onclick="return confirm(\'Excluir esta votação?\')">' . icon('trash') . '</button></div>');
    $add = fn($acc, $label) => '<form method="post">' . csrf_field() . '<button class="btn ghost" name="accion" value="' . $acc . '">' . icon('plus') . $label . '</button></form>';
    $h = '<div class="form-wrap">' . $hdr
        . '<section class="card panel form-sec"><div class="panel-head"><h3>' . icon('user-check') . 'Sindicâncias</h3>' . $add('add_aplomo', 'Adicionar sindicância') . '</div><div class="sec-body proc-list">'
        . ($ap ?: '<p class="muted">Ainda não há sindicâncias. Adicione uma para cada Mestre que entrevistará o candidato.</p>') . '</div></section>'
        . '<section class="card panel form-sec"><div class="panel-head"><h3>' . icon('check-circle') . 'Votações</h3>' . $add('add_votacion', 'Adicionar votação') . '</div><div class="sec-body proc-list">'
        . ($vo ?: '<p class="muted">Ainda não há votações registradas.</p>') . '</div></section>'
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('secretaria/admisiones')) . '">Voltar</a></div></div>';
    render('page', ['title' => 'Sindicâncias e votações', 'html' => $h, 'actions' => '', 'crumb_trail' => [['secretaria/admisiones', 'Admissões']]]);
}

/* ---------- Afiliaciones: incorporar al padrón ---------- */
function p_afiliar() {
    require_perm('secretaria/afiliaciones', 'editar');
    $a = row('SELECT * FROM afiliaciones WHERE id = ?', [(int) get('id')]);
    if (!$a) redirect('secretaria/afiliaciones');
    if ($a['estado'] === 'Afiliado') { flash('Este Irmão já foi incorporado ao cadastro.', 'err'); redirect('secretaria/afiliaciones'); }
    if (is_post()) {
        csrf_check();
        $f = post('fecha') ?: today();
        $keep = ['apellido', 'nombres', 'matricula', 'dni', 'nacimiento', 'email', 'telefono', 'otro_telefono', 'otro_email', 'pais', 'provincia', 'partido', 'localidad', 'calle', 'piso', 'depto', 'cp', 'fecha_iniciacion', 'fecha_aumento', 'fecha_exaltacion'];
        $data = array_intersect_key($a, array_flip($keep)) + ['grado' => (int) $a['grado'] ?: 1, 'estado' => 'activo', 'created_at' => now(), 'notas' => 'Filiado desde ' . ($a['logia_origen'] ?: 'outra Loja')];
        $data['direccion'] = direccion_txt($data);
        $hid = insert('hermanos', $data);
        insert('incorporaciones', ['hermano_id' => $hid, 'tipo' => 'afiliacion', 'fecha' => $f, 'acta' => post('acta'), 'notas' => 'Desde filiação #' . $a['id'], 'origen' => 'afiliacion', 'origen_id' => $a['id']]);
        update('afiliaciones', ['estado' => 'Afiliado'], $a['id']);
        audit('afiliar', 'afiliaciones', $a['id'], "hermano $hid"); flash('Irmão incorporado ao cadastro.');
        redirect("hermanos/hoja-de-vida?id=$hid");
    }
    $f = ['fecha' => f('Data de filiação', 'date', ['req' => 1]), 'acta' => f('Ata n.º', 'text')];
    $h = '<div class="form-wrap narrow-form"><form method="post">' . csrf_field()
        . form_section('Incorporar ao cadastro', '<p class="full-row">Será cadastrado <b>' . e(nombre_h($a)) . '</b> como ' . e(grado($a['grado'])) . ' ativo com os dados de sua ficha, e a filiação será registrada.</p>' . form_fields_html($f, ['fecha', 'acta'], ['fecha' => today()]), 'user-check')
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('secretaria/afiliaciones')) . '">Cancelar</a><button class="btn">' . icon('check') . 'Confirmar filiação</button></div></form></div>';
    render('page', ['title' => 'Incorporar ao cadastro', 'html' => $h, 'actions' => '', 'crumb_trail' => [['secretaria/afiliaciones', 'Filiações']]]);
}
