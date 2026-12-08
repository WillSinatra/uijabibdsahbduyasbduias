<?php
// Mensajería interna: conversaciones privadas (1 a 1), grupos con miembros y difusiones de una sola vía.
// Los mensajes privados usan de_id/para_id; los de grupos y difusiones, conversacion_id (para_id vacío).

const CONV_TIPOS = ['privada' => 'Conversa privada', 'grupo' => 'Grupo', 'broadcast' => 'Difusão'];

function msnorm($s) { $s = mb_strtolower(trim((string) $s)); return strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']); }
function msg_usuario($id) {
    static $c = [];
    return $c[(int) $id] ??= row('SELECT u.id, u.email, u.activo, h.apellido, h.nombres, h.foto, h.id AS hid FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ?', [$id]);
}
function msg_nombre($r) { return $r ? (!empty($r['apellido']) ? $r['apellido'] . ', ' . $r['nombres'] : $r['email']) : '—'; }
function msg_corto($r) { return $r ? (!empty($r['apellido']) ? trim(strtok((string) $r['nombres'], ' ') . ' ' . $r['apellido']) : $r['email']) : '—'; }
function msg_av($r) { return !empty($r['foto']) ? '<img class="av" src="' . e(avatar_url($r['hid'] ?? 0, $r['foto'])) . '" alt="">' : '<span class="av ph">' . icon('user') . '</span>'; }
function conv_av($tipo) { return '<span class="av ph">' . icon($tipo === 'broadcast' ? 'send' : 'users') . '</span>'; }
function puede_difundir() { return can('mensajeria/difusion', 'editar'); }

/* ---------- Difusiones: destinatarios ---------- */
function difusion_destinos() {
    $o = ['todos' => 'Todos os Irmãos', 'grado:3' => 'Mestres', 'grado:2' => 'Companheiros', 'grado:1' => 'Aprendizes'];
    foreach (cargos_options() as $id => $n) $o["cargo:$id"] = "Cargo: $n";
    return $o;
}
function difusion_usuarios($destino) {
    if ($destino === 'todos') return array_map('intval', array_column(rows('SELECT id FROM usuarios WHERE activo = 1'), 'id'));
    if (preg_match('/^grado:([123])$/', $destino, $m))
        return array_map('intval', array_column(rows("SELECT u.id FROM usuarios u JOIN hermanos h ON h.id = u.hermano_id WHERE u.activo = 1 AND h.estado = 'activo' AND h.grado = ?", [(int) $m[1]]), 'id'));
    if (preg_match('/^cargo:(\d+)$/', $destino, $m))
        return array_map('intval', array_column(rows("SELECT DISTINCT u.id FROM usuarios u JOIN cargo_asignaciones a ON a.hermano_id = u.hermano_id WHERE u.activo = 1 AND a.cargo_id = ?
            AND (a.desde IS NULL OR a.desde = '' OR a.desde <= ?) AND (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?)", [(int) $m[1], today(), today()]), 'id'));
    return [];
}

/* ---------- Grupos y difusiones ---------- */
// La conversación con los datos de la membresía del usuario (rol, último leído), o null si no es miembro.
function conv_de($gid, $uid) {
    return row('SELECT c.*, cm.rol, cm.ultimo_leido, cm.oculta FROM conversaciones c JOIN conversacion_miembros cm ON cm.conversacion_id = c.id WHERE c.id = ? AND cm.usuario_id = ?', [(int) $gid, (int) $uid]);
}
function conv_admin($c) { return is_admin() || ($c['rol'] ?? '') === 'admin'; }
function conv_puede_escribir($c) { return $c['tipo'] !== 'broadcast' || ($c['rol'] ?? '') === 'admin'; }
function conv_ultimo_id($gid) { return (int) val('SELECT COALESCE(MAX(id), 0) FROM mensajes WHERE conversacion_id = ?', [(int) $gid]); }
function conv_miembro_alta($gid, $uid, $rol) {
    if (val('SELECT COUNT(*) FROM conversacion_miembros WHERE conversacion_id = ? AND usuario_id = ?', [$gid, $uid])) return false;
    insert('conversacion_miembros', ['conversacion_id' => $gid, 'usuario_id' => $uid, 'rol' => $rol, 'ultimo_leido' => conv_ultimo_id($gid), 'oculta' => 0, 'fecha' => now()]);
    return true;
}
// Quién administra un grupo cuando se va su administrador: el miembro activo elegido; si no, el Secretario si es miembro;
// si no, el miembro activo más antiguo; y si no queda ningún miembro activo, el Secretario (se lo agrega al grupo).
function conv_sucesor($gid, $elegido = 0, $sale = 0) {
    $activos = array_map('intval', array_column(rows('SELECT cm.usuario_id FROM conversacion_miembros cm JOIN usuarios u ON u.id = cm.usuario_id WHERE cm.conversacion_id = ? AND u.activo = 1 AND cm.usuario_id <> ? ORDER BY cm.id', [$gid, (int) $sale]), 'usuario_id'));
    if ($elegido && in_array($elegido, $activos, true)) return $elegido;
    $sec = array_values(array_diff(array_map('intval', usuarios_con_cargo('Secretário')), [(int) $sale]));
    foreach ($sec as $s) if (in_array($s, $activos, true)) return $s;
    return $activos[0] ?? ($sec[0] ?? 0);
}
// Una difusión por grado o cargo alcanza también a quienes cumplen la condición al momento de cada mensaje nuevo
// (se suman con el historial completo). Quien deja de cumplirla conserva lo que ya recibió.
function difusion_sincronizar($c) {
    if ($c['tipo'] !== 'broadcast' || !$c['destino']) return 0;
    $n = 0; foreach (difusion_usuarios($c['destino']) as $u) if ($u !== (int) $c['creador_id'] && conv_miembro_alta($c['id'], $u, 'lector')) $n++;
    return $n;
}
// Publica un mensaje en un grupo o difusión. En las difusiones, cada destinatario recibe además un aviso.
function conv_enviar($c, $uid, $texto) {
    difusion_sincronizar($c);
    $id = insert('mensajes', ['de_id' => $uid, 'para_id' => null, 'conversacion_id' => $c['id'], 'fecha' => now(), 'asunto' => '', 'texto' => $texto, 'leido' => 0]);
    q('UPDATE conversacion_miembros SET oculta = 0 WHERE conversacion_id = ?', [$c['id']]);
    q('UPDATE conversacion_miembros SET ultimo_leido = ? WHERE conversacion_id = ? AND usuario_id = ?', [$id, $c['id'], $uid]);
    if ($c['tipo'] === 'broadcast')
        foreach (rows('SELECT usuario_id FROM conversacion_miembros WHERE conversacion_id = ? AND usuario_id <> ?', [$c['id'], $uid]) as $m)
            avisar('mensajeria/difusion', 'difusion', $m['usuario_id'], 'Difusão: ' . $c['nombre'], mb_strimwidth($texto, 0, 300, '…'), 'Mensageria', 'Difusão', 'mensajeria?g=' . $c['id']);
    envios_flash();
    return $id;
}
// Hermanos con usuario activo (para elegir miembros), sin los usuarios indicados.
function hermanos_con_usuario(array $excluir = []) {
    $ex = array_flip(array_map('intval', $excluir)); $ids = []; $map = [];
    foreach (rows('SELECT id, hermano_id FROM usuarios WHERE activo = 1 AND hermano_id IS NOT NULL') as $u) {
        if (isset($ex[(int) $u['id']])) continue;
        $ids[] = (int) $u['hermano_id']; $map[(int) $u['hermano_id']] = (int) $u['id'];
    }
    return [$ids, $map];
}

/* ---------- Bandeja ---------- */
function mensajes_no_leidos($uid) {
    $p = (int) val('SELECT COUNT(*) FROM mensajes WHERE para_id = ? AND leido = 0 AND borrado_para = 0 AND conversacion_id IS NULL', [$uid]);
    $g = (int) val('SELECT COUNT(*) FROM mensajes m JOIN conversacion_miembros cm ON cm.conversacion_id = m.conversacion_id
        WHERE cm.usuario_id = ? AND cm.oculta = 0 AND m.id > cm.ultimo_leido AND (m.de_id IS NULL OR m.de_id <> ?)', [$uid, $uid]);
    return $p + $g;
}
// Todas las conversaciones del usuario, la más reciente primero.
function conversaciones_de($uid) {
    $out = []; $convs = [];
    foreach (rows('SELECT * FROM mensajes WHERE conversacion_id IS NULL AND ((de_id = ? AND borrado_de = 0) OR (para_id = ? AND borrado_para = 0)) ORDER BY fecha DESC, id DESC', [$uid, $uid]) as $m) {
        $oid = (int) ($m['de_id'] == $uid ? $m['para_id'] : $m['de_id']);
        if (!isset($convs[$oid])) $convs[$oid] = ['m' => $m, 'n' => 0];
        if ($m['para_id'] == $uid && !$m['leido']) $convs[$oid]['n']++;
    }
    foreach ($convs as $oid => $c) {
        $o = msg_usuario($oid);
        $out[] = ['tipo' => 'privada', 'id' => $oid, 'nombre' => msg_nombre($o), 'av' => msg_av($o), 'texto' => ($c['m']['de_id'] == $uid ? 'Você: ' : '') . $c['m']['texto'],
            'fecha' => $c['m']['fecha'], 'n' => $c['n'], 'url' => 'mensajeria?con=' . $oid];
    }
    foreach (rows('SELECT c.*, cm.rol, cm.ultimo_leido FROM conversaciones c JOIN conversacion_miembros cm ON cm.conversacion_id = c.id WHERE cm.usuario_id = ? AND cm.oculta = 0', [$uid]) as $c) {
        $m = row('SELECT * FROM mensajes WHERE conversacion_id = ? ORDER BY id DESC LIMIT 1', [$c['id']]);
        $n = (int) val('SELECT COUNT(*) FROM mensajes WHERE conversacion_id = ? AND id > ? AND (de_id IS NULL OR de_id <> ?)', [$c['id'], (int) $c['ultimo_leido'], $uid]);
        $quien = $m ? ($m['de_id'] == $uid ? 'Você' : msg_corto(msg_usuario($m['de_id']))) : '';
        $out[] = ['tipo' => $c['tipo'], 'id' => (int) $c['id'], 'nombre' => $c['nombre'], 'av' => conv_av($c['tipo']),
            'texto' => $m ? "$quien: " . $m['texto'] : ($c['tipo'] === 'broadcast' ? 'Difusão criada' : 'Grupo criado'), 'fecha' => $m['fecha'] ?? $c['fecha'], 'n' => $n, 'url' => 'mensajeria?g=' . $c['id']];
    }
    usort($out, fn($a, $b) => strcmp((string) $b['fecha'], (string) $a['fecha']));
    return $out;
}

// GET /mensajeria/recientes (JSON): últimas conversaciones con no leídos, para el panel de la barra superior.
function p_mensajeria_recientes() {
    $uid = (int) user()['id'];
    $n = max(1, min(20, (int) get('n', 6)));
    $items = array_map(fn($c) => ['tipo' => $c['tipo'], 'nombre' => $c['nombre'], 'texto' => mb_strimwidth((string) $c['texto'], 0, 90, '…'), 'fecha' => $c['fecha'],
        'hace' => hace($c['fecha']), 'no_leidos' => $c['n'], 'url' => url($c['url'])], array_slice(conversaciones_de($uid), 0, $n));
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode(['no_leidos' => mensajes_no_leidos($uid), 'items' => $items], JSON_UNESCAPED_UNICODE); exit;
}

/* ---------- Pantalla principal ---------- */
function p_mensajeria() {
    $uid = (int) user()['id'];
    if (is_post()) { mensajeria_post($uid); return; }
    // Enlaces anteriores: ?para= (desde el padrón), ?id= (un mensaje) y ?con=todos (ahora es una difusión)
    if ($p = get('para')) redirect('mensajeria?con=' . urlencode($p));
    if (get('con') === 'todos') redirect('mensajeria/nuevo?tipo=broadcast');
    if ($mid = (int) get('id')) {
        $m = row('SELECT de_id, para_id, conversacion_id FROM mensajes WHERE id = ?', [$mid]);
        if ($m && $m['conversacion_id']) redirect('mensajeria?g=' . $m['conversacion_id']);
        redirect($m && ($m['para_id'] == $uid || $m['de_id'] == $uid) ? 'mensajeria?con=' . ($m['de_id'] == $uid ? $m['para_id'] : $m['de_id']) : 'mensajeria');
    }
    if (($gid = (int) get('g')) > 0) { mensajeria_grupo($gid, $uid); return; }
    if (($con = get('con')) !== '') { mensajeria_privada((int) $con, $uid); return; }

    $q = msnorm(get('q')); $items = ''; $all = conversaciones_de($uid);
    foreach ($all as $c) {
        if ($q !== '' && !str_contains(msnorm($c['nombre'] . ' ' . $c['texto']), $q)) continue;
        $tag = $c['tipo'] === 'privada' ? '' : '<span class="st-badge ' . ($c['tipo'] === 'grupo' ? 'soft-blue' : 'soft-amber') . '">' . e(CONV_TIPOS[$c['tipo']]) . '</span>';
        $items .= '<a class="conv' . ($c['n'] ? ' unread' : '') . '" href="' . e(url($c['url'])) . '">' . $c['av'] . '<span class="conv-txt"><strong>' . e($c['nombre']) . ' ' . $tag . '</strong><small>'
            . e(mb_strimwidth((string) $c['texto'], 0, 110, '…')) . '</small></span><span class="conv-meta"><small>' . e(hace($c['fecha'])) . '</small>' . ($c['n'] ? '<b class="pill">' . $c['n'] . '</b>' : '') . '</span></a>';
    }
    $nuevo = '<details class="dd right"><summary class="btn">' . icon('plus') . 'Nova</summary><div class="dd-menu">'
        . '<a href="' . e(url('mensajeria/nuevo?tipo=privada')) . '">' . icon('user') . 'Conversa privada</a>'
        . '<a href="' . e(url('mensajeria/nuevo?tipo=grupo')) . '">' . icon('users') . 'Grupo</a>'
        . (puede_difundir() ? '<a href="' . e(url('mensajeria/nuevo?tipo=broadcast')) . '">' . icon('send') . 'Difusão</a>' : '') . '</div></details>';
    $bar = '<div class="conv-bar"><form class="search-box" method="get" data-autosubmit>' . icon('search') . '<input type="search" name="q" value="' . e(get('q')) . '" placeholder="Buscar conversas" autocomplete="off"' . (get('q') !== '' ? ' autofocus' : '') . '></form>'
        . '<a class="icon-btn" href="' . e(url('mensajeria' . (get('q') !== '' ? '?q=' . urlencode(get('q')) : ''))) . '" title="Atualizar">' . icon('refresh') . '</a>' . $nuevo . '</div>';
    $list = $items ? '<div class="conv-list">' . $items . '</div>' : '<div class="conv-empty">' . empty_state($all ? 'Não há conversas para esta busca' : 'Ainda não há conversas', 'message') . '</div>';
    render('page', ['title' => 'Mensageria', 'html' => '<div class="conv-wrap">' . $bar . $list . '</div>', 'actions' => '']);
}

function mensajeria_post($uid) {
    csrf_check();
    $acc = post('accion'); $gid = (int) post('g');
    if ($gid) {
        $c = conv_de($gid, $uid);
        if (!$c) { flash('Você não é membro dessa conversa.', 'err'); redirect('mensajeria'); }
        $volver = 'mensajeria?g=' . $gid;
        switch ($acc) {
            case 'enviar':
                $txt = trim((string) post('texto'));
                if (!conv_puede_escribir($c)) { flash('É uma difusão: apenas quem a envia pode escrever.', 'err'); redirect($volver); }
                if ($txt !== '') { $mid = conv_enviar($c, $uid, mb_substr($txt, 0, 5000)); if ($c['tipo'] === 'broadcast') audit('difundir', 'conversaciones', $gid, $c['nombre'] . " (mensagem $mid)"); }
                redirect($volver);
            case 'renombrar':
                $n = mb_substr(trim((string) post('nombre')), 0, 150);
                if (!conv_admin($c) || $n === '') { flash('Não foi possível alterar o nome.', 'err'); redirect($volver); }
                update('conversaciones', ['nombre' => $n], $gid); audit('editar', 'conversaciones', $gid, "nome: {$c['nombre']} → $n");
                flash('Nome atualizado.'); redirect($volver);
            case 'agregar':
                if (!conv_admin($c) || $c['tipo'] !== 'grupo') { flash('Somente quem administra o grupo pode adicionar membros.', 'err'); redirect($volver); }
                $actuales = array_column(rows('SELECT usuario_id FROM conversacion_miembros WHERE conversacion_id = ?', [$gid]), 'usuario_id');
                [, $map] = hermanos_con_usuario($actuales); $n = 0; $nombres = [];
                foreach ((array) ($_POST['miembros'] ?? []) as $h) if (isset($map[(int) $h]) && conv_miembro_alta($gid, $map[(int) $h], 'miembro')) { $n++; $nombres[] = hermano_nombre((int) $h); }
                if ($n) audit('editar', 'conversaciones', $gid, 'membros adicionados: ' . implode('; ', $nombres));
                flash($n ? ($n === 1 ? 'Foi adicionado 1 membro.' : "Foram adicionados $n membros.") : 'Não havia novos membros para adicionar.', $n ? 'ok' : 'err'); redirect($volver);
            case 'quitar':
                $quien = (int) post('usuario');
                if (!conv_admin($c) || $c['tipo'] !== 'grupo' || $quien === $uid) { flash('Não foi possível remover o membro.', 'err'); redirect($volver); }
                q('DELETE FROM conversacion_miembros WHERE conversacion_id = ? AND usuario_id = ?', [$gid, $quien]);
                audit('editar', 'conversaciones', $gid, 'membro removido: ' . msg_nombre(msg_usuario($quien)));
                flash('Membro removido do grupo.'); redirect($volver);
            case 'salir':
                if ($c['tipo'] === 'broadcast') {
                    q('UPDATE conversacion_miembros SET oculta = 1 WHERE conversacion_id = ? AND usuario_id = ?', [$gid, $uid]);
                    audit('editar', 'conversaciones', $gid, 'difusão ocultada'); flash('Difusão ocultada. Volta a aparecer se chegar uma nova mensagem.'); redirect('mensajeria');
                }
                q('DELETE FROM conversacion_miembros WHERE conversacion_id = ? AND usuario_id = ?', [$gid, $uid]);
                $det = 'saiu do grupo ' . $c['nombre'];
                if (!val('SELECT COUNT(*) FROM conversacion_miembros WHERE conversacion_id = ?', [$gid])) {
                    // Era el último miembro: el grupo y sus mensajes se borran.
                    q('DELETE FROM mensajes WHERE conversacion_id = ?', [$gid]); delete_row('conversaciones', $gid); $det .= ' (último membro: grupo excluído)';
                } elseif ($c['rol'] === 'admin' && !val("SELECT COUNT(*) FROM conversacion_miembros cm JOIN usuarios u ON u.id = cm.usuario_id WHERE cm.conversacion_id = ? AND cm.rol = 'admin' AND u.activo = 1", [$gid])) {
                    $sig = conv_sucesor($gid, (int) post('sucesor'), $uid);
                    if (!$sig) { audit('editar', 'conversaciones', $gid, $det . ' (sem quem o administre)'); flash('Você saiu do grupo.'); redirect('mensajeria'); }
                    if (!val('SELECT COUNT(*) FROM conversacion_miembros WHERE conversacion_id = ? AND usuario_id = ?', [$gid, $sig])) conv_miembro_alta($gid, $sig, 'admin');
                    else q("UPDATE conversacion_miembros SET rol = 'admin' WHERE conversacion_id = ? AND usuario_id = ?", [$gid, $sig]);
                    $det .= '; administra agora ' . msg_nombre(msg_usuario($sig));
                    if ($sig !== $uid) notify($sig, 'Você administra o grupo ' . $c['nombre'], msg_nombre(user()) . ' saiu do grupo e deixou a administração com você.', 'Mensageria', 'Grupo', 'mensajeria?g=' . $gid);
                }
                audit('editar', 'conversaciones', $gid, $det);
                flash('Você saiu do grupo.'); redirect('mensajeria');
        }
        redirect($volver);
    }
    $con = (int) post('con');
    if ($acc === 'enviar' && trim((string) post('texto')) !== '') {
        if (!$con || $con === $uid || !val('SELECT COUNT(*) FROM usuarios WHERE id = ? AND activo = 1', [$con])) { flash('Não foi enviada: o destinatário não está ativo.', 'err'); redirect('mensajeria'); }
        insert('mensajes', ['de_id' => $uid, 'para_id' => $con, 'fecha' => now(), 'asunto' => '', 'texto' => mb_substr(trim((string) post('texto')), 0, 5000), 'leido' => 0]);
    } elseif ($acc === 'borrar') {
        q('UPDATE mensajes SET borrado_para = 1 WHERE para_id = ? AND de_id = ? AND conversacion_id IS NULL', [$uid, $con]);
        q('UPDATE mensajes SET borrado_de = 1 WHERE de_id = ? AND para_id = ? AND conversacion_id IS NULL', [$uid, $con]);
        audit('borrar', 'mensajes', null, 'conversa com ' . msg_nombre(msg_usuario($con)));
        flash('Conversa excluída.'); redirect('mensajeria');
    }
    redirect('mensajeria?con=' . $con);
}

function chat_form($hidden, $ph) {
    return '<form method="post" class="chat-form">' . csrf_field() . '<input type="hidden" name="accion" value="enviar">' . $hidden
        . '<textarea name="texto" rows="2" required maxlength="5000" placeholder="' . e($ph) . '" data-enter-send></textarea><button class="btn" title="Enviar">' . icon('send') . 'Enviar</button></form>';
}
function chat_log(array $msgs, $uid, $nombres = false) {
    $log = ''; $dia = '';
    foreach ($msgs as $m) {
        $d = substr($m['fecha'], 0, 10);
        if ($d !== $dia) { $log .= '<div class="chat-day">' . e(fdate($d)) . '</div>'; $dia = $d; }
        $mine = $m['de_id'] == $uid;
        $log .= '<div class="bubble ' . ($mine ? 'me' : 'them') . '">' . ($nombres && !$mine ? '<b class="who">' . e(msg_corto(msg_usuario($m['de_id']))) . '</b>' : '')
            . ($m['asunto'] !== '' && $m['asunto'] !== null ? '<b>' . e($m['asunto']) . '</b>' : '') . nl2br(e($m['texto'])) . '<small>' . e(substr($m['fecha'], 11, 5)) . '</small></div>';
    }
    return $log;
}
function mensajeria_privada($oid, $uid) {
    $o = msg_usuario($oid);
    if (!$o || $oid === $uid) redirect('mensajeria');
    q('UPDATE mensajes SET leido = 1 WHERE para_id = ? AND de_id = ? AND leido = 0 AND conversacion_id IS NULL', [$uid, $oid]);
    $msgs = rows('SELECT * FROM mensajes WHERE conversacion_id IS NULL AND ((de_id = ? AND para_id = ? AND borrado_de = 0) OR (de_id = ? AND para_id = ? AND borrado_para = 0)) ORDER BY fecha, id', [$uid, $oid, $oid, $uid]);
    $log = chat_log($msgs, $uid) ?: '<p class="muted small chat-hint">Ainda não há mensagens. Escreva a primeira.</p>';
    $del = '<form method="post" onsubmit="return confirm(\'Excluir esta conversa? Ela é excluída apenas para você.\')">' . csrf_field() . '<input type="hidden" name="accion" value="borrar"><input type="hidden" name="con" value="' . $oid . '"><button class="icon-btn sm" title="Excluir conversa">' . icon('trash') . '</button></form>';
    $form = $o['activo'] ? chat_form('<input type="hidden" name="con" value="' . $oid . '">', 'Escreva uma mensagem…') : '<p class="muted small chat-ro">Este usuário está desativado: não pode receber mensagens.</p>';
    render('page', ['title' => msg_nombre($o), 'html' => '<div class="chat"><div class="chat-head">' . msg_av($o) . '<div><strong>' . e(msg_nombre($o)) . '</strong><small class="muted">Conversa privada</small></div><div class="spacer"></div>' . $del . '</div>'
        . '<div class="chat-log" data-scroll-end>' . $log . '</div>' . $form . '</div>', 'actions' => '<a class="btn ghost" href="' . e(url('mensajeria')) . '">' . icon('chevron-l') . 'Mensageria</a>', 'crumb_trail' => [['mensajeria', 'Mensageria']]]);
}
function mensajeria_grupo($gid, $uid) {
    $c = conv_de($gid, $uid);
    if (!$c) { flash('Você não é membro dessa conversa.', 'err'); redirect('mensajeria'); }
    q('UPDATE conversacion_miembros SET ultimo_leido = ?, oculta = 0 WHERE conversacion_id = ? AND usuario_id = ?', [conv_ultimo_id($gid), $gid, $uid]);
    $msgs = rows('SELECT * FROM mensajes WHERE conversacion_id = ? ORDER BY fecha, id', [$gid]);
    $miembros = rows('SELECT cm.usuario_id, cm.rol, u.email, u.activo, h.apellido, h.nombres FROM conversacion_miembros cm JOIN usuarios u ON u.id = cm.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id
        WHERE cm.conversacion_id = ? ORDER BY CASE cm.rol WHEN \'admin\' THEN 0 ELSE 1 END, h.apellido, h.nombres, u.email', [$gid]);
    $adm = conv_admin($c); $bc = $c['tipo'] === 'broadcast';
    $hf = '<input type="hidden" name="g" value="' . $gid . '">';
    $sub = $bc ? 'Difusão para ' . (difusion_destinos()[$c['destino']] ?? 'destinatários escolhidos') . ' · ' . (count($miembros) - 1) . ' destinatários' : 'Grupo · ' . count($miembros) . ' membros';
    $log = chat_log($msgs, $uid, true) ?: '<p class="muted small chat-hint">' . ($bc ? 'Ainda não há mensagens nesta difusão.' : 'Ainda não há mensagens. Escreva a primeira.') . '</p>';

    // Diálogo de miembros: lista, quitar y agregar.
    $li = '';
    foreach ($miembros as $m) {
        $rol = $m['rol'] === 'admin' ? ($bc ? 'Envia' : 'Administra') : ($bc ? 'Recebe' : 'Membro');
        $rm = $adm && !$bc && (int) $m['usuario_id'] !== $uid ? '<form method="post" onsubmit="return confirm(\'Remover este membro do grupo?\')">' . csrf_field() . $hf . '<input type="hidden" name="accion" value="quitar"><input type="hidden" name="usuario" value="' . (int) $m['usuario_id'] . '"><button class="icon-btn sm" title="Remover do grupo">' . icon('x') . '</button></form>' : '';
        $li .= '<li><span>' . e(msg_nombre($m)) . ((int) $m['usuario_id'] === $uid ? ' <small class="muted">(você)</small>' : '') . '</span><span class="mem-r"><small class="muted">' . $rol . '</small>' . $rm . '</span></li>';
    }
    $agregar = '';
    if ($adm && !$bc) {
        [$ids] = hermanos_con_usuario(array_column($miembros, 'usuario_id'));
        $agregar = '<form method="post" class="mem-add">' . csrf_field() . $hf . '<input type="hidden" name="accion" value="agregar"><div class="lbl">Adicionar membros</div>'
            . ($ids ? hermanos_multi_html('miembros', [], 'required', null, 1, 'Escolha quem adicionar.', $ids) . '<div><button class="btn">' . icon('user-plus') . 'Adicionar</button></div>' : '<p class="muted small">Todos os Irmãos com usuário já são membros.</p>') . '</form>';
    }
    $ren = $adm ? '<form method="post" class="mem-ren">' . csrf_field() . $hf . '<input type="hidden" name="accion" value="renombrar"><label class="lbl" for="g-nom">Nome</label><div class="mem-row"><input id="g-nom" name="nombre" maxlength="150" required value="' . e($c['nombre']) . '"><button class="btn ghost">Salvar</button></div></form>' : '';
    // Si se va quien administra, elige quién sigue (por defecto, el Secretario si es miembro o el miembro más antiguo).
    $suc = '';
    if (!$bc && $c['rol'] === 'admin') {
        $otros = array_filter($miembros, fn($m) => (int) $m['usuario_id'] !== $uid && $m['activo']);
        if ($otros) {
            $def = conv_sucesor($gid, 0, $uid);
            $opts = ''; foreach ($otros as $m) $opts .= '<option value="' . (int) $m['usuario_id'] . '"' . ((int) $m['usuario_id'] === $def ? ' selected' : '') . '>' . e(msg_nombre($m)) . '</option>';
            $suc = '<label class="lbl" for="g-suc">Ao sair, administra o grupo</label><select id="g-suc" name="sucesor">' . $opts . '</select>';
        }
    }
    $salir = '<form method="post" class="mem-salir" onsubmit="return confirm(\'' . ($bc ? 'Ocultar esta difusão?' : 'Sair do grupo? Você deixará de ver suas mensagens.') . '\')">' . csrf_field() . $hf . $suc . '<input type="hidden" name="accion" value="salir"><button class="btn ghost danger-outline">' . icon($bc ? 'eye-off' : 'logout') . ($bc ? 'Ocultar difusão' : 'Sair do grupo') . '</button></form>';
    $dlg = '<dialog class="dlg" id="dlg-miembros"><div class="dlg-title"><h3>' . ($bc ? 'Destinatários' : 'Membros') . ' (' . count($miembros) . ')</h3><button type="button" class="icon-btn sm" onclick="this.closest(\'dialog\').close()" aria-label="Fechar">' . icon('x') . '</button></div>'
        . $ren . '<ul class="mem-list">' . $li . '</ul>' . $agregar . '<div class="dlg-actions">' . $salir . '<button type="button" class="btn ghost" onclick="this.closest(\'dialog\').close()">Fechar</button></div></dialog>';
    $form = conv_puede_escribir($c) ? chat_form($hf, $bc ? 'Escreva uma mensagem para todos os destinatários…' : 'Escreva uma mensagem para o grupo…')
        : '<p class="muted small chat-ro">' . icon('lock') . 'É uma difusão: apenas quem a envia pode escrever. Se quiser responder, escreva no privado.</p>';
    render('page', ['title' => $c['nombre'], 'html' => '<div class="chat"><div class="chat-head">' . conv_av($c['tipo']) . '<div><strong>' . e($c['nombre']) . '</strong><small class="muted">' . e($sub) . '</small></div><div class="spacer"></div>'
        . '<button type="button" class="btn ghost" data-open="dlg-miembros">' . icon('users') . ($bc ? 'Destinatários' : 'Membros') . '</button></div>'
        . '<div class="chat-log" data-scroll-end>' . $log . '</div>' . $form . '</div>' . $dlg,
        'actions' => '<a class="btn ghost" href="' . e(url('mensajeria')) . '">' . icon('chevron-l') . 'Mensageria</a>', 'crumb_trail' => [['mensajeria', 'Mensageria']]]);
}

/* ---------- Nueva conversación ---------- */
// GET|POST /mensajeria/nuevo?tipo=privada|grupo|broadcast
function p_mensaje_nuevo() {
    $uid = (int) user()['id'];
    $tipo = get('tipo', 'privada'); if (!isset(CONV_TIPOS[$tipo])) $tipo = 'privada';
    if ($tipo === 'broadcast' && !puede_difundir()) { http_response_code(403); render('error', ['title' => 'Sem permissão', 'msg' => 'Você não tem permissão para enviar difusões.']); exit; }
    $usuarios = [];
    foreach (rows('SELECT u.id, u.email, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.activo = 1 AND u.id <> ? ORDER BY h.apellido, h.nombres, u.email', [$uid]) as $r) $usuarios[$r['id']] = msg_nombre($r);
    // Atajo desde el diálogo «Nueva conversación» y desde el padrón.
    if ($tipo === 'privada' && !is_post() && ($p = (int) get('para')) && isset($usuarios[$p])) redirect('mensajeria?con=' . $p);
    $destinos = difusion_destinos();
    $rec = ['nombre' => '', 'texto' => '', 'para' => '', 'destino' => 'todos', 'miembros' => []]; $errors = [];
    if (is_post()) {
        csrf_check();
        if (post('accion') !== 'crear') redirect('mensajeria/nuevo?tipo=' . $tipo);
        $rec = ['nombre' => mb_substr(trim((string) post('nombre')), 0, 150), 'texto' => mb_substr(trim((string) post('texto')), 0, 5000), 'para' => (int) post('para'),
            'destino' => (string) post('destino'), 'miembros' => array_map('intval', (array) ($_POST['miembros'] ?? []))];
        if ($tipo === 'privada') {
            if (!isset($usuarios[$rec['para']])) $errors[] = 'Escolha com quem conversar.';
            if (!$errors) {
                if ($rec['texto'] !== '') insert('mensajes', ['de_id' => $uid, 'para_id' => $rec['para'], 'fecha' => now(), 'asunto' => '', 'texto' => $rec['texto'], 'leido' => 0]);
                redirect('mensajeria?con=' . $rec['para']);
            }
        } elseif ($tipo === 'grupo') {
            [, $map] = hermanos_con_usuario([$uid]);
            $us = array_values(array_unique(array_filter(array_map(fn($h) => $map[$h] ?? null, $rec['miembros']))));
            if ($rec['nombre'] === '') $errors[] = 'Dê um nome ao grupo.';
            if (!$us) $errors[] = 'Escolha pelo menos um membro.';
            if (!$errors) {
                $gid = insert('conversaciones', ['tipo' => 'grupo', 'nombre' => $rec['nombre'], 'creador_id' => $uid, 'fecha' => now(), 'destino' => null]);
                conv_miembro_alta($gid, $uid, 'admin'); foreach ($us as $u) conv_miembro_alta($gid, $u, 'miembro');
                audit('crear', 'conversaciones', $gid, "Grupo «{$rec['nombre']}» com " . (count($us) + 1) . ' membros');
                if ($rec['texto'] !== '') conv_enviar(conv_de($gid, $uid), $uid, $rec['texto']);
                flash('Grupo criado.'); redirect('mensajeria?g=' . $gid);
            }
        } else {
            if ($rec['nombre'] === '') $errors[] = 'Dê um título à difusão (por exemplo «Avisos da Secretaria»).';
            if (!isset($destinos[$rec['destino']])) $errors[] = 'Escolha os destinatários.';
            if ($rec['texto'] === '') $errors[] = 'Escreva a mensagem.';
            $us = isset($destinos[$rec['destino']]) ? array_values(array_diff(difusion_usuarios($rec['destino']), [$uid])) : [];
            if (!$errors && !$us) $errors[] = 'Não há usuários ativos nesse destino.';
            if (!$errors) {
                $gid = insert('conversaciones', ['tipo' => 'broadcast', 'nombre' => $rec['nombre'], 'creador_id' => $uid, 'fecha' => now(), 'destino' => $rec['destino']]);
                conv_miembro_alta($gid, $uid, 'admin'); foreach ($us as $u) conv_miembro_alta($gid, $u, 'lector');
                audit('crear', 'conversaciones', $gid, "Difusão «{$rec['nombre']}» para {$destinos[$rec['destino']]} (" . count($us) . ' destinatários)');
                conv_enviar(conv_de($gid, $uid), $uid, $rec['texto']);
                flash('Difusão enviada para ' . count($us) . ' destinatário' . (count($us) === 1 ? '' : 's') . '.'); redirect('mensajeria?g=' . $gid);
            }
        }
    }
    $tabs = '<nav class="seg-tabs msg-tabs">';
    foreach (CONV_TIPOS as $k => $l) if ($k !== 'broadcast' || puede_difundir()) $tabs .= '<a class="' . ($k === $tipo ? 'on' : '') . '" href="' . e(url('mensajeria/nuevo?tipo=' . $k)) . '">' . e($k === 'privada' ? 'Privada' : $l) . '</a>';
    $tabs .= '</nav>';
    $txt = fn($req, $ph) => form_fields_html(['texto' => f($req ? 'Mensagem' : 'Primeira mensagem (opcional)', 'textarea', ['req' => $req, 'max' => 5000, 'placeholder' => $ph])], ['texto'], $rec);
    if ($tipo === 'privada') {
        $body = '<p class="muted full-row">Uma conversa entre você e outro Irmão. Apenas vocês dois podem ver.</p>'
            . form_fields_html(['para' => f('Irmão', 'select', ['req' => 1, 'combo' => 1, 'full' => 1, 'options' => $usuarios])], ['para'], $rec) . $txt(false, 'Escreva uma mensagem…');
        $sec = form_section('Conversa privada', $body, 'user');
    } elseif ($tipo === 'grupo') {
        [$ids] = hermanos_con_usuario([$uid]);
        $body = '<p class="muted full-row">Todos os membros leem e escrevem no grupo. Depois você pode adicionar ou remover membros pelo botão «Membros».</p>'
            . form_fields_html(['nombre' => f('Nome do grupo', 'text', ['req' => 1, 'full' => 1, 'placeholder' => 'Ex.: Comissão de Ágape'])], ['nombre'], $rec)
            . '<div class="fld w6"><label class="lbl">Membros<i class="req">*</i></label>' . hermanos_multi_html('miembros', $rec['miembros'], 'required', null, 1, 'Escolha os membros do grupo.', $ids)
            . '<small class="help">Apenas aparecem os Irmãos que possuem usuário ativo. Você fica como administrador do grupo.</small></div>' . $txt(false, 'Escreva uma primeira mensagem…');
        $sec = form_section('Novo grupo', $body, 'users');
    } else {
        $cnt = []; foreach ($destinos as $k => $l) $cnt[$k] = $l . ' (' . count(array_diff(difusion_usuarios($k), [$uid])) . ')';
        $body = '<p class="muted full-row">Uma mensagem de via única: os destinatários a recebem na mensageria e no sino, mas não podem responder na conversa. Os destinatários ficam fixos ao enviá-la.</p>'
            . form_fields_html(['nombre' => f('Título', 'text', ['req' => 1, 'placeholder' => 'Ex.: Avisos da Secretaria']), 'destino' => f('Destinatários', 'select', ['req' => 1, 'combo' => 1, 'options' => $cnt])], ['nombre', 'destino'], $rec)
            . $txt(true, 'Escreva a mensagem para todos…');
        $sec = form_section('Nova difusão', $body, 'send');
    }
    $h = '<div class="form-wrap narrow-form">' . $tabs . ($errors ? '<div class="flash err">' . implode('<br>', array_map('e', $errors)) . '</div>' : '')
        . '<form method="post" id="f-msg">' . csrf_field() . '<input type="hidden" name="accion" value="crear">' . $sec . '</form>'
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('mensajeria')) . '">Cancelar</a><button class="btn" form="f-msg">' . icon($tipo === 'broadcast' ? 'send' : 'check')
        . ($tipo === 'privada' ? 'Iniciar conversa' : ($tipo === 'grupo' ? 'Criar grupo' : 'Enviar difusão')) . '</button></div></div>';
    render('page', ['title' => ['privada' => 'Nova conversa', 'grupo' => 'Novo grupo', 'broadcast' => 'Nova difusão'][$tipo], 'html' => $h, 'actions' => '', 'crumb_trail' => [['mensajeria', 'Mensageria']]]);
}
