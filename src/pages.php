<?php
// Páginas a medida (no CRUD genérico).

function p_login() {
    if (user()) redirect('dashboard');
    // Segundo paso: código de la aplicación de autenticación (vale 5 minutos y hasta 5 intentos)
    $pend = $_SESSION['totp_uid'] ?? null;
    if ($pend && time() - ($_SESSION['totp_t'] ?? 0) > 300) { unset($_SESSION['totp_uid'], $_SESSION['totp_t'], $_SESSION['totp_n']); $pend = null; flash('Passou tempo demais. Entre novamente.', 'err'); }
    if (is_post()) {
        csrf_check();
        if (post('accion') === 'cancelar') { unset($_SESSION['totp_uid'], $_SESSION['totp_t'], $_SESSION['totp_n']); redirect('login'); }
        if ($pend && post('codigo') !== '') {
            $em = (string) ($_SESSION['login_email'] ?? '');
            if (login_bloqueado($em)) { unset($_SESSION['totp_uid'], $_SESSION['totp_t'], $_SESSION['totp_n']); flash('Tentativas demais. Aguarde alguns minutos e entre novamente.', 'err'); redirect('login'); }
            $u = row('SELECT * FROM usuarios WHERE id = ? AND activo = 1', [$pend]);
            if ($u && totp_verify($u['totp_secret'], post('codigo'))) { unset($_SESSION['totp_n']); login_as($u['id'], true); redirect('dashboard'); }
            // Código de recuperación (si perdió el teléfono): sirve una sola vez.
            if ($u && recuperacion_usar($u, post('codigo'))) {
                unset($_SESSION['totp_n']); login_as($u['id'], true);
                $q = count(json_decode((string) val('SELECT totp_recuperacion FROM usuarios WHERE id = ?', [$u['id']]), true) ?: []);
                flash('Você entrou com um código de recuperação. Restam ' . $q . '. Se você perdeu o telefone, desative e ative novamente a autenticação em dois fatores.', $q > 2 ? 'ok' : 'err');
                redirect('perfil?tab=2fa');
            }
            $_SESSION['totp_n'] = ($_SESSION['totp_n'] ?? 0) + 1;
            login_fallo($em); // también cuenta para el bloqueo por correo y dirección: una sesión nueva no reinicia el contador
            audit('login_fallido', 'usuarios', $pend, 'código de dois fatores incorreto');
            if ($_SESSION['totp_n'] >= 5) { unset($_SESSION['totp_uid'], $_SESSION['totp_t'], $_SESSION['totp_n']); flash('Códigos incorretos demais. Entre novamente.', 'err'); redirect('login'); }
            flash('O código não está correto.', 'err'); redirect('login');
        }
        $r = attempt_login(post('email'), post('password'));
        if ($r === true) redirect('dashboard');
        if ($r === 'totp') redirect('login');
        if ($r === 'bloqueado') {
            $min = max(1, (int) ceil(login_bloqueado(post('email')) / 60));
            flash("Tentativas de acesso demais. Por segurança, aguarde $min minuto" . ($min > 1 ? 's' : '') . ' e tente novamente.', 'err');
        } else flash('E-mail ou senha incorretos.', 'err');
    }
    render('login', ['title' => 'Entrar', 'totp' => (bool) $pend]);
}
function p_logout() { if (is_post()) { csrf_check(); audit('logout', 'usuarios', $_SESSION['uid'] ?? null); session_destroy(); } redirect('login'); }

/* ================= INICIO ================= */
function p_dashboard() {
    $u = user(); $hid = $u['hermano_id'];
    $link = fn($m) => can($m) ? $m : '';
    $h = '<div class="cards k4">';
    if ($hid) {
        $s = saldo_hermano($hid);
        $h .= card('Saldo com a Tesouraria', money($s), $s < 0 ? 'Dívida pendente' : 'Em dia', $s < 0 ? 'red' : 'green', 'mis-aplomos');
        $a = asistencia_pct($hid); $a2 = asistencia_pct($hid, inicio_anio_masonico());
        $h .= card('Minha presença', $a === null ? 's/d' : "$a%", 'Como membro da Loja', '', $link('tenidas/resumen'));
        $h .= card('Minha presença ' . substr(inicio_anio_masonico(), 0, 4), $a2 === null ? 's/d' : "$a2%", 'Ano maçônico em curso', '', $link('tenidas/resumen'));
    }
    $prox = row("SELECT * FROM tenidas WHERE estado = 'convocada' AND fecha >= ?" . (is_admin() ? '' : ' AND grado <= ' . user_grado()) . ' ORDER BY fecha LIMIT 1', [today()]);
    $h .= card('Próxima sessão', $prox ? e(fdate($prox['fecha'])) : '—', $prox ? $prox['tipo'] . ' · ' . grado($prox['grado']) . ' · ' . $prox['hora'] . ' h' : 'Sem convocações', '', $link('tenidas/convocatorias'));
    $h .= '</div>';

    $h .= '<h2 class="section-title">Situação da Loja</h2><div class="cards k4">';
    $act = rows("SELECT grado, COUNT(*) n FROM hermanos WHERE estado = 'activo' GROUP BY grado");
    $byG = array_column($act, 'n', 'grado'); $tot = array_sum($byG);
    $h .= card('Irmãos ativos', (string) $tot, ($byG[3] ?? 0) . ' Mestres · ' . ($byG[2] ?? 0) . ' Companheiros · ' . ($byG[1] ?? 0) . ' Aprendizes', '', $link('hermanos/padron'));
    if (can('tesoreria/ver_todo')) $h .= card('Tesouraria', money(saldo_cuenta('tesoro')), 'Tesouro da Loja', '', 'tesoreria/tesoro');
    if (can('tesoreria/administracion')) {
        $deuda = 0; $con = 0;
        foreach (rows("SELECT id FROM hermanos WHERE estado = 'activo'") as $x) { $s = saldo_hermano($x['id']); if ($s < 0) { $deuda += -$s; $con++; } }
        $h .= card('Dívida de irmãos ativos', money($deuda), "$con irmãos com dívida", $deuda > 0 ? 'red' : '', 'tesoreria/administracion');
    }
    if (can('hospitalia/beneficencia')) $h .= card('Tronco de beneficência', money(saldo_cuenta('beneficencia')), 'Saldo atual', '', 'hospitalia/beneficencia');
    $h .= '</div>';

    $mes = date('m');
    $cumple = array_filter(rows("SELECT id, apellido, nombres, nacimiento FROM hermanos WHERE estado = 'activo' AND nacimiento IS NOT NULL AND nacimiento <> ''"),
        fn($x) => substr($x['nacimiento'], 5, 2) === $mes);
    usort($cumple, fn($a, $b) => strcmp(substr($a['nacimiento'], 8, 2), substr($b['nacimiento'], 8, 2)));
    $h .= '<div class="two-col"><section class="card panel"><div class="panel-head"><h3>Aniversários de ' . MESES[(int) $mes] . '</h3></div><ul class="feed">';
    foreach ($cumple as $c) {
        $d = date('Y') . substr($c['nacimiento'], 4);
        $hoy = substr($c['nacimiento'], 5) === date('m-d');
        $h .= '<li' . ($hoy ? ' class="today"' : '') . '>' . icon('cake') . '<div><strong>' . e(nombre_h($c)) . ($hoy ? '<span class="tag">Hoje!</span>' : '') . '</strong><span>'
            . e(date('d/m', strtotime($d))) . ' · ' . edad($c['nacimiento'], $d) . ' anos</span></div></li>';
    }
    if (!$cumple) $h .= '<li class="empty-row">Não há aniversários este mês.</li>';
    $h .= '</ul></section>';

    $h .= '<section class="card panel"><div class="panel-head"><h3>Próximos eventos</h3>' . (can('logia/calendario') ? '<a href="' . e(url('logia/calendario')) . '">Ver calendário</a>' : '') . '</div><ul class="feed">';
    $ev = rows('SELECT fecha, hora, titulo FROM eventos WHERE fecha >= ? AND grado_min <= ? ORDER BY fecha LIMIT 5', [today(), user_grado()]);
    foreach ($ev as $x) {
        $t = strtotime($x['fecha']);
        $h .= '<li><div class="date-chip"><b>' . date('d', $t) . '</b><small>' . e(mb_substr(MESES[(int) date('m', $t)], 0, 3)) . '</small></div><div><strong>' . e($x['titulo']) . '</strong><span>'
            . e(fdate($x['fecha'])) . ($x['hora'] ? ' · ' . e($x['hora']) . ' h' : '') . '</span></div></li>';
    }
    if (!$ev) $h .= '<li class="empty-row">Sem eventos próximos.</li>';
    $h .= '</ul></section></div>';
    page('Início', $h);
}

/* ================= LOGIA ================= */
// Campos y secciones de la Información de la Logia (vista y edición).
function logia_info_def() {
    $dom = domicilio_fields();
    $dom['pais']['label'] = 'País';
    $dom['provincia'] += ['combo' => 1];
    return [
        'sections' => [['Dados principais', ['tratamiento', 'tipo', 'nombre', 'numero', 'dias_tenida', 'telefono']],
            ['Contato', ['email_secretaria', 'email_tesoreria', 'email_hospitalia']],
            ['Localização', ['pais', 'provincia', 'partido', 'localidad', 'calle', 'depto', 'piso', 'cp']],
            ['Observações', ['descripcion']]],
        'fields' => [
            'tratamiento' => f('Tratamento', 'select', ['req' => 1, 'options' => array_combine($t = ['Resp.·. Loja', 'Aug.·. e Resp.·. Loja', 'Loja'], $t), 'default' => 'Resp.·. Loja']),
            'tipo' => f('Tipo', 'select', ['req' => 1, 'options' => array_combine($t = ['Simbólica', 'De Perfeição', 'Capitular', 'Filosófica'], $t), 'default' => 'Simbólica']),
            'nombre' => f('Nome', 'text', ['req' => 1]), 'numero' => f('Número', 'text', ['req' => 1]),
            'dias_tenida' => f('Dias de Trabalho', 'text', ['placeholder' => 'Ex.: 1º e 3º sábados']), 'telefono' => f('Telefone', 'text'),
            'email_secretaria' => f('E-mail da Secretaria', 'email'), 'email_tesoreria' => f('E-mail da Tesouraria', 'email'), 'email_hospitalia' => f('E-mail da Hospitalaria', 'email'),
            ] + $dom + ['descripcion' => f('Observações', 'textarea', ['max' => 5000])],
    ];
}
function p_logia_informacion($editar = false) {
    require_perm('logia/informacion');
    // Enlaces anteriores (?editar=1): la edición tiene su propia ruta.
    if (!$editar && get('editar')) redirect('logia/informacion/editar');
    $l = row('SELECT * FROM logia WHERE id = 1') ?: [];
    $canEdit = can('logia/informacion', 'editar');
    $def = logia_info_def();
    $save = function (array $data) use ($l) { if ($l) update('logia', $data, 1); else insert('logia', ['id' => 1] + $data); };

    // Logo del Taller: se cambia o se quita desde la vista.
    if ($canEdit && is_post() && in_array(post('accion'), ['logo', 'quitar_logo'], true)) {
        csrf_check();
        $old = $l['logo'] ?? '';
        if (post('accion') === 'quitar_logo') { $save(['logo' => null]); audit('editar', 'logia', 1, 'removeu o logo'); flash('Logo removido.'); }
        else {
            try {
                $pf = privado_guardar('logo', 'archivos', ['png', 'jpg', 'jpeg', 'webp'], 5, null, 'Logia');
                if (!$pf) throw new RuntimeException('Escolha uma imagem.');
                $dim = @getimagesize(privado_path('archivos', $pf[0]));
                if (!$dim || $dim[0] < 200 || $dim[1] < 200) { privado_borrar('archivos', $pf[0]); throw new RuntimeException('O logo deve medir pelo menos 200×200 pixels.'); }
                $save(['logo' => 'p:' . $pf[0]]); audit('editar', 'logia', 1, 'alterou o logo'); flash('Logo atualizado.');
            } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); $old = ''; }
        }
        if ($old && archivo_privado($old)) privado_borrar('archivos', archivo_nombre($old));
        elseif ($old && basename($old) === $old) @unlink(cfg('upload_dir') . '/' . $old);
        redirect('logia/informacion');
    }

    if ($canEdit && $editar) {
        $rec = []; foreach ($def['fields'] as $k => $fd) $rec[$k] = $l[$k] ?? ($fd['default'] ?? '');
        $errors = [];
        if (is_post()) {
            csrf_check();
            $data = [];
            foreach ($def['fields'] as $k => $fd) {
                $v = post($k);
                if (!empty($fd['req']) && $v === '') $errors[] = "Preencha «{$fd['label']}».";
                if ($fd['type'] === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $errors[] = "«{$fd['label']}» não é um e-mail válido.";
                if (!empty($fd['max']) && mb_strlen($v) > $fd['max']) $errors[] = "«{$fd['label']}» excede {$fd['max']} caracteres.";
                $data[$k] = $v;
            }
            if (!$errors) {
                $data['email'] = $data['email_secretaria'];
                $data['direccion'] = direccion_txt($data);
                $cambios = []; foreach ($def['fields'] as $k => $fd) if ((string) ($l[$k] ?? '') !== (string) ($data[$k] ?? '')) $cambios[] = $fd['label'];
                $save($data); audit('editar', 'logia', 1, $cambios ? 'Informações da Loja: ' . implode(', ', $cambios) : 'Informações da Loja (sem alterações)'); draft_clear(draft_key()); flash('Informações atualizadas.'); redirect('logia/informacion');
            }
            $rec = array_merge($rec, $data);
        }
        $h = '<div class="form-wrap">' . ($errors ? '<div class="flash err">' . implode('<br>', array_map('e', $errors)) . '</div>' : '')
            . '<form class="form" method="post" data-lock ' . draft_attrs(is_post() ? null : draft_get(draft_key())) . '>' . csrf_field();
        foreach ($def['sections'] as [$t, $keys]) $h .= form_section($t, form_fields_html($def['fields'], $keys, $rec));
        $h .= '<div class="form-actions"><a class="btn ghost" href="' . e(url('logia/informacion')) . '" data-guard-back>Voltar</a><button class="btn">' . icon('save') . 'Salvar alterações</button></div></form></div>';
        render('page', ['title' => 'Editar informações', 'html' => $h, 'actions' => '', 'crumb_trail' => [['logia/informacion', 'Informações']]]);
        return;
    }

    // Vista
    $val = fn($k) => trim((string) ($l[$k] ?? ''));
    $item = fn($lab, $html) => $html === '' ? '' : '<div class="info-item"><div class="info-lbl">' . e($lab) . '</div><div class="info-val">' . $html . '</div></div>';
    $logo = $val('logo');
    $body = '<div class="logo-box">' . ($logo ? '<img class="logia-logo" src="' . e(logo_url($logo)) . '" alt="Logo da Oficina">' : '<div class="logia-logo empty">' . icon('logia') . '</div>');
    if ($canEdit) {
        $body .= '<div class="logo-acts"><form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="accion" value="logo">'
            . '<label class="btn ghost sm">' . ($logo ? 'Alterar logo' : 'Enviar logo') . '<input type="file" class="vh" name="logo" accept=".png,.jpg,.jpeg,.webp" data-autosubmit-file></label></form>'
            . ($logo ? '<form method="post" data-confirm="Remover o logo da Oficina?">' . csrf_field() . '<input type="hidden" name="accion" value="quitar_logo"><button class="btn ghost sm danger-text">Remover logo</button></form>' : '')
            . '</div><small class="help">PNG, JPG/JPEG ou WebP · mínimo 200×200 · máx. 5 MB</small>';
    }
    $h = '<div class="form-wrap info-wrap">' . form_section('Logo da Oficina', $body . '</div>', '', '', false);

    $opt = fn($k) => e($val($k));
    $h .= form_section('Dados principais', '<div class="info-grid">' . $item('Tratamento', $opt('tratamiento')) . $item('Tipo', $opt('tipo')) . $item('Nome', $opt('nombre'))
        . $item('Número', $opt('numero')) . $item('Dias de Trabalho', $opt('dias_tenida')) . $item('Telefone', $opt('telefono')) . '</div>', '', '', false);

    $mail = fn($k) => $val($k) === '' ? '' : '<a class="ul" href="mailto:' . e($val($k)) . '">' . e($val($k)) . '</a>';
    $c = $item('E-mail Secretaria', $mail('email_secretaria')) . $item('E-mail Tesouraria', $mail('email_tesoreria')) . $item('E-mail Hospitalaria', $mail('email_hospitalia'));
    if ($c !== '') $h .= form_section('Contato', '<div class="info-grid">' . $c . '</div>', '', '', false);

    $calle = trim($val('calle') . ($val('piso') !== '' ? ' andar ' . $val('piso') : '') . ($val('depto') !== '' ? ' ap. ' . $val('depto') : ''));
    $loc = $val('localidad') . ($val('cp') !== '' ? ($val('localidad') !== '' ? ' ' : '') . '(CEP ' . $val('cp') . ')' : '');
    $u = $item('País', $opt('pais')) . $item('Província / estado', $opt('provincia')) . $item('Departamento / município / comuna', $opt('partido'))
        . $item('Localidade / cidade', e($loc)) . $item('Endereço', e($calle));
    if ($calle !== '') {
        $q = implode(', ', array_filter([$val('calle'), $val('localidad'), $val('provincia'), $val('pais')]));
        $u .= '<div class="info-item full"><a class="btn ghost sm" href="https://www.google.com/maps/search/?api=1&amp;query=' . e(rawurlencode($q)) . '" target="_blank" rel="noopener">' . icon('pin') . 'Ver en Google Maps</a></div>';
    }
    if ($u !== '') $h .= form_section('Localização', '<div class="info-grid">' . $u . '</div>', '', '', false);
    if ($val('descripcion') !== '') $h .= form_section('Observações', '<div class="info-text">' . e($val('descripcion')) . '</div>', '', '', false);
    $h .= '</div>';
    page('Informações', $h, $canEdit ? '<a class="btn" href="' . e(url('logia/informacion/editar')) . '">' . icon('edit') . 'Editar informações</a>' : '');
}

function p_logia_calendario() {
    require_perm('logia/calendario');
    $ym = preg_match('/^\d{4}-\d{2}$/', get('m')) ? get('m') : date('Y-m');
    $vista = get('v') === 'lista' ? 'lista' : 'mes';
    $first = strtotime("$ym-01"); $last = strtotime(date('Y-m-t', $first));
    // La grilla arranca el lunes anterior al 1° y termina el domingo posterior al último día
    $gStart = strtotime('-' . ((int) date('N', $first) - 1) . ' days', $first);
    $gEnd = strtotime('+' . (7 - (int) date('N', $last)) . ' days', $last);
    [$from, $to] = $vista === 'mes' ? [date('Y-m-d', $gStart), date('Y-m-d', $gEnd)] : [date('Y-m-d', $first), date('Y-m-d', $last)];
    $g = user_grado(); $editEv = can('logia/calendario', 'editar');

    $fuentes = ['g1' => 'Aprendiz', 'g2' => 'Companheiro', 'g3' => 'Mestre', 'cumple' => 'Aniversários', 'inic' => 'Iniciação', 'oe' => 'Oriente Eterno', 'efem' => 'Efemérides'];
    $items = []; // fecha => [[hora, título, fuente, href]]
    $add = function ($d, $time, $title, $src, $href = '') use (&$items) { $items[$d][] = [$time, $title, $src, $href]; };

    // Eventos (pueden durar varios días) y tenidas: color según grado
    foreach (rows("SELECT * FROM eventos WHERE grado_min <= ? AND fecha <= ? AND (COALESCE(NULLIF(substr(fin,1,10), ''), fecha) >= ?)", [$g, $to, $from]) as $ev) {
        $d0 = max($ev['fecha'], $from); $d1 = min(substr((string) $ev['fin'], 0, 10) ?: $ev['fecha'], $to);
        for ($d = strtotime($d0); $d <= strtotime($d1); $d = strtotime('+1 day', $d)) {
            $ds = date('Y-m-d', $d);
            $add($ds, $ds === $ev['fecha'] ? ($ev['hora'] ?: null) : null, $ev['titulo'], 'g' . max(1, min(3, (int) $ev['grado_min'])), "logia/calendario/{$ev['id']}");
        }
    }
    foreach (rows('SELECT id, fecha, hora, tipo, grado, estado FROM tenidas WHERE grado <= ? AND fecha BETWEEN ? AND ?', [$g, $from, $to]) as $t)
        $add($t['fecha'], $t['hora'] ?: null, 'Sessão ' . $t['tipo'] . ' de ' . grado($t['grado']) . ($t['estado'] === 'suspendida' ? ' (suspensa)' : ''), 'g' . (int) $t['grado'],
            can('tenidas/convocatorias') ? 'tenidas/asistencia?id=' . $t['id'] : '');

    // Fechas que se repiten cada año: se indexan por mes-día
    $anual = [];
    $hn = fn($x) => 'H∴ ' . mb_strtoupper($x['apellido']) . ', ' . $x['nombres'];
    foreach (rows("SELECT id, apellido, nombres, nacimiento, fecha_iniciacion FROM hermanos WHERE estado = 'activo'") as $x) {
        if ($x['nacimiento']) $anual[substr($x['nacimiento'], 5, 5)][] = [(int) substr($x['nacimiento'], 0, 4), 'Aniversário ' . $hn($x), 'cumple', hoja_url($x['id'])];
        if ($x['fecha_iniciacion']) $anual[substr($x['fecha_iniciacion'], 5, 5)][] = [(int) substr($x['fecha_iniciacion'], 0, 4), 'Aniversário de Iniciação ' . $hn($x), 'inic', hoja_url($x['id'])];
    }
    foreach (rows("SELECT h.id, h.apellido, h.nombres, MAX(a.fecha) fecha FROM hermanos h JOIN actividad a ON a.hermano_id = h.id AND a.estado = 'fallecido' WHERE h.estado = 'fallecido' GROUP BY h.id, h.apellido, h.nombres") as $x)
        if ($x['fecha']) $anual[substr($x['fecha'], 5, 5)][] = [(int) substr($x['fecha'], 0, 4), 'Aniversário da Passagem ao O∴ E∴ ' . $hn($x), 'oe', hoja_url($x['id'])];
    foreach (rows('SELECT id, fecha, descripcion FROM hechos WHERE recordatorio = 1') as $x) {
        $txt = trim(preg_split('/\R/', (string) $x['descripcion'])[0]);
        if ($x['fecha']) $anual[substr($x['fecha'], 5, 5)][] = [(int) substr($x['fecha'], 0, 4), mb_strlen($txt) > 70 ? mb_substr($txt, 0, 70) . '…' : $txt, 'efem', can('logia/hechos-relevantes') ? 'logia/hechos-relevantes?f_recordatorio=1' : ''];
    }
    for ($d = strtotime($from); $d <= strtotime($to); $d = strtotime('+1 day', $d))
        foreach ($anual[date('m-d', $d)] ?? [] as [$y0, $title, $src, $href]) {
            $n = (int) date('Y', $d) - $y0;
            if ($n < 0 || ($n === 0 && $src !== 'cumple')) continue;
            $add(date('Y-m-d', $d), null, $title . ($src === 'cumple' ? '' : " ($n " . ($n === 1 ? 'ano' : 'anos') . ')'), $src, $href);
        }
    foreach ($items as &$list) usort($list, fn($a, $b) => [$a[0] === null ? 0 : 1, (string) $a[0], $a[1]] <=> [$b[0] === null ? 0 : 1, (string) $b[0], $b[1]]);
    unset($list);

    $nav = fn($m, $v = null) => '?' . http_build_query(['m' => $m, 'v' => ($v ?? $vista) === 'lista' ? 'lista' : null]);
    $prev = date('Y-m', strtotime('-1 month', $first)); $next = date('Y-m', strtotime('+1 month', $first));
    $evItem = fn($it, $cls) => ($it[3] ? '<a class="' . $cls . ' src-' . $it[2] . '" data-src="' . $it[2] . '" href="' . e(url($it[3])) . '"' : '<div class="' . $cls . ' src-' . $it[2] . '" data-src="' . $it[2] . '"')
        . ' title="' . e(($it[0] ? $it[0] . ' · ' : '') . $it[1]) . '">' . ($it[0] ? '<b>' . e($it[0]) . '</b> ' : '') . e($it[1]) . ($it[3] ? '</a>' : '</div>');

    $legend = ''; $fItems = '';
    foreach ($fuentes as $k => $l) {
        $legend .= '<button type="button" class="src-chip src-' . $k . '" data-toggle-src="' . $k . '">' . e($l) . '</button>';
        $fItems .= '<label class="src-opt"><input type="checkbox" data-src-check="' . $k . '" checked><span class="dot src-' . $k . '"></span>' . e($l) . '</label>';
    }
    $h = '<div class="cal-top"><div class="cal-legend">' . $legend . '</div><div class="spacer"></div>'
        . ($editEv ? '<a class="btn" href="' . e(url('logia/calendario/nuevo')) . '">' . icon('plus') . 'Adicionar evento</a><a class="icon-btn bordered" href="' . e(url('logia/eventos')) . '" title="Administrar eventos">' . icon('list') . '</a>' : '')
        . '<details class="dd right"><summary class="btn ghost">' . icon('filter') . 'Fontes · <span data-src-count>' . count($fuentes) . ' de ' . count($fuentes) . '</span></summary><div class="dd-menu">'
        . '<div class="dd-label">Mostrar no calendário</div>' . $fItems . '<div class="src-actions"><button type="button" data-src-all>Todas</button><button type="button" data-src-none>Nenhuma</button></div></div></details></div>'
        . '<p class="muted cal-sub" data-src-label>Todas as fontes</p>';
    $h .= '<div class="cal-nav"><div class="seg"><a class="icon-btn bordered" href="' . e($nav($prev)) . '" title="Mês anterior">' . icon('chevron-l') . '</a><a class="icon-btn bordered" href="' . e($nav($next)) . '" title="Próximo mês">' . icon('chevron') . '</a></div>'
        . '<a class="btn ghost" href="' . e($nav(date('Y-m'))) . '">Hoje</a>'
        . '<h2 class="cal-title">' . MESES[(int) date('n', $first)] . ' de ' . date('Y', $first) . '</h2>'
        . '<div class="seg-tabs"><a class="' . ($vista === 'mes' ? 'on' : '') . '" href="' . e($nav($ym, 'mes')) . '">Mês</a><a class="' . ($vista === 'lista' ? 'on' : '') . '" href="' . e($nav($ym, 'lista')) . '">Lista</a></div></div>';

    $dias = ['segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado', 'domingo'];
    if ($vista === 'mes') {
        $h .= '<div class="month"><div class="month-head">';
        foreach (['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'] as $d) $h .= '<div>' . $d . '</div>';
        $h .= '</div><div class="month-grid">';
        for ($d = $gStart; $d <= $gEnd; $d = strtotime('+1 day', $d)) {
            $ds = date('Y-m-d', $d);
            $cls = (date('Y-m', $d) !== $ym ? ' out' : '') . ($ds === today() ? ' today' : '');
            $h .= '<div class="mday' . $cls . '"><span class="mnum">' . (int) date('j', $d) . '</span>';
            foreach ($items[$ds] ?? [] as $it) $h .= $evItem($it, 'mev');
            $h .= '</div>';
        }
        $h .= '</div></div>';
    } else {
        $h .= '<div class="agenda">';
        $any = false;
        for ($d = $first; $d <= $last; $d = strtotime('+1 day', $d)) {
            $ds = date('Y-m-d', $d);
            if (empty($items[$ds])) continue;
            $any = true;
            $h .= '<section class="ag-day' . ($ds === today() ? ' today' : '') . '"><header><b>' . (int) date('j', $d) . ' de ' . mb_strtolower(MESES[(int) date('n', $d)]) . ' de ' . date('Y', $d) . '</b><span>' . $dias[(int) date('N', $d) - 1] . '</span></header>';
            foreach ($items[$ds] as $it)
                $h .= ($it[3] ? '<a' : '<div') . ' class="ag-row" data-src="' . $it[2] . '"' . ($it[3] ? ' href="' . e(url($it[3])) . '"' : '') . '><span class="ag-time">' . e($it[0] ?: 'O dia todo') . '</span><span class="dot src-' . $it[2] . '"></span><span>' . e($it[1]) . '</span>' . ($it[3] ? '</a>' : '</div>');
            $h .= '</section>';
        }
        if (!$any) $h .= '<p class="empty">Não há atividades em ' . mb_strtolower(MESES[(int) date('n', $first)]) . '.</p>';
        $h .= '<p class="empty" data-src-empty hidden>Não há atividades para as fontes escolhidas.</p></div>';
    }
    page('Calendário', $h);
}

// Balance anual de la Logia: lo trabajado en el período (tenidas, asistencia, Secretaría, Hospitalía y Tesorería).
function balance_periodos() {
    $ps = [];
    foreach (catalogo('anio') as $r) if ($r['desde'] && $r['hasta']) $ps[(string) $r['id']] = ['nombre' => $r['nombre'], 'desde' => $r['desde'], 'hasta' => $r['hasta']];
    if (!$ps) {
        $ys = array_column(rows("SELECT DISTINCT substr(fecha,1,4) y FROM tenidas WHERE fecha IS NOT NULL AND fecha <> '' UNION SELECT DISTINCT substr(fecha,1,4) FROM movimientos WHERE fecha IS NOT NULL AND fecha <> ''"), 'y');
        $ys[] = date('Y'); $ys = array_unique($ys); rsort($ys);
        foreach ($ys as $y) $ps[$y] = ['nombre' => $y, 'desde' => "$y-01-01", 'hasta' => "$y-12-31"];
    }
    uasort($ps, fn($a, $b) => strcmp($b['desde'], $a['desde']));
    return $ps;
}
// Secciones del balance de un período, con datos para pantalla y para PDF.
// Cada sección: ['t' => título, 'stats' => [[etiqueta, valor]], 'head' => [...], 'rows' => [[celda, …]], 'empty' => texto, 'align' => [i => 'R']].
// Una celda (o un valor de indicador) es un texto, o [html, texto] cuando en pantalla lleva formato.
function balance_data($d, $hh) {
    $rng = [$d, $hh];
    $pct = fn($a, $b) => $b ? number_format($a * 100 / $b, 2, ',', '.') . '%' : '—';
    $nom = fn($r) => nombre_h($r);
    $g = fn($n) => [grado_badge($n), grado($n)];
    $secs = [];
    $add = function ($t, $head, $rows, $empty = 'Sem registros no período.', $stats = [], $align = []) use (&$secs) { $secs[] = compact('t', 'head', 'rows', 'empty', 'stats', 'align'); };

    // Tenidas realizadas
    $ts = rows("SELECT t.*, (SELECT COUNT(*) FROM asistencias a WHERE a.tenida_id = t.id AND a.presente = 1) n FROM tenidas t WHERE t.estado = 'realizada' AND t.fecha BETWEEN ? AND ? ORDER BY t.fecha, t.id", $rng);
    $porG = [1 => 0, 2 => 0, 3 => 0]; foreach ($ts as $t) $porG[(int) $t['grado']] = ($porG[(int) $t['grado']] ?? 0) + 1;
    $prog = (int) val("SELECT COUNT(DISTINCT fecha) FROM tenidas WHERE fecha BETWEEN ? AND ?", $rng);
    $trab = count(array_unique(array_column($ts, 'fecha')));
    $add('Sessões realizadas', ['Data', 'Grau', 'Tipo', 'Presentes'], array_map(function ($t) use ($g) {
        $as = (int) $t['n'] . ' IIr.·. do Quadro' . ((int) $t['visitantes'] ? ' + ' . (int) $t['visitantes'] . ' visitantes' : '');
        return [fdate($t['fecha']), $g($t['grado']), (string) $t['tipo'], ['<span class="r">' . e($as) . '</span>', $as]];
    }, $ts), 'Sem registros no período.', [['Aprendiz', $porG[1]], ['Companheiro', $porG[2]], ['Mestre', $porG[3]], ['Total', count($ts)],
        ['Dias programados', $prog], ['Dias trabalhados', $trab], ['% de sessões realizadas', $pct($trab, $prog)]], [3 => 'R']);

    // Asistencia de Hermanos: tenidas de su grado o inferior a las que asistió.
    $tsG = [1 => 0, 2 => 0, 3 => 0]; foreach ($ts as $t) for ($gg = (int) $t['grado']; $gg <= 3; $gg++) $tsG[$gg]++;
    $pres = []; foreach (rows("SELECT a.hermano_id, COUNT(*) n FROM asistencias a JOIN tenidas t ON t.id = a.tenida_id WHERE a.presente = 1 AND t.estado = 'realizada' AND t.fecha BETWEEN ? AND ? GROUP BY a.hermano_id", $rng) as $r) $pres[$r['hermano_id']] = (int) $r['n'];
    $body = [];
    foreach (rows("SELECT id, apellido, nombres, grado FROM hermanos WHERE estado = 'activo' ORDER BY apellido, nombres") as $hm) {
        $n = $pres[$hm['id']] ?? 0; $tot = $tsG[(int) $hm['grado']] ?? 0; $p = $pct($n, $tot);
        $body[] = [$nom($hm), $g($hm['grado']), "$n de $tot", ['<span class="r">' . e($p) . '</span>', $p]];
    }
    $add('Presença dos Irmãos', ['Irmão', 'Grau', 'Presenças', '% de presença'], $body, 'Não há Irmãos ativos.', [], [3 => 'R']);

    $add('Pranchas apresentadas', ['Data', 'Grau', 'Título', 'Autor'], array_map(fn($r) => [fdate($r['fecha']), $g($r['grado_min']), (string) $r['titulo'], $r['autor_id'] ? hermano_nombre($r['autor_id']) : (string) $r['autor']],
        rows("SELECT * FROM documentos WHERE categoria = 'plancha' AND fecha BETWEEN ? AND ?" . (is_admin() ? '' : ' AND grado_min <= ' . user_grado()) . ' ORDER BY fecha', $rng)));
    $add('Propostas de Admissão', ['Data', 'Candidato', 'Padrinho', 'Situação'], array_map(fn($r) => [fdate($r['fecha_solicitud']), $nom($r), $r['padrino_id'] ? hermano_nombre($r['padrino_id']) : '', [estado_badge('sit_admision', $r['estado']), (string) $r['estado']]],
        rows('SELECT * FROM admisiones WHERE fecha_solicitud BETWEEN ? AND ? ORDER BY fecha_solicitud', $rng)));
    $add('Pedidos de Filiação', ['Data', 'Irmão', 'Loja de origem', 'Situação'], array_map(fn($r) => [fdate($r['fecha']), $nom($r), (string) $r['logia_origen'], [estado_badge('sit_afiliacion', $r['estado']), (string) $r['estado']]],
        rows('SELECT * FROM afiliaciones WHERE fecha BETWEEN ? AND ? ORDER BY fecha', $rng)));
    $add('Escrutínios de Admissão', ['Data', 'Candidato', 'Escrutínio', 'Resultado'], array_map(fn($r) => [fdate($r['fecha']), $nom($r), $r['numero'] ? 'Nº ' . $r['numero'] : '', (string) $r['resultado']],
        rows('SELECT v.*, a.apellido, a.nombres FROM admision_votaciones v JOIN admisiones a ON a.id = v.admision_id WHERE v.fecha BETWEEN ? AND ? ORDER BY v.fecha', $rng)));
    $tipos = ['iniciacion' => 'Iniciação', 'aumento' => 'Elevação', 'exaltacion' => 'Exaltação', 'afiliacion' => 'Filiação', 'regularizacion' => 'Regularização'];
    $inc = fn($in) => rows("SELECT i.*, h.apellido, h.nombres FROM incorporaciones i JOIN hermanos h ON h.id = i.hermano_id WHERE i.tipo IN ($in) AND i.fecha BETWEEN ? AND ? ORDER BY i.fecha", $rng);
    $cer = $inc("'iniciacion','aumento','exaltacion'"); $cnt = array_count_values(array_column($cer, 'tipo'));
    $incRow = fn($r) => [fdate($r['fecha']), $tipos[$r['tipo']] ?? (string) $r['tipo'], $nom($r), (string) $r['acta']];
    $add('Cerimônias de Grau', ['Data', 'Cerimônia', 'Irmão', 'Ata'], array_map($incRow, $cer), 'Sem registros no período.',
        [['Iniciações', $cnt['iniciacion'] ?? 0], ['Elevações', $cnt['aumento'] ?? 0], ['Exaltações', $cnt['exaltacion'] ?? 0], ['Total', count($cer)]]);
    $add('Filiações / Regularizações efetuadas', ['Data', 'Tipo', 'Irmão', 'Ata'], array_map($incRow, $inc("'afiliacion','regularizacion'")));
    $est = estados_hermano();
    $act = rows("SELECT a.*, h.apellido, h.nombres FROM actividad a JOIN hermanos h ON h.id = a.hermano_id WHERE a.fecha BETWEEN ? AND ? ORDER BY a.fecha", $rng);
    $add('Atividade dos Irmãos', ['Data', 'Irmão', 'Situação', 'Observações'], array_map(fn($r) => [fdate($r['fecha']), $nom($r), $est[$r['estado']] ?? (string) $r['estado'], (string) $r['motivo']],
        array_values(array_filter($act, fn($r) => $r['estado'] !== 'fallecido'))));
    $add('Nomeações de Membros Especiais', ['Data', 'Irmão', 'Categoria'], array_map(fn($r) => [fdate($r['desde']), $nom($r), (string) $r['categoria']],
        rows('SELECT m.*, h.apellido, h.nombres FROM miembros_especiales m JOIN hermanos h ON h.id = m.hermano_id WHERE m.desde BETWEEN ? AND ? ORDER BY m.desde', $rng)));
    $add('Oriente Eterno', ['Data', 'Irmão', 'Observações'], array_map(fn($r) => [fdate($r['fecha']), $nom($r), (string) $r['motivo']], array_values(array_filter($act, fn($r) => $r['estado'] === 'fallecido'))),
        'Nenhum Irmão passou ao Oriente Eterno no período.');

    // Cuentas: saldo inicial, ingresos, egresos y saldo final del período.
    $cuenta = function ($cta) use ($d, $hh) {
        $ini = (float) val("SELECT COALESCE(SUM(CASE WHEN tipo='ingreso' THEN monto ELSE -monto END),0) FROM movimientos WHERE cuenta = ? AND fecha < ?", [$cta, $d]);
        $ing = (float) val("SELECT COALESCE(SUM(monto),0) FROM movimientos WHERE cuenta = ? AND tipo = 'ingreso' AND fecha BETWEEN ? AND ?", [$cta, $d, $hh]);
        $egr = (float) val("SELECT COALESCE(SUM(monto),0) FROM movimientos WHERE cuenta = ? AND tipo = 'egreso' AND fecha BETWEEN ? AND ?", [$cta, $d, $hh]);
        return [['Saldo inicial', money($ini)], ['Receitas', ['<span class="pos">' . money($ing) . '</span>', money($ing)]], ['Despesas', ['<span class="neg">' . money($egr) . '</span>', money($egr)]], ['Saldo final', money($ini + $ing - $egr)]];
    };
    $add('Tronco de Beneficência', ['Data', 'Descrição', 'Receita', 'Despesa'], array_map(fn($r) => [fdate($r['fecha']), (string) $r['concepto'], $r['tipo'] === 'ingreso' ? money($r['monto']) : '', $r['tipo'] === 'egreso' ? money($r['monto']) : ''],
        rows("SELECT * FROM movimientos WHERE cuenta = 'beneficencia' AND fecha BETWEEN ? AND ? ORDER BY fecha, id", $rng)), 'Sem registros no período.', $cuenta('beneficencia'), [2 => 'R', 3 => 'R']);
    $add('Ações da Hospitalaria', ['Data', 'Descrição', 'Irmão', 'Valor'], array_map(function ($r) {
        $t = trim((string) ($r['descripcion'] ?: $r['titulo'])); return [fdate($r['fecha']), mb_strlen($t) > 120 ? mb_substr($t, 0, 120) . '…' : $t, $r['hermano_id'] ? hermano_nombre($r['hermano_id']) : '', $r['monto'] ? money($r['monto']) : ''];
    }, rows('SELECT * FROM acciones_filantropicas WHERE fecha BETWEEN ? AND ? ORDER BY fecha', $rng)), 'Sem registros no período.', [], [3 => 'R']);
    $add('Tesouraria', ['Categoria', 'Receitas', 'Despesas', 'Resultado'], array_map(fn($r) => [$r['c'] ?: 'Sem categoria', money($r['i']), money($r['e']), money($r['i'] - $r['e'])],
        rows("SELECT COALESCE(categoria, '') c, SUM(CASE WHEN tipo='ingreso' THEN monto ELSE 0 END) i, SUM(CASE WHEN tipo='egreso' THEN monto ELSE 0 END) e FROM movimientos WHERE cuenta = 'tesoro' AND fecha BETWEEN ? AND ? GROUP BY COALESCE(categoria, '') ORDER BY c", $rng)),
        'Sem registros no período.', $cuenta('tesoro'), [1 => 'R', 2 => 'R', 3 => 'R']);
    return $secs;
}
function p_logia_balance() {
    require_perm('logia/balance-anual');
    $ps = balance_periodos();
    $sel = get('p');
    if (!isset($ps[$sel])) { $sel = (string) array_key_first($ps); foreach ($ps as $k => $x) if ($x['desde'] <= today() && today() <= $x['hasta']) { $sel = (string) $k; break; } }
    ['desde' => $d, 'hasta' => $hh] = $ps[$sel];
    $cell = fn($c) => is_array($c) ? $c[0] : e($c);
    $stat = fn($l, $v) => '<div class="info-item"><div class="info-lbl">' . e($l) . '</div><div class="info-val">' . $cell($v) . '</div></div>';
    // Armado: selector de período, secciones e índice lateral.
    $opts = ''; foreach ($ps as $k => $x) $opts .= '<option value="' . e($k) . '"' . ((string) $k === $sel ? ' selected' : '') . '>' . e($x['nombre'] . ' (' . fdate($x['desde']) . ' a ' . fdate($x['hasta']) . ')') . '</option>';
    $h = '<div class="bal-top"><form method="get"><label class="lbl" for="bal-p">Ano</label><select id="bal-p" name="p" data-envio-auto>' . $opts . '</select></form>'
        . '<a class="btn ghost" href="' . e(url('logia/balance-anual/pdf?anio=' . urlencode($sel))) . '">' . icon('download') . 'Baixar PDF</a>'
        . (can('logia/balance-oficial') ? ' <a class="btn ghost" href="' . e(url('logia/balance-anual/pdf?oficial=1&anio=' . urlencode($sel))) . '" title="Com as assinaturas digitalizadas do Venerável Mestre e do Secretário">' . icon('edit') . 'PDF oficial com assinaturas</a>' : '') . '</div>'
        . '<p class="muted bal-period">Período ' . e(fdate($d)) . ' a ' . e(fdate($hh)) . '</p><div class="form-wrap with-toc bal"><div class="form-main">';
    $toc = '';
    foreach (balance_data($d, $hh) as $s) {
        $body = ($s['stats'] ? '<div class="bal-stats">' . implode('', array_map(fn($st) => $stat($st[0], $st[1]), $s['stats'])) . '</div>' : '')
            . table_html($s['head'], array_map(fn($r) => array_map($cell, $r), $s['rows']), $s['empty']);
        $sid = 'b-' . slugify($s['t']); $h .= form_section($s['t'], $body, '', $sid, false); $toc .= '<a href="#' . e($sid) . '">' . e($s['t']) . '</a>';
    }
    $h .= '</div><nav class="toc" aria-label="Neste balanço"><div class="toc-title">Neste balanço</div>' . $toc . '</nav></div>';
    page('Balanço Anual', $h);
}

/* ================= HERMANOS ================= */
function p_cuadro_logico() {
    require_perm('hermanos/cuadro-logico');
    $hoy = today();
    $vig = "(a.desde IS NULL OR a.desde = '' OR a.desde <= ?) AND (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?)";

    // Cargo vigente (el de mayor jerarquía) y Ex Venerables Maestros
    $cargo = [];
    foreach (rows("SELECT a.hermano_id, c.nombre, c.orden FROM cargo_asignaciones a JOIN cargos c ON c.id = a.cargo_id WHERE $vig ORDER BY c.orden", [$hoy, $hoy]) as $r)
        $cargo[$r['hermano_id']] ??= [$r['nombre'], (int) $r['orden']];
    $exVM = array_flip(array_column(rows("SELECT DISTINCT a.hermano_id FROM cargo_asignaciones a JOIN cargos c ON c.id = a.cargo_id
        WHERE c.nombre = 'Venerável Mestre' AND a.hasta IS NOT NULL AND a.hasta <> '' AND a.hasta < ?", [$hoy]), 'hermano_id'));
    $honor = []; foreach (rows('SELECT hermano_id, categoria FROM miembros_especiales') as $r) $honor[$r['hermano_id']][] = $r['categoria'];
    $usuario = array_column(rows('SELECT id, hermano_id FROM usuarios WHERE activo = 1 AND hermano_id IS NOT NULL'), 'id', 'hermano_id');

    // Filtros: ?honorarios=1, ?inactivos=1, ?grado=1|2|3
    $verHon = get('honorarios') === '1'; $verIna = get('inactivos') === '1'; $fg = (int) get('grado');
    $all = rows('SELECT * FROM hermanos');
    $esHon = fn($x) => !empty($honor[$x['id']]);
    $hs = array_values(array_filter($all, fn($x) => ($verIna || $x['estado'] === 'activo') && ($verHon || !$esHon($x)) && (!$fg || (int) $x['grado'] === $fg)));
    usort($hs, fn($a, $b) => [$cargo[$a['id']][1] ?? 999, -$a['grado'], mb_strtolower($a['apellido'] . $a['nombres'])]
        <=> [$cargo[$b['id']][1] ?? 999, -$b['grado'], mb_strtolower($b['apellido'] . $b['nombres'])]);

    if (get('export') === 'csv') {
        audit('exportar', 'cuadro-logico');
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="cuadro-logico-' . $hoy . '.csv"');
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Matrícula', 'Grau', 'Sobrenome', 'Nomes', 'Cargo', 'Telefone', 'E-mail', 'Endereço', 'Situação'], ';', '"', '');
        foreach ($hs as $x) fputcsv($out, [$x['matricula'], grado($x['grado']), $x['apellido'], $x['nombres'], $cargo[$x['id']][0] ?? 'Sem cargo', $x['telefono'], $x['email'], $x['direccion'], estados_hermano()[$x['estado']] ?? $x['estado']], ';', '"', '');
        exit;
    }

    // Resumen para "Información"
    $act = array_filter($all, fn($x) => $x['estado'] === 'activo');
    $actNoHon = array_filter($act, fn($x) => !$esHon($x));
    $cnt = fn($arr, $g) => count(array_filter($arr, fn($x) => (int) $x['grado'] === $g));
    $info = [['Membros ativos (não honorários)', count($actNoHon)], ['Aprendizes', $cnt($actNoHon, 1)], ['Companheiros', $cnt($actNoHon, 2)], ['Mestres', $cnt($actNoHon, 3)],
        ['Membros honorários ativos', count($act) - count($actNoHon)], ['Irmãos inativos', count($all) - count($act)]];
    foreach (estados_hermano() as $k => $l) if ($k !== 'activo' && ($n = count(array_filter($all, fn($x) => $x['estado'] === $k)))) $info[] = [$l, $n];

    // Enlaces que conservan los filtros
    $qs = function ($chg) use ($verHon, $verIna, $fg) {
        $p = array_filter(array_merge(['honorarios' => $verHon ? '1' : '', 'inactivos' => $verIna ? '1' : '', 'grado' => $fg ?: ''], $chg), fn($v) => $v !== '' && $v !== null);
        return url('hermanos/cuadro-logico') . ($p ? '?' . http_build_query($p) : '');
    };
    $editar = can('hermanos/padron', 'editar');
    $gradoCls = [1 => 'g1', 2 => 'g2', 3 => 'g3'];

    $rowsH = '';
    foreach ($hs as $x) {
        $id = $x['id']; $nom = $x['apellido'] . ', ' . $x['nombres'];
        $tags = [];
        if (($cargo[$id][0] ?? '') === 'Venerável Mestre' || isset($exVM[$id])) $tags[] = 'V∴ I∴';
        if (isset($exVM[$id])) $tags[] = 'Ex V∴ M∴';
        foreach ($honor[$id] ?? [] as $hc) $tags[] = $hc;
        if ($x['estado'] !== 'activo') $tags[] = estados_hermano()[$x['estado']] ?? $x['estado'];
        $foto = $x['foto'] ? '<img class="av" src="' . e(avatar_url($x['id'], $x['foto'])) . '" alt="" loading="lazy">' : '<span class="av ph">' . icon('user') . '</span>';
        $uid = $usuario[$id] ?? null;
        $msg = $uid ? '<a class="icon-btn sm" href="' . e(url('mensajeria?para=' . $uid)) . '" title="Enviar mensagem">' . icon('message') . '</a>'
                    : '<span class="icon-btn sm off" title="Sem usuário no sistema">' . icon('user-x') . '</span>';
        $map = $x['direccion'] ? '<a class="icon-btn sm" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=' . rawurlencode($x['direccion']) . '" title="' . e($x['direccion']) . '">' . icon('pin') . '</a>'
                               : '<span class="icon-btn sm off" title="Sem endereço cadastrado">' . icon('pin') . '</span>';
        $menu = (hoja_link_ok($id) ? '<a href="' . e(url(hoja_url($id))) . '">' . icon('user') . 'Histórico maçônico</a>' : '')
            . ($editar ? '<a href="' . e(url("hermanos/padron/$id/editar")) . '">' . icon('edit') . 'Editar dados</a>' : '')
            . ($uid ? '<a href="' . e(url('mensajeria?para=' . $uid)) . '">' . icon('message') . 'Enviar mensagem</a>' : '')
            . ($x['email'] ? '<a href="mailto:' . e($x['email']) . '">' . icon('mail') . 'Enviar e-mail</a>' : '');
        $tel = preg_replace('/[^\d+]/', '', (string) $x['telefono']);
        $rowsH .= '<tr data-q="' . e(mb_strtolower(implode(' ', [$nom, $x['matricula'], $cargo[$id][0] ?? 'sem cargo', $x['email'], $x['telefono'], grado($x['grado'])]))) . '">'
            . '<td class="c-menu"><details class="dd"><summary class="icon-btn sm" title="Ações">' . icon('dots') . '</summary><div class="dd-menu">' . $menu . '</div></details></td>'
            . '<td class="num" data-v="' . e(str_pad((string) $x['matricula'], 12, '0', STR_PAD_LEFT)) . '">' . e($x['matricula'] ?: '—') . '</td>'
            . '<td data-v="' . (int) $x['grado'] . '"><span class="grado ' . $gradoCls[(int) $x['grado']] . '">' . e(grado($x['grado'])) . '</span></td>'
            . '<td data-v="' . e(mb_strtolower($nom)) . '"><div class="who-cell">' . $foto . '<div>' . (hoja_link_ok($id) ? '<a class="h-name" href="' . e(url(hoja_url($id))) . '">' . e($nom) . '</a>' : '<span class="h-name">' . e($nom) . '</span>')
                . ($tags ? '<div class="tags">' . implode('', array_map(fn($t) => '<span>' . e($t) . '</span>', $tags)) . '</div>' : '') . '</div></div></td>'
            . '<td data-v="' . sprintf('%03d', $cargo[$id][1] ?? 999) . '">' . e($cargo[$id][0] ?? 'Sem cargo') . '</td>'
            . '<td data-v="' . e($tel) . '">' . ($tel ? '<a class="ul" href="tel:' . e($tel) . '">' . e($x['telefono']) . '</a>' : '<span class="muted">—</span>') . '</td>'
            . '<td data-v="' . e(mb_strtolower((string) $x['email'])) . '">' . ($x['email'] ? '<a class="ul" href="mailto:' . e($x['email']) . '">' . e($x['email']) . '</a>' : '<span class="muted">—</span>') . '</td>'
            . '<td class="c-ico">' . $msg . '</td><td class="c-ico">' . $map . '</td></tr>';
    }
    if (!$hs) $rowsH = '<tr><td colspan="9" class="empty">Não há irmãos com estes filtros.</td></tr>';

    $chk = fn($on) => '<span class="chk-box ' . ($on ? 'on' : '') . '">' . ($on ? icon('check') : '') . '</span>';
    $gradoLbl = $fg ? GRADOS[$fg] . ($fg === 2 ? 's' : ($fg === 3 ? 's' : 'es')) : 'Todos';
    $gradoItems = '';
    foreach ([0 => 'Todos', 3 => 'Mestres', 2 => 'Companheiros', 1 => 'Aprendizes'] as $g => $l)
        $gradoItems .= '<a href="' . e($qs(['grado' => $g ?: ''])) . '">' . $chk($fg === $g) . e($l) . '</a>';
    $kebab = '<details class="dd right"><summary class="icon-btn bordered" title="Mais opções">' . icon('dots-v') . '</summary><div class="dd-menu wide">'
        . '<div class="dd-label">Ações</div>'
        . ($editar ? '<a href="' . e(url('hermanos/cuadro-logico/importar')) . '">' . icon('upload') . 'Importar</a>' : '')
        . '<button type="button" data-open="dlg-mails">' . icon('mail') . 'Endereços de e-mail</button>'
        . '<a href="' . e($qs(['honorarios' => $verHon ? '' : '1'])) . '">' . icon('users') . ($verHon ? 'Ocultar' : 'Mostrar') . ' membros honorários</a>'
        . '<a href="' . e($qs(['inactivos' => $verIna ? '' : '1'])) . '">' . icon('users') . ($verIna ? 'Ocultar' : 'Mostrar') . ' Irmãos inativos</a>'
        . '<div class="dd-label">Filtros</div>'
        . '<details class="dd-sub"><summary>' . icon('filter') . '<span>Filtrar por grau<small>' . e($gradoLbl) . '</small></span>' . icon('chevron', 'chev') . '</summary><div class="dd-subm">' . $gradoItems . '</div></details>'
        . '<div class="dd-label">Exportar</div>'
        . '<a href="' . e($qs(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>'
        . '<button type="button" data-imprimir>' . icon('file') . 'Exportar PDF</button>'
        . '</div></details>';

    $mails = array_values(array_filter(array_column($hs, 'email')));
    $infoRows = implode('', array_map(fn($r) => '<li><span>' . e($r[0]) . '</span><b>' . $r[1] . '</b></li>', $info));
    $filtros = array_filter([$verHon ? 'Com honorários' : '', $verIna ? 'Com inativos' : '', $fg ? 'Grau: ' . $gradoLbl : '']);

    $h = '<section class="card panel cl">'
        . '<div class="cl-bar"><label class="search-box">' . icon('search') . '<input type="search" id="cl-q" placeholder="Buscar no Quadro de Obreiros…" autocomplete="off"></label>'
        . ($filtros ? '<div class="chips">' . implode('', array_map(fn($f) => '<span>' . e($f) . '</span>', $filtros)) . '<a href="' . e(url('hermanos/cuadro-logico')) . '">Limpar</a></div>' : '')
        . '<div class="spacer"></div><span class="muted small cl-count"><b id="cl-n">' . count($hs) . '</b> irmãos</span>'
        . '<button type="button" class="btn ghost" data-open="dlg-info">' . icon('info') . 'Informações</button>'
        . ($editar ? '<a class="btn" href="' . e(url('hermanos/padron/nuevo')) . '">' . icon('plus') . 'Adicionar Irmão</a>' : '')
        . $kebab . '</div>'
        . '<div class="table-scroll"><table class="cl-table sortable"><thead><tr><th class="c-menu"></th>'
        . '<th data-sort="num">Matrícula</th><th data-sort>Grau</th><th data-sort>Irmão</th><th data-sort class="asc">Cargo</th><th data-sort>Telefone</th><th data-sort>E-mail</th>'
        . '<th class="c-ico">Mensagem</th><th class="c-ico">Mapa</th></tr></thead><tbody>' . $rowsH . '</tbody></table></div></section>';

    $h .= '<dialog id="dlg-info" class="dlg"><h3>Informações</h3><ul class="info-list">' . $infoRows . '</ul><form method="dialog" class="dlg-actions"><button class="btn ghost">Fechar</button></form></dialog>';
    $h .= '<dialog id="dlg-mails" class="dlg"><h3>Endereços de e-mail</h3><p class="muted small">' . count($mails) . ' endereços dos irmãos listados.</p>'
        . '<textarea id="mails-txt" rows="6" readonly>' . e(implode(', ', $mails)) . '</textarea>'
        . '<form method="dialog" class="dlg-actions"><button type="button" class="btn ghost" data-copy="mails-txt">' . icon('copy') . 'Copiar</button>'
        . '<a class="btn ghost" href="mailto:?bcc=' . e(rawurlencode(implode(',', $mails))) . '">' . icon('mail') . 'Abrir no e-mail</a><button class="btn">Fechar</button></form></dialog>';
    page('Quadro de Obreiros', $h);
}

// Importación de hermanos desde CSV (separado por ; o ,)
function p_cuadro_importar() {
    require_perm('hermanos/padron', 'editar');
    $cols = ['matricula', 'apellido', 'nombres', 'grado', 'dni', 'nacimiento', 'email', 'telefono', 'direccion', 'profesion'];
    if (is_post()) {
        csrf_check();
        $f = $_FILES['archivo'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'csv') { flash('Envie um arquivo .csv válido.', 'err'); redirect('hermanos/cuadro-logico/importar'); }
        $txt = file_get_contents($f['tmp_name']);
        $txt = preg_replace('/^\xEF\xBB\xBF/', '', $txt);
        if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
        $lines = preg_split('/\r\n|\r|\n/', trim($txt));
        $sep = substr_count($lines[0] ?? '', ';') >= substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $norm = fn($s) => strtolower(strtr(trim($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
        $head = array_map($norm, str_getcsv(array_shift($lines), $sep, '"', ''));
        $alias = ['e-mail' => 'email', 'telefono' => 'telefono', 'fecha de nacimiento' => 'nacimiento', 'direccion' => 'direccion', 'profesion' => 'profesion', 'matricula' => 'matricula',
            'sobrenome' => 'apellido', 'nomes' => 'nombres', 'nome' => 'nombres', 'grau' => 'grado', 'telefone' => 'telefono', 'data de nascimento' => 'nacimiento', 'endereco' => 'direccion', 'endereço' => 'direccion', 'profissao' => 'profesion', 'profissão' => 'profesion', 'documento' => 'dni'];
        $head = array_map(fn($x) => $alias[$x] ?? $x, $head);
        if (!in_array('apellido', $head, true) || !in_array('nombres', $head, true)) { flash('O arquivo precisa ter pelo menos as colunas "apellido" (sobrenome) e "nombres" (nomes).', 'err'); redirect('hermanos/cuadro-logico/importar'); }
        $gmap = ['1' => 1, 'aprendiz' => 1, '2' => 2, 'companero' => 2, 'compañero' => 2, 'companheiro' => 2, '3' => 3, 'maestro' => 3, 'mestre' => 3];
        $ok = 0; $skip = 0;
        foreach ($lines as $ln) {
            if (trim($ln) === '') continue;
            $v = str_getcsv($ln, $sep, '"', ''); $r = [];
            foreach ($head as $i => $k) if (in_array($k, $cols, true)) $r[$k] = trim($v[$i] ?? '');
            if (($r['apellido'] ?? '') === '' || ($r['nombres'] ?? '') === '') { $skip++; continue; }
            if (!empty($r['matricula']) && val('SELECT COUNT(*) FROM hermanos WHERE matricula = ?', [$r['matricula']])) { $skip++; continue; }
            $r['grado'] = $gmap[$norm($r['grado'] ?? '1')] ?? 1;
            if (!empty($r['nacimiento']) && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $r['nacimiento'], $m)) $r['nacimiento'] = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            insert('hermanos', $r + ['estado' => 'activo', 'created_at' => now()]); $ok++;
        }
        audit('importar', 'hermanos', null, "$ok importados, $skip omitidos");
        flash("Importação concluída: $ok irmãos adicionados" . ($skip ? ", $skip linhas ignoradas (sem nome ou matrícula repetida)" : '') . '.');
        redirect('hermanos/cuadro-logico');
    }
    $h = '<div class="card narrow-wide"><h3>Importar irmãos de CSV</h3>'
        . '<p class="muted">A primeira linha deve ter os nomes das colunas. São aceitas: <code>' . implode('</code>, <code>', $cols) . '</code> (ou seus equivalentes em português: sobrenome, nomes, grau, telefone, endereço, profissão). '
        . 'Somente <code>apellido</code> (sobrenome) e <code>nombres</code> (nomes) são obrigatórias. O grau pode ser 1/2/3 ou Aprendiz/Companheiro/Mestre. As linhas com uma matrícula já existente são ignoradas.</p>'
        . '<pre class="code-sample">matricula;sobrenome;nomes;grau;email;telefone' . "\n" . '104764;Pereira;João Carlos;Mestre;joao@mail.com;11933334444</pre>'
        . '<form method="post" enctype="multipart/form-data" class="form">' . csrf_field()
        . '<label><span>Arquivo .csv</span><input type="file" name="archivo" accept=".csv" required></label>'
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('hermanos/cuadro-logico')) . '">Cancelar</a><button class="btn">' . icon('upload') . 'Importar</button></div></form></div>';
    page('Importar irmãos', $h);
}

function p_hoja_de_vida() {
    $id = (int) get('id');
    if (!$id || $id != user()['hermano_id']) require_perm('hermanos/hoja-de-vida');
    $sel = '<form method="get" class="inline-form">' . select_html('id', hermanos_options(), $id, '', true) . '<button class="btn ghost">Ver</button></form>';
    if (!$id) { hermanos_list_page('hermanos/hoja-de-vida', ['title' => 'Histórico Maçônico', 'perm' => 'hermanos/hoja-de-vida', 'hl' => hl_def_hoja()]); return; }
    if (!$id || !($x = row('SELECT * FROM hermanos WHERE id = ?', [$id]))) { page('Histórico maçônico', '<div class="card"><p>Escolha um irmão para ver seu histórico maçônico.</p>' . $sel . '</div>'); return; }
    $ver_fin = can('tesoreria/administracion') || $id == user()['hermano_id'];
    $h = '<div class="profile card">' . ($x['foto'] ? '<img class="avatar" src="' . e(avatar_url($x['id'], $x['foto'])) . '" alt="">' : '<div class="avatar ph">' . e(mb_substr($x['nombres'], 0, 1) . mb_substr($x['apellido'], 0, 1)) . '</div>')
        . '<div><h2>' . e(nombre_h($x)) . '</h2><p>' . badge(grado($x['grado']), 'gold') . ' ' . badge(estados_hermano()[$x['estado']] ?? $x['estado'], $x['estado'] === 'activo' ? 'green' : 'gray')
        . '</p><p class="muted">' . e(implode(' · ', array_filter([$x['profesion'], $x['email'], $x['telefono']]))) . '</p></div></div>';
    $h .= '<div class="cards">' . card('Iniciação', e(fdate($x['fecha_iniciacion']) ?: '—')) . card('Elevação', e(fdate($x['fecha_aumento']) ?: '—')) . card('Exaltação', e(fdate($x['fecha_exaltacion']) ?: '—'));
    $a = asistencia_pct($id); $h .= card('Presença histórica', $a === null ? 's/d' : "$a%", '', 'blue');
    if ($ver_fin) { $s = saldo_hermano($id); $h .= card('Saldo com a Tesouraria', money($s), '', $s < 0 ? 'red' : 'green'); }
    $h .= '</div>';
    $tl = [];
    foreach (rows('SELECT fecha, tipo, acta, notas FROM incorporaciones WHERE hermano_id = ?', [$id]) as $r) $tl[] = [$r['fecha'], 'Incorporação', (['iniciacion' => 'Iniciação', 'aumento' => 'Elevação', 'exaltacion' => 'Exaltação', 'afiliacion' => 'Filiação', 'regularizacion' => 'Regularização'][$r['tipo']] ?? ucfirst((string) $r['tipo'])) . ($r['acta'] ? " (ata {$r['acta']})" : '')];
    foreach (rows('SELECT fecha, estado, motivo FROM actividad WHERE hermano_id = ?', [$id]) as $r) $tl[] = [$r['fecha'], 'Situação', (estados_hermano()[$r['estado']] ?? $r['estado']) . ($r['motivo'] ? " — {$r['motivo']}" : '')];
    foreach (rows('SELECT a.desde, a.hasta, c.nombre FROM cargo_asignaciones a JOIN cargos c ON c.id = a.cargo_id WHERE a.hermano_id = ?', [$id]) as $r) $tl[] = [$r['desde'], 'Cargo', $r['nombre'] . ($r['hasta'] ? ' até ' . fdate($r['hasta']) : '')];
    foreach (rows('SELECT ante, desde FROM delegados WHERE hermano_id = ?', [$id]) as $r) $tl[] = [$r['desde'], 'Delegação', 'Delegado perante ' . $r['ante']];
    foreach (rows('SELECT categoria, desde FROM miembros_especiales WHERE hermano_id = ?', [$id]) as $r) $tl[] = [$r['desde'], 'Distinção', 'Membro ' . $r['categoria']];
    foreach (rows("SELECT titulo, fecha FROM documentos WHERE autor_id = ? AND categoria = 'plancha'" . (is_admin() ? '' : ' AND grado_min <= ' . user_grado()), [$id]) as $r) $tl[] = [$r['fecha'], 'Prancha', $r['titulo']];
    usort($tl, fn($a, $b) => strcmp((string) $b[0], (string) $a[0]));
    $h .= '<h2 class="section-title">Trajetória</h2>' . table_html(['Data', 'Tipo', 'Detalhe'], array_map(fn($r) => [e(fdate($r[0])), badge($r[1]), e($r[2])], $tl), 'Sem antecedentes cadastrados.');
    if ($x['notas'] && can('hermanos/padron', 'editar')) $h .= '<div class="card"><h3>Notas internas</h3><p>' . nl2br(e($x['notas'])) . '</p></div>';
    page('Histórico maçônico', $h, $sel . (can('hermanos/padron', 'editar') ? btn('Editar dados', "hermanos/padron/$id/editar") : '') . '<button class="btn ghost" data-imprimir>Imprimir</button>');
}

function p_eleccion() {
    require_perm('hermanos/elecciones');
    $id = (int) get('id');
    $el = row('SELECT * FROM elecciones WHERE id = ?', [$id]);
    if (!$el) { flash('Eleição não encontrada.', 'err'); redirect('hermanos/elecciones'); }
    if (in_array($el['estado'], ['borrador', 'confirmada'], true)) { p_eleccion_resultados($el); return; }
    $edit = can('hermanos/elecciones', 'editar'); $me = user()['hermano_id'];
    if (is_post()) {
        csrf_check();
        if (post('accion') === 'candidato' && $edit && $el['estado'] === 'abierta') {
            if (post('cargo_id') && post('hermano_id')) { insert('eleccion_candidatos', ['eleccion_id' => $id, 'cargo_id' => post('cargo_id'), 'hermano_id' => post('hermano_id')]); audit('crear', 'eleccion_candidatos', $id); }
        } elseif (post('accion') === 'quitar' && $edit && $el['estado'] === 'abierta') {
            q('DELETE FROM eleccion_candidatos WHERE id = ? AND eleccion_id = ?', [post('cand'), $id]);
        } elseif (post('accion') === 'votar' && $el['estado'] === 'abierta' && $me) {
            if (row("SELECT estado FROM hermanos WHERE id = ?", [$me])['estado'] !== 'activo' || user_grado() < 3) { flash('Somente Mestres ativos votam.', 'err'); redirect("hermanos/eleccion?id=$id"); }
            foreach ((array) post('voto', []) as $cargo => $cand) {
                if (!val('SELECT COUNT(*) FROM eleccion_candidatos WHERE eleccion_id = ? AND cargo_id = ? AND hermano_id = ?', [$id, $cargo, $cand])) continue;
                if (val('SELECT COUNT(*) FROM eleccion_votos WHERE eleccion_id = ? AND cargo_id = ? AND votante_id = ?', [$id, $cargo, $me])) continue;
                insert('eleccion_votos', ['eleccion_id' => $id, 'cargo_id' => $cargo, 'votante_id' => $me, 'candidato_id' => $cand]);
            }
            audit('votar', 'elecciones', $id); flash('Voto registrado. Obrigado!');
        } elseif (post('accion') === 'cerrar' && $edit) {
            update('elecciones', ['estado' => 'cerrada'], $id); audit('cerrar', 'elecciones', $id); flash('Eleição encerrada.');
        } elseif (post('accion') === 'proclamar' && $edit && $el['estado'] === 'cerrada') {
            $desde = post('desde') ?: today(); $n = 0; $done = [];
            foreach (rows('SELECT cargo_id, candidato_id, COUNT(*) v FROM eleccion_votos WHERE eleccion_id = ? GROUP BY cargo_id, candidato_id ORDER BY cargo_id, v DESC', [$id]) as $r) {
                if (isset($done[$r['cargo_id']])) continue; $done[$r['cargo_id']] = 1;
                q("UPDATE cargo_asignaciones SET hasta = ? WHERE cargo_id = ? AND (hasta IS NULL OR hasta = '')", [date('Y-m-d', strtotime("$desde -1 day")), $r['cargo_id']]);
                insert('cargo_asignaciones', ['cargo_id' => $r['cargo_id'], 'hermano_id' => $r['candidato_id'], 'desde' => $desde, 'hasta' => null, 'notas' => 'Eleito em: ' . $el['titulo']]); $n++;
            }
            audit('proclamar', 'elecciones', $id); flash("Foram atribuídos $n cargos aos eleitos.");
        }
        redirect("hermanos/eleccion?id=$id");
    }
    $cands = rows('SELECT ec.*, c.nombre cargo, c.orden FROM eleccion_candidatos ec JOIN cargos c ON c.id = ec.cargo_id WHERE ec.eleccion_id = ? ORDER BY c.orden', [$id]);
    $porCargo = []; foreach ($cands as $c) $porCargo[$c['cargo_id']][] = $c;
    $votos = []; foreach (rows('SELECT cargo_id, candidato_id, COUNT(*) v FROM eleccion_votos WHERE eleccion_id = ? GROUP BY cargo_id, candidato_id', [$id]) as $v) $votos[$v['cargo_id']][$v['candidato_id']] = (int) $v['v'];
    $yaVote = $me ? array_column(rows('SELECT cargo_id FROM eleccion_votos WHERE eleccion_id = ? AND votante_id = ?', [$id, $me]), 'cargo_id') : [];
    $votantes = (int) val('SELECT COUNT(DISTINCT votante_id) FROM eleccion_votos WHERE eleccion_id = ?', [$id]);

    $h = '<div class="card"><p>' . badge($el['estado'] === 'abierta' ? 'Aberta' : 'Encerrada', $el['estado'] === 'abierta' ? 'green' : 'gray') . ' · ' . e(fdate($el['fecha'])) . " · $votantes votante(s)</p><p>" . nl2br(e($el['descripcion'])) . '</p></div>';
    $mostrarRes = $el['estado'] === 'cerrada' || $edit;
    if ($el['estado'] === 'abierta' && $me && $porCargo) {
        $h .= '<form method="post" class="card form">' . csrf_field() . '<input type="hidden" name="accion" value="votar"><h3>Seu voto</h3><div class="form-grid">';
        foreach ($porCargo as $cid => $list) {
            $h .= '<label><span>' . e($list[0]['cargo']) . '</span>';
            if (in_array($cid, $yaVote)) $h .= '<em class="muted">Você já votou</em>';
            else { $o = []; foreach ($list as $c) $o[$c['hermano_id']] = hermano_nombre($c['hermano_id']); $h .= select_html("voto[$cid]", $o, '', '', true); }
            $h .= '</label>';
        }
        $h .= '</div><div class="form-actions"><button class="btn">Votar</button></div></form>';
    }
    $body = [];
    foreach ($porCargo as $cid => $list) {
        $max = !empty($votos[$cid]) ? max($votos[$cid]) : 0;
        foreach ($list as $c) {
            $v = $votos[$cid][$c['hermano_id']] ?? 0;
            $act = $edit && $el['estado'] === 'abierta' ? '<form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="quitar"><input type="hidden" name="cand" value="' . $c['id'] . '"><button class="link danger">Remover</button></form>' : '';
            $body[] = [e($c['cargo']), e(hermano_nombre($c['hermano_id'])) . ($mostrarRes && $max && $v === $max ? ' ' . badge('Eleito', 'gold') : ''), $mostrarRes ? (string) $v : '—', $act];
        }
    }
    $h .= '<h2 class="section-title">Candidaturas' . ($mostrarRes ? ' e resultados' : '') . '</h2>' . table_html(['Cargo', 'Candidato', 'Votos', ''], $body, 'Ainda não há candidatos.');
    if ($edit && $el['estado'] === 'abierta') {
        $h .= '<form method="post" class="card form">' . csrf_field() . '<input type="hidden" name="accion" value="candidato"><h3>Adicionar candidato</h3><div class="form-grid">'
            . '<label><span>Cargo</span>' . select_html('cargo_id', cargos_options(), '', 'required') . '</label><label><span>Irmão</span>' . select_html('hermano_id', hermanos_options(true), '', 'required') . '</label></div>'
            . '<div class="form-actions"><button class="btn">Adicionar</button></div></form>'
            . '<form method="post" data-confirm="Encerrar a votação?">' . csrf_field() . '<input type="hidden" name="accion" value="cerrar"><button class="btn danger">Encerrar votação</button></form>';
    }
    if ($edit && $el['estado'] === 'cerrada') {
        $h .= '<form method="post" class="card form" data-confirm="Os cargos serão atribuídos aos mais votados. Continuar?">' . csrf_field() . '<input type="hidden" name="accion" value="proclamar"><h3>Proclamar eleitos</h3>'
            . '<label><span>Assumem a partir de</span><input type="date" name="desde" value="' . today() . '"></label><div class="form-actions"><button class="btn">Atribuir cargos</button></div></form>';
    }
    page('Eleição: ' . $el['titulo'], $h, btn('← Eleições', 'hermanos/elecciones', 'ghost'));
}

// Elección cargada como borrador: resumen y confirmación (asigna los cargos a los electos).
function p_eleccion_resultados($el) {
    $id = (int) $el['id']; $edit = can('hermanos/elecciones', 'editar');
    $res = rows('SELECT r.*, c.nombre cargo FROM eleccion_resultados r JOIN cargos c ON c.id = r.cargo_id WHERE r.eleccion_id = ? ORDER BY c.orden, r.id', [$id]);
    $pres = rows('SELECT h.* FROM eleccion_presentes p JOIN hermanos h ON h.id = p.hermano_id WHERE p.eleccion_id = ? ORDER BY h.apellido, h.nombres', [$id]);
    if (is_post() && $edit && post('accion') === 'confirmar' && $el['estado'] === 'borrador') {
        csrf_check();
        if (!$res) { flash('Cadastre pelo menos um cargo com seu Irmão eleito antes de confirmar.', 'err'); redirect("hermanos/eleccion?id=$id"); }
        $desde = post('desde') ?: $el['fecha'];
        foreach ($res as $r) {
            q("UPDATE cargo_asignaciones SET hasta = ? WHERE cargo_id = ? AND (hasta IS NULL OR hasta = '')", [date('Y-m-d', strtotime("$desde -1 day")), $r['cargo_id']]);
            insert('cargo_asignaciones', ['cargo_id' => $r['cargo_id'], 'hermano_id' => $r['hermano_id'], 'desde' => $desde, 'hasta' => null, 'notas' => 'Eleito em: ' . $el['titulo']]);
        }
        update('elecciones', ['estado' => 'confirmada'], $id);
        audit('confirmar', 'elecciones', $id); flash('Eleição confirmada: foram atribuídos ' . count($res) . ' cargos.');
        redirect("hermanos/eleccion?id=$id");
    }
    $item = fn($l, $v) => '<div class="info-item"><div class="info-lbl">' . e($l) . '</div><div class="info-val">' . $v . '</div></div>';
    $h = '<div class="form-wrap info-wrap">' . form_section('Dados da eleição', '<div class="info-grid">'
        . $item('Tipo de eleição', e($el['tipo'] ?: '—')) . $item('Data da eleição', e(fdate($el['fecha'])))
        . $item('Situação', badge(ELECCION_ESTADOS[$el['estado']], $el['estado'] === 'confirmada' ? 'green' : 'gray')) . $item('Mestres presentes', (string) count($pres))
        . ($pres ? '<div class="info-item full"><div class="info-val small muted">' . e(implode(' · ', array_map('nombre_h', $pres))) . '</div></div>' : '') . '</div>', '', '', false);
    $body = array_map(fn($r) => [e($r['cargo']), e(hermano_nombre($r['hermano_id'])), e($r['resultado'])], $res);
    $h .= form_section('Resultados', table_html(['Cargo', 'Irmão eleito', 'Resultado'], $body, 'Ainda não há cargos cadastrados.'), '', '', false);
    if ($el['acta_archivo']) $h .= form_section('Arquivos anexos', '<a class="btn ghost" href="' . e(archivo_ver_url('hermanos-elecciones-acta-archivo', $el['id'])) . '" target="_blank">' . icon('download') . 'Ata da eleição</a>', '', '', false);
    if ($edit && $el['estado'] === 'borrador') {
        $h .= '<form method="post" class="card panel form-sec" data-confirm="Os cargos vigentes serão encerrados e atribuídos aos Irmãos eleitos. Confirmar a eleição?">' . csrf_field()
            . '<input type="hidden" name="accion" value="confirmar"><div class="panel-head"><h3>Confirmar eleição</h3></div><div class="sec-body"><p class="muted">Ao confirmar, cada Irmão eleito assume seu cargo e termina o mandato de quem o ocupava. Depois não é mais possível editar.</p>'
            . '<div class="form-grid sec-body-inline"><div class="fld w3"><label class="lbl" for="f-desde">Assumem a partir de</label><input id="f-desde" type="date" name="desde" value="' . e($el['fecha']) . '" required></div></div></div></form>';
    }
    $h .= '<div class="form-actions"><a class="btn ghost" href="' . e(url('hermanos/elecciones')) . '">Voltar</a>'
        . ($edit && $el['estado'] === 'borrador' ? '<a class="btn ghost" href="' . e(url("hermanos/elecciones/$id/editar")) . '">' . icon('edit') . 'Continuar rascunho</a>'
            . '<button class="btn" form="" data-enviar-form-sec>' . icon('check') . 'Confirmar eleição</button>' : '') . '</div></div>';
    render('page', ['title' => $el['titulo'] ?: 'Eleição', 'html' => $h, 'actions' => '', 'crumb_trail' => [['hermanos/elecciones', 'Eleições']]]);
}

/* ================= TENIDAS ================= */
function p_asistencia() {
    require_perm('tenidas/realizadas');
    $id = (int) get('id');
    $t = row('SELECT * FROM tenidas WHERE id = ?', [$id]);
    if (!tenida_visible($t)) { flash('Sessão não encontrada.', 'err'); redirect('tenidas/convocatorias'); }
    $edit = can('tenidas/convocatorias', 'editar');
    $hs = rows("SELECT id, apellido, nombres, grado FROM hermanos WHERE estado = 'activo' AND grado >= ? ORDER BY apellido, nombres", [$t['grado']]);
    if (is_post() && $edit) {
        csrf_check();
        q('DELETE FROM asistencias WHERE tenida_id = ?', [$id]);
        foreach ($hs as $x) {
            $st = $_POST['a'][$x['id']] ?? 'ausente';
            insert('asistencias', ['tenida_id' => $id, 'hermano_id' => $x['id'], 'presente' => $st === 'presente' ? 1 : 0, 'justificada' => $st === 'justificado' ? 1 : 0]);
        }
        update('tenidas', ['estado' => 'realizada', 'acta' => post('acta')], $id);
        audit('asistencia', 'tenidas', $id); flash('Presença salva. A sessão ficou como realizada.');
        redirect('tenidas/realizadas');
    }
    $cur = []; foreach (rows('SELECT * FROM asistencias WHERE tenida_id = ?', [$id]) as $a) $cur[$a['hermano_id']] = $a['presente'] ? 'presente' : ($a['justificada'] ? 'justificado' : 'ausente');
    $pres = count(array_filter($cur, fn($v) => $v === 'presente'));
    $h = '<div class="card"><p><strong>' . e($t['tipo']) . '</strong> no grau de ' . e(grado($t['grado'])) . ' · ' . e(fdate($t['fecha'])) . ' ' . e($t['hora']) . ' · ' . badge(ucfirst($t['estado'])) . '</p>'
        . ($t['orden_dia'] ? '<p class="muted">' . nl2br(e($t['orden_dia'])) . '</p>' : '') . ($cur ? "<p><strong>$pres</strong> presentes de " . count($cur) . '</p>' : '') . '</div>';
    $h .= '<form method="post">' . csrf_field() . '<div class="table-wrap"><table><thead><tr><th>Irmão</th><th>Grau</th><th>Presença</th></tr></thead><tbody>';
    foreach ($hs as $x) {
        $v = $cur[$x['id']] ?? ($t['estado'] === 'realizada' ? 'ausente' : 'presente');
        $h .= '<tr><td>' . e(nombre_h($x)) . '</td><td>' . e(grado($x['grado'])) . '</td><td class="seg">';
        foreach (['presente' => 'Presente', 'justificado' => 'Justificado', 'ausente' => 'Ausente'] as $k => $l)
            $h .= '<label><input type="radio" name="a[' . $x['id'] . ']" value="' . $k . '"' . ($v === $k ? ' checked' : '') . ($edit ? '' : ' disabled') . '> ' . $l . '</label>';
        $h .= '</td></tr>';
    }
    $h .= '</tbody></table></div>';
    if ($edit) $h .= '<div class="card form"><label class="full"><span>Ata / resumo da sessão</span><textarea name="acta" rows="4">' . e($t['acta']) . '</textarea></label><div class="form-actions">'
        . '<button type="button" class="btn ghost" data-marcar-presentes>Todos presentes</button><button class="btn">Salvar presença</button></div></div>';
    $h .= '</form>';
    page('Presença na sessão', $h, btn('← Voltar', $t['estado'] === 'realizada' ? 'tenidas/realizadas' : 'tenidas/convocatorias', 'ghost'));
}

function p_resumen_por_hermano() {
    require_perm('tenidas/resumen');
    $desde = get('desde') ?: inicio_anio_masonico(); $hasta = get('hasta') ?: today();
    $tot = (int) val("SELECT COUNT(*) FROM tenidas WHERE estado = 'realizada' AND fecha BETWEEN ? AND ?", [$desde, $hasta]);
    $data = rows("SELECT h.id, h.apellido, h.nombres, h.grado, COUNT(x.id) conv, COALESCE(SUM(x.presente),0) pres, COALESCE(SUM(x.justificada),0) just
        FROM hermanos h LEFT JOIN (SELECT a.* FROM asistencias a JOIN tenidas t ON t.id = a.tenida_id WHERE t.estado = 'realizada' AND t.fecha BETWEEN ? AND ?) x ON x.hermano_id = h.id
        WHERE h.estado = 'activo' GROUP BY h.id, h.apellido, h.nombres, h.grado ORDER BY h.apellido", [$desde, $hasta]);
    $body = []; $sum = 0; $n = 0;
    foreach ($data as $r) {
        $p = $r['conv'] ? (int) round($r['pres'] * 100 / $r['conv']) : null;
        if ($p !== null) { $sum += $p; $n++; }
        $body[] = ['<a href="' . e(url('hermanos/hoja-de-vida?id=' . $r['id'])) . '">' . e(nombre_h($r)) . '</a>', e(grado($r['grado'])), (string) $r['conv'], (string) $r['pres'], (string) $r['just'], (string) ($r['conv'] - $r['pres'] - $r['just']), pct_bar($p)];
    }
    $h = '<form method="get" class="toolbar inline-form"><input type="hidden" name="vista" value="hermano"><a class="btn ghost" href="' . e(url('tenidas/resumen')) . '">' . icon('chevron-l') . 'Por sessão</a><div class="spacer"></div>De <input type="date" name="desde" value="' . e($desde) . '"> até <input type="date" name="hasta" value="' . e($hasta) . '"><button class="btn ghost">Aplicar</button></form>';
    $h .= '<div class="cards">' . card('Sessões realizadas', (string) $tot, 'No período') . card('Presença média', $n ? round($sum / $n) . '%' : 's/d', 'Irmãos ativos', 'blue') . '</div>';
    $h .= table_html(['Irmão', 'Grau', 'Convocado', 'Presente', 'Justificado', 'Ausente', 'Presença'], $body);
    page('Presença por Irmão', $h);
}

/* ================= TESORERÍA ================= */
function p_tesoreria_admin() {
    require_perm('tesoreria/administracion');
    $edit = can('tesoreria/administracion', 'editar');
    if (is_post() && $edit) {
        csrf_check();
        $acc = post('accion');
        if ($acc === 'config') {
            setting_set('cuota_monto', (string) (float) post('cuota_monto')); setting_set('cuota_vto_dia', (string) (int) post('cuota_vto_dia'));
            flash('Valor da mensalidade atualizado.');
        } elseif ($acc === 'recordatorio') {
            // Un correo (plantilla «Recordatorio de cuota») a cada Hermano activo con deuda y correo cargado.
            // Quedan en la cola de envíos: la página responde al instante y los correos salen enseguida (o con la tarea programada).
            [$n, $sin, $activa] = recordatorio_cuotas_enviar();
            if (!$activa) flash('O modelo «Lembrete de mensalidade» está desativado (Sistema → Modelos de e-mail).', 'err');
            else {
                audit('recordatorio', 'cuotas', null, "$n na fila de envios, $sin sem e-mail");
                flash("$n envios na fila." . ($sin ? " $sin Irmãos com dívida não têm e-mail cadastrado." : '') . ' O resultado de cada um aparece em Sistema → Envios.');
            }
        } elseif ($acc === 'generar') {
            $per = post('periodo'); $monto = (float) (post('monto') ?: setting('cuota_monto', 0)); $n = 0;
            if (!preg_match('/^\d{4}-\d{2}$/', $per) || $monto <= 0) { flash('Período ou valor inválido.', 'err'); redirect('tesoreria/administracion'); }
            foreach (rows("SELECT id FROM hermanos WHERE estado = 'activo'") as $x) {
                if (val("SELECT COUNT(*) FROM cuotas WHERE hermano_id = ? AND periodo = ? AND concepto = 'Mensalidade'", [$x['id'], $per])) continue;
                insert('cuotas', ['hermano_id' => $x['id'], 'periodo' => $per, 'concepto' => 'Mensalidade', 'monto' => $monto, 'vencimiento' => sprintf('%s-%02d', $per, (int) setting('cuota_vto_dia', 10))]); $n++;
            }
            audit('generar_cuotas', 'cuotas', null, "$per x $n"); flash("Foram geradas $n mensalidades para $per.");
        } elseif ($acc === 'cargo') {
            if (post('hermano_id') && (float) post('monto') > 0) {
                insert('cuotas', ['hermano_id' => post('hermano_id'), 'periodo' => substr(post('fecha') ?: today(), 0, 7), 'concepto' => post('concepto') ?: 'Cobrança extraordinária', 'monto' => (float) post('monto'), 'vencimiento' => post('fecha') ?: today()]);
                audit('crear', 'cuotas', null, post('concepto')); flash('Cobrança registrada.');
            }
        } elseif ($acc === 'pago') {
            $hid = (int) post('hermano_id'); $m = (float) post('monto'); $f = post('fecha') ?: today();
            if ($hid && $m > 0) {
                $mid = insert('movimientos', ['cuenta' => 'tesoro', 'fecha' => $f, 'tipo' => 'ingreso', 'concepto' => 'Pagamento de ' . hermano_nombre($hid) . (post('concepto') ? ' — ' . post('concepto') : ''), 'monto' => $m, 'hermano_id' => $hid, 'comprobante' => post('comprobante')]);
                $pid = insert('pagos', ['hermano_id' => $hid, 'fecha' => $f, 'monto' => $m, 'concepto' => post('concepto') ?: 'Pagamento de mensalidades', 'movimiento_id' => $mid]);
                audit('crear', 'pagos', $pid, "$hid $m");
                if ($u = row('SELECT id FROM usuarios WHERE hermano_id = ?', [$hid])) avisar('tesoreria/administracion', 'pago', $u['id'], 'A Tesouraria registrou seu pagamento de ' . money($m), '', 'Tesouraria', 'Pagamento registrado', 'tesoreria/tesoro/hermano/' . $hid, ['monto' => money($m), 'fecha' => fdate($f), 'enlace' => abs_url('tesoreria/tesoro/hermano/' . $hid)]);
                flash('Pagamento registrado e lançado no Tesouro.');
            }
        } elseif ($acc === 'anular_pago') {
            if ($p = row('SELECT * FROM pagos WHERE id = ?', [post('id')])) { if ($p['movimiento_id']) delete_row('movimientos', $p['movimiento_id']); delete_row('pagos', $p['id']); audit('borrar', 'pagos', $p['id'], json_encode($p)); flash('Pagamento anulado.'); }
        }
        redirect('tesoreria/administracion');
    }
    $h = '<div class="cards">' . card('Mensalidade vigente', money(setting('cuota_monto', 0)), 'Vence no dia ' . setting('cuota_vto_dia', 10), 'gold');
    $deu = []; $tot = 0;
    foreach (rows("SELECT id, apellido, nombres, estado FROM hermanos ORDER BY apellido") as $x) {
        $s = saldo_hermano($x['id']);
        if ($s < 0) $tot += -$s;
        $deu[] = [$x, $s];
    }
    $h .= card('Dívida total', money($tot), count(array_filter($deu, fn($d) => $d[1] < 0)) . ' irmãos com dívida', 'red') . '</div>';
    if ($edit) {
        $h .= '<div class="three-col">';
        $h .= '<form method="post" class="card form">' . csrf_field() . '<input type="hidden" name="accion" value="pago"><h3>Registrar pagamento</h3>'
            . '<label><span>Irmão</span>' . select_html('hermano_id', hermanos_options(), get('h'), 'required') . '</label>'
            . '<label><span>Valor</span><input type="number" step="0.01" name="monto" required></label><label><span>Data</span><input type="date" name="fecha" value="' . today() . '"></label>'
            . '<label><span>Descrição</span><input name="concepto" placeholder="Mensalidades out-nov"></label><label><span>Comprovante</span><input name="comprobante"></label><button class="btn">Registrar pagamento</button></form>'
            . '<form method="post" class="card form" data-confirm="Será enviado um e-mail a cada Irmão ativo com saldo devedor. Continuar?">' . csrf_field() . '<input type="hidden" name="accion" value="recordatorio"><h3>Lembrete de mensalidades</h3>'
            . '<p class="muted small">Envia por e-mail o saldo pendente a cada Irmão ativo com dívida. O texto é editado em <a class="ul" href="' . e(url('sistema/avisos-correo?t=recordatorio_cuota')) . '">Modelos de e-mail</a>.</p><button class="btn ghost">' . icon('send') . 'Enviar lembrete</button></form>';
        $h .= '<form method="post" class="card form">' . csrf_field() . '<input type="hidden" name="accion" value="generar"><h3>Gerar mensalidades do mês</h3><p class="muted small">Cria a mensalidade para todos os irmãos ativos (não duplica).</p>'
            . '<label><span>Período</span><input type="month" name="periodo" value="' . date('Y-m') . '" required></label><label><span>Valor (vazio = vigente)</span><input type="number" step="0.01" name="monto"></label><button class="btn">Gerar</button></form>';
        $h .= '<div><form method="post" class="card form">' . csrf_field() . '<input type="hidden" name="accion" value="cargo"><h3>Cobrança extraordinária</h3>'
            . '<label><span>Irmão</span>' . select_html('hermano_id', hermanos_options(), '', 'required') . '</label><label><span>Descrição</span><input name="concepto" placeholder="Capitação, ágape…"></label>'
            . '<label><span>Valor</span><input type="number" step="0.01" name="monto" required></label><label><span>Data</span><input type="date" name="fecha" value="' . today() . '"></label><button class="btn">Lançar</button></form>'
            . '<form method="post" class="card form">' . csrf_field() . '<input type="hidden" name="accion" value="config"><h3>Valor da mensalidade</h3><label><span>Valor mensal</span><input type="number" step="0.01" name="cuota_monto" value="' . e(setting('cuota_monto', 0)) . '"></label>'
            . '<label><span>Dia de vencimento</span><input type="number" min="1" max="28" name="cuota_vto_dia" value="' . e(setting('cuota_vto_dia', 10)) . '"></label><button class="btn ghost">Salvar</button></form></div>';
        $h .= '</div>';
    }
    $solo = get('solo', 'deudores');
    $body = [];
    foreach ($deu as [$x, $s]) {
        if ($solo === 'deudores' && $s >= 0) continue;
        $body[] = ['<a href="' . e(url('mis-aplomos?h=' . $x['id'])) . '">' . e(nombre_h($x)) . '</a>', badge(estados_hermano()[$x['estado']] ?? $x['estado'], $x['estado'] === 'activo' ? 'green' : 'gray'),
            '<span class="' . ($s < 0 ? 'neg' : 'pos') . '">' . money($s) . '</span>', $edit ? '<a href="' . e(url('tesoreria/administracion?h=' . $x['id'])) . '">Cobrar</a>' : ''];
    }
    $h .= '<h2 class="section-title">Extrato por irmão <small><a href="?solo=' . ($solo === 'deudores' ? 'todos">ver todos' : 'deudores">somente devedores') . '</a></small></h2>'
        . table_html(['Irmão', 'Situação', 'Saldo', ''], $body, 'Ninguém deve nada. ✨');
    $pg = rows('SELECT * FROM pagos ORDER BY fecha DESC, id DESC LIMIT 15');
    $h .= '<h2 class="section-title">Últimos pagamentos</h2>' . table_html(['Data', 'Irmão', 'Descrição', 'Valor', ''], array_map(fn($p) => [e(fdate($p['fecha'])), e(hermano_nombre($p['hermano_id'])), e($p['concepto']), money($p['monto']),
        $edit ? '<form method="post" data-confirm="Anular este pagamento? A receita no Tesouro também será excluída.">' . csrf_field() . '<input type="hidden" name="accion" value="anular_pago"><input type="hidden" name="id" value="' . $p['id'] . '"><button class="link danger">Anular</button></form>' : ''], $pg));
    page('Mensalidades e pagamentos', $h);
}

function p_mis_aplomos() {
    $hid = (int) user()['hermano_id'];
    if (get('h') && can('tesoreria/administracion')) $hid = (int) get('h');
    if (!$hid) { page('Minhas sindicâncias', '<div class="card"><p>Seu usuário não está vinculado a um irmão do cadastro.</p></div>'); return; }
    $mov = [];
    foreach (rows('SELECT vencimiento f, concepto, periodo, monto FROM cuotas WHERE hermano_id = ?', [$hid]) as $c) $mov[] = [$c['f'], $c['concepto'] . ' ' . $c['periodo'], -(float) $c['monto']];
    foreach (rows('SELECT fecha f, concepto, monto FROM pagos WHERE hermano_id = ?', [$hid]) as $p) $mov[] = [$p['f'], $p['concepto'], (float) $p['monto']];
    usort($mov, fn($a, $b) => strcmp((string) $a[0], (string) $b[0]));
    $s = 0; $body = [];
    foreach ($mov as $m) { $s += $m[2]; $body[] = [e(fdate($m[0])), e($m[1]), $m[2] < 0 ? '<span class="neg">' . money(-$m[2]) . '</span>' : '', $m[2] > 0 ? '<span class="pos">' . money($m[2]) . '</span>' : '', '<strong>' . money($s) . '</strong>']; }
    $body = array_reverse($body);
    $h = '<div class="cards">' . card('Saldo com a Tesouraria', money($s), $s < 0 ? 'Dívida pendente' : 'Em dia', $s < 0 ? 'red' : 'green')
        . card('Presença', ($a = asistencia_pct($hid)) === null ? 's/d' : "$a%", 'Histórica', 'blue') . '</div>';
    // Aplomos (entrevistas a candidatos) asignados a este Hermano
    $apl = rows("SELECT ap.*, a.apellido, a.nombres, a.telefono, a.email FROM admision_aplomos ap JOIN admisiones a ON a.id = ap.admision_id WHERE ap.hermano_id = ? AND ap.estado <> 'Realizada' ORDER BY ap.fecha IS NULL, ap.fecha", [$hid]);
    if ($apl) $h .= '<h2 class="section-title">Sindicâncias atribuídas</h2>' . table_html(['Candidato', 'Sindicância', 'Data', 'Contato'], array_map(fn($r) => ['<strong>' . e(nombre_h($r)) . '</strong>', 'Nº ' . (int) $r['numero'],
        e($r['fecha'] ? fdate($r['fecha']) : 'A combinar'), e(trim($r['telefono'] . ' ' . $r['email']))], $apl));
    $h .= '<h2 class="section-title">Lançamentos</h2>' . table_html(['Data', 'Descrição', 'Débito', 'Crédito', 'Saldo'], $body);
    page($hid == user()['hermano_id'] ? 'Minhas sindicâncias' : 'Sindicâncias de ' . hermano_nombre($hid), $h);
}

/* ================= SECRETARÍA ================= */
function p_iniciar() {
    require_perm('secretaria/admisiones', 'editar');
    $a = row('SELECT * FROM admisiones WHERE id = ?', [(int) get('id')]);
    if (!$a) redirect('secretaria/admisiones');
    if (is_post()) {
        csrf_check();
        $f = post('fecha') ?: today();
        $keep = ['apellido', 'nombres', 'dni', 'nacimiento', 'email', 'telefono', 'otro_telefono', 'otro_email', 'profesion', 'pais', 'provincia', 'partido', 'localidad', 'calle', 'piso', 'depto', 'cp'];
        $data = array_intersect_key($a, array_flip($keep)) + ['grado' => 1, 'estado' => 'activo', 'fecha_iniciacion' => $f, 'created_at' => now(), 'notas' => 'Padrinho: ' . hermano_nombre($a['padrino_id'])];
        $data['direccion'] = direccion_txt($data);
        $hid = insert('hermanos', $data);
        insert('incorporaciones', ['hermano_id' => $hid, 'tipo' => 'iniciacion', 'fecha' => $f, 'acta' => post('acta'), 'notas' => 'Da admissão #' . $a['id'], 'origen' => 'admision', 'origen_id' => $a['id']]);
        update('admisiones', ['estado' => 'Iniciado'], $a['id']);
        audit('iniciar', 'admisiones', $a['id'], "hermano $hid"); flash('Inclusão no cadastro realizada. Bem-vindo o novo Aprendiz!');
        redirect("hermanos/hoja-de-vida?id=$hid");
    }
    $f = ['fecha' => f('Data de iniciação', 'date', ['req' => 1]), 'acta' => f('Ata nº', 'text')];
    $h = '<div class="form-wrap narrow-form"><form method="post">' . csrf_field()
        . form_section('Incluir no cadastro', '<p class="full-row"><b>' . e(nombre_h($a)) . '</b> será incluído como Aprendiz ativo com os dados da sua ficha, e a iniciação será registrada.</p>' . form_fields_html($f, ['fecha', 'acta'], ['fecha' => today()]), 'user-check')
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('secretaria/admisiones')) . '">Cancelar</a><button class="btn">' . icon('check') . 'Confirmar iniciação</button></div></form></div>';
    render('page', ['title' => 'Incluir no cadastro', 'html' => $h, 'actions' => '', 'crumb_trail' => [['secretaria/admisiones', 'Admissões']]]);
}

/* ================= PERSONALES ================= */
// La mensajería (privada, grupos y difusiones) está en src/mensajeria.php.

