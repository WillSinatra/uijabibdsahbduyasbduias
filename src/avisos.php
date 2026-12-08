<?php
// v2.5 (Fase 3): campana por AJAX, eventos y canales de aviso por módulo, plantillas de los correos automáticos,
// registro de correos enviados y tareas diarias (saludo de cumpleaños).

function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE); exit;
}

/* ================= CAMPANA (AJAX) ================= */
// «Vista» = el Hermano abrió la campana y ya vio que llegó (apaga el número); «leída» = la abrió (deja de estar resaltada).
function notif_cuentas($uid) {
    $r = row('SELECT SUM(CASE WHEN COALESCE(vista, 0) = 0 THEN 1 ELSE 0 END) nv, SUM(CASE WHEN leida = 0 THEN 1 ELSE 0 END) nl, MAX(id) u
        FROM notificaciones WHERE usuario_id = ? AND COALESCE(oculta, 0) = 0', [(int) $uid]) ?: [];
    return ['no_vistas' => (int) ($r['nv'] ?? 0), 'no_leidas' => (int) ($r['nl'] ?? 0), 'ultima' => (int) ($r['u'] ?? 0)];
}
// GET /notificaciones/contador
function p_notif_contador() { json_out(notif_cuentas(user()['id'])); }
// POST /notificaciones/visto: al abrir la campana.
function p_notif_visto() {
    if (!is_post()) json_out(['error' => 'Use POST.'], 405);
    csrf_check();
    $st = q('UPDATE notificaciones SET vista = 1 WHERE usuario_id = ? AND COALESCE(vista, 0) = 0', [(int) user()['id']]);
    json_out(['ok' => true, 'marcadas' => $st->rowCount()] + notif_cuentas(user()['id']));
}
// POST /notificaciones/descartar/{id}: la quita del panel (sigue en «Ver notificaciones» como leída).
function p_notif_descartar($id) {
    if (!is_post()) json_out(['error' => 'Use POST.'], 405);
    csrf_check();
    $n = row('SELECT id, titulo FROM notificaciones WHERE id = ? AND usuario_id = ?', [(int) $id, (int) user()['id']]);
    if (!$n) json_out(['error' => 'Não existe ou não é sua.'], 404);
    update('notificaciones', ['oculta' => 1, 'leida' => 1, 'vista' => 1], $n['id']);
    audit('descartar', 'notificaciones', $n['id'], $n['titulo']);
    json_out(['ok' => true] + notif_cuentas(user()['id']));
}

/* ================= EVENTOS Y CANALES POR MÓDULO ================= */
// Avisos propios de cada módulo, además de los de alta, modificación y baja de registros. Clave => [nombre, a quién le llega].
const NOTIF_EVENTOS = [
    'tenidas/convocatorias' => ['convocado' => ['Nova convocação', 'Para cada Irmão convocado, ao publicar a convocação.'],
        'respuesta' => ['Resposta de presença', 'Para a Secretaria, quando um Irmão responde ou altera sua resposta.']],
    'tesoreria/administracion' => ['pago' => ['Pagamento registrado', 'Para o Irmão, quando a Tesouraria registra seu pagamento.']],
    'secretaria/admisiones' => ['aplomo' => ['Sindicância atribuída', 'Para o Irmão ao qual é atribuída uma sindicância.']],
    'mensajeria/difusion' => ['difusion' => ['Difusão', 'Para os destinatários de cada difusão.']],
    'mesa-de-ayuda' => ['ticket' => ['Novo chamado', 'Para os administradores, quando alguém abre um chamado.'],
        'respuesta' => ['Resposta em um chamado', 'Para quem abriu o chamado ou para os administradores, conforme quem responde.']],
    'sistema/aguila' => ['reporte' => ['Resposta reportada', 'Para os administradores, quando um Irmão reporta uma resposta da Águia Bicéfala.']],
];
// Plantilla de correo de cada evento (si no figura, se usa «aviso»).
const NOTIF_PLANTILLA = ['tenidas/convocatorias:convocado' => 'convocatoria', 'tesoreria/administracion:pago' => 'pago_registrado'];

function notif_cfg($modulo) {
    static $c = [];
    if (!array_key_exists($modulo, $c)) $c[$modulo] = row('SELECT * FROM notif_config WHERE modulo = ?', [$modulo]) ?: null;
    return $c[$modulo];
}
// Canales de un módulo: la campana siempre; Telegram (a quien lo vinculó) salvo que se apague; correo sólo si se enciende.
function notif_canales($modulo) {
    $c = notif_cfg($modulo);
    return ['telegram' => $c ? !empty($c['canal_telegram']) : true, 'correo' => $c ? !empty($c['canal_correo']) : false];
}
function notif_evento_activo($modulo, $evento) {
    $c = notif_cfg($modulo);
    $e = $c && $c['eventos'] ? (json_decode($c['eventos'], true) ?: []) : [];
    return !array_key_exists($evento, $e) || !empty($e[$evento]); // por omisión, encendido (como funcionaba antes)
}
// Aviso de un evento de un módulo: respeta si está encendido y sus canales. $vars completa la plantilla de correo.
function avisar($modulo, $evento, $uid, $titulo, $texto = '', $seccion = '', $accion = '', $enlace = '', array $vars = []) {
    if (!$uid || !notif_evento_activo($modulo, $evento)) return;
    $can = notif_canales($modulo);
    if ($can['correo']) $can['plantilla'] = [NOTIF_PLANTILLA["$modulo:$evento"] ?? 'aviso', $vars];
    notify($uid, $titulo, $texto, $seccion, $accion, $enlace, $can);
}
// Pone en la cola de envíos el correo de una notificación (canal Correo). Devuelve true si quedó en la cola.
function notif_correo($uid, $titulo, $texto, $enlace, array $plantilla, array $meta = []) {
    $u = row('SELECT u.email, u.activo, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ?', [(int) $uid]);
    if (!$u || !$u['activo'] || !filter_var($u['email'], FILTER_VALIDATE_EMAIL)) return false;
    [$clave, $vars] = $plantilla;
    return (bool) correo_plantilla($clave, $u['email'], $vars + ['nombre' => trim((string) $u['nombres']) ?: $u['email'], 'titulo' => $titulo, 'texto' => $texto,
        'enlace' => $enlace ? abs_url($enlace) : abs_url('sistema/notificaciones')], true, $meta + ['usuario_dest' => (int) $uid]);
}
// Correo a una dirección escrita a mano en los avisos de la sección (no es un usuario): plantilla «aviso», a la cola.
function notif_correo_extra($to, $titulo, $texto, $enlace, array $meta = []) {
    return (bool) correo_plantilla('aviso', $to, ['nombre' => 'equipe de ' . logia_titulo(), 'titulo' => $titulo, 'texto' => $texto, 'enlace' => abs_url($enlace ?: 'dashboard')], true, $meta);
}
// Destinatarios de un aviso de alta, cambio o baja: los Hermanos del grado elegido, los que tienen alguno de los cargos elegidos (vigentes),
// el Hermano afectado (si la sección lo tiene y está encendido) y los administradores. Quien hace el cambio no recibe su propio aviso.
// Devuelve ['usuarios' => [id => es el afectado], 'correos' => [direcciones extra]].
function notif_destinatarios(array $cfg, $afectadoHid = null) {
    $yo = (int) (user()['id'] ?? 0); $out = [];
    $g = (int) ($cfg['grado_min'] ?? 1);
    $sql = "SELECT u.id FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.activo = 1 AND u.id <> ? AND (u.rol = 'admin'" . ($g > 0 ? ' OR COALESCE(h.grado, 0) >= ?' : '') . ')';
    foreach (rows($sql, $g > 0 ? [$yo, $g] : [$yo]) as $u) $out[(int) $u['id']] = false;
    $cargos = array_values(array_filter(array_map('intval', json_decode((string) ($cfg['cargos'] ?? ''), true) ?: [])));
    if ($cargos) {
        $in = implode(',', $cargos);
        foreach (rows("SELECT DISTINCT u.id FROM usuarios u JOIN cargo_asignaciones a ON a.hermano_id = u.hermano_id WHERE u.activo = 1 AND u.id <> ? AND a.cargo_id IN ($in)
                AND (a.desde IS NULL OR a.desde = '' OR a.desde <= ?) AND (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?)", [$yo, today(), today()]) as $u) $out[(int) $u['id']] ??= false;
    }
    if (!empty($cfg['al_afectado']) && $afectadoHid && ($ua = val('SELECT id FROM usuarios WHERE hermano_id = ? AND activo = 1', [(int) $afectadoHid])) && (int) $ua !== $yo) $out[(int) $ua] = true;
    return ['usuarios' => $out, 'correos' => notif_correos_extra_lista($cfg['correos_extra'] ?? '')];
}
function notif_correos_extra_lista($txt) {
    $o = [];
    foreach (preg_split('/[\s,;]+/', (string) $txt) as $c) if ($c !== '' && filter_var($c, FILTER_VALIDATE_EMAIL)) $o[mb_strtolower($c)] = $c;
    return array_values($o);
}

/* ================= PLANTILLAS DE CORREO ================= */
// Clave => [nombre, cuándo se usa, asunto, cuerpo, variables, variables obligatorias, se puede desactivar]
function plantillas_def() {
    $pie = "\n\n—\n{logia}\nEste e-mail foi enviado automaticamente por {app}.";
    return [
        'convocatoria' => ['Convocação para sessão', 'Para cada Irmão convocado, se Convocações tiver o canal E-mail ativado.',
            'Convocação: sessão de {fecha}', "Q∴ Ir∴ {nombre}:\n\nVocê está convocado para a sessão {tipo} em grau de {grado} do dia {fecha} às {hora}.\n\nOrdem do dia:\n{orden_dia}\n\nConfirme sua presença em {enlace}" . $pie,
            ['nombre', 'fecha', 'hora', 'tipo', 'grado', 'orden_dia', 'enlace', 'logia', 'app'], [], true],
        'recordatorio_cuota' => ['Lembrete de mensalidade', 'Enviado pela Tesouraria em Mensalidades e pagamentos → Enviar lembrete, aos Irmãos em débito.',
            'Lembrete de mensalidades pendentes', "Q∴ Ir∴ {nombre}:\n\nLembramos que você possui um saldo pendente de {saldo} ({cuotas} mensalidades).\n\nVocê pode ver os detalhes em sua conta corrente: {enlace}\n\nCaso já tenha pago, desconsidere esta mensagem." . $pie,
            ['nombre', 'saldo', 'cuotas', 'enlace', 'logia', 'app'], [], true],
        'pago_registrado' => ['Pagamento registrado', 'Para o Irmão, quando a Tesouraria registra seu pagamento (se Mensalidades e pagamentos tiver o canal E-mail ativado).',
            'Registramos seu pagamento', "Q∴ Ir∴ {nombre}:\n\nA Tesouraria registrou seu pagamento de {monto} em {fecha}.\n\nSua conta corrente: {enlace}" . $pie,
            ['nombre', 'monto', 'fecha', 'enlace', 'logia', 'app'], [], true],
        'cumpleanos' => ['Felicitações de aniversário', 'No dia do aniversário de cada Irmão ativo, se estiver ativado em Configuração → E-mail.',
            'Feliz aniversário, {nombre}!', "Q∴ Ir∴ {nombre}:\n\nOs Irmãos da {logia} desejam a você um muito feliz aniversário.\n\nT∴ F∴ A∴" . $pie,
            ['nombre', 'logia', 'app'], [], true],
        'aviso' => ['Aviso do sistema', 'Qualquer aviso de uma seção que tenha o canal E-mail ativado (e que não possua um modelo próprio).',
            '{titulo}', "Olá, {nombre}:\n\n{titulo}\n{texto}\n\nVer em {app}: {enlace}" . $pie,
            ['nombre', 'titulo', 'texto', 'enlace', 'logia', 'app'], [], true],
        'clave_restablecida' => ['Senha redefinida', 'Para o usuário, quando um administrador gera uma senha temporária. Não inclui a senha.',
            'Sua senha de {app} foi redefinida', "Olá, {nombre}:\n\nEm {fecha} um administrador gerou uma senha temporária para você acessar {app}. Ela será entregue pessoalmente; ao entrar, você precisará escolher uma senha própria.\n\nSe você não solicitou, entre em contato com a Secretaria." . $pie,
            ['nombre', 'fecha', 'app', 'logia'], [], false],
        'correo_verificar' => ['Verificação do novo e-mail', 'Para o novo e-mail, quando alguém solicita alterar seu e-mail de acesso. Precisa incluir {enlace}.',
            'Confirme seu e-mail de acesso a {app}', "Olá:\n\nVocê solicitou usar este e-mail para acessar {app} ({logia}).\n\nPara confirmá-lo, abra este link com sua sessão iniciada:\n{enlace}\n\nO link funciona apenas uma vez e expira em 24 horas. Se você não solicitou, ignore esta mensagem: sua conta não muda.",
            ['enlace', 'correo_nuevo', 'app', 'logia'], ['enlace'], false],
        'correo_pedido' => ['Aviso de solicitação de troca de e-mail', 'Para o e-mail atual, quando é solicitada a alteração.',
            'Solicitação de troca de e-mail em {app}', "Olá:\n\nFoi solicitada a alteração do e-mail de acesso da sua conta em {app} para {correo_nuevo}. A alteração só é feita quando confirmada a partir desse e-mail.\n\nSe não foi você, acesse o sistema, cancele a solicitação em Meu perfil → E-mail de segurança e altere sua senha.",
            ['correo_nuevo', 'app', 'logia'], ['correo_nuevo'], false],
        'correo_cambiado' => ['Aviso de e-mail alterado', 'Para o e-mail anterior, quando a alteração é confirmada.',
            'O e-mail de acesso da sua conta em {app} foi alterado', "Olá:\n\nEm {fecha} foi confirmada a alteração do e-mail com o qual você acessa {app} ({correo_anterior} → {correo_nuevo}).\n\nA partir de agora os avisos de segurança chegam ao novo e-mail. Se não foi você, entre em contato o quanto antes com um administrador da Loja para recuperar a conta.",
            ['fecha', 'correo_anterior', 'correo_nuevo', 'app', 'logia'], ['correo_nuevo'], false],
    ];
}
function plantilla($clave) {
    $d = plantillas_def()[$clave] ?? null;
    if (!$d) throw new RuntimeException("Modelo de e-mail desconhecido: $clave");
    $r = row('SELECT * FROM plantillas_correo WHERE clave = ?', [$clave]);
    return ['asunto' => $r['asunto'] ?? $d[2], 'cuerpo' => $r['cuerpo'] ?? $d[3], 'activo' => $r ? (bool) $r['activo'] || !$d[6] : true, 'propia' => (bool) $r, 'actualizado' => $r['actualizado'] ?? null];
}
function plantilla_render($txt, array $vars) {
    $rep = []; foreach ($vars as $k => $v) $rep['{' . $k . '}'] = (string) $v;
    return strtr($txt, $rep);
}
// Correo con una plantilla. null si la plantilla está desactivada. Inmediato (avisos de seguridad): true o false según lo aceptó el servidor.
// $encolar (avisos y envíos masivos): queda pendiente en la cola y devuelve true si se encoló.
function correo_plantilla($clave, $to, array $vars, $encolar = false, array $meta = []) {
    $p = plantilla($clave);
    if (!$p['activo']) return null;
    $vars += ['app' => cfg('app_name'), 'logia' => logia_titulo(), 'fecha' => fdate(today())];
    $asunto = mb_substr(trim(preg_replace('/\s+/', ' ', plantilla_render($p['asunto'], $vars))), 0, 200);
    $meta += ['seccion' => $meta['seccion'] ?? '', 'accion' => $meta['accion'] ?? (plantillas_def()[$clave][0] ?? $clave)];
    return $encolar ? correo_encolar($to, $asunto, plantilla_render($p['cuerpo'], $vars), $clave, $meta) : mail_send($to, $asunto, plantilla_render($p['cuerpo'], $vars), $clave, $meta);
}
function plantilla_ejemplo() {
    return ['nombre' => 'João', 'fecha' => fdate(today()), 'hora' => '20:00', 'tipo' => 'ordinária', 'grado' => 'Aprendiz', 'orden_dia' => "1. Abertura\n2. Leitura da ata\n3. Prancha",
        'enlace' => abs_url('dashboard'), 'saldo' => money(25000), 'cuotas' => '2', 'monto' => money(12500), 'titulo' => 'Nova convocação: sessão de ' . fdate(today()),
        'texto' => 'Texto do aviso.', 'correo_nuevo' => 'novo@exemplo.com', 'correo_anterior' => 'anterior@exemplo.com', 'app' => cfg('app_name'), 'logia' => logia_titulo()];
}

// GET|POST /sistema/avisos-correo
function p_avisos_correo() {
    require_perm('sistema/avisos-correo');
    $edit = can('sistema/avisos-correo', 'editar'); $defs = plantillas_def(); $self = 'sistema/avisos-correo';
    $t = get('t') !== '' ? get('t') : post('clave');
    if (is_post()) {
        csrf_check(); require_perm('sistema/avisos-correo', 'editar');
        if (!isset($defs[$t])) redirect($self);
        $d = $defs[$t]; $acc = post('accion');
        if ($acc === 'restablecer') {
            q('DELETE FROM plantillas_correo WHERE clave = ?', [$t]);
            audit('restablecer', 'plantillas_correo', null, $d[0]); flash('O texto original de «' . $d[0] . '» foi restaurado.'); redirect("$self?t=$t");
        }
        $asunto = trim((string) post('asunto')); $cuerpo = str_replace("\r\n", "\n", (string) post('cuerpo'));
        $err = [];
        if ($asunto === '' || mb_strlen($asunto) > 200) $err[] = 'O assunto é obrigatório e tem até 200 caracteres.';
        if (trim($cuerpo) === '' || mb_strlen($cuerpo) > 8000) $err[] = 'O texto é obrigatório e tem até 8000 caracteres.';
        foreach ($d[5] as $v) if (!str_contains($asunto . $cuerpo, '{' . $v . '}')) $err[] = "Precisa incluir a variável {{$v}}.";
        preg_match_all('/\{([a-z_]+)\}/', $asunto . $cuerpo, $m);
        if ($des = array_diff(array_unique($m[1]), $d[4])) $err[] = 'Variáveis desconhecidas por este modelo: ' . implode(', ', array_map(fn($x) => '{' . $x . '}', $des)) . '.';
        if ($err) { foreach ($err as $x) flash($x, 'err'); $_SESSION['plantilla_borrador'] = [$t, $asunto, $cuerpo]; redirect("$self?t=$t"); }
        if ($acc === 'probar') {
            $me = user()['email']; $vars = plantilla_ejemplo();
            $ok = mail_send($me, '[Teste] ' . trim(plantilla_render($asunto, $vars)), plantilla_render($cuerpo, $vars), 'prueba_' . $t, ['seccion' => 'Modelos de e-mail', 'accion' => 'Teste: ' . $d[0]]);
            audit('probar', 'plantillas_correo', null, "{$d[0]} → $me");
            flash($ok ? "O servidor aceitou o teste para $me (com dados de exemplo)." : 'Não foi possível enviar o teste: ' . ($GLOBALS['ENVIO_ULTIMO_ERROR'] ?? '') . ' Os detalhes estão em Sistema → Envios.', $ok ? 'ok' : 'err');
            $_SESSION['plantilla_borrador'] = [$t, $asunto, $cuerpo]; redirect("$self?t=$t");
        }
        $antes = plantilla($t);
        q('DELETE FROM plantillas_correo WHERE clave = ?', [$t]);
        insert('plantillas_correo', ['clave' => $t, 'asunto' => $asunto, 'cuerpo' => $cuerpo, 'activo' => $d[6] ? (post('activo') ? 1 : 0) : 1, 'actualizado' => now(), 'usuario_id' => user()['id']]);
        audit('editar', 'plantillas_correo', null, $d[0], ['asunto' => $antes['asunto'], 'cuerpo' => $antes['cuerpo'], 'activo' => $antes['activo'] ? 'Sim' : 'Não']);
        flash('Modelo salvo.'); redirect("$self?t=$t");
    }
    if (isset($defs[$t])) {
        $d = $defs[$t]; $p = plantilla($t);
        if (($b = $_SESSION['plantilla_borrador'] ?? null) && $b[0] === $t) { [, $p['asunto'], $p['cuerpo']] = $b; } unset($_SESSION['plantilla_borrador']);
        $vars = implode(' ', array_map(fn($v) => '<button type="button" class="chip" data-insertar="{' . e($v) . '}" title="Inserir no texto">{' . e($v) . '}</button>', $d[4]));
        $ej = plantilla_ejemplo();
        $f = ['asunto' => f('Assunto', 'text', ['req' => 1, 'full' => 1, 'maxlen' => 200]), 'cuerpo' => f('Texto', 'textarea', ['req' => 1, 'full' => 1, 'max' => 8000, 'help' => 'Texto simples. As variáveis entre chaves são substituídas ao enviar.'])]
            + ($d[6] ? ['activo' => f('Enviar este e-mail', 'checkbox', ['full' => 1, 'help' => 'Se desligar, este e-mail deixa de ser enviado (o aviso no sino continua).'])] : []);
        $h = '<div class="form-wrap with-aside"><form method="post" class="form-main" id="f-plant">' . csrf_field() . '<input type="hidden" name="clave" value="' . e($t) . '">'
            . form_section($d[0], '<p class="muted full-row">' . e($d[1]) . '</p>' . form_fields_html($f, array_keys($f), ['asunto' => $p['asunto'], 'cuerpo' => $p['cuerpo'], 'activo' => $p['activo'] ? 1 : 0])
                . '<div class="full-row"><span class="lbl">Variáveis</span><div class="chips" data-insertar-en="cuerpo">' . $vars . '</div>' . ($d[5] ? '<small class="help">Obrigatória: ' . e(implode(', ', array_map(fn($x) => '{' . $x . '}', $d[5]))) . '.</small>' : '') . '</div>', 'mail')
            . ($edit ? '<div class="form-actions"><a class="btn ghost" href="' . e(url($self)) . '">Voltar</a>'
                . ($p['propia'] ? '<button class="btn ghost" name="accion" value="restablecer" formnovalidate onclick="return confirm(\'Voltar ao texto original?\')">' . icon('refresh') . 'Texto original</button>' : '')
                . '<button class="btn ghost" name="accion" value="probar">' . icon('send') . 'Enviar um teste para mim</button><button class="btn" name="accion" value="guardar">' . icon('save') . 'Salvar</button></div>' : '')
            . '</form><aside class="card panel plant-prev"><div class="panel-head"><h3>Pré-visualização</h3><small class="muted">com dados de exemplo</small></div>'
            . '<div class="sec-body"><p><b data-prev-asunto>' . e(plantilla_render($p['asunto'], $ej)) . '</b></p><pre class="mail-prev" data-prev-cuerpo>' . e(plantilla_render($p['cuerpo'], $ej)) . '</pre></div>'
            . '<script type="application/json" id="plant-ej">' . json_encode($ej, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script></aside></div>';
        if (!$edit) $h = str_replace(['<input ', '<textarea '], ['<input disabled ', '<textarea disabled '], $h);
        render('page', ['title' => $d[0], 'html' => $h, 'crumb_trail' => [[$self, 'Modelos de e-mail']]]);
        return;
    }
    $rows = [];
    foreach ($defs as $k => $d) {
        $p = plantilla($k);
        $rows[] = ['<a class="ul" href="' . e(url("$self?t=$k")) . '"><strong>' . e($d[0]) . '</strong></a><br><small class="muted">' . e($d[1]) . '</small>',
            e($p['asunto']), $p['activo'] ? badge('Ativo', 'green') : badge('Desativado', 'gray'), $p['propia'] ? '<span class="muted small">Editado em ' . e(fdatetime($p['actualizado'])) . '</span>' : '<span class="muted small">Texto original</span>'];
    }
    $h = '<div class="form-wrap"><p class="muted">Textos dos e-mails enviados pelo sistema. As variáveis entre chaves (por exemplo {nombre} ou {fecha}) são preenchidas no envio. As seções que enviam avisos por e-mail são escolhidas em <a class="ul" href="' . e(url('sistema/configuracion/notificaciones')) . '">Configuração → Notificações</a>.</p>'
        . '<section class="card panel">' . table_html(['E-mail', 'Assunto', 'Estado', ''], $rows) . '</section></div>';
    page('Modelos de e-mail', $h);
}

/* ================= REGISTRO DE ENVÍOS (correo y Telegram) ================= */
// «Aceptado por el servidor» quiere decir eso: el servidor SMTP (o mail(), o Telegram) lo recibió. No sabemos si llegó: los rebotes se marcan a mano.
const CORREO_ESTADOS = ['pendiente' => ['Pendente', 'soft-blue'], 'aceptado' => ['Aceito pelo servidor', 'soft-green'], 'fallido' => ['Falhou', 'soft-red'], 'rebotó' => ['Marcado como devolvido', 'soft-amber']];
const ENVIO_CANALES = ['correo' => 'E-mail', 'telegram' => 'Telegram'];
function correos_filtros() {
    $w = []; $p = []; $chips = [];
    $d = get('f_fecha_desde'); $hh = get('f_fecha_hasta');
    if ($d === '' && $hh === '' && !get('f_all')) { $d = date('Y-m-d', strtotime('-30 days')); $hh = today(); }
    if ($d !== '') { $w[] = 'c.fecha >= ?'; $p[] = $d; }
    if ($hh !== '') { $w[] = 'c.fecha <= ?'; $p[] = $hh . ' 99'; }
    if ($d !== '' || $hh !== '') $chips[] = ['Data: ' . ($d ? fdate($d) : '…') . ' até ' . ($hh ? fdate($hh) : '…'), ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'p' => null]];
    if (($q = get('q')) !== '') { $w[] = '(c.destinatario LIKE ? OR c.asunto LIKE ? OR c.seccion LIKE ? OR c.accion LIKE ?)'; array_push($p, "%$q%", "%$q%", "%$q%", "%$q%"); }
    if (($s = get('f_estado')) !== '' && isset(CORREO_ESTADOS[$s])) { $w[] = 'c.estado = ?'; $p[] = $s; $chips[] = ['Estado: ' . CORREO_ESTADOS[$s][0], ['f_estado' => null, 'p' => null]]; }
    if (($s = get('f_canal')) !== '' && isset(ENVIO_CANALES[$s])) { $w[] = 'c.canal = ?'; $p[] = $s; $chips[] = ['Canal: ' . ENVIO_CANALES[$s], ['f_canal' => null, 'p' => null]]; }
    $tipos = correo_tipos();
    if (($s = get('f_tipo')) !== '') { $w[] = 'c.tipo = ?'; $p[] = $s; $chips[] = ['Tipo: ' . ($tipos[$s] ?? $s), ['f_tipo' => null, 'p' => null]]; }
    return ['FROM correos c LEFT JOIN usuarios u ON u.id = c.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id' . ($w ? ' WHERE ' . implode(' AND ', $w) : ''), $p, $chips, $d, $hh];
}
function correo_tipos() {
    $n = array_map(fn($d) => $d[0], plantillas_def()) + ['verificacion_correo' => 'Verificação do novo e-mail', 'aviso_cambio_correo' => 'Aviso de solicitação de troca de e-mail', 'aviso_correo_cambiado' => 'Aviso de e-mail alterado',
        'telegram' => 'Mensagem do Telegram', 'prueba_correo' => 'Teste de e-mail'];
    $o = []; foreach (rows('SELECT DISTINCT tipo FROM correos WHERE tipo IS NOT NULL AND tipo <> \'\'') as $r) $o[$r['tipo']] = str_starts_with($r['tipo'], 'prueba_') ? 'Teste: ' . ($n[substr($r['tipo'], 7)] ?? substr($r['tipo'], 7)) : ($n[$r['tipo']] ?? $r['tipo']);
    asort($o); return $o;
}
// GET /sistema/correos: registro de envíos (correo y Telegram).
function p_correos() {
    require_perm('sistema/correos');
    $edit = can('sistema/correos', 'editar'); $self = 'sistema/correos';
    if (is_post()) {
        csrf_check(); require_perm('sistema/correos', 'editar');
        $c = row('SELECT * FROM correos WHERE id = ?', [(int) post('id')]);
        if ($c && post('accion') === 'rebote' && $c['estado'] === 'aceptado' && $c['canal'] === 'correo') {
            update('correos', ['estado' => 'rebotó', 'notas' => mb_substr(trim((string) post('notas')), 0, 250)], $c['id']);
            audit('editar', 'correos', $c['id'], "marcado como devolvido: {$c['destinatario']}"); flash('O e-mail foi marcado como devolvido.');
        } elseif ($c && post('accion') === 'quitar_rebote' && $c['estado'] === 'rebotó') {
            update('correos', ['estado' => 'aceptado', 'notas' => null], $c['id']);
            audit('editar', 'correos', $c['id'], "marcação de devolução removida: {$c['destinatario']}"); flash('A marcação de devolução foi removida.');
        }
        redirect($self . (post('_qs') ? '?' . post('_qs') : ''));
    }
    [$from, $p, $chips, $d, $hh] = correos_filtros(); $tipos = correo_tipos();
    $sorts = ['fecha' => 'c.id', 'destinatario' => 'c.destinatario', 'asunto' => 'c.asunto', 'estado' => 'c.estado'];
    [$sort, $dir] = sort_state($sorts, 'fecha'); $order = $sorts[$sort] . " $dir, c.id DESC";
    if (get('export') === 'csv') {
        audit('exportar', 'correos', null, 'CSV' . ($chips ? ': ' . implode(' · ', array_column($chips, 0)) : ''));
        csv_out('envios', ['Data', 'Canal', 'Seção', 'Ação', 'Destinatário', 'Assunto', 'Tipo', 'Estado', 'Tentativas', 'Última tentativa', 'Motivo da falha ou nota', 'Originado por'], array_map(fn($r) => [fdatetime($r['fecha']),
            ENVIO_CANALES[$r['canal']] ?? $r['canal'], $r['seccion'], $r['accion'], $r['destinatario'], $r['asunto'], $tipos[$r['tipo']] ?? $r['tipo'], CORREO_ESTADOS[$r['estado']][0] ?? $r['estado'], (int) $r['intentos'],
            fdatetime($r['enviado']), $r['error'] ?: $r['notas'], $r['usuario_id'] ? nombre_corto($r) : 'Sistema'], rows("SELECT c.*, u.email, h.apellido, h.nombres $from ORDER BY $order", $p)));
    }
    $tot = row("SELECT COUNT(*) n, SUM(CASE WHEN c.estado = 'aceptado' THEN 1 ELSE 0 END) ok, SUM(CASE WHEN c.estado = 'fallido' THEN 1 ELSE 0 END) mal, SUM(CASE WHEN c.estado = 'rebotó' THEN 1 ELSE 0 END) reb,
        SUM(CASE WHEN c.estado = 'pendiente' THEN 1 ELSE 0 END) pen $from", $p);
    $total = (int) $tot['n'];
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("SELECT c.*, u.email, h.apellido, h.nombres $from ORDER BY $order LIMIT $per OFFSET $off", $p);
    $qs = e(http_build_query(array_diff_key($_GET, ['p' => 1])));
    $menu = '<div class="dd-label">Filtros</div>' . dd_range('Filtrar por data', 'f_fecha', $d !== '' || $hh !== '' ? [$d, $hh] : null)
        . dd_filter('Filtrar por canal', 'f_canal', ENVIO_CANALES, get('f_canal'))
        . dd_filter('Filtrar por estado', 'f_estado', array_map(fn($x) => $x[0], CORREO_ESTADOS), get('f_estado')) . dd_filter('Filtrar por tipo', 'f_tipo', $tipos, get('f_tipo'))
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>' . dd_per($per, $auto);
    $h = '<div class="cards">' . card('Envios', (string) $total, 'no período', '') . card('Aceitos pelo servidor', (string) (int) $tot['ok'], 'não confirma que tenham chegado', 'green')
        . card('Pendentes', (string) (int) $tot['pen'], 'na fila', (int) $tot['pen'] ? 'blue' : '') . card('Falharam', (string) (int) $tot['mal'], 'após as tentativas', (int) $tot['mal'] ? 'red' : '')
        . card('Devolvidos', (string) (int) $tot['reb'], 'marcados manualmente', (int) $tot['reb'] ? 'amber' : '') . '</div>'
        . '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar por destinatário, assunto ou seção…') . '<div class="spacer"></div>' . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'f_estado' => null, 'f_tipo' => null, 'f_canal' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table"><thead><tr><th class="c-menu"></th>' . sort_th('Data', 'fecha', $sort, $dir) . '<th>Canal</th><th>Seção e ação</th>' . sort_th('Destinatário', 'destinatario', $sort, $dir)
        . sort_th('Assunto', 'asunto', $sort, $dir, 'wide') . sort_th('Estado', 'estado', $sort, $dir) . '<th class="num">Tentativas</th></tr></thead><tbody>';
    foreach ($list as $r) {
        $m = '';
        if ($edit && $r['estado'] === 'aceptado' && $r['canal'] === 'correo') $m = '<form method="post" class="dd-form">' . csrf_field() . '<input type="hidden" name="_qs" value="' . $qs . '"><input type="hidden" name="accion" value="rebote"><input type="hidden" name="id" value="' . (int) $r['id'] . '">'
            . '<input name="notas" maxlength="250" placeholder="Motivo (opcional)" aria-label="Motivo da devolução"><button>' . icon('reply') . 'Marcar como devolvido</button></form>';
        if ($edit && $r['estado'] === 'rebotó') $m = '<form method="post">' . csrf_field() . '<input type="hidden" name="_qs" value="' . $qs . '"><input type="hidden" name="accion" value="quitar_rebote"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button>' . icon('check') . 'Remover marcação de devolvido</button></form>';
        [$el, $ec] = CORREO_ESTADOS[$r['estado']] ?? [$r['estado'], 'soft-gray'];
        $nota = $r['error'] ?: $r['notas'];
        $sa = trim(($r['seccion'] ?: '') . ($r['seccion'] && $r['accion'] ? ' · ' : '') . ($r['accion'] ?: ($tipos[$r['tipo']] ?? $r['tipo'])));
        $prox = $r['estado'] === 'pendiente' && $r['proximo'] && $r['proximo'] > now() ? '<br><small class="muted">Próxima tentativa: ' . e(fdatetime($r['proximo'])) . '</small>' : '';
        $h .= '<tr><td class="c-menu">' . row_menu($m) . '</td><td class="nowrap">' . e(fdatetime($r['fecha'])) . '</td><td>' . e(ENVIO_CANALES[$r['canal']] ?? $r['canal']) . '</td>'
            . '<td class="small">' . e($sa) . '</td><td>' . e($r['destinatario']) . '</td>'
            . '<td class="wide">' . e($r['asunto']) . ($r['usuario_id'] ? '<br><small class="muted">Originado por ' . e(nombre_corto($r)) . '</small>' : '') . '</td>'
            . '<td><span class="st-badge ' . $ec . '"' . ($nota ? ' title="' . e($nota) . '"' : '') . '>' . e($el) . '</span>' . ($nota ? '<br><small class="muted">' . e(mb_strimwidth($nota, 0, 90, '…')) . '</small>' : '') . $prox . '</td>'
            . '<td class="num">' . (int) $r['intentos'] . '</td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="8">' . empty_state('Não há envios para esta busca ou filtros', 'mail') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'envios') . '</section>'
        . '<p class="muted small">Envio por: <b>' . e(correo_transporte_txt()) . '</b>. «Aceito pelo servidor» significa que o servidor de e-mail (ou Telegram) o recebeu para entrega: não confirma que tenha chegado. '
        . 'Os avisos e envios em massa aguardam na fila e saem logo após o carregamento da página ou pela tarefa agendada; se falharem, são tentados novamente após 1, 5 e 15 minutos e depois ficam como «Falhou» com o motivo. '
        . 'As devoluções (endereços inexistentes ou caixas cheias) chegam depois à caixa do remetente: são marcadas manualmente no menu de cada e-mail; não são detectadas automaticamente.</p>';
    page('Envios', $h);
}

/* ================= RECORDATORIO DE CUOTA ================= */
// Lo usa Cuotas y pagos (accion=recordatorio): un correo a cada Hermano activo con deuda y correo cargado. Quedan en la cola: la página responde al instante.
// Devuelve [encolados, sin correo, plantilla activa].
function recordatorio_cuotas_enviar() {
    $n = 0; $sin = 0;
    $cuota = (float) setting('cuota_monto', 0);
    foreach (rows("SELECT h.*, u.email uemail FROM hermanos h LEFT JOIN usuarios u ON u.hermano_id = h.id AND u.activo = 1 WHERE h.estado = 'activo'") as $x) {
        $s = saldo_hermano($x['id']); if ($s >= 0) continue;
        $to = filter_var($x['uemail'] ?? '', FILTER_VALIDATE_EMAIL) ? $x['uemail'] : (filter_var($x['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $x['email'] : '');
        if (!$to) { $sin++; continue; }
        $ok = correo_plantilla('recordatorio_cuota', $to, ['nombre' => $x['nombres'], 'saldo' => money(-$s), 'cuotas' => $cuota > 0 ? (string) (int) ceil(-$s / $cuota) : '—',
            'enlace' => abs_url('tesoreria/tesoro/hermano/' . $x['id'])], true, ['seccion' => 'Mensalidades e pagamentos', 'accion' => 'Lembrete de mensalidade', 'usuario_dest' => val('SELECT id FROM usuarios WHERE hermano_id = ?', [$x['id']])]);
        if ($ok === null) return [0, 0, false];
        if ($ok) $n++;
    }
    return [$n, $sin, true];
}

/* ================= TAREAS DIARIAS ================= */
// Corren una vez por día (con el cron de bin/tareas.php o, si no hay cron, después de responder el primer pedido del día).
// Cada tarea deja en el Registro técnico cuándo corrió y su resultado. Devuelve null si hoy ya corrieron.
function tareas_diarias($forzar = false) {
    $hoy = today();
    if (!$forzar && setting('tareas_dia') === $hoy) return null;
    setting_set('tareas_dia', $hoy);
    $res = [];
    $tarea = function ($clave, $nombre, callable $fn) use (&$res) {
        $t0 = microtime(true);
        try { $r = $fn(); $res[$clave] = $r; registro('info', 'tareas', "$nombre: $r[1]", ['tarea' => $clave, 'resultado' => $r[0], 'duracion_ms' => (int) round((microtime(true) - $t0) * 1000)]); }
        catch (Throwable $e) { $res[$clave] = [null, $e->getMessage()]; registro('error', 'tareas', "$nombre falhou: " . $e->getMessage(), ['tarea' => $clave]); }
    };
    $tarea('cumpleanos', 'Felicitações de aniversário', function () use ($hoy) {
        if (!setting('correo_cumpleanos')) return [0, 'desligadas em Configuração → E-mail'];
        $n = 0;
        foreach (rows("SELECT h.id, h.nombres, h.email, u.id uid, u.email uemail FROM hermanos h LEFT JOIN usuarios u ON u.hermano_id = h.id AND u.activo = 1
                WHERE h.estado = 'activo' AND h.nacimiento IS NOT NULL AND substr(h.nacimiento, 6, 5) = ?", [substr($hoy, 5, 5)]) as $x) {
            $to = filter_var($x['uemail'] ?? '', FILTER_VALIDATE_EMAIL) ? $x['uemail'] : (filter_var($x['email'] ?? '', FILTER_VALIDATE_EMAIL) ? $x['email'] : '');
            // Si dos procesos arrancan la tarea a la vez, el registro de envíos evita mandar el saludo dos veces.
            if (!$to || val("SELECT COUNT(*) FROM correos WHERE tipo = 'cumpleanos' AND destinatario = ? AND fecha >= ?", [$to, $hoy])) continue;
            if (correo_plantilla('cumpleanos', $to, ['nombre' => $x['nombres']], true, ['seccion' => 'Tarefas diárias', 'accion' => 'Felicitações de aniversário', 'usuario_dest' => $x['uid']])) $n++;
        }
        return [$n, "$n felicitações na fila de envios"];
    });
    if (function_exists('adjuntos_temp_limpiar')) $tarea('adjuntos', 'Limpeza de anexos temporários', fn() => [$n = adjuntos_temp_limpiar(), "$n anexos com mais de 24 horas excluídos"]);
    if (function_exists('aguila_limpiar')) $tarea('aguila', 'Limpeza do histórico da Águia Bicéfala', fn() => [$n = aguila_limpiar(), "$n conversas com mais de " . AGUILA_RETENCION . " dias excluídas"]);
    if (function_exists('reservas_limpiar')) $tarea('reservas', 'Limpeza de reservas de edição', fn() => [$n = reservas_limpiar(), "$n reservas expiradas excluídas"]);
    $tarea('envios', 'Limpeza do registro de envios', function () {
        // El texto de los envíos que fallaron se guarda 30 días (para revisar el motivo); después se borra. El registro queda.
        $n = q("UPDATE correos SET cuerpo = NULL WHERE cuerpo IS NOT NULL AND estado <> 'pendiente' AND fecha < ?", [date('Y-m-d', strtotime('-30 days'))])->rowCount();
        return [$n, "$n textos de envios antigos excluídos"];
    });
    return $res;
}

// Variables de la plantilla «convocatoria» para una tenida.
function convocatoria_vars(array $t, $id) {
    return ['fecha' => fdate($t['fecha']), 'hora' => $t['hora'] ?: '—', 'tipo' => mb_strtolower((string) ($t['tipo'] ?? '')), 'grado' => GRADOS[(int) ($t['grado'] ?? 1)] ?? 'Aprendiz',
        'orden_dia' => trim((string) ($t['orden_dia'] ?? '')) ?: '—', 'enlace' => abs_url("tenidas/convocatorias/$id")];
}
