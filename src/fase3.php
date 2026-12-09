<?php
// v2.5 (Fase 3): configuración de avisos y permisos por sección, auditoría (datos, detalle y exportación), clave temporal,
// registro técnico, códigos de recuperación, fotos de perfil protegidas, mesa de ayuda y geografía para el domicilio.

/* ================= AVISOS POR SECCIÓN ================= */
// Secciones que pueden avisar: los listados del motor CRUD del menú (el Calendario avisa por sus eventos) y las que tienen eventos propios.
function notif_modulos() {
    $defs = crud_defs(); $out = []; $all = all_modules();
    foreach (menu() as [$sec, $items]) foreach ($items as $i) {
        [$path, $label] = $i;
        if ($path === 'logia/calendario') $out[$sec]['logia/eventos'] = 'Calendario';
        elseif (isset($defs[$path]) || isset(NOTIF_EVENTOS[$path])) $out[$sec][$path] = $label;
    }
    foreach (NOTIF_EVENTOS as $m => $_) {
        $ya = false; foreach ($out as $its) if (isset($its[$m])) $ya = true;
        if (!$ya) $out['Outros avisos'][$m] = $all[$m] ?? $m;
    }
    return $out;
}
// GET /sistema/configuracion/notificaciones: índice de secciones. La forma vieja ?m= redirige a la página de la sección.
function p_config_notif() {
    require_perm('sistema/configuracion');
    if (get('m') !== '') redirect('sistema/configuracion/notificaciones/' . get('m'));
    $mods = notif_modulos(); $cfg = [];
    foreach (rows('SELECT * FROM notif_config') as $c) $cfg[$c['modulo']] = $c;
    $h = '<div class="hub"><p class="muted">Escolha uma seção para configurar o que avisa, a quem e por quais canais. O sino sempre recebe os avisos; '
        . 'o Telegram chega a quem o vinculou em Meu perfil, e o e-mail usa os <a class="ul" href="' . e(url('sistema/avisos-correo')) . '">modelos de e-mail</a>.</p>';
    foreach ($mods as $sec => $items) {
        $h .= '<section class="card panel hub-sec"><div class="panel-head"><h3>' . e($sec) . '</h3></div><div class="hub-grid">';
        foreach ($items as $path => $label) {
            $c = $cfg[$path] ?? null; $res = [];
            if ($c && ($c['al_crear'] || $c['al_editar'] || $c['al_borrar'])) $res[] = 'Inclusões e alterações';
            if (isset(NOTIF_EVENTOS[$path])) { $on = count(array_filter(array_keys(NOTIF_EVENTOS[$path]), fn($ev) => notif_evento_activo($path, $ev))); $res[] = $on . ' de ' . count(NOTIF_EVENTOS[$path]) . ' eventos'; }
            if ($c && $c['canal_correo']) $res[] = 'por e-mail';
            $h .= '<a class="hub-btn ' . ($c && ($c['al_crear'] || $c['al_editar'] || $c['al_borrar'] || $c['canal_correo']) ? 'on' : '') . '" href="' . e(url('sistema/configuracion/notificaciones/' . $path)) . '">' . icon('bell')
                . '<span>' . e($label) . ($res ? '<small>' . e(implode(' · ', $res)) . '</small>' : '') . '</span>' . icon('arrow', 'go') . '</a>';
        }
        $h .= '</div></section>';
    }
    render('page', ['title' => 'Notificações', 'html' => $h . '</div>', 'actions' => '', 'crumb_trail' => [['sistema/configuracion', 'Configuração']]]);
}
// GET|POST /sistema/configuracion/notificaciones/{modulo}: eventos y canales de una sección.
function p_config_notif_modulo($m) {
    require_perm('sistema/configuracion');
    $flat = array_merge(...array_values(notif_modulos()));
    if (!isset($flat[$m])) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Essa seção não tem avisos configuráveis.']); return; }
    $esCrud = $m === 'logia/eventos' || isset(crud_defs()[$m]); $evs = NOTIF_EVENTOS[$m] ?? [];
    $cfg = notif_cfg($m) ?: ['al_crear' => 0, 'al_editar' => 0, 'al_borrar' => 0, 'grado_min' => 1, 'canal_telegram' => 1, 'canal_correo' => 0, 'eventos' => null, 'al_afectado' => 0, 'cargos' => null, 'correos_extra' => null];
    $evOn = json_decode((string) $cfg['eventos'], true) ?: [];
    $self = 'sistema/configuracion/notificaciones/' . $m;
    $afect = $esCrud && notif_tiene_afectado($m); $cargosOpt = cargos_options();
    // Versión de lo que se abrió: si otro lo cambió mientras tanto, no se pisa.
    $version = version_de(array_diff_key($cfg, ['id' => 1]));
    if (is_post()) {
        csrf_check(); require_perm('sistema/configuracion', 'editar');
        if (!version_ok($version)) { flash(VERSION_MSG, 'err'); redirect($self); }
        $extra = trim((string) post('correos_extra')); $malos = [];
        foreach (preg_split('/[\s,;]+/', $extra) as $c) if ($c !== '' && !filter_var($c, FILTER_VALIDATE_EMAIL)) $malos[] = $c;
        $lista = notif_correos_extra_lista($extra);
        if ($malos || count($lista) > 10) { flash($malos ? 'Estes e-mails extras não são válidos: ' . implode(', ', array_slice($malos, 0, 5)) . '.' : 'Você pode informar até 10 e-mails extras.', 'err'); redirect($self); }
        $cargosSel = array_values(array_intersect(array_map('intval', (array) ($_POST['cargos'] ?? [])), array_keys($cargosOpt)));
        $nuevo = ['modulo' => $m, 'al_crear' => $esCrud && post('al_crear') ? 1 : 0, 'al_editar' => $esCrud && post('al_editar') ? 1 : 0, 'al_borrar' => $esCrud && post('al_borrar') ? 1 : 0,
            'grado_min' => max(0, min(3, (int) post('grado_min', 1))), 'canal_telegram' => post('canal_telegram') ? 1 : 0, 'canal_correo' => post('canal_correo') ? 1 : 0,
            'eventos' => $evs ? json_encode(array_map(fn($k) => post('ev_' . $k) ? 1 : 0, array_combine(array_keys($evs), array_keys($evs)))) : null,
            'al_afectado' => $afect && post('al_afectado') ? 1 : 0, 'cargos' => $esCrud && $cargosSel ? json_encode($cargosSel) : null, 'correos_extra' => $esCrud && $lista ? implode(', ', $lista) : null];
        $antes = array_intersect_key($cfg, $nuevo); unset($antes['modulo']);
        q('DELETE FROM notif_config WHERE modulo = ?', [$m]); insert('notif_config', $nuevo);
        audit('editar', 'notif_config', null, json_encode(['seção' => $flat[$m]] + $nuevo, JSON_UNESCAPED_UNICODE), audit_cambios($antes, $nuevo));
        flash('Avisos de ' . $flat[$m] . ' salvos.'); redirect($self);
    }
    $body = '';
    if ($esCrud) {
        $f = ['al_crear' => f('Quando um registro é adicionado', 'checkbox', ['full' => 1]), 'al_editar' => f('Quando um registro é modificado', 'checkbox', ['full' => 1]),
            'al_borrar' => f('Quando um registro é excluído', 'checkbox', ['full' => 1]),
            'grado_min' => f('Irmãos por grau', 'select', ['req' => 1, 'full' => 1, 'options' => [1 => 'Todos os Irmãos (Aprendizes, Companheiros e Mestres)', 2 => 'Companheiros e Mestres', 3 => 'Só Mestres', 0 => 'Nenhum por grau (só os cargos, o afetado e os e-mails extras)'],
                'help' => 'Os administradores também recebem o aviso. Quem faz a alteração não recebe o próprio aviso.'])];
        if ($afect) $f['al_afectado'] = f('Avisar o Irmão afetado', 'checkbox', ['full' => 1, 'help' => 'O Irmão a quem corresponde o registro (por exemplo, a quem se lança um movimento) recebe o aviso mesmo que não esteja entre os destinatários.']);
        $selCargos = array_map('intval', json_decode((string) $cfg['cargos'], true) ?: []);
        $chk = '';
        foreach ($cargosOpt as $cid => $cn) $chk .= '<label class="chk"><input type="checkbox" name="cargos[]" value="' . (int) $cid . '"' . (in_array((int) $cid, $selCargos, true) ? ' checked' : '') . '> ' . e($cn) . '</label>';
        $body .= form_section('Inclusões, alterações e exclusões', form_fields_html($f, array_keys($f), $cfg)
            . '<div class="fld w6"><span class="lbl">Destinatários por cargo</span><div class="chk-grid">' . $chk . '</div><small class="help">Os Irmãos com algum destes cargos vigentes recebem o aviso, independentemente do grau.</small></div>'
            . form_fields_html(['correos_extra' => f('E-mails extras', 'textarea', ['full' => 1, 'max' => 1500, 'placeholder' => 'secretaria@minhaloja.org, tesouraria@minhaloja.org',
                'help' => 'Até 10 endereços, separados por vírgula. Recebem só o e-mail (modelo «Aviso do sistema»), mesmo que o canal E-mail esteja desativado.'])], ['correos_extra'], $cfg), 'bell');
    }
    if ($evs) {
        $rowsH = '';
        foreach ($evs as $k => [$nom, $quien]) $rowsH .= '<tr><td><b>' . e($nom) . '</b><br><small class="muted">' . e($quien) . '</small></td><td class="c"><label class="switch"><input type="checkbox" name="ev_' . e($k) . '" value="1"'
            . (!array_key_exists($k, $evOn) || $evOn[$k] ? ' checked' : '') . '><i></i></label></td></tr>';
        $body .= '<section class="card panel form-sec"><div class="panel-head"><h3>' . icon('bell') . 'Eventos da seção</h3></div><table class="cl-table perm-table"><thead><tr><th>Evento</th><th class="c">Avisar</th></tr></thead><tbody>' . $rowsH . '</tbody></table></section>';
    }
    $tg = setting('telegram_token');
    $fc = ['canal_campana' => f('Sino de notificações', 'checkbox', ['full' => 1, 'help' => 'Sempre ativo: é o registro de todos os avisos.']),
        'canal_telegram' => f('Telegram', 'checkbox', ['full' => 1, 'help' => $tg ? 'Chega a quem vinculou o Telegram em Meu perfil.' : 'Não há um bot de Telegram configurado em Configuração: por enquanto não é enviado.']),
        'canal_correo' => f('E-mail', 'checkbox', ['full' => 1, 'help' => 'Chega ao e-mail de acesso de cada destinatário, com o modelo «' . (plantillas_def()[$evs ? (NOTIF_PLANTILLA[$m . ':' . array_key_first($evs)] ?? 'aviso') : 'aviso'][0]) . '».'])];
    $body .= form_section('Canales', form_fields_html($fc, array_keys($fc), $cfg + ['canal_campana' => 1]), 'send');
    $h = '<div class="form-wrap narrow-form"><form method="post">' . csrf_field() . version_campo($version) . str_replace('name="canal_campana"', 'name="canal_campana" checked disabled', $body)
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('sistema/configuracion/notificaciones')) . '">Voltar</a>' . (can('sistema/configuracion', 'editar') ? '<button class="btn">' . icon('save') . 'Salvar alterações</button>' : '') . '</div></form></div>';
    render('page', ['title' => $flat[$m], 'html' => $h, 'actions' => '', 'crumb_trail' => [['sistema/configuracion', 'Configuração'], ['sistema/configuracion/notificaciones', 'Notificações']]]);
}

// Secciones con «afectado»: registros que pertenecen a un Hermano (campo hermano_id) o el propio padrón.
function notif_tiene_afectado($m) { $d = crud_defs()[$m] ?? null; return $d && (isset($d['fields']['hermano_id']) || ($d['table'] ?? '') === 'hermanos'); }

/* ================= PERMISOS POR SECCIÓN ================= */
function p_permisos_modulo($tipo, $m) { p_permisos($tipo, $m); }

/* ================= AUDITORÍA ================= */
function auditoria_filtros() {
    $w = []; $p = []; $chips = [];
    $d = get('f_fecha_desde'); $hh = get('f_fecha_hasta');
    if ($d === '' && $hh === '' && !get('f_all')) { $d = date('Y-m-d', strtotime('-30 days')); $hh = today(); }
    if ($d !== '') { $w[] = 'a.fecha >= ?'; $p[] = $d; }
    if ($hh !== '') { $w[] = 'a.fecha <= ?'; $p[] = $hh . ' 99'; }
    if ($d !== '' || $hh !== '') $chips[] = ['Data: ' . ($d ? fdate($d) : '…') . ' a ' . ($hh ? fdate($hh) : '…'), ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'p' => null]];
    if (($q = get('q')) !== '') { $w[] = '(h.apellido LIKE ? OR h.nombres LIKE ? OR u.email LIKE ? OR a.detalle LIKE ? OR a.entidad LIKE ?)'; array_push($p, ...array_fill(0, 5, "%$q%")); $chips[] = ['Busca: ' . $q, ['q' => null, 'p' => null]]; }
    $ents = []; foreach (rows('SELECT DISTINCT entidad FROM auditoria') as $r) $ents[$r['entidad']] = seccion_de($r['entidad']);
    asort($ents);
    $accs = []; foreach (rows('SELECT DISTINCT accion FROM auditoria') as $r) $accs[$r['accion']] = accion_label($r['accion']);
    asort($accs);
    if (($s = get('f_seccion')) !== '') { $w[] = 'a.entidad = ?'; $p[] = $s; $chips[] = ['Seção: ' . ($ents[$s] ?? $s), ['f_seccion' => null, 'p' => null]]; }
    if (($s = get('f_accion')) !== '') { $w[] = 'a.accion = ?'; $p[] = $s; $chips[] = ['Ação: ' . ($accs[$s] ?? $s), ['f_accion' => null, 'p' => null]]; }
    if (($s = (int) get('f_usuario')) > 0) { $w[] = 'a.usuario_id = ?'; $p[] = $s; $chips[] = ['Usuário n.º ' . $s, ['f_usuario' => null, 'p' => null]]; }
    if (($s = (int) get('f_afectado')) > 0) { $w[] = 'a.afectado_id = ?'; $p[] = $s; $chips[] = ['Irmão afetado: ' . hermano_nombre($s), ['f_afectado' => null, 'p' => null]]; }
    $from = 'FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '');
    $sorts = ['fecha' => 'a.id', 'usuario' => 'h.apellido', 'seccion' => 'a.entidad', 'accion' => 'a.accion', 'descripcion' => 'a.detalle'];
    [$sort, $dir] = sort_state($sorts, 'fecha');
    return ['from' => $from, 'p' => $p, 'chips' => $chips, 'd' => $d, 'hh' => $hh, 'ents' => $ents, 'accs' => $accs, 'sort' => $sort, 'dir' => $dir, 'order' => $sorts[$sort] . " $dir, a.id DESC"];
}
function audit_fecha($f) { return date('d/m/Y H:i:s', strtotime($f)); }
// GET /sistema/auditoria. ?export=csv (forma anterior) redirige a /sistema/auditoria/export con los mismos filtros.
function p_auditoria() {
    require_perm('sistema/auditoria');
    if (get('export') === 'csv') { $q = $_GET; unset($q['export']); redirect('sistema/auditoria/export' . ($q ? '?' . http_build_query($q) : '')); }
    $F = auditoria_filtros(); ['from' => $from, 'p' => $p, 'chips' => $chips, 'sort' => $sort, 'dir' => $dir] = $F;
    $total = (int) val("SELECT COUNT(*) $from", $p);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("SELECT a.*, u.email, h.apellido, h.nombres $from ORDER BY {$F['order']} LIMIT $per OFFSET $off", $p);
    $qs = array_diff_key($_GET, ['p' => 1]);
    $menu = '<div class="dd-label">Filtros</div>' . dd_range('Filtrar por data', 'f_fecha', $F['d'] !== '' || $F['hh'] !== '' ? [$F['d'], $F['hh']] : null)
        . dd_filter('Filtrar por seção', 'f_seccion', $F['ents'], get('f_seccion')) . dd_filter('Filtrar por ação', 'f_accion', $F['accs'], get('f_accion'))
        . dd_filter('Filtrar por Irmão afetado', 'f_afectado', auditoria_afectados(), get('f_afectado'))
        . '<div class="dd-label">Exportar</div><a href="' . e(url('sistema/auditoria/export' . ($qs ? '?' . http_build_query($qs) : ''))) . '">' . icon('sheet') . 'Exportar CSV</a>' . dd_per($per, $auto);
    $h = '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar por usuário ou descrição…') . '<div class="spacer"></div>' . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'f_seccion' => null, 'f_accion' => null, 'f_usuario' => null, 'f_afectado' => null, 'q' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table cl-audit"><thead><tr><th class="c-menu"></th>' . sort_th('Data', 'fecha', $sort, $dir) . sort_th('Usuário', 'usuario', $sort, $dir)
        . sort_th('Seção', 'seccion', $sort, $dir) . sort_th('Ação', 'accion', $sort, $dir) . sort_th('Descrição', 'descripcion', $sort, $dir, 'wide') . '</tr></thead><tbody>';
    foreach ($list as $r) {
        $det = url('sistema/auditoria/detalle?id=' . $r['id']);
        $h .= '<tr><td class="c-menu">' . row_menu('<a href="' . e($det) . '">' . icon('info') . 'Ver detalhe</a>') . '</td>'
            . '<td class="nowrap"><a class="ul" href="' . e($det) . '">' . e(audit_fecha($r['fecha'])) . '</a></td><td class="nowrap">' . str_replace('@', '@<wbr>', e(nombre_corto($r))) . '</td><td class="nowrap">' . e(seccion_de($r['entidad'], $r['detalle'])) . '</td>'
            . '<td class="nowrap"><span class="tag-gray">' . e(accion_label($r['accion'])) . '</span>' . ($r['antes'] ? ' <span class="tag-gray" title="Tem os valores anteriores">antes/depois</span>' : '') . '</td>'
            . '<td class="wide"><span class="clamp2" title="' . e(audit_desc($r)) . '">' . e(audit_desc($r)) . '</span></td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="6">' . empty_state('Não há eventos de auditoria para esta busca ou filtros') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'eventos de auditoria') . '</section>';
    page('Auditoria', $h);
}
// Hermanos que aparecen como afectados en Auditoría (para el filtro).
function auditoria_afectados() {
    $o = []; foreach (rows('SELECT DISTINCT h.id, h.apellido, h.nombres FROM auditoria a JOIN hermanos h ON h.id = a.afectado_id ORDER BY h.apellido, h.nombres') as $h) $o[$h['id']] = nombre_h($h);
    return $o;
}
// Navegador y sistema legibles a partir del user agent («Chrome 131 en Windows»).
function ua_txt($ua) {
    $ua = (string) $ua; if ($ua === '') return '—'; if ($ua === 'consola') return 'Console (tarefa agendada)';
    $nav = preg_match('/Edg\/(\d+)/', $ua, $m) ? 'Edge ' . $m[1] : (preg_match('/OPR\/(\d+)/', $ua, $m) ? 'Opera ' . $m[1] : (preg_match('/Firefox\/(\d+)/', $ua, $m) ? 'Firefox ' . $m[1]
        : (preg_match('/Chrome\/(\d+)/', $ua, $m) ? 'Chrome ' . $m[1] : (preg_match('/Version\/(\d+).*Safari/', $ua, $m) ? 'Safari ' . $m[1] : (preg_match('/^curl\/([\d.]+)/', $ua, $m) ? 'curl ' . $m[1] : 'Outro navegador')))));
    $so = str_contains($ua, 'Android') ? 'Android' : (preg_match('/iPhone|iPad/', $ua) ? 'iOS' : (str_contains($ua, 'Windows') ? 'Windows' : (str_contains($ua, 'Mac OS') ? 'macOS' : (str_contains($ua, 'Linux') ? 'Linux' : ''))));
    return $nav . ($so ? " em $so" : '');
}
function auditoria_item($r) {
    return ['id' => (int) $r['id'], 'fecha' => $r['fecha'], 'fecha_txt' => audit_fecha($r['fecha']), 'usuario' => nombre_corto($r), 'usuario_id' => $r['usuario_id'] ? (int) $r['usuario_id'] : null,
        'seccion' => seccion_de($r['entidad'], $r['detalle']), 'entidad' => $r['entidad'], 'registro_id' => $r['entidad_id'] !== null ? (int) $r['entidad_id'] : null,
        'accion' => $r['accion'], 'accion_txt' => accion_label($r['accion']), 'descripcion' => audit_desc($r), 'ip' => $r['ip'], 'navegador' => ua_txt($r['user_agent'] ?? ''), 'user_agent' => $r['user_agent'] ?? null,
        'afectado_id' => !empty($r['afectado_id']) ? (int) $r['afectado_id'] : null, 'afectado' => !empty($r['afectado_id']) ? hermano_nombre((int) $r['afectado_id']) : null, 'con_antes' => (bool) $r['antes'],
        'detalle_url' => url('sistema/auditoria/detalle?id=' . $r['id'])];
}
// GET /sistema/auditoria/datos: los mismos filtros y orden que la página, en JSON paginado (?p=, ?per= hasta 200).
function p_auditoria_datos() {
    require_perm('sistema/auditoria');
    $F = auditoria_filtros();
    $total = (int) val("SELECT COUNT(*) {$F['from']}", $F['p']);
    $per = max(1, min(200, (int) (get('per') ?: 50))); $pages = max(1, (int) ceil($total / $per)); $page = max(1, min($pages, (int) (get('p') ?: 1)));
    $list = rows("SELECT a.*, u.email, h.apellido, h.nombres {$F['from']} ORDER BY {$F['order']} LIMIT $per OFFSET " . (($page - 1) * $per), $F['p']);
    json_out(['total' => $total, 'pagina' => $page, 'paginas' => $pages, 'por_pagina' => $per, 'filtros' => array_column($F['chips'], 0), 'items' => array_map('auditoria_item', $list)]);
}
// Nombre legible de un campo de una tabla, tomado de las definiciones del motor CRUD.
function audit_campo_def($entidad, $k) {
    static $defs = null;
    if ($defs === null) { $defs = []; foreach (crud_defs() as $d) if (!empty($d['table'])) foreach ($d['fields'] ?? [] as $fk => $fd) $defs[$d['table']][$fk] ??= $fd; }
    return $defs[$entidad][$k] ?? null;
}
function audit_campo($entidad, $k) { return audit_campo_def($entidad, $k)['label'] ?? ucfirst(str_replace('_', ' ', (string) $k)); }
// Valor legible: el texto de la opción, Sí/No, el nombre del Hermano o el importe, según el campo.
function audit_valor($v, $entidad = null, $k = null) {
    if ($v === null || $v === '') return '<span class="muted">(vazio)</span>';
    $fd = $entidad ? audit_campo_def($entidad, $k) : null;
    if ($fd && is_scalar($v)) switch ($fd['type']) {
        case 'select': if (isset($fd['options'][$v])) return e($fd['options'][$v]); break;
        case 'checkbox': return $v ? 'Sim' : 'Não';
        case 'hermano': return e(hermano_nombre((int) $v));
        case 'money': return e(money($v));
        case 'cargo': return e(cargos_options()[$v] ?? $v);
        case 'image': case 'file': return e(archivo_original_txt($v));
    }
    if (!is_scalar($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v)) $v = fdate($v);
    return e(mb_strimwidth((string) $v, 0, 400, '…'));
}
// GET /sistema/auditoria/detalle?id=: datos del evento y, si los hay, los valores anteriores y nuevos de cada campo.
function p_auditoria_detalle() {
    require_perm('sistema/auditoria');
    $r = row('SELECT a.*, u.email, h.apellido, h.nombres FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE a.id = ?', [(int) get('id')]);
    if (!$r) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse evento de auditoria não existe.']); return; }
    if (get('formato') === 'json') json_out(auditoria_item($r) + ['antes' => json_decode((string) $r['antes'], true), 'despues' => json_decode((string) $r['detalle'], true) ?? $r['detalle']]);
    $antes = json_decode((string) $r['antes'], true); $desp = json_decode((string) $r['detalle'], true);
    $h = '<div class="form-wrap"><section class="card panel"><div class="panel-head"><h3>' . e(accion_label($r['accion'])) . ' · ' . e(seccion_de($r['entidad'], $r['detalle'])) . '</h3></div><div class="sec-body">'
        . '<p>' . e(audit_desc($r)) . '</p><ul class="info-list kv-list"><li><span class="muted">Data</span><b>' . e(audit_fecha($r['fecha'])) . '</b></li>'
        . '<li><span class="muted">Usuário</span><b>' . e(nombre_corto($r)) . ($r['email'] ? ' (' . e($r['email']) . ')' : '') . '</b>' . ($r['usuario_id'] ? ' <a class="ul small" href="' . e(url('sistema/auditoria?f_all=1&f_usuario=' . $r['usuario_id'])) . '">ver sua atividade</a>' : '') . '</li>'
        . '<li><span class="muted">IP</span><b>' . e($r['ip']) . '</b></li>'
        . '<li><span class="muted">Navegador</span><b title="' . e($r['user_agent'] ?? '') . '">' . e(ua_txt($r['user_agent'] ?? '')) . '</b>' . (!empty($r['user_agent']) && $r['user_agent'] !== 'consola' ? '<br><small class="muted">' . e($r['user_agent']) . '</small>' : '') . '</li>'
        . ($r['entidad_id'] ? '<li><span class="muted">Registro n.º</span><b>' . e($r['entidad_id']) . '</b></li>' : '')
        . (!empty($r['afectado_id']) ? '<li><span class="muted">Irmão afetado</span><b>' . e(hermano_nombre((int) $r['afectado_id'])) . '</b> <a class="ul small" href="' . e(url('sistema/auditoria?f_all=1&f_afectado=' . (int) $r['afectado_id'])) . '">ver todos os seus eventos</a></li>' : '')
        . '</ul></div></section>';
    if (is_array($antes) && $antes) {
        // Editar: sólo los campos que cambiaron. Borrar: el registro eliminado.
        $rowsH = '';
        if ($r['accion'] === 'borrar') foreach ($antes as $k => $v) $rowsH .= '<tr><td>' . e(audit_campo($r['entidad'], $k)) . '</td><td class="diff-old">' . audit_valor($v, $r['entidad'], $k) . '</td><td class="muted">(excluído)</td></tr>';
        else foreach ($antes as $k => $v) $rowsH .= '<tr><td>' . e(audit_campo($r['entidad'], $k)) . '</td><td class="diff-old">' . audit_valor($v, $r['entidad'], $k) . '</td><td class="diff-new">' . audit_valor(is_array($desp) ? ($desp[$k] ?? null) : null, $r['entidad'], $k) . '</td></tr>';
        $h .= '<section class="card panel"><div class="panel-head"><h3>Valores anteriores e novos</h3><small class="muted">' . count($antes) . ' campo' . (count($antes) === 1 ? '' : 's') . '</small></div>'
            . '<div class="table-scroll"><table class="cl-table diff-tbl"><thead><tr><th>Campo</th><th>Antes</th><th>Depois</th></tr></thead><tbody>' . $rowsH . '</tbody></table></div></section>';
    } elseif (in_array($r['accion'], ['editar', 'borrar'], true)) {
        $h .= '<p class="muted small">Este evento é anterior à versão 1.7.0 ou não salvou os valores anteriores: só são vistos os dados registrados.</p>';
    }
    if ($r['accion'] !== 'borrar' || !$antes) $h .= '<section class="card panel"><div class="panel-head"><h3>Dados registrados</h3></div><div class="sec-body">'
        . (is_array($desp) ? '<ul class="info-list kv-list">' . implode('', array_map(fn($k, $v) => '<li><span class="muted">' . e(audit_campo($r['entidad'], $k)) . '</span><b>' . audit_valor($v, $r['entidad'], $k) . '</b></li>', array_keys($desp), $desp)) . '</ul>' : audit_detail_html($r['detalle']))
        . '</div></section>';
    // Vuelve al listado con los mismos filtros, pero sólo con la ruta y la consulta del Referer (nunca a otro dominio).
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? ''); $refQ = (string) parse_url($ref, PHP_URL_QUERY);
    $volver = parse_url($ref, PHP_URL_PATH) === url('sistema/auditoria') && strcasecmp((string) parse_url($ref, PHP_URL_HOST), (string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) === 0
        ? url('sistema/auditoria') . ($refQ !== '' ? '?' . $refQ : '') : url('sistema/auditoria');
    $h .= '<div class="form-actions"><a class="btn ghost" href="' . e($volver) . '">Voltar</a></div></div>';
    render('page', ['title' => 'Evento n.º ' . $r['id'], 'html' => $h, 'actions' => '', 'crumb_trail' => [['sistema/auditoria', 'Auditoria']]]);
}
// GET /sistema/auditoria/export: CSV con los filtros de la página (incluye los valores anteriores).
function p_auditoria_export() {
    require_perm('sistema/auditoria');
    $F = auditoria_filtros();
    audit('exportar', 'auditoria', null, 'CSV' . ($F['chips'] ? ': ' . implode(' · ', array_column($F['chips'], 0)) : ''));
    csv_out('auditoria', ['N.º', 'Data', 'Usuário', 'Seção', 'Ação', 'Descrição', 'IP', 'Navegador', 'Registro', 'Irmão afetado', 'Dados', 'Valores anteriores'], array_map(fn($r) => [$r['id'], audit_fecha($r['fecha']), nombre_corto($r),
        seccion_de($r['entidad'], $r['detalle']), accion_label($r['accion']), audit_desc($r), $r['ip'], $r['user_agent'], $r['entidad_id'], $r['afectado_id'] ? hermano_nombre((int) $r['afectado_id']) : '', $r['detalle'], $r['antes']],
        rows("SELECT a.*, u.email, h.apellido, h.nombres {$F['from']} ORDER BY {$F['order']}", $F['p'])));
}

/* ================= USUARIOS ================= */
// POST /sistema/usuarios/{id}/reset-password: clave temporal (se muestra una sola vez) y cambio obligatorio al ingresar.
function p_usuario_reset_password($id) {
    require_perm('sistema/usuarios', 'editar');
    $volver = 'sistema/usuarios' . (post('_qs') ? '?' . post('_qs') : '');
    if (!is_post()) redirect('sistema/usuarios');
    csrf_check();
    $us = row('SELECT u.*, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ?', [(int) $id]);
    if (!$us) { flash('Esse usuário não existe.', 'err'); redirect($volver); }
    $pw = clave_temporal();
    update('usuarios', ['pass_hash' => password_hash($pw, PASSWORD_DEFAULT), 'clave_temporal' => 1], $us['id']);
    audit('reset_clave', 'usuarios', $us['id'], 'senha temporária para ' . $us['email']);
    // Aviso al usuario (sin la clave): si no lo pidió, se entera.
    $ok = $us['activo'] ? correo_plantilla('clave_restablecida', $us['email'], ['nombre' => trim((string) $us['nombres']) ?: $us['email'], 'fecha' => fdatetime(now())]) : null;
    $_SESSION['temp_pw'] = [[nombre_corto($us), $us['email'], $pw]];
    if ($ok === false) flash('Não foi possível enviar o aviso por e-mail ao usuário (ficou em Envios).', 'err');
    redirect($volver);
}

/* ================= REGISTRO TÉCNICO ================= */
const REGISTRO_NIVELES = ['error' => ['Erro', 'soft-red'], 'aviso' => ['Aviso', 'soft-amber'], 'info' => ['Informação', 'soft-blue']];
// GET /sistema/registros
function p_registros() {
    require_perm('sistema/registros');
    $self = 'sistema/registros';
    if (is_post()) {
        csrf_check(); require_perm('sistema/registros', 'editar');
        if (post('accion') === 'limpiar') {
            $n = q('DELETE FROM registros WHERE fecha < ?', [date('Y-m-d', strtotime('-90 days'))])->rowCount();
            audit('borrar', 'registros', null, "$n entradas com mais de 90 dias"); flash("Foram apagadas $n entradas com mais de 90 dias.");
        }
        redirect($self);
    }
    $w = []; $p = []; $chips = [];
    $d = get('f_fecha_desde'); $hh = get('f_fecha_hasta');
    if ($d === '' && $hh === '' && !get('f_all')) { $d = date('Y-m-d', strtotime('-7 days')); $hh = today(); }
    if ($d !== '') { $w[] = 'r.fecha >= ?'; $p[] = $d; }
    if ($hh !== '') { $w[] = 'r.fecha <= ?'; $p[] = $hh . ' 99'; }
    if ($d !== '' || $hh !== '') $chips[] = ['Data: ' . ($d ? fdate($d) : '…') . ' a ' . ($hh ? fdate($hh) : '…'), ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'p' => null]];
    if (($q = get('q')) !== '') { $w[] = '(r.mensaje LIKE ? OR r.contexto LIKE ? OR r.url LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%"); }
    if (($s = get('f_nivel')) !== '' && isset(REGISTRO_NIVELES[$s])) { $w[] = 'r.nivel = ?'; $p[] = $s; $chips[] = ['Nível: ' . REGISTRO_NIVELES[$s][0], ['f_nivel' => null, 'p' => null]]; }
    $origs = []; foreach (rows('SELECT DISTINCT origen FROM registros ORDER BY origen') as $r) $origs[$r['origen']] = $r['origen'];
    if (($s = get('f_origen')) !== '') { $w[] = 'r.origen = ?'; $p[] = $s; $chips[] = ['Origem: ' . $s, ['f_origen' => null, 'p' => null]]; }
    $from = 'FROM registros r LEFT JOIN usuarios u ON u.id = r.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id' . ($w ? ' WHERE ' . implode(' AND ', $w) : '');
    if (get('export') === 'csv') {
        audit('exportar', 'registros');
        csv_out('registro-tecnico', ['Data', 'Nível', 'Origem', 'Mensagem', 'Contexto', 'Requisição', 'Usuário', 'IP'], array_map(fn($r) => [fdatetime($r['fecha']), REGISTRO_NIVELES[$r['nivel']][0] ?? $r['nivel'], $r['origen'], $r['mensaje'], $r['contexto'], $r['url'],
            $r['usuario_id'] ? nombre_corto($r) : '', $r['ip']], rows("SELECT r.*, u.email, h.apellido, h.nombres $from ORDER BY r.id DESC", $p)));
    }
    $cnt = []; foreach (rows("SELECT r.nivel, COUNT(*) n $from GROUP BY r.nivel", $p) as $r) $cnt[$r['nivel']] = (int) $r['n'];
    $total = array_sum($cnt);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("SELECT r.*, u.email, h.apellido, h.nombres $from ORDER BY r.id DESC LIMIT $per OFFSET $off", $p);
    $menu = '<div class="dd-label">Filtros</div>' . dd_range('Filtrar por data', 'f_fecha', $d !== '' || $hh !== '' ? [$d, $hh] : null)
        . dd_filter('Filtrar por nível', 'f_nivel', array_map(fn($x) => $x[0], REGISTRO_NIVELES), get('f_nivel')) . dd_filter('Filtrar por origem', 'f_origen', $origs, get('f_origen'))
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>'
        . (can('sistema/registros', 'editar') ? '<div class="dd-label">Manutenção</div><form method="post" data-confirm="As entradas com mais de 90 dias serão apagadas. Continuar?">' . csrf_field() . '<button name="accion" value="limpiar">' . icon('trash') . 'Apagar entradas com mais de 90 dias</button></form>' : '')
        . dd_per($per, $auto);
    $h = cola_estado_html() . '<div class="cards">' . card('Erros', (string) ($cnt['error'] ?? 0), 'no período', ($cnt['error'] ?? 0) ? 'red' : '') . card('Avisos', (string) ($cnt['aviso'] ?? 0), 'e-mails ou Telegram que não saíram, advertências', ($cnt['aviso'] ?? 0) ? 'amber' : '')
        . card('Informação', (string) ($cnt['info'] ?? 0), 'tarefas diárias e eventos', '') . '</div>'
        . '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar na mensagem…') . '<div class="spacer"></div>' . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'f_nivel' => null, 'f_origen' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table"><thead><tr><th>Data</th><th>Nível</th><th>Origem</th><th class="wide">Mensagem</th><th>Usuário</th></tr></thead><tbody>';
    foreach ($list as $r) {
        [$nl, $nc] = REGISTRO_NIVELES[$r['nivel']] ?? [$r['nivel'], 'soft-gray'];
        $ctx = $r['contexto'] ? json_decode($r['contexto'], true) : null;
        $h .= '<tr><td class="nowrap">' . e(audit_fecha($r['fecha'])) . '</td><td><span class="st-badge ' . $nc . '">' . e($nl) . '</span></td><td>' . e($r['origen']) . '</td>'
            . '<td class="wide"><details class="reg-det"><summary>' . e(mb_strimwidth($r['mensaje'], 0, 160, '…')) . '</summary><ul class="info-list kv-list">'
            . '<li><span class="muted">Mensagem</span><b>' . e($r['mensaje']) . '</b></li><li><span class="muted">Requisição</span><b>' . e($r['url']) . '</b></li><li><span class="muted">IP</span><b>' . e($r['ip']) . '</b></li>'
            . (is_array($ctx) ? implode('', array_map(fn($k, $v) => '<li><span class="muted">' . e($k) . '</span><b class="pre">' . e(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)) . '</b></li>', array_keys($ctx), $ctx)) : '')
            . '</ul></details></td><td class="nowrap">' . e($r['usuario_id'] ? nombre_corto($r) : '—') . '</td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="5">' . empty_state('Não há entradas para esta busca ou filtros', 'check-circle') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'entradas') . '</section>'
        . '<p class="muted small">Erros de PHP, exceções, e-mails e mensagens de Telegram que não puderam ser enviados e tarefas diárias. É informação técnica: as ações dos usuários estão na Auditoria. Não salva senhas nem o texto dos e-mails.</p>';
    page('Registro técnico', $h);
}

/* ================= CÓDIGOS DE RECUPERACIÓN (2FA) ================= */
// 8 códigos de un solo uso (xxxx-xxxx). Se guardan sólo sus hashes; el texto se muestra una vez.
function recuperacion_generar($uid) {
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789'; $codes = [];
    for ($i = 0; $i < 8; $i++) { $c = ''; for ($j = 0; $j < 8; $j++) $c .= $abc[random_int(0, strlen($abc) - 1)]; $codes[] = substr($c, 0, 4) . '-' . substr($c, 4); }
    update('usuarios', ['totp_recuperacion' => json_encode(array_map(fn($c) => password_hash(str_replace('-', '', $c), PASSWORD_DEFAULT), $codes))], (int) $uid);
    return $codes;
}
function recuperacion_usar(array $u, $codigo) {
    $c = strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) $codigo));
    if (strlen($c) !== 8) return false;
    $hs = json_decode((string) ($u['totp_recuperacion'] ?? ''), true) ?: [];
    foreach ($hs as $i => $hsh) if (password_verify($c, $hsh)) {
        unset($hs[$i]);
        update('usuarios', ['totp_recuperacion' => json_encode(array_values($hs))], $u['id']);
        audit('2fa', 'usuarios', $u['id'], 'acesso com código de recuperação (restam ' . count($hs) . ')');
        return true;
    }
    return false;
}
function recuperacion_dialog() {
    $c = $_SESSION['totp_codigos'] ?? null; unset($_SESSION['totp_codigos']);
    if (!$c) return '';
    return '<dialog class="dlg" id="dlg-rec" data-autoopen><h3>Seus códigos de recuperação</h3>'
        . '<p class="muted">Guarde-os em um lugar seguro (impressos ou em um gerenciador de senhas). Cada um serve uma única vez para entrar se você não tiver o celular. <b>Não serão mostrados novamente.</b></p>'
        . '<div class="rec-codes">' . implode('', array_map(fn($x) => '<code>' . e($x) . '</code>', $c)) . '</div>'
        . '<textarea id="rec-copy" class="vh" readonly>' . e(cfg('app_name') . " — códigos de recuperação\n" . implode("\n", $c)) . '</textarea>'
        . '<div class="dlg-actions"><button class="btn ghost" type="button" data-copy="rec-copy">' . icon('copy') . 'Copiar</button><button class="btn" type="button" data-cerrar-dialog>Já os guardei</button></div></dialog>';
}

/* ================= FOTO DE PERFIL ================= */
// URL de la foto de un Hermano. ?v= cambia con cada foto nueva, así el navegador la guarda sin volver a pedirla.
function avatar_url($hid, $foto) { return $foto ? url('perfil/avatar/' . (int) $hid) . '?v=' . substr(md5((string) $foto), 0, 10) : ''; }
// GET /perfil/avatar/{id}: sólo con sesión iniciada (los Hermanos se ven entre sí en el padrón y la mensajería).
function p_avatar($hid) {
    $foto = val('SELECT foto FROM hermanos WHERE id = ?', [(int) $hid]);
    $p = !$foto ? '' : (archivo_privado($foto) ? privado_path('avatares', archivo_nombre($foto)) : rtrim(cfg('upload_dir'), '/') . '/' . basename($foto));
    if (!$p || !is_file($p)) { http_response_code(404); header('Cache-Control: no-store'); exit; }
    $mime = archivo_tipo_real($p);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) { http_response_code(404); exit; }
    $etag = '"' . substr(md5((string) $foto), 0, 16) . '"';
    $fija = get('v') === substr(md5((string) $foto), 0, 10);
    header_remove('Expires'); header_remove('Pragma'); // los pone la sesión (nocache): acá la foto sí se guarda
    header('ETag: ' . $etag);
    header('Cache-Control: private, ' . ($fija ? 'max-age=31536000, immutable' : 'max-age=300'));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($p));
    readfile($p); exit;
}

/* ================= MESA DE AYUDA ================= */
function ticket_marcar_visto($tid, $uid) {
    q('DELETE FROM ticket_lecturas WHERE ticket_id = ? AND usuario_id = ?', [(int) $tid, (int) $uid]);
    insert('ticket_lecturas', ['ticket_id' => (int) $tid, 'usuario_id' => (int) $uid, 'visto' => now()]);
}
// Tickets con respuestas de otros que el usuario todavía no vio (para el personal, de todos los tickets).
function tickets_sin_leer($uid, $staff, $lim = 20) {
    return rows("SELECT t.*, (SELECT COUNT(*) FROM ticket_mensajes m WHERE m.ticket_id = t.id AND m.usuario_id <> ? AND m.fecha > COALESCE(l.visto, '')) nuevos,
            (SELECT MAX(m.fecha) FROM ticket_mensajes m WHERE m.ticket_id = t.id AND m.usuario_id <> ?) ultima
        FROM tickets t LEFT JOIN ticket_lecturas l ON l.ticket_id = t.id AND l.usuario_id = ?
        " . ($staff ? '' : 'WHERE t.usuario_id = ?') . "
        ORDER BY COALESCE(t.actualizado, t.fecha) DESC LIMIT " . (int) $lim, $staff ? [$uid, $uid, $uid] : [$uid, $uid, $uid, $uid]);
}
function ayuda_actividad($uid, $staff) {
    $items = []; $n = 0;
    foreach (tickets_sin_leer($uid, $staff, 60) as $t) {
        // Para el personal, un ticket nuevo de otro que nunca abrió también cuenta como novedad.
        $nuevo = $staff && (int) $t['usuario_id'] !== (int) $uid && !val('SELECT COUNT(*) FROM ticket_lecturas WHERE ticket_id = ? AND usuario_id = ?', [$t['id'], $uid]);
        $sin = (int) $t['nuevos'] + ($nuevo ? 1 : 0);
        if (!$sin && count($items) >= 8) continue;
        if ($sin) $n++;
        $items[] = ['id' => (int) $t['id'], 'referencia' => $t['referencia'], 'asunto' => $t['asunto'], 'estado' => $t['estado'], 'sin_leer' => $sin,
            'evento' => $nuevo && !(int) $t['nuevos'] ? 'Novo chamado' : ($sin ? ($sin === 1 ? 'Nova resposta' : "$sin respostas novas") : 'Sem novidades'),
            'fecha' => $t['ultima'] ?: $t['actualizado'] ?: $t['fecha'], 'url' => url('mesa-de-ayuda/ver?id=' . $t['id'])];
    }
    usort($items, fn($a, $b) => [$b['sin_leer'] > 0, (string) $b['fecha']] <=> [$a['sin_leer'] > 0, (string) $a['fecha']]);
    return ['sin_leer' => $n, 'items' => array_slice($items, 0, 8)];
}
// GET /mesa-de-ayuda/actividad/navbar
function p_ayuda_actividad_navbar() {
    $a = ayuda_actividad((int) user()['id'], is_admin());
    foreach ($a['items'] as &$i) { $i['hace'] = $i['fecha'] ? hace($i['fecha']) : ''; } unset($i);
    json_out($a);
}
// Pantalla desde la que se abrió un ticket (?origen=ruta&pantalla=título): sólo rutas internas.
function ticket_origen_limpio($o) {
    $o = trim((string) $o);
    $path = trim((string) parse_url($o, PHP_URL_PATH), '/');
    if ($o === '' || preg_match('#^[a-z][a-z0-9+.-]*:|^//#i', $o) || !preg_match('#^[a-z0-9/_-]*$#i', $path)) return '';
    $q = (string) parse_url($o, PHP_URL_QUERY);
    return mb_substr($path . ($q !== '' ? '?' . $q : ''), 0, 250);
}

/* ================= GEOGRAFÍA ================= */
// GET /catalogos/geografia/provincias/{id}/departamentos y /localidades (?departamento=): datos de datos.gob.ar incluidos en la aplicación.
function p_geo($prov, $tipo) {
    $pid = str_pad((string) (int) $prov, 2, '0', STR_PAD_LEFT);
    if (!val('SELECT COUNT(*) FROM geo_provincias WHERE id = ?', [$pid])) json_out(['error' => 'Província desconhecida.'], 404);
    header('Cache-Control: private, max-age=86400');
    if ($tipo === 'departamentos') json_out(['provincia' => $pid, 'items' => rows('SELECT id, nombre FROM geo_departamentos WHERE provincia_id = ? ORDER BY nombre', [$pid])]);
    $dep = preg_replace('/\D/', '', get('departamento'));
    json_out(['provincia' => $pid, 'departamento' => $dep ?: null, 'items' => $dep !== ''
        ? rows('SELECT id, nombre, departamento_id FROM geo_localidades WHERE provincia_id = ? AND departamento_id = ? ORDER BY nombre', [$pid, $dep])
        : rows('SELECT id, nombre, departamento_id FROM geo_localidades WHERE provincia_id = ? ORDER BY nombre', [$pid])]);
}
// Nombre de provincia (como figura en el formulario) => código, para los combos encadenados.
function geo_provincias_mapa() {
    $m = []; $geo = rows('SELECT id, nombre FROM geo_provincias');
    foreach (provincias() as $n) foreach ($geo as $g) if ($g['nombre'] === $n || str_starts_with($g['nombre'], $n . ',')) $m[$n] = $g['id'];
    return $m;
}
