<?php
// Cuenta (perfil), Sistema (auditoría, notificaciones, configuración, mesa de ayuda, guía, usuarios, permisos, novedades, acerca de).

/* ================= Textos legibles de auditoría ================= */
function nombre_corto($r) { return !empty($r['apellido']) ? trim(($r['nombres'] ?? '') . ' ' . $r['apellido']) : ($r['email'] ?? 'Sistema'); }
function seccion_de($entidad, $detalle = '') {
    $m = ['usuarios' => 'Usuários', 'hermanos' => 'Irmãos', 'movimientos' => 'Tesouraria', 'cuotas' => 'Tesouraria', 'pagos' => 'Tesouraria', 'tenidas' => 'Sessões', 'asistencias' => 'Sessões',
        'hechos' => 'Fatos relevantes', 'eventos' => 'Calendário', 'galeria' => 'Galeria', 'galeria_fotos' => 'Galeria',
        'hermano_complementarios' => 'Irmãos', 'hermano_documentos' => 'Documentação de Irmãos', 'resoluciones' => 'Resoluções', 'incorporaciones' => 'Incorporações', 'actividad' => 'Atividade',
        'cargo_asignaciones' => 'Cargos', 'miembros_especiales' => 'Membros especiais', 'delegados' => 'Delegados', 'elecciones' => 'Eleições', 'documentos' => 'Biblioteca',
        'inventario' => 'Inventário', 'acciones_filantropicas' => 'Ações filantrópicas', 'admisiones' => 'Admissões', 'afiliaciones' => 'Filiações', 'correspondencia' => 'Correspondência',
        'config' => 'Configuração', 'notif_config' => 'Configuração', 'permisos' => 'Permissões', 'notificaciones' => 'Notificações', 'tickets' => 'Central de ajuda', 'catalogos' => 'Administração',
        'cargos' => 'Administração', 'perfil' => 'Meu perfil', 'logia' => 'Informação', 'admision_aplomos' => 'Admissões', 'admision_votaciones' => 'Admissões',
        'conversaciones' => 'Mensageria', 'mensajes' => 'Mensageria', 'balance' => 'Balanço anual', 'aguila' => 'Águia Bicéfala', 'aguila_conversaciones' => 'Águia Bicéfala'];
    if ($entidad === 'movimientos' && str_contains((string) $detalle, '"beneficencia"')) return 'Hospitalaria';
    if (isset($m[$entidad])) return $m[$entidad];
    foreach (all_modules() as $path => $label) if (str_ends_with($path, '/' . $entidad)) return $label;
    return ucfirst(str_replace(['_', '-'], ' ', (string) $entidad));
}
function accion_label($a) {
    return ['login' => 'Início de sessão', 'logout' => 'Encerramento de sessão', 'login_fallido' => 'Tentativa de acesso falha', 'crear' => 'Criar', 'editar' => 'Editar', 'borrar' => 'Excluir',
        'exportar' => 'Exportar', 'importar' => 'Importar', 'cambiar_clave' => 'Alterar senha', 'notificar' => 'Notificar', 'crear_usuarios' => 'Criar', 'iniciar' => 'Iniciação',
        'afiliar' => 'Filiação', 'restablecer' => 'Restaurar', '2fa' => 'Dois fatores', 'votar' => 'Votar', 'responder' => 'Responder',
        'plantilla' => 'Baixar modelo', 'vista_previa' => 'Pré-visualização de importação', 'difundir' => 'Difusão', 'correo_solicitar' => 'Solicitar troca de e-mail',
        'correo_reenviar' => 'Reenviar verificação', 'correo_cancelar' => 'Cancelar troca de e-mail', 'correo_verificar' => 'Verificar e-mail', 'ver' => 'Ver', 'descargar' => 'Baixar', 'subir' => 'Enviar',
        'reset_clave' => 'Redefinir senha', 'vincular' => 'Vincular', 'desvincular' => 'Desvincular', 'probar' => 'Teste', 'cambiar_logia' => 'Trocar de Loja', 'consultar' => 'Consultar', 'ayuda' => 'Ajuda da tela', 'buscar' => 'Buscar', 'preguntar' => 'Perguntar', 'valorar' => 'Avaliar', 'reportar' => 'Reportar', 'migrar' => 'Migrar', 'descartar' => 'Descartar', 'editar_igual' => 'Editar mesmo assim (outro estava editando)', 'recordatorio' => 'Lembrete'][$a] ?? ucfirst(str_replace('_', ' ', (string) $a));
}
// «Cuota de diciembre» del 05/12/2026 por $ 157.000,00
function audit_resumen($data) {
    if (is_string($data)) $data = json_decode($data, true) ?: [];
    if (!is_array($data)) return '';
    $p = [];
    if (!empty($data['apellido'])) $p[] = '«' . nombre_h($data) . '»';
    else foreach (['titulo', 'concepto', 'asunto', 'nombre', 'item', 'descripcion', 'texto'] as $k)
        if (!empty($data[$k]) && is_string($data[$k])) { $t = trim(preg_replace('/\s+/', ' ', $data[$k])); $p[] = '«' . (mb_strlen($t) > 60 ? mb_substr($t, 0, 60) . '…' : $t) . '»'; break; }
    if (!empty($data['hermano_id']) && empty($data['apellido'])) $p[] = 'de ' . hermano_nombre($data['hermano_id']);
    foreach (['fecha', 'inicio', 'desde', 'fecha_solicitud'] as $k) if (!empty($data[$k]) && is_string($data[$k])) { $p[] = 'de ' . fdate(substr($data[$k], 0, 10)); break; }
    if (isset($data['monto']) && $data['monto'] !== '' && $data['monto'] !== null) $p[] = 'por ' . money($data['monto']);
    return implode(' ', $p);
}
function audit_desc($r) {
    $sec = seccion_de($r['entidad'], $r['detalle']);
    switch ($r['accion']) {
        case 'login': return 'Acessou com seu login pessoal';
        case 'logout': return 'Encerrou a sessão';
        case 'login_fallido': return 'Tentativa de acesso falha' . ($r['detalle'] ? ' com ' . $r['detalle'] : '');
        case 'exportar': return 'Exportou a lista de ' . mb_strtolower($sec);
        case 'importar': return 'Importou registros em ' . $sec . ($r['detalle'] ? ': ' . $r['detalle'] : '');
        case 'cambiar_clave': return 'Alterou sua senha';
        case 'crear': case 'editar': case 'borrar':
            $n = ['movimientos' => ['lançamento da tesouraria', 0], 'hermanos' => ['Irmão', 0], 'tenidas' => ['sessão', 1], 'hechos' => ['fato relevante', 0], 'eventos' => ['evento', 0],
                'galeria' => ['imagem', 1], 'resoluciones' => ['resolução', 1], 'documentos' => ['documento', 0], 'admisiones' => ['candidato', 0], 'afiliaciones' => ['filiação', 1],
                'usuarios' => ['usuário', 0], 'cargo_asignaciones' => ['cargo', 0], 'incorporaciones' => ['incorporação', 1], 'tickets' => ['chamado', 0], 'actividad' => ['alteração de estado', 0],
                'correspondencia' => ['correspondência', 1], 'inventario' => ['item de inventário', 0], 'cuotas' => ['mensalidade', 1], 'pagos' => ['pagamento', 0]][$r['entidad']] ?? ['registro', 0];
            $art = $r['accion'] === 'crear' ? ($n[1] ? 'uma' : 'um') : ($n[1] ? 'a' : 'o');
            $v = ['crear' => 'Criou', 'editar' => 'Modificou', 'borrar' => 'Excluiu'][$r['accion']];
            $res = audit_resumen($r['detalle']);
            if ($n[0] === 'registro') return "$v $art registro em $sec" . ($res ? " $res" : '');
            return "$v $art {$n[0]}" . ($res ? " $res" : ($r['detalle'] && !str_starts_with($r['detalle'], '{') ? ': ' . $r['detalle'] : ''));
        default:
            $d = (string) $r['detalle'];
            return accion_label($r['accion']) . ($d !== '' && !str_starts_with($d, '{') ? ': ' . $d : ($d ? ' ' . audit_resumen($d) : ''));
    }
}
// Detalle de un registro de auditoría en lista clave: valor
function audit_detail_html($detalle) {
    $d = json_decode((string) $detalle, true);
    if (!is_array($d)) return $detalle !== '' && $detalle !== null ? '<p>' . e($detalle) . '</p>' : '<p class="muted">Sem dados adicionais.</p>';
    $h = '<ul class="info-list kv-list">';
    foreach ($d as $k => $v) $h .= '<li><span class="muted">' . e(ucfirst(str_replace('_', ' ', (string) $k))) . '</span><b>' . e(is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE)) . '</b></li>';
    return $h . '</ul>';
}

/* ================= MI PERFIL ================= */
// Clave nueva: de 12 caracteres a 72 bytes (bcrypt ignora lo que pasa de 72 bytes: una clave más larga se cortaría sin avisar),
// con mayúscula, minúscula, número y símbolo. Las claves que ya existen siguen valiendo aunque no cumplan.
const PW_MAX_BYTES = 72;
function pw_rules_ok($pw) {
    return mb_strlen($pw) >= 12 && strlen($pw) <= PW_MAX_BYTES && preg_match('/[A-ZÁÀÂÃÉÊÍÓÔÕÚÜÇÑ]/u', $pw) && preg_match('/[a-záàâãéêíóôõúüçñ]/u', $pw) && preg_match('/\d/', $pw) && preg_match('/[^A-Za-z0-9ÁÀÂÃÉÊÍÓÔÕÚÜÇÑáàâãéêíóôõúüçñ]/u', $pw);
}
function p_cambiar_clave() { redirect('perfil?tab=clave'); }

function p_perfil() {
    $u = user(); $uid = (int) $u['id'];
    $tabs = ['datos' => 'Meus dados', 'clave' => 'Senha', '2fa' => 'Autenticação em dois fatores', 'telegram' => 'Telegram', 'correo' => 'E-mail de segurança', 'logias' => 'Minhas Lojas'];
    $tab = get('tab', 'datos'); if (!isset($tabs[$tab])) $tab = 'datos';
    $us = row('SELECT * FROM usuarios WHERE id = ?', [$uid]);
    $x = $u['hermano_id'] ? row('SELECT * FROM hermanos WHERE id = ?', [$u['hermano_id']]) : null;
    $back = fn($t, $msg = null, $type = 'ok') => [$msg ? flash($msg, $type) : null, redirect('perfil?tab=' . $t)];
    $pwOk = fn() => password_verify(post('actual'), $us['pass_hash']);

    if (is_post()) {
        csrf_check();
        switch (post('accion')) {
            case 'foto':
                if (!$x) $back('datos');
                // Las fotos nuevas se guardan fuera de public/ y se ven sólo con sesión iniciada (GET /perfil/avatar/{id}).
                try { $pf = privado_guardar('foto', 'avatares', ['jpg', 'jpeg', 'png', 'webp'], 5); } catch (RuntimeException $ex) { $back('datos', $ex->getMessage(), 'err'); }
                if (!empty($pf)) {
                    update('hermanos', ['foto' => 'p:' . $pf[0]], $x['id']); audit('editar', 'perfil', $x['id'], 'foto');
                    if (archivo_privado($x['foto'])) privado_borrar('avatares', archivo_nombre($x['foto']));
                }
                $back('datos', 'Foto atualizada.');
            case 'datos':
                if (!$x) $back('datos');
                $f = contacto_fields(true) + domicilio_fields(true); $data = []; $err = [];
                foreach ($f as $k => $fd) { $data[$k] = post($k); if (!empty($fd['req']) && $data[$k] === '') $err[] = $fd['label']; }
                foreach (['email', 'otro_email'] as $k) if ($data[$k] !== '' && !filter_var($data[$k], FILTER_VALIDATE_EMAIL)) $err[] = $f[$k]['label'] . ' (não é válido)';
                if ($err) $back('datos', 'Verifique: ' . implode(', ', $err) . '.', 'err');
                $data['direccion'] = direccion_txt($data);
                update('hermanos', $data, $x['id']); audit('editar', 'perfil', $x['id'], json_encode($data, JSON_UNESCAPED_UNICODE));
                $back('datos', 'Seus dados foram salvos.');
            case '2fa_cancelar': // abandona la activación a medio hacer (la clave generada se descarta)
                unset($_SESSION['totp_new']); $back('2fa');
            case '2fa_recovery': // regenera los códigos de recuperación: los anteriores dejan de servir
                if (empty($us['totp_activo'])) $back('2fa', 'Primeiro ative a autenticação em dois fatores.', 'err');
                if (!$pwOk()) $back('2fa', 'A senha atual não está correta.', 'err');
                $_SESSION['totp_codigos'] = recuperacion_generar($uid); audit('2fa', 'usuarios', $uid, 'códigos de recuperação gerados novamente');
                $back('2fa', 'Geramos novos códigos de recuperação. Os anteriores não funcionam mais.');
            case 'clave':
                if (!$pwOk()) $back('clave', 'A senha atual não está correta.', 'err');
                if (strlen(post('nueva')) > PW_MAX_BYTES) $back('clave', 'A nova senha é longa demais: pode ter até 72 bytes (cerca de 72 caracteres sem acento; letras acentuadas e símbolos especiais ocupam mais).', 'err');
                if (!pw_rules_ok(post('nueva'))) $back('clave', 'A nova senha não cumpre os requisitos.', 'err');
                if (post('nueva') !== post('repetir')) $back('clave', 'As senhas não coincidem.', 'err');
                update('usuarios', ['pass_hash' => password_hash(post('nueva'), PASSWORD_DEFAULT), 'clave_temporal' => 0], $uid); audit('cambiar_clave', 'usuarios', $uid);
                $back('clave', 'Sua senha foi alterada com sucesso.');
            case '2fa':
                if (post('paso') === 'confirmar') {
                    $sec = $_SESSION['totp_new'] ?? '';
                    if (!$sec || !totp_verify($sec, post('codigo'))) $back('2fa', 'O código não está correto. Confira a hora do telefone e tente com o novo código.', 'err');
                    update('usuarios', ['totp_secret' => $sec, 'totp_activo' => 1], $uid); unset($_SESSION['totp_new']); audit('2fa', 'usuarios', $uid, 'ativada');
                    $_SESSION['totp_codigos'] = recuperacion_generar($uid);
                    $back('2fa', 'Autenticação em dois fatores ativada. A partir de agora pediremos o código ao entrar.');
                }
                if (post('paso') === 'cancelar') { unset($_SESSION['totp_new']); $back('2fa'); } // forma anterior de 2fa_cancelar
                if (!$pwOk()) $back('2fa', 'A senha atual não está correta.', 'err');
                if (post('modo') === 'desactivar') {
                    update('usuarios', ['totp_secret' => null, 'totp_activo' => 0, 'totp_recuperacion' => null], $uid); audit('2fa', 'usuarios', $uid, 'desativada');
                    $back('2fa', 'Autenticação em dois fatores desativada.');
                }
                $_SESSION['totp_new'] = b32_encode(random_bytes(20));
                $back('2fa');
            case 'telegram':
                if (post('modo') === 'desvincular') { update('usuarios', ['telegram_chat' => null, 'telegram_codigo' => null], $uid); audit('desvincular', 'telegram', $uid, 'Telegram desvinculado', null, $x['id'] ?? null); $back('telegram', 'Telegram desvinculado.'); }
                if (post('modo') === 'probar') {
                    $ok = $us['telegram_chat'] && telegram_send($us['telegram_chat'], 'Mensagem de teste de <b>' . e(cfg('app_name')) . '</b>: os avisos chegam por aqui.', ['seccion' => 'Meu perfil', 'accion' => 'Teste do Telegram', 'usuario_dest' => $uid]);
                    audit('probar', 'telegram', $uid, 'mensagem de teste: ' . ($ok ? 'aceita' : 'falhou'), null, $x['id'] ?? null);
                    $back('telegram', $ok ? 'Enviamos uma mensagem de teste pelo Telegram.' : 'Não foi possível enviar o teste: ' . ($GLOBALS['ENVIO_ULTIMO_ERROR'] ?? 'o chat não está vinculado.'), $ok ? 'ok' : 'err');
                }
                update('usuarios', ['telegram_codigo' => strtoupper(bin2hex(random_bytes(5)))], $uid);
                audit('vincular', 'telegram', $uid, 'código de vinculação gerado', null, $x['id'] ?? null);
                $back('telegram');
            case 'predeterminada':
                $pred = post('pred');
                $ok = $pred === '' || $pred === 'local' || val("SELECT COUNT(*) FROM usuario_logias WHERE id = ? AND usuario_id = ? AND estado = 'activa'", [(int) $pred, $uid]);
                if (!$ok) $back('logias', 'Você só pode escolher uma Loja onde sua conta esteja credenciada e ativa.', 'err');
                update('usuarios', ['logia_pred' => $pred], $uid); audit('editar', 'usuarios', $uid, 'loja padrão: ' . ($pred ?: 'nenhuma'));
                $back('logias', 'Você salvou sua Loja padrão.');
            case 'acreditar':
                $_SESSION['acr'] = array_values(array_filter($_SESSION['acr'] ?? [], fn($t) => $t > time() - 900));
                if (count($_SESSION['acr']) >= 5) $back('logias', 'Você fez tentativas demais. Aguarde 15 minutos e tente novamente.', 'err');
                $l = row("SELECT * FROM usuario_logias WHERE id = ? AND usuario_id = ? AND estado = 'pendiente'", [(int) post('logia'), $uid]);
                if (!$l) $back('logias', 'Escolha a Loja pendente que deseja credenciar.', 'err');
                $fail = function () { $_SESSION['acr'][] = time(); flash('Não foi possível credenciar a conta: a senha ou o código não estão corretos.', 'err'); redirect('perfil?tab=logias'); };
                if (!$l['clave_hash'] || !password_verify(post('clave_ant'), $l['clave_hash'])) $fail();
                $upd = ['estado' => 'activa'];
                if (post('recuperacion')) {
                    $codes = array_filter(explode("\n", (string) $l['recuperacion'])); $hit = null;
                    foreach ($codes as $i => $hc) if (password_verify(strtoupper(preg_replace('/[\s-]/', '', post('codigo'))), $hc)) $hit = $i;
                    if ($hit === null) $fail();
                    unset($codes[$hit]); $upd['recuperacion'] = implode("\n", $codes);
                } elseif ($l['totp_secret'] && !totp_verify($l['totp_secret'], post('codigo'))) $fail();
                update('usuario_logias', $upd, $l['id']); unset($_SESSION['acr']);
                audit('acreditar', 'usuario_logias', $l['id'], $l['nombre'] . ($l['numero'] ? ' N.º ' . $l['numero'] : ''));
                $back('logias', 'Conta credenciada: você já pode acessar ' . $l['nombre'] . '.');
            // Cambio del correo de ingreso: se confirma con un enlace enviado al correo nuevo (un solo uso, vence a las 24 h).
            case 'correo': // formularios anteriores
            case 'correo_solicitar':
                $nuevo = mb_strtolower(trim((string) post('email')));
                if (!$pwOk()) $back('correo', 'A senha atual não está correta.', 'err');
                if (!filter_var($nuevo, FILTER_VALIDATE_EMAIL)) $back('correo', 'Informe um e-mail válido.', 'err');
                if ($nuevo === mb_strtolower($us['email'])) $back('correo', 'Esse já é o seu e-mail de acesso.', 'err');
                if (val('SELECT COUNT(*) FROM usuarios WHERE LOWER(email) = ? AND id <> ?', [$nuevo, $uid])) $back('correo', 'Esse e-mail já é usado por outra conta.', 'err');
                correo_enviar_verificacion($us, $nuevo);
                audit('correo_solicitar', 'usuarios', $uid, "novo e-mail pendente: $nuevo");
                $back('correo');
            case 'correo_confirmar':
                // Confirma el correo actual (por ejemplo, después de que un administrador lo cambió).
                if ($us['email_verificado']) $back('correo', 'Seu e-mail já está verificado.');
                if ($us['email_enviado'] && strtotime($us['email_enviado']) > time() - 60) $back('correo', 'Aguarde um minuto antes de solicitar outro link.', 'err');
                correo_enviar_verificacion($us, $us['email']);
                audit('correo_solicitar', 'usuarios', $uid, 'verificação do e-mail atual: ' . $us['email']);
                $back('correo');
            case 'correo_reenviar':
                if (!$us['email_nuevo']) $back('correo', 'Não há nenhuma alteração de e-mail pendente.', 'err');
                if ($us['email_enviado'] && strtotime($us['email_enviado']) > time() - 60) $back('correo', 'Aguarde um minuto antes de solicitar outro link.', 'err');
                correo_enviar_verificacion($us, $us['email_nuevo']);
                audit('correo_reenviar', 'usuarios', $uid, 'para ' . $us['email_nuevo']);
                $back('correo');
            case 'correo_cancelar':
                if ($us['email_nuevo']) {
                    update('usuarios', ['email_nuevo' => null, 'email_token' => null, 'email_token_vence' => null, 'email_enviado' => null], $uid);
                    audit('correo_cancelar', 'usuarios', $uid, 'cancelado: ' . $us['email_nuevo']);
                }
                $back('correo', 'Você cancelou a troca de e-mail. Continua acessando com ' . $us['email'] . '.');
        }
        $back($tab);
    }

    $h = '<div class="form-wrap"><nav class="ptabs">';
    foreach ($tabs as $k => $l) $h .= '<a class="' . ($k === $tab ? 'on' : '') . '" href="?tab=' . $k . '">' . e($l) . '</a>';
    $h .= '</nav>';
    $acts = fn($save = 'Salvar alterações', $form = '') => '<div class="form-actions"><a class="btn ghost" href="' . e(url('dashboard')) . '">Voltar</a>'
        . ($save ? '<button class="btn"' . ($form ? ' form="' . $form . '"' : '') . '>' . icon('save') . e($save) . '</button>' : '') . '</div>';
    $pwField = fn($name, $label, $ac = 'current-password', $after = '') => form_fields_html([$name => f($label, 'password', ['req' => 1, 'ac' => $ac, 'full' => 1, 'after' => $after])], [$name], []);

    if ($tab === 'datos') {
        if (!$x) {
            $h .= '<section class="card prof-head"><div class="prof-av"><span class="av xl ph">' . icon('user') . '</span></div><div class="prof-info"><h2>' . e($u['email']) . '</h2>'
                . '<p class="muted">Seu usuário é de administração e não está vinculado a uma ficha do cadastro. Para preencher dados de contato e endereço, vincule seu usuário a um Irmão em Sistema → Usuários.</p></div></section>';
        } else {
            $cargos = rows("SELECT c.nombre FROM cargo_asignaciones a JOIN cargos c ON c.id = a.cargo_id WHERE a.hermano_id = ? AND (a.desde IS NULL OR a.desde = '' OR a.desde <= ?) AND (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?) ORDER BY c.orden",
                [$x['id'], today(), today()]);
            $cargos = array_column($cargos, 'nombre');
            $av = $x['foto'] ? '<img class="av xl" src="' . e(avatar_url($x['id'], $x['foto'])) . '" alt="">' : '<span class="av xl ph">' . icon('user') . '</span>';
            $kv = fn($l, $v) => '<div><dt>' . e($l) . '</dt><dd>' . ($v !== '' && $v !== null ? e($v) : '<span class="muted">—</span>') . '</dd></div>';
            $h .= '<section class="card prof-head"><div class="prof-av">' . $av
                . '<form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="accion" value="foto"><label class="btn ghost sm-btn">' . icon('camera') . 'Alterar foto'
                . '<input type="file" name="foto" class="vh" accept=".jpg,.jpeg,.png,.webp" data-autosubmit-file></label></form></div>'
                . '<div class="prof-info"><h2>' . e(trim($x['nombres'] . ' ' . $x['apellido'])) . '</h2><dl class="kv">' . $kv('Matrícula', $x['matricula']) . $kv('Grau', grado($x['grado']))
                . $kv('Cargo', $cargos[0] ?? '') . (count($cargos) > 1 ? $kv('Cargo auxiliar', implode(', ', array_slice($cargos, 1))) : '') . $kv('Estado', estados_hermano()[$x['estado']] ?? $x['estado']) . '</dl>'
                . '<p class="muted small">Para alterar nome, documento ou datas maçônicas, solicite à Secretaria.</p></div></section>';
            $f = contacto_fields(true) + domicilio_fields(true);
            $h .= '<form method="post" id="f-datos">' . csrf_field() . '<input type="hidden" name="accion" value="datos">'
                . form_section('Contato', form_fields_html($f, ['telefono', 'otro_telefono', 'email', 'otro_email'], $x))
                . form_section('Endereço', form_fields_html($f, ['pais', 'provincia', 'partido', 'localidad', 'calle', 'depto', 'piso', 'cp'], array_merge($x, ['pais' => $x['pais'] ?: 'Argentina'])))
                . '</form>' . $acts('Salvar alterações', 'f-datos');
        }
    } elseif ($tab === 'clave') {
        $rules = '<ul class="pw-rules" data-pw-rules="f-nueva"><li data-r="len">Pelo menos 12 caracteres</li><li data-r="max">Até 72 bytes (letras com acento ocupam 2)</li><li data-r="up">Uma letra maiúscula</li><li data-r="low">Uma letra minúscula</li>'
            . '<li data-r="num">Um número</li><li data-r="sym">Um símbolo (por exemplo !, @ ou #)</li></ul><small class="help">Esta senha é usada para acessar ' . e(cfg('app_name')) . '.</small>';
        $h .= ($us['clave_temporal'] ? '<div class="flash err">Você está usando uma senha temporária. Escolha uma nova senha para continuar usando o sistema.</div>' : '')
            . '<form method="post" id="f-clave" data-pw-form>' . csrf_field() . '<input type="hidden" name="accion" value="clave">'
            . form_section('Senha de acesso', $pwField('actual', 'Senha atual') . $pwField('nueva', 'Nova senha', 'new-password', $rules)
                . $pwField('repetir', 'Confirmar nova senha', 'new-password', '<ul class="pw-rules" data-pw-match="f-nueva f-repetir"><li data-r="match">As senhas coincidem</li></ul>'))
            . '</form>' . str_replace('<button class="btn"', '<button class="btn" data-pw-submit disabled', $acts('Salvar alterações', 'f-clave'));
    } elseif ($tab === '2fa') {
        if (!empty($_SESSION['totp_new'])) {
            $sec = $_SESSION['totp_new'];
            $uri = 'otpauth://totp/' . rawurlencode(cfg('app_name') . ':' . $us['email']) . '?secret=' . $sec . '&issuer=' . rawurlencode(cfg('app_name')) . '&digits=6&period=30';
            $body = '<ol class="steps"><li>Abra seu aplicativo de autenticação (Google Authenticator, Microsoft Authenticator, Authy ou outro) e escolha <b>adicionar conta</b> → <b>inserir uma chave</b>.</li>'
                . '<li>Cadastre esta chave (tipo «baseada em tempo»):<div class="secret"><input id="totp-sec" readonly value="' . e(trim(chunk_split($sec, 4, ' '))) . '"><button type="button" class="btn ghost" data-copy="totp-sec">' . icon('copy') . 'Copiar</button></div>'
                . '<small class="help">Se estiver no celular, também pode <a class="ul" href="' . e($uri) . '">abrir o aplicativo diretamente</a>.</small></li>'
                . '<li>Digite o código de 6 dígitos mostrado pelo aplicativo.</li></ol>'
                . '<div class="form-grid sec-inner">' . form_fields_html(['codigo' => f('Código de verificação', 'text', ['req' => 1, 'placeholder' => '123456'])], ['codigo'], []) . '</div>';
            $h .= '<form method="post" id="f-2fa">' . csrf_field() . '<input type="hidden" name="accion" value="2fa"><input type="hidden" name="paso" value="confirmar">'
                . form_section('Vincular seu aplicativo', $body, '', '', false) . '</form>'
                . '<form method="post" id="f-2fa-c">' . csrf_field() . '<input type="hidden" name="accion" value="2fa_cancelar"></form>'
                . '<div class="form-actions"><button class="btn ghost" form="f-2fa-c">Cancelar</button><button class="btn" form="f-2fa">' . icon('check') . 'Confirmar e ativar</button></div>';
            $h = str_replace('name="codigo"', 'name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="7"', $h);
        } else {
            $on = !empty($us['totp_activo']);
            $sel = $on ? ['desactivar' => 'Desativar autenticação em dois fatores'] : ['activar' => 'Ativar autenticação em dois fatores'];
            $body = '<p class="muted full-row">' . ($on ? '<span class="badge green">Ativa</span> Ao entrar, pedimos a senha e o código do seu aplicativo de autenticação.'
                    : 'Além da senha, você usará um código do seu aplicativo de autenticação. Protege o acesso mesmo que alguém descubra sua senha.') . '</p>'
                . form_fields_html(['modo' => f('Ação', 'select', ['req' => 1, 'options' => $sel, 'full' => 1]), 'actual' => f('Senha atual', 'password', ['req' => 1, 'full' => 1])], ['modo', 'actual'], []);
            $h .= '<form method="post" id="f-2fa">' . csrf_field() . '<input type="hidden" name="accion" value="2fa">'
                . form_section($on ? 'Desativar autenticação' : 'Ativar autenticação', $body) . '</form>' . $acts('Salvar', 'f-2fa');
            if ($on) {
                $quedan = count(json_decode((string) $us['totp_recuperacion'], true) ?: []);
                $h .= '<form method="post" id="f-2fa-r" data-confirm="Os códigos de recuperação anteriores deixarão de funcionar. Continuar?">' . csrf_field() . '<input type="hidden" name="accion" value="2fa_recovery">'
                    . form_section('Códigos de recuperação', '<div class="full-row rec-count' . ($quedan <= 2 ? ' low' : '') . '"><b>Restam ' . $quedan . ' código' . ($quedan === 1 ? '' : 's') . '</b> de recuperação sem uso.'
                        . ($quedan <= 2 ? ' <span>Gere novos códigos agora: se ficar sem códigos e perder o celular, você vai precisar que um administrador desative a verificação em dois fatores.</span>' : '') . '</div>'
                        . '<p class="muted full-row">Se perder o celular, entre com um destes códigos em vez do código do aplicativo. Cada um serve apenas uma vez. São salvos criptografados (somente sua impressão): para vê-los de novo é preciso gerar outros, pois são exibidos apenas uma vez.</p>'
                        . form_fields_html(['actual' => f('Senha atual', 'password', ['req' => 1, 'full' => 1])], ['actual'], []), 'key') . '</form>'
                    . '<div class="form-actions"><button class="btn ghost" form="f-2fa-r">' . icon('refresh') . 'Gerar novos códigos</button></div>';
            }
            $h .= recuperacion_dialog();
        }
    } elseif ($tab === 'telegram') {
        $bot = setting('telegram_bot'); $tok = setting('telegram_token');
        $body = '<div class="tg-head">' . icon('send') . '<strong>Telegram</strong></div>'
            . '<p class="tg-lead">Receba convocações e lembretes e responda pelo Telegram. Você também receberá as mensagens e avisos de ' . e(cfg('app_name')) . ' e da Central de ajuda.</p>'
            . '<details class="priv"><summary>Privacidade da vinculação</summary><p class="muted">Apenas é salvo o identificador do chat que o Telegram atribui à sua conta, para poder enviar os avisos. Não acessamos seus contatos nem suas mensagens. Você pode desvincular quando quiser.</p></details>';
        if (!$tok || !$bot) {
            $body .= '<p class="muted">Ainda não há um bot do Telegram configurado. ' . (can('sistema/configuracion', 'editar') ? 'Configure-o em <a class="ul" href="' . e(url('sistema/configuracion')) . '">Sistema → Configuração</a>.' : 'Solicite a um administrador.') . '</p>'
                . '<button class="btn" disabled>Vincular Telegram</button>';
        } elseif ($us['telegram_chat']) {
            $body .= '<p><span class="badge green">Vinculado</span> Os avisos chegam para você no Telegram.</p><form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="telegram"><input type="hidden" name="modo" value="desvincular"><button class="btn ghost">Desvincular</button></form>'
                . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="accion" value="telegram"><input type="hidden" name="modo" value="probar"><button class="btn ghost">' . icon('send') . 'Enviar mensagem de teste para mim</button></form>';
        } elseif ($us['telegram_codigo']) {
            $link = 'https://t.me/' . rawurlencode(ltrim($bot, '@')) . '?start=' . $us['telegram_codigo'];
            $body .= '<p class="muted">Abra o link em um dispositivo que tenha o Telegram e toque em <b>Iniciar</b>. A vinculação é concluída automaticamente.</p><p><a class="btn" href="' . e($link) . '" target="_blank" rel="noopener">' . icon('send') . 'Abrir Telegram</a> '
                . '<a class="btn ghost" href="?tab=telegram">Já fiz isso</a></p><p class="small muted">Se não abrir, procure <b>@' . e(ltrim($bot, '@')) . '</b> e envie: <code>/start ' . e($us['telegram_codigo']) . '</code></p>';
        } else {
            $body .= '<p class="muted">Abra a vinculação a partir de um dispositivo que tenha o Telegram.</p><form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="telegram"><button class="btn">Vincular Telegram</button></form>';
        }
        $h .= '<section class="card tg-card">' . $body . '</section>' . $acts('');
    } elseif ($tab === 'correo') {
        $head = '<p class="full-row"><b>' . e($us['email']) . '</b> · E-mail de acesso · ' . ($us['email_verificado'] ? '<span class="badge green">Verificado</span>' : '<span class="badge gold">Não verificado</span>') . '</p>'
            . (!$us['email_verificado'] && !$us['email_nuevo'] ? '<div class="full-row mail-pend">' . icon('mail') . '<div><strong>Seu e-mail de acesso não está verificado</strong><p class="muted">Ele foi cadastrado ou alterado por um administrador. Enquanto você não o confirmar, não poderá mudar para outra Loja a partir desta conta.</p>'
                . '<form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="correo_confirmar"><button class="btn">' . icon('send') . 'Enviar link de verificação para mim</button></form></div></div>' : '')
            . '<p class="muted full-row">É o e-mail com o qual você acessa ' . e(cfg('app_name')) . ' e para onde vão os avisos de segurança da sua conta. Não é o e-mail de contato da sua ficha no cadastro: esse é alterado em Meus dados e não exige confirmação.</p>';
        if ($us['email_nuevo']) {
            $vencido = !$us['email_token_vence'] || $us['email_token_vence'] < now();
            $body = $head . '<div class="full-row mail-pend">' . icon('mail') . '<div><strong>Alteração pendente para ' . e($us['email_nuevo']) . '</strong>'
                . '<p class="muted">' . ($vencido ? 'O link expirou. Solicite um novo.' : 'Enviamos um link em ' . e(fdatetime($us['email_enviado'])) . '. Abra-o no novo e-mail para confirmar a alteração; expira em ' . e(fdatetime($us['email_token_vence'])) . '.')
                . ' Enquanto não confirmar, você continua acessando com ' . e($us['email']) . '.</p></div></div>'
                . '<div class="full-row mail-acts"><form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="correo_reenviar"><button class="btn">' . icon('send') . 'Reenviar link</button></form>'
                . '<form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="correo_cancelar"><button class="btn ghost">Cancelar alteração</button></form></div>';
            $h .= form_section('E-mail de segurança', $body) . $acts('');
        } else {
            $body = $head . form_fields_html(['email' => f('Novo e-mail de acesso', 'email', ['req' => 1, 'full' => 1, 'help' => 'Enviamos um link para esse e-mail para confirmar que é seu. Expira em 24 horas.']),
                    'actual' => f('Senha atual', 'password', ['req' => 1, 'full' => 1])], ['email', 'actual'], [])
                . '<div class="full-row"><button class="btn">' . icon('send') . 'Enviar link de verificação</button></div>';
            $h .= '<form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="correo_solicitar">' . form_section('E-mail de segurança', $body) . '</form>' . $acts('');
        }
    } else {
        $lg = row('SELECT * FROM logia WHERE id = 1');
        $pred = (string) ($us['logia_pred'] ?? 'local');
        $items = [['local', $lg['nombre'], $lg['numero'], 'activa', url('dashboard')]];
        foreach (rows('SELECT * FROM usuario_logias WHERE usuario_id = ?', [$uid]) as $r) $items[] = [(string) $r['id'], $r['nombre'], $r['numero'], $r['estado'], $r['url']];
        usort($items, fn($a, $b) => [(int) $a[2], $a[1]] <=> [(int) $b[2], $b[1]]);
        $estTxt = ['activa' => 'Disponível', 'inactiva' => 'Filiação inativa', 'pendiente' => 'Pendente de credenciamento: não habilita acesso'];
        $opts = ''; $pend = [];
        foreach ($items as [$id, $nom, $num, $est, $href]) {
            $full = $nom . ($num ? ' N.º ' . $num : '');
            if ($est === 'pendiente') $pend[$id] = $full;
            $on = $pred === $id; $act = $est === 'activa';
            $opts .= '<label class="logia-opt' . ($act ? '' : ' off') . '"><input type="radio" name="pred" value="' . e($id) . '"' . ($on ? ' checked' : '') . ($act ? '' : ' disabled') . '>'
                . '<span class="lo-txt"><span class="lo-name">' . e($full) . ($on ? icon('star', 'star') : '') . '</span><small>' . e($estTxt[$est] ?? $est) . '</small></span>'
                . ($act && $href ? '<a class="btn ghost" href="' . e($href) . '">Acessar</a>' : '') . '</label>';
        }
        $body = '<p class="muted">A padrão é uma escolha pessoal sua. Trocar de Loja não a modifica. Você só pode acessar onde sua conta estiver credenciada e ativa.</p>'
            . '<form method="post" class="lo-form" data-dirty-enable>' . csrf_field() . '<input type="hidden" name="accion" value="predeterminada"><div class="lbl">Loja padrão</div>'
            . '<label class="lo-none"><input type="radio" name="pred" value=""' . ($pred === '' ? ' checked' : '') . '>Sem padrão</label>' . $opts
            . '<div><button class="btn" disabled>Salvar padrão</button></div></form>'
            . '<h4 class="lo-sub">Credenciar uma conta pendente</h4>'
            . '<p class="lo-strong">Se você não lembra da senha anterior ou não tem seus códigos de verificação, solicite assistência à administração de ' . e(cfg('app_name')) . ' para credenciar essa filiação.</p>'
            . '<p class="muted">A senha anterior e seu MFA servem exclusivamente para credenciar esta conta. Não permitem iniciar sessão nem substituem sua segurança pessoal.</p>'
            . '<form method="post" class="lo-acr" autocomplete="off">' . csrf_field() . '<input type="hidden" name="accion" value="acreditar">'
            . form_fields_html([
                'logia' => f('Loja pendente', 'select', ['req' => 1, 'full' => 1, 'options' => ['' => 'Selecionar Loja'] + $pend]),
                'clave_ant' => f('Senha anterior dessa conta', 'password', ['req' => 1, 'full' => 1, 'ac' => 'off']),
                'codigo' => f('Código de autenticação ou recuperação anterior', 'text', ['full' => 1, 'help' => 'Necessário se essa conta tinha MFA.']),
            ], ['logia', 'clave_ant', 'codigo'], [])
            . '<label class="chk-line lo-chk"><input type="checkbox" name="recuperacion" value="1">Estou usando um código de recuperação</label>'
            . '<div><button class="btn">Credenciar conta</button></div></form>';
        $h .= form_section('Minhas Lojas', $body, '', 'mis-logias', false) . '<div class="form-actions"><a class="btn ghost" href="' . e(url('dashboard')) . '">Voltar</a></div>';
    }
    $h .= '</div>';
    page('Meu perfil', $h);
}

// Genera un enlace nuevo (el anterior deja de valer), lo envía al correo nuevo y avisa al actual.
function correo_enviar_verificacion($us, $nuevo) {
    $tok = bin2hex(random_bytes(32));
    update('usuarios', ['email_nuevo' => $nuevo, 'email_token' => hash('sha256', $tok), 'email_token_vence' => date('Y-m-d H:i:s', time() + 86400), 'email_enviado' => now()], $us['id']);
    $link = abs_url('perfil/correo/verificar?token=' . $tok);
    // Textos editables en Sistema → Plantillas de correo.
    $ok = correo_plantilla('correo_verificar', $nuevo, ['enlace' => $link, 'correo_nuevo' => $nuevo]);
    correo_plantilla('correo_pedido', $us['email'], ['correo_nuevo' => $nuevo]);
    if ($ok) flash("Enviamos um link para $nuevo. Abra-o para confirmar a alteração.");
    else flash('Não foi possível enviar o e-mail. Verifique o endereço ou peça a um administrador para conferir a configuração de e-mail do servidor.' . (app_debug() ? " (Modo teste: $link)" : ''), 'err');
}
// GET /perfil/correo/verificar?token=: confirma el correo nuevo. El token es de un solo uso y vence a las 24 h.
function p_correo_verificar() {
    $us = row('SELECT * FROM usuarios WHERE id = ?', [(int) user()['id']]);
    $tok = (string) get('token');
    if (!$us['email_token'] || !preg_match('/^[a-f0-9]{64}$/', $tok) || !hash_equals($us['email_token'], hash('sha256', $tok))) {
        audit('correo_verificar', 'usuarios', $us['id'], 'link inválido');
        flash('O link não é válido ou já foi utilizado. Se você o abriu com outra conta, entre com a sua e abra-o novamente.', 'err'); redirect('perfil?tab=correo');
    }
    if ($us['email_token_vence'] < now()) { flash('O link expirou. Solicite um novo em Meu perfil → E-mail de segurança.', 'err'); redirect('perfil?tab=correo'); }
    $nuevo = $us['email_nuevo'];
    if (val('SELECT COUNT(*) FROM usuarios WHERE LOWER(email) = ? AND id <> ?', [mb_strtolower($nuevo), $us['id']])) {
        update('usuarios', ['email_nuevo' => null, 'email_token' => null, 'email_token_vence' => null], $us['id']);
        flash('Esse e-mail já é usado por outra conta. Escolha outro.', 'err'); redirect('perfil?tab=correo');
    }
    update('usuarios', ['email' => $nuevo, 'email_verificado' => now(), 'email_nuevo' => null, 'email_token' => null, 'email_token_vence' => null, 'email_enviado' => null], $us['id']);
    $_SESSION['logias_disp'] = null;
    if (mb_strtolower($nuevo) === mb_strtolower($us['email'])) {
        audit('correo_verificar', 'usuarios', $us['id'], "e-mail de acesso verificado: $nuevo");
        flash('E-mail verificado.'); redirect('perfil?tab=correo');
    }
    audit('correo_verificar', 'usuarios', $us['id'], "e-mail de acesso: {$us['email']} → $nuevo");
    // Aviso al correo anterior: si no fue el titular, tiene cómo enterarse.
    correo_plantilla('correo_cambiado', $us['email'], ['fecha' => fdatetime(now()), 'correo_anterior' => $us['email'], 'correo_nuevo' => $nuevo]);
    flash('E-mail confirmado: a partir de agora você acessa com ' . $nuevo . '.');
    redirect('perfil?tab=correo');
}

/* ================= AUDITORÍA ================= */

/* ================= NOTIFICACIONES ================= */
function p_notificaciones() {
    $uid = (int) user()['id']; $admin = can('sistema/notificaciones', 'editar');
    if ($id = (int) get('abrir')) {
        $n = row('SELECT * FROM notificaciones WHERE id = ? AND (usuario_id = ? OR usuario_id IS NULL)', [$id, $uid]);
        if ($n) { if ($n['usuario_id']) update('notificaciones', ['leida' => 1, 'vista' => 1], $id); redirect($n['enlace'] ?: 'sistema/notificaciones'); }
    }
    if (is_post()) {
        csrf_check();
        if (post('accion') === 'leer') { q('UPDATE notificaciones SET leida = 1, vista = 1 WHERE usuario_id = ?', [$uid]); flash('Você marcou todas as suas notificações como lidas.'); }
        if (post('accion') === 'ocultar') { q('UPDATE notificaciones SET oculta = 1, leida = 1, vista = 1 WHERE id = ? AND usuario_id = ?', [(int) post('id'), $uid]); if (post('ajax')) exit('ok'); }
        if (post('accion') === 'leer_una') q('UPDATE notificaciones SET leida = 1 WHERE id = ? AND usuario_id = ?', [(int) post('id'), $uid]);
        if (post('accion') === 'enviar' && $admin) {
            if (post('titulo') === '') { flash('Escreva um título para o aviso.', 'err'); redirect('sistema/notificaciones'); }
            $n = 0;
            foreach (rows("SELECT u.id FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.activo = 1 AND (u.rol = 'admin' OR COALESCE(h.grado, 0) >= ?)", [(int) post('grado_min', 1)]) as $u) {
                notify($u['id'], post('titulo'), post('texto'), 'Avisos', 'Aviso geral'); $n++;
            }
            audit('notificar', 'notificaciones', null, post('titulo')); flash("Aviso enviado para $n usuários.");
        }
        redirect('sistema/notificaciones' . (post('_qs') ? '?' . post('_qs') : ''));
    }
    $todos = $admin && get('ver') !== 'mias';
    $w = []; $p = []; $chips = [];
    if (!$todos) { $w[] = '(n.usuario_id = ? OR n.usuario_id IS NULL)'; $p[] = $uid; }
    $d = get('f_fecha_desde'); $hh = get('f_fecha_hasta');
    if ($todos && $d === '' && $hh === '' && !get('f_all')) { $d = date('Y-m-d', strtotime('-30 days')); $hh = today(); }
    if ($d !== '') { $w[] = 'n.fecha >= ?'; $p[] = $d; }
    if ($hh !== '') { $w[] = 'n.fecha <= ?'; $p[] = $hh . ' 99'; }
    if ($d !== '' || $hh !== '') $chips[] = ['Data: ' . ($d ? fdate($d) : '…') . ' até ' . ($hh ? fdate($hh) : '…'), ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'p' => null]];
    if (($q = get('q')) !== '') { $w[] = '(h.apellido LIKE ? OR h.nombres LIKE ? OR u.email LIKE ? OR n.titulo LIKE ? OR n.texto LIKE ?)'; array_push($p, ...array_fill(0, 5, "%$q%")); }
    $est = ['0' => 'Não lidas', '1' => 'Lidas'];
    if (($s = get('f_leida')) !== '' && isset($est[$s])) { $w[] = 'n.leida = ?'; $p[] = (int) $s; $chips[] = ['Estado: ' . $est[$s], ['f_leida' => null, 'p' => null]]; }
    $secs = []; foreach (rows("SELECT DISTINCT seccion FROM notificaciones WHERE seccion IS NOT NULL AND seccion <> ''") as $r) $secs[$r['seccion']] = $r['seccion'];
    if (($s = get('f_seccion')) !== '') { $w[] = 'n.seccion = ?'; $p[] = $s; $chips[] = ['Seção: ' . $s, ['f_seccion' => null, 'p' => null]]; }
    $from = 'FROM notificaciones n LEFT JOIN usuarios u ON u.id = n.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '');
    $sorts = ['destinatario' => 'h.apellido', 'seccion' => 'n.seccion', 'accion' => 'n.accion', 'canal' => 'n.canal', 'fecha' => 'n.id', 'estado' => 'n.leida'];
    [$sort, $dir] = sort_state($sorts, 'fecha');
    $order = $sorts[$sort] . " $dir, n.id DESC";
    $dest = fn($r) => $r['usuario_id'] ? ($r['apellido'] ? $r['apellido'] . ', ' . $r['nombres'] : $r['email']) : 'Todos';
    $estado = fn($r) => $r['leida'] ? '<span class="st-badge soft-green">Lida</span>' : '<span class="st-badge soft-blue">Entregue · não lida</span>';
    if (get('export') === 'csv')
        csv_out('notificacoes', ['Destinatário', 'E-mail', 'Seção', 'Ação', 'Aviso', 'Canal', 'Data', 'Estado'], array_map(fn($r) => [$dest($r), $r['email'], $r['seccion'], $r['accion'], $r['titulo'],
            $r['canal'] ?: 'Sistema', date('d/m/Y H:i:s', strtotime($r['fecha'])), $r['leida'] ? 'Lida' : 'Não lida'], rows("SELECT n.*, u.email, h.apellido, h.nombres $from ORDER BY $order", $p)));
    $total = (int) val("SELECT COUNT(*) $from", $p);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("SELECT n.*, u.email, h.apellido, h.nombres $from ORDER BY $order LIMIT $per OFFSET $off", $p);
    $menu = '<div class="dd-label">Ações</div><form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="leer"><button>' . icon('check') . 'Marcar minhas notificações como lidas</button></form>';
    if ($admin) $menu .= '<button type="button" data-open="dlg-aviso">' . icon('send') . 'Enviar aviso geral</button><a href="' . e(url('sistema/configuracion/notificaciones')) . '">' . icon('settings') . 'Configurar avisos por seção</a>'
        . '<div class="dd-label">Filtros</div>' . dd_filter('Destinatários', 'ver', ['mias' => 'Apenas as minhas'], get('ver'));
    else $menu .= '<div class="dd-label">Filtros</div>';
    $menu .= dd_range('Filtrar por data', 'f_fecha', $d !== '' || $hh !== '' ? [$d, $hh] : null) . dd_filter('Filtrar por estado', 'f_leida', $est, get('f_leida'))
        . ($secs ? dd_filter('Filtrar por seção', 'f_seccion', $secs, get('f_seccion')) : '')
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>' . dd_per($per, $auto);
    $h = '<section class="card panel cl"><div class="cl-bar">' . search_box($todos ? 'Buscar nos envios…' : 'Buscar nas minhas notificações…') . '<div class="spacer"></div>' . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_fecha_desde' => null, 'f_fecha_hasta' => null, 'f_all' => '1', 'f_leida' => null, 'f_seccion' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table"><thead><tr><th class="c-menu"></th>' . ($todos ? sort_th('Destinatário', 'destinatario', $sort, $dir) : '')
        . sort_th('Seção', 'seccion', $sort, $dir) . sort_th('Ação', 'accion', $sort, $dir) . '<th class="wide">Aviso</th>' . sort_th('Canal', 'canal', $sort, $dir)
        . sort_th('Data', 'fecha', $sort, $dir) . sort_th('Estado', 'estado', $sort, $dir) . '</tr></thead><tbody>';
    foreach ($list as $r) {
        $mine = (int) $r['usuario_id'] === $uid || !$r['usuario_id'];
        $m = ($mine ? '<a href="' . e(url('sistema/notificaciones?abrir=' . $r['id'])) . '">' . icon('external') . ($r['enlace'] ? 'Abrir' : 'Marcar como lida') . '</a>' : '')
            . (!$mine && $r['enlace'] ? '<a href="' . e(url($r['enlace'])) . '">' . icon('external') . 'Ir para a seção</a>' : '');
        $h .= '<tr class="' . (!$r['leida'] && $mine ? 'unread' : '') . '"><td class="c-menu">' . row_menu($m) . '</td>'
            . ($todos ? '<td class="nowrap"><div class="two-line"><span>' . e($dest($r)) . '</span>' . ($r['email'] ? '<small class="muted">' . e($r['email']) . '</small>' : '') . '</div></td>' : '')
            . '<td class="nowrap">' . e($r['seccion'] ?: 'Geral') . '</td><td class="nowrap">' . e($r['accion'] ?: 'Aviso') . '</td>'
            . '<td class="wide"><div class="two-line"><span>' . e($r['titulo']) . '</span>' . ($r['texto'] ? '<small class="muted">' . e(mb_strimwidth($r['texto'], 0, 140, '…')) . '</small>' : '') . '</div></td>'
            . '<td class="nowrap">' . e($r['canal'] ?: 'Sistema') . '</td><td class="nowrap">' . e(date('d/m/Y H:i:s', strtotime($r['fecha']))) . '</td><td class="nowrap">' . $estado($r) . '</td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="8">' . empty_state($todos ? 'Não há envios para esta busca ou filtros' : 'Você não tem notificações', 'bell') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, $todos ? 'envios' : 'notificações') . '</section>';
    if ($admin) $h .= '<dialog class="dlg" id="dlg-aviso"><h3>Enviar aviso geral</h3><form method="post" class="form">' . csrf_field() . '<input type="hidden" name="accion" value="enviar">'
        . '<div class="form-sec">' . form_fields_html(['titulo' => f('Título', 'text', ['req' => 1, 'full' => 1]), 'texto' => f('Mensagem', 'textarea', ['max' => 1000]),
            'grado_min' => f('Destinatários', 'select', ['req' => 1, 'full' => 1, 'options' => [1 => 'Todos os Irmãos', 2 => 'Companheiros e Mestres', 3 => 'Apenas Mestres']])], ['titulo', 'texto', 'grado_min'], ['grado_min' => 1]) . '</div>'
        . '<div class="dlg-actions"><button class="btn ghost" type="button" data-cerrar-dialog>Cancelar</button><button class="btn">' . icon('send') . 'Enviar</button></div></form></dialog>';
    page('Notificações', $h);
}

/* ================= CONFIGURACIÓN ================= */
function p_configuracion() {
    require_perm('sistema/configuracion');
    $edit = can('sistema/configuracion', 'editar');
    $f = ['cuota_monto' => f('Mensalidade', 'money', ['help' => 'Valor gerado para cada Irmão ativo em Mensalidades e pagamentos.']),
        'cuota_vto_dia' => f('Dia de vencimento da mensalidade', 'number', ['help' => 'De 1 a 28.']),
        'anio_masonico_mes' => f('Mês de início do ano maçônico', 'select', ['options' => MESES, 'req' => 1]),
        'asistencia_minima' => f('Frequência mínima exigida (%)', 'number', ['help' => 'Usado para destacar em vermelho quem está abaixo.']),
        'pie_documentos' => f('Rodapé para documentos impressos', 'textarea', ['max' => 500]),
        'telegram_bot' => f('Usuário do bot', 'text', ['placeholder' => '@MinhaLojaBot']),
        'telegram_token' => f('Token do bot', 'text', ['placeholder' => '123456:ABC…', 'help' => 'Fornecido pelo @BotFather ao criar o bot. Se deixar em branco, não são enviados avisos pelo Telegram.']),
        'mail_from' => f('Remetente dos e-mails', 'email', ['placeholder' => 'nao-responder@minhaloja.org', 'help' => 'Endereço exibido como remetente. Se o arquivo de configuração do servidor definir um remetente SMTP, esse será usado. Vazio: nao-responder@ e o domínio do sistema.']),
        'correo_cumpleanos' => f('Enviar felicitações por e-mail a cada Irmão em seu aniversário', 'checkbox', ['full' => 1, 'help' => 'Sai uma vez por dia, no primeiro acesso ao sistema ou pela tarefa agendada (php bin/tareas.php). O texto é editado em Modelos de e-mail.']),
        'aguila_presentacion' => f('Complemento da apresentação', 'text', ['full' => 1, 'max' => 120, 'placeholder' => 'por exemplo: da Loja', 'help' => 'Completa a saudação: «Sou a Águia Bicéfala, a companheira de ' . cfg('app_name') . ' e …. Em que posso ajudar?». Vazio: a saudação termina no nome do sistema.']),
        'aguila_ia' => f('Ativar a conversa com IA nesta Loja', 'checkbox', ['full' => 1, 'help' => 'As opções sem IA (ajuda da tela, busca no guia e consultas) funcionam sempre. A conversa com IA precisa ainda de um provedor aprovado no arquivo de configuração do servidor: enquanto não houver, nada é enviado a nenhum serviço.']),
        'aguila_ia_cupo' => f('Cota mensal de perguntas à IA', 'number', ['help' => 'Para toda a Loja. Ao esgotar, a Águia avisa e continua com as opções sem IA até o mês seguinte.']),
        'aguila_ia_minuto' => f('Perguntas por minuto, por Irmão', 'number', ['help' => 'Acima desse limite, a Águia pede para aguardar um minuto.']),
        'aguila_ia_minuto_logia' => f('Perguntas por minuto, para toda a Loja', 'number')];
    $rec = []; foreach ($f as $k => $_) $rec[$k] = setting($k, '');
    $version = version_de($rec);
    if (is_post() && $edit) {
        csrf_check();
        // Prueba del correo saliente (SMTP o mail(), según el archivo de configuración del servidor): sale ya, a la casilla de quien la pide.
        if (post('accion') === 'prueba_correo') {
            $me = user()['email'];
            $ok = mail_send($me, 'Teste de e-mail de ' . cfg('app_name'), "Olá:\n\nEste é um e-mail de teste enviado a partir de Configuração por " . (user()['apellido'] ? nombre_h(user()) : $me) . ".\n\nEnvio por: " . correo_transporte_txt() . "\nRemetente: " . correo_remitente() . "\nData: " . fdatetime(now()) . "\n\nSe você o recebeu, o envio está funcionando.", 'prueba_correo', ['seccion' => 'Configuração', 'accion' => 'Teste de e-mail']);
            audit('probar', 'config', null, 'teste de e-mail para ' . $me . ': ' . ($ok ? 'aceito' : 'falhou'));
            flash($ok ? "O servidor aceitou o teste para $me. Verifique sua caixa de entrada (e a pasta de spam)." : 'Não foi possível enviar o teste: ' . ($GLOBALS['ENVIO_ULTIMO_ERROR'] ?? '') . ' Os detalhes ficam em Sistema → Envios.', $ok ? 'ok' : 'err');
            redirect('sistema/configuracion');
        }
        if (post('accion') === 'webhook') {
            $tok = setting('telegram_token');
            if (strlen((string) setting('telegram_secret')) < 64) setting_set('telegram_secret', bin2hex(random_bytes(32))); // propio de esta Logia (cada una tiene su base)
            // Con varias Logias, cada bot avisa a la suya: la dirección lleva la clave de la Logia (sin sesión no hay otra forma de saberla).
            $hook = (!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . url('telegram/webhook') . (logia_es_principal() ? '' : '?logia=' . rawurlencode(logia_actual()));
            $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 6, 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\n",
                'content' => json_encode(['url' => $hook, 'secret_token' => setting('telegram_secret'), 'allowed_updates' => ['message']])]]);
            $r = $tok ? json_decode((string) @file_get_contents("https://api.telegram.org/bot$tok/setWebhook", false, $ctx), true) : null;
            flash($r && !empty($r['ok']) ? 'O Telegram foi conectado: os Irmãos já podem vincular suas contas.' : 'O Telegram recusou a conexão' . (!empty($r['description']) ? ': ' . $r['description'] : '') . '. O sistema precisa estar publicado na internet com HTTPS.', $r && !empty($r['ok']) ? 'ok' : 'err');
            redirect('sistema/configuracion');
        }
        if (!version_ok($version)) { flash(VERSION_MSG, 'err'); redirect('sistema/configuracion'); }
        foreach (['aguila_ia_cupo' => 'A cota mensal', 'aguila_ia_minuto' => 'O limite por Irmão', 'aguila_ia_minuto_logia' => 'O limite por Loja'] as $k => $l)
            if (post($k) !== '' && (!ctype_digit((string) post($k)) || (int) post($k) > 1000000)) { flash("$l da conversa com IA precisa ser um número inteiro, a partir de 0.", 'err'); redirect('sistema/configuracion'); }
        if (post('mail_from') !== '' && !filter_var(post('mail_from'), FILTER_VALIDATE_EMAIL)) { flash('O remetente dos e-mails não é um endereço válido.', 'err'); redirect('sistema/configuracion'); }
        $antes = []; foreach ($f as $k => $_) $antes[$k] = setting($k, '');
        foreach ($f as $k => $fd) setting_set($k, $fd['type'] === 'checkbox' ? (post($k) ? '1' : '') : post($k));
        $despues = []; foreach ($f as $k => $_) $despues[$k] = setting($k, '');
        $cambios = audit_cambios($antes, $despues); if (isset($cambios['telegram_token'])) $cambios['telegram_token'] = '(oculto)';
        audit('editar', 'config', null, json_encode(array_map(fn($k) => $k === 'telegram_token' ? '(oculto)' : $despues[$k], array_combine(array_keys($cambios), array_keys($cambios))), JSON_UNESCAPED_UNICODE), $cambios); flash('Configuração salva.'); redirect('sistema/configuracion');
    }
    $smtp = smtp_conf();
    $envio = '<div class="full-row envio-card"><ul class="info-list kv-list"><li><span class="muted">Envio por</span><b>' . e($smtp ? 'SMTP (' . $smtp['host'] . ')' : 'mail()') . '</b></li>'
        . ($smtp ? '<li><span class="muted">Porta e criptografia</span><b>' . (int) $smtp['port'] . ' · ' . e(['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS'][strtolower((string) $smtp['cifrado'])] ?? 'sem criptografia') . '</b></li>'
            . '<li><span class="muted">Usuário</span><b>' . e($smtp['usuario'] !== '' ? $smtp['usuario'] : 'sem autenticação') . '</b></li>' : '')
        . '<li><span class="muted">Remetente</span><b>' . e(correo_remitente()) . '</b></li></ul>'
        . '<p class="muted small">' . ($smtp ? 'É configurado no arquivo de configuração do servidor (config.php ou variáveis de ambiente SMTP_*), não por esta tela: a senha nunca passa pelo banco nem pelo navegador.'
            : 'Não há servidor SMTP no arquivo de configuração do servidor: é usada a função mail() do PHP (sendmail ou o SMTP do php.ini). Para usar SMTP, consulte o README (variáveis SMTP_*).') . '</p>'
        . ($edit ? '<button class="btn ghost" form="f-prueba">' . icon('send') . 'Enviar teste para ' . e(user()['email']) . '</button>' : '') . '</div>';
    $h = '<div class="form-wrap"><div class="nav-cards">'
        . '<a class="card nav-card" href="' . e(url('sistema/configuracion/notificaciones')) . '">' . icon('bell') . '<div><strong>Notificações</strong><span class="muted">Escolha quais seções enviam avisos e para quem.</span></div>' . icon('chevron', 'go') . '</a>'
        . '<a class="card nav-card" href="' . e(url('secretaria/administracion')) . '">' . icon('folder') . '<div><strong>Catálogos</strong><span class="muted">Tipos de sessão, categorias, situações e cargos.</span></div>' . icon('chevron', 'go') . '</a></div>'
        . '<form method="post" id="f-conf">' . csrf_field() . version_campo($version)
        . form_section('Tesouraria', form_fields_html($f, ['cuota_monto', 'cuota_vto_dia'], $rec))
        . form_section('Ano maçônico e presença', form_fields_html($f, ['anio_masonico_mes', 'asistencia_minima'], $rec))
        . form_section('Documentos', form_fields_html($f, ['pie_documentos'], $rec))
        . form_section('Telegram', '<p class="muted full-row">Com um bot do Telegram, os Irmãos podem receber os avisos no celular. Cada um vincula em Meu perfil → Telegram.</p>' . form_fields_html($f, ['telegram_bot', 'telegram_token'], $rec)
            . ($rec['telegram_token'] ? '<div class="full-row"><button class="btn ghost" form="f-hook">' . icon('refresh') . 'Conectar com o Telegram</button> <small class="help">Faça isso uma vez, com o sistema publicado na internet.</small></div>' : ''))
        . form_section('E-mail', $envio . form_fields_html($f, ['mail_from', 'correo_cumpleanos'], $rec)
            . '<p class="full-row small"><a class="ul" href="' . e(url('sistema/avisos-correo')) . '">Modelos de e-mail</a> · <a class="ul" href="' . e(url('sistema/correos')) . '">Envios</a></p>')
        . form_section('Águia Bicéfala', '<p class="muted full-row">A assistente da barra superior. Provedor de IA: <b>' . e(function_exists('aguila_proveedor') && aguila_proveedor() ? aguila_proveedor()->nombre() : 'não escolhido') . '</b>. Consumo e relatórios em <a class="ul" href="' . e(url('sistema/aguila-reportes')) . '">Sistema → Águia Bicéfala</a>.</p>' . form_fields_html($f, ['aguila_presentacion', 'aguila_ia', 'aguila_ia_cupo', 'aguila_ia_minuto', 'aguila_ia_minuto_logia'], $rec))
        . '</form><form method="post" id="f-hook">' . csrf_field() . '<input type="hidden" name="accion" value="webhook"></form>'
        . '<form method="post" id="f-prueba">' . csrf_field() . '<input type="hidden" name="accion" value="prueba_correo"></form>'
        . form_section('Banco de dados', '<p class="muted">Motor: <b>' . e(db_driver()) . '</b>. ' . (db_driver() === 'sqlite' ? 'Arquivo: <code>' . e(basename(logia_db_cfg()['sqlite_path'])) . '</code>. Para backup, copie esse arquivo e a pasta <code>data/privado</code> (os arquivos anexados).' : 'Faça o backup do banco com as ferramentas do servidor.') . '</p>', '', '', false)
        . ($edit ? '<div class="form-actions"><button class="btn" form="f-conf">' . icon('save') . 'Salvar alterações</button></div>' : '') . '</div>';
    if (!$edit) $h = str_replace(['<input ', '<select ', '<textarea '], ['<input disabled ', '<select disabled ', '<textarea disabled '], $h);
    page('Configuração', $h);
}

// Telegram llama a esta URL cuando alguien le escribe al bot. "/start CODIGO" vincula la cuenta.
function p_telegram_webhook() {
    $sec = setting('telegram_secret');
    if (!$sec || !hash_equals($sec, $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) { http_response_code(403); exit; }
    $u = json_decode((string) file_get_contents('php://input'), true);
    $msg = $u['message'] ?? null; $chat = $msg['chat']['id'] ?? null; $txt = trim($msg['text'] ?? '');
    if ($chat && preg_match('#^/start\s+([A-Za-z0-9]{6,40})$#', $txt, $m)) {
        $us = row('SELECT id FROM usuarios WHERE telegram_codigo = ?', [$m[1]]);
        if ($us) {
            q('UPDATE usuarios SET telegram_chat = ?, telegram_codigo = NULL WHERE id = ?', [(string) $chat, $us['id']]);
            audit('vincular', 'telegram', $us['id'], 'Telegram vinculado pelo bot', null, ($h = val('SELECT hermano_id FROM usuarios WHERE id = ?', [$us['id']])) ? (int) $h : null);
            telegram_send($chat, 'Pronto: sua conta de <b>' . e(cfg('app_name')) . '</b> foi vinculada. Você receberá os avisos por aqui.');
        } else telegram_send($chat, 'O código não é válido ou já foi usado. Gere um novo em Meu perfil → Telegram.');
    }
    header('Content-Type: application/json'); echo '{"ok":true}';
}


/* ================= MESA DE AYUDA ================= */
const TICKET_CATEGORIAS = ['Consulta geral', 'Problema técnico', 'Acesso e senha', 'Permissões', 'Tesouraria', 'Sugestão'];
const TICKET_ESTADOS = ['Aberto' => 'green', 'Respondido' => 'blue', 'Fechado' => 'gray'];
function ticket_estado_badge($e) { return '<span class="st-badge outline ' . (TICKET_ESTADOS[$e] ?? '') . '">' . e($e) . '</span>'; }
function p_mesa_ayuda() {
    $u = user(); $staff = is_admin();
    $w = []; $p = []; $chips = [];
    if (!$staff) { $w[] = 't.usuario_id = ?'; $p[] = $u['id']; }
    if (($q = get('q')) !== '') { $w[] = '(t.referencia LIKE ? OR t.asunto LIKE ? OR t.texto LIKE ? OR EXISTS (SELECT 1 FROM ticket_mensajes m WHERE m.ticket_id = t.id AND m.texto LIKE ?))'; array_push($p, ...array_fill(0, 4, "%$q%")); }
    $ests = array_combine(array_keys(TICKET_ESTADOS), array_keys(TICKET_ESTADOS));
    if (($s = get('f_estado')) !== '' && isset($ests[$s])) { $w[] = 't.estado = ?'; $p[] = $s; $chips[] = ['Estado: ' . $s, ['f_estado' => null, 'p' => null]]; }
    $cats = array_combine(TICKET_CATEGORIAS, TICKET_CATEGORIAS);
    if (($s = get('f_categoria')) !== '') { $w[] = 't.categoria = ?'; $p[] = $s; $chips[] = ['Categoria: ' . $s, ['f_categoria' => null, 'p' => null]]; }
    $from = 'FROM tickets t LEFT JOIN usuarios u ON u.id = t.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '');
    $sorts = ['ticket' => 't.asunto', 'autor' => 'h.apellido', 'estado' => 't.estado', 'actividad' => 'COALESCE(t.actualizado, t.fecha)'];
    [$sort, $dir] = sort_state($sorts, 'actividad');
    $total = (int) val("SELECT COUNT(*) $from", $p);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("SELECT t.*, u.email, h.apellido, h.nombres $from ORDER BY {$sorts[$sort]} $dir, t.id DESC LIMIT $per OFFSET $off", $p);
    $menu = '<div class="dd-label">Filtros</div>' . dd_filter('Filtrar por estado', 'f_estado', $ests, get('f_estado')) . dd_filter('Filtrar por categoria', 'f_categoria', $cats, get('f_categoria')) . dd_per($per, $auto);
    $h = '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar por referência, assunto ou mensagem…') . '<div class="spacer"></div>'
        . '<a class="btn" href="' . e(url('mesa-de-ayuda/nuevo')) . '">' . icon('plus') . 'Novo chamado</a>' . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_estado' => null, 'f_categoria' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table"><thead><tr><th class="c-menu"></th>' . sort_th('Chamado', 'ticket', $sort, $dir, 'wide') . sort_th('Autor', 'autor', $sort, $dir)
        . sort_th('Estado', 'estado', $sort, $dir) . sort_th('Última atividade', 'actividad', $sort, $dir) . '</tr></thead><tbody>';
    foreach ($list as $t) {
        $href = e(url('mesa-de-ayuda/ver?id=' . $t['id']));
        $h .= '<tr><td class="c-menu">' . row_menu('<a href="' . $href . '">' . icon('message') . 'Ver chamado</a>') . '</td>'
            . '<td class="wide"><a class="ticket-cell" href="' . $href . '"><span class="tdot ' . (TICKET_ESTADOS[$t['estado']] ?? '') . '"></span><span class="two-line"><strong>' . e($t['asunto']) . '</strong>'
            . '<small class="muted">' . e($t['referencia']) . ' · ' . e($t['categoria'] ?: 'Consulta geral') . '</small></span></a></td>'
            . '<td class="nowrap">' . e(nombre_corto($t)) . '</td><td>' . ticket_estado_badge($t['estado']) . '</td><td class="nowrap muted">' . e(fdatetime($t['actualizado'] ?: $t['fecha'])) . '</td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="5">' . empty_state($staff ? 'Não há chamados para esta busca ou filtros' : 'Você ainda não abriu nenhum chamado', 'help') . '</td></tr>';
    page('Central de ajuda', $h . '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'chamados') . '</section>');
}
function p_ticket_nuevo() {
    $u = user(); $errors = [];
    // ?origen=ruta&pantalla=título: la pantalla desde la que se pidió ayuda (enlace «Pedir ayuda sobre esta pantalla»).
    $origen = ticket_origen_limpio(is_post() ? post('origen') : get('origen')); $pantalla = mb_substr(trim(strip_tags((string) (is_post() ? post('pantalla') : get('pantalla')))), 0, 120);
    $rec = ['categoria' => $origen !== '' ? 'Problema técnico' : 'Consulta geral'];
    $f = ['categoria' => f('Categoria', 'select', ['req' => 1, 'options' => array_combine(TICKET_CATEGORIAS, TICKET_CATEGORIAS)]), 'asunto' => f('Assunto', 'text', ['req' => 1]),
        'texto' => f('Mensagem', 'textarea', ['req' => 1, 'max' => 5000, 'placeholder' => 'Conte o que você precisa. Se for um erro, informe em qual seção e o que estava fazendo.'])];
    if (is_post()) {
        csrf_check();
        $rec = ['categoria' => post('categoria'), 'asunto' => post('asunto'), 'texto' => post('texto')];
        foreach ($f as $k => $fd) if ($rec[$k] === '') $errors[] = "Preencha «{$fd['label']}».";
        if (!in_array($rec['categoria'], TICKET_CATEGORIAS, true)) $errors[] = 'Escolha uma categoria.';
        if (!$errors) {
            $id = insert('tickets', $rec + ['usuario_id' => $u['id'], 'fecha' => now(), 'actualizado' => now(), 'estado' => 'Aberto', 'origen' => $origen ?: null, 'pantalla' => $origen !== '' ? ($pantalla ?: null) : null]);
            ticket_marcar_visto($id, $u['id']);
            update('tickets', ['referencia' => ticket_ref($id, $u['id'])], $id); audit('crear', 'tickets', $id, json_encode($rec, JSON_UNESCAPED_UNICODE));
            foreach (rows("SELECT id FROM usuarios WHERE rol = 'admin' AND activo = 1 AND id <> ?", [$u['id']]) as $a) avisar('mesa-de-ayuda', 'ticket', $a['id'], 'Novo chamado: ' . $rec['asunto'], nombre_corto($u), 'Central de ajuda', 'Novo chamado', 'mesa-de-ayuda/ver?id=' . $id);
            flash('Chamado enviado. Responderemos por aqui e avisaremos no sino.'); redirect('mesa-de-ayuda/ver?id=' . $id);
        }
    }
    $h = '<div class="form-wrap"><form method="post">' . csrf_field() . ($errors ? '<div class="flash err">' . implode('<br>', array_map('e', $errors)) . '</div>' : '')
        . ($origen !== '' ? '<input type="hidden" name="origen" value="' . e($origen) . '"><input type="hidden" name="pantalla" value="' . e($pantalla) . '">' : '')
        . form_section('Novo chamado', ($origen !== '' ? '<p class="muted full-row">' . icon('info') . ' Tela: <b>' . e($pantalla ?: $origen) . '</b> <small>(' . e('/' . $origen) . ')</small>. Anexada ao chamado para sabermos onde você estava.</p>' : '') . form_fields_html($f, array_keys($f), $rec))
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('mesa-de-ayuda')) . '">Voltar</a><button class="btn">' . icon('send') . 'Enviar chamado</button></div></form></div>';
    render('page', ['title' => 'Novo chamado', 'html' => $h, 'actions' => '', 'crumb_trail' => [['mesa-de-ayuda', 'Central de ajuda']]]);
}
function p_ticket_ver() {
    $u = user(); $staff = is_admin();
    $t = row('SELECT * FROM tickets WHERE id = ?', [(int) get('id')]);
    if (!$t || (!$staff && (int) $t['usuario_id'] !== (int) $u['id'])) { flash('Esse chamado não existe ou não é seu.', 'err'); redirect('mesa-de-ayuda'); }
    if (is_post()) {
        csrf_check();
        $estado = $t['estado'];
        if (post('accion') === 'cerrar') $estado = 'Fechado';
        elseif (post('accion') === 'reabrir') $estado = 'Aberto';
        else {
            if (post('texto') === '') { flash('Escreva uma resposta.', 'err'); redirect('mesa-de-ayuda/ver?id=' . $t['id']); }
            insert('ticket_mensajes', ['ticket_id' => $t['id'], 'usuario_id' => $u['id'], 'fecha' => now(), 'texto' => mb_substr(post('texto'), 0, 5000)]);
            $estado = $staff && (int) $t['usuario_id'] !== (int) $u['id'] ? (isset(TICKET_ESTADOS[post('estado')]) ? post('estado') : 'Respondido') : 'Aberto';
            $para = (int) $t['usuario_id'] === (int) $u['id'] ? array_column(rows("SELECT id FROM usuarios WHERE rol = 'admin' AND activo = 1 AND id <> ?", [$u['id']]), 'id') : [$t['usuario_id']];
            foreach ($para as $pid) avisar('mesa-de-ayuda', 'respuesta', $pid, 'Resposta no chamado ' . $t['referencia'], mb_strimwidth(post('texto'), 0, 140, '…'), 'Central de ajuda', 'Resposta', 'mesa-de-ayuda/ver?id=' . $t['id']);
            audit('responder', 'tickets', $t['id']);
        }
        update('tickets', ['estado' => $estado, 'actualizado' => now()], $t['id']);
        redirect('mesa-de-ayuda/ver?id=' . $t['id']);
    }
    ticket_marcar_visto($t['id'], $u['id']);
    $msgs = [['usuario_id' => $t['usuario_id'], 'fecha' => $t['fecha'], 'texto' => $t['texto']], ...rows('SELECT * FROM ticket_mensajes WHERE ticket_id = ? ORDER BY id', [$t['id']])];
    $who = fn($id) => ($r = row('SELECT u.email, u.rol, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ?', [$id])) ? [nombre_corto($r), $r['rol'] === 'admin'] : ['Usuário excluído', false];
    $h = '<div class="form-wrap"><section class="card panel"><div class="panel-head ticket-head"><div><h3>' . e($t['asunto']) . '</h3><span class="muted small">' . e($t['referencia']) . ' · ' . e($t['categoria']) . ' · aberto em ' . e(fdatetime($t['fecha'])) . '</span>' . ($t['origen'] ? '<span class="muted small">Da tela <a class="ul" href="' . e(url($t['origen'])) . '">' . e($t['pantalla'] ?: '/' . $t['origen']) . '</a></span>' : '') . '</div>' . ticket_estado_badge($t['estado']) . '</div><div class="thread">';
    foreach ($msgs as $m) {
        [$n, $isStaff] = $who($m['usuario_id']); $mine = (int) $m['usuario_id'] === (int) $u['id'];
        $h .= '<article class="msg ' . ($mine ? 'mine' : '') . '"><header><strong>' . e($n) . '</strong>' . ($isStaff ? '<span class="tag-gray">Central de ajuda</span>' : '') . '<span class="muted small">' . e(fdatetime($m['fecha'])) . '</span></header><p>' . nl2br(e($m['texto'])) . '</p></article>';
    }
    $h .= '</div></section>';
    if ($t['estado'] !== 'Fechado' || $staff) {
        $extra = $staff && (int) $t['usuario_id'] !== (int) $u['id'] ? form_fields_html(['estado' => f('Estado após responder', 'select', ['options' => array_combine(array_keys(TICKET_ESTADOS), array_keys(TICKET_ESTADOS))])], ['estado'], ['estado' => 'Respondido']) : '';
        $h .= '<form method="post">' . csrf_field() . form_section('Responder', form_fields_html(['texto' => f('Mensagem', 'textarea', ['req' => 1, 'max' => 5000])], ['texto'], []) . $extra)
            . '<div class="form-actions"><a class="btn ghost" href="' . e(url('mesa-de-ayuda')) . '">Voltar</a>'
            . ($t['estado'] !== 'Fechado' ? '<button class="btn ghost" name="accion" value="cerrar" formnovalidate>' . icon('check-circle') . 'Fechar chamado</button>' : '<button class="btn ghost" name="accion" value="reabrir" formnovalidate>Reabrir</button>')
            . '<button class="btn" name="accion" value="responder">' . icon('reply') . 'Responder</button></div></form>';
    } else {
        $h .= '<div class="form-actions"><a class="btn ghost" href="' . e(url('mesa-de-ayuda')) . '">Voltar</a><form method="post">' . csrf_field() . '<button class="btn" name="accion" value="reabrir">Reabrir chamado</button></form></div>';
    }
    render('page', ['title' => 'Chamado ' . $t['referencia'], 'html' => $h . '</div>', 'actions' => '', 'crumb_trail' => [['mesa-de-ayuda', 'Central de ajuda']]]);
}

/* ================= USUARIOS ================= */
function clave_temporal() { $c = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $s = ''; for ($i = 0; $i < 12; $i++) $s .= $c[random_int(0, strlen($c) - 1)]; return $s; }
function p_usuarios() {
    require_perm('sistema/usuarios', 'editar');
    $me = (int) user()['id'];
    if (is_post()) {
        csrf_check();
        $id = (int) post('id'); $us = $id ? row('SELECT u.*, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ?', [$id]) : null;
        $volver = 'sistema/usuarios' . (post('_qs') ? '?' . post('_qs') : '');
        if (post('accion') === 'toggle' && $us && $id !== $me) {
            update('usuarios', ['activo' => $us['activo'] ? 0 : 1], $id); audit('editar', 'usuarios', $id, $us['activo'] ? 'desativado' : 'ativado');
            flash($us['activo'] ? 'Usuário desativado: não pode mais acessar.' : 'Usuário ativado.');
        }
        if (post('accion') === 'crear_todos') {
            $creds = [];
            foreach (rows("SELECT h.* FROM hermanos h LEFT JOIN usuarios u ON u.hermano_id = h.id WHERE u.id IS NULL AND h.estado = 'activo' AND h.email IS NOT NULL AND h.email <> ''") as $x) {
                if (val('SELECT COUNT(*) FROM usuarios WHERE LOWER(email) = LOWER(?)', [$x['email']])) continue;
                $pw = clave_temporal();
                insert('usuarios', ['email' => mb_strtolower($x['email']), 'hermano_id' => $x['id'], 'rol' => 'usuario', 'activo' => 1, 'clave_temporal' => 1, 'pass_hash' => password_hash($pw, PASSWORD_DEFAULT)]);
                $creds[] = [nombre_corto($x), $x['email'], $pw];
            }
            audit('crear_usuarios', 'usuarios', null, (string) count($creds));
            if ($creds) $_SESSION['temp_pw'] = $creds; else flash('Todos os Irmãos ativos com e-mail já possuem usuário.');
        }
        redirect($volver);
    }
    $w = []; $p = []; $chips = [];
    if (($q = get('q')) !== '') { $w[] = '(h.apellido LIKE ? OR h.nombres LIKE ? OR u.email LIKE ? OR h.matricula LIKE ?)'; array_push($p, ...array_fill(0, 4, "%$q%")); }
    $ests = ['1' => 'Ativos', '0' => 'Inativos'];
    if (($s = get('f_activo')) !== '' && isset($ests[$s])) { $w[] = 'u.activo = ?'; $p[] = (int) $s; $chips[] = ['Estado: ' . $ests[$s], ['f_activo' => null, 'p' => null]]; }
    if (($s = get('f_grado')) !== '' && isset(GRADOS[(int) $s])) { $w[] = 'h.grado = ?'; $p[] = (int) $s; $chips[] = ['Grau: ' . grado($s), ['f_grado' => null, 'p' => null]]; }
    $roles = ['admin' => 'Administradores', 'usuario' => 'Usuários'];
    if (($s = get('f_rol')) !== '' && isset($roles[$s])) { $w[] = 'u.rol = ?'; $p[] = $s; $chips[] = ['Papel: ' . $roles[$s], ['f_rol' => null, 'p' => null]]; }
    $from = 'FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '');
    $sorts = ['matricula' => 'CAST(h.matricula AS INTEGER)', 'grado' => 'h.grado', 'hermano' => 'COALESCE(h.apellido, u.email)', 'estado' => 'u.activo', 'temporal' => 'u.clave_temporal', 'ingreso' => "COALESCE(u.ultimo_login, '')"];
    [$sort, $dir] = sort_state($sorts, 'ingreso');
    if (get('export') === 'csv')
        csv_out('usuarios', ['Matrícula', 'Grau', 'Irmão', 'E-mail', 'Papel', 'Estado', 'Senha temporária', 'Dois fatores', 'Último acesso'], array_map(fn($r) => [$r['matricula'], $r['grado'] ? grado($r['grado']) : '',
            $r['apellido'] ? nombre_h($r) : '', $r['email'], $r['rol'] === 'admin' ? 'Administrador' : 'Usuário', $r['activo'] ? 'Ativo' : 'Inativo', $r['clave_temporal'] ? 'Sim' : 'Não', $r['totp_activo'] ? 'Sim' : 'Não',
            $r['ultimo_login'] ? fdatetime($r['ultimo_login']) : ''], rows("SELECT u.*, h.apellido, h.nombres, h.matricula, h.grado $from ORDER BY {$sorts[$sort]} $dir", $p)));
    $total = (int) val("SELECT COUNT(*) $from", $p);
    [$per, $page, $pages, $off, $auto] = paginate($total);
    $list = rows("SELECT u.*, h.apellido, h.nombres, h.matricula, h.grado $from ORDER BY {$sorts[$sort]} $dir, u.id LIMIT $per OFFSET $off", $p);
    $sinUsuario = (int) val("SELECT COUNT(*) FROM hermanos h LEFT JOIN usuarios u ON u.hermano_id = h.id WHERE u.id IS NULL AND h.estado = 'activo' AND h.email IS NOT NULL AND h.email <> ''");
    $qsHidden = '<input type="hidden" name="_qs" value="' . e($_SERVER['QUERY_STRING'] ?? '') . '">';
    $menu = '<div class="dd-label">Ações</div><a href="' . e(url('sistema/usuarios/nuevo')) . '">' . icon('user-plus') . 'Adicionar usuário</a>'
        . '<form method="post" data-confirm="Será criado um usuário com senha temporária para cada Irmão ativo com e-mail e sem acesso (' . $sinUsuario . '). Continuar?">' . csrf_field()
        . '<input type="hidden" name="accion" value="crear_todos"><button' . ($sinUsuario ? '' : ' disabled') . '>' . icon('users') . 'Criar acessos para Irmãos sem usuário (' . $sinUsuario . ')</button></form>'
        . '<div class="dd-label">Filtros</div>' . dd_filter('Filtrar por estado', 'f_activo', $ests, get('f_activo')) . dd_filter('Filtrar por grau', 'f_grado', GRADOS, get('f_grado'))
        . dd_filter('Filtrar por papel', 'f_rol', $roles, get('f_rol'))
        . '<div class="dd-label">Exportar</div><a href="' . e(qsx(['export' => 'csv'])) . '">' . icon('sheet') . 'Exportar CSV</a>' . dd_per($per, $auto);
    $h = '<section class="card panel cl"><div class="cl-bar">' . search_box('Buscar usuário…') . '<div class="spacer"></div>' . kebab($menu, count($chips)) . '</div>'
        . filter_chips($chips, ['f_activo' => null, 'f_grado' => null, 'f_rol' => null, 'p' => null])
        . '<div class="table-scroll"><table class="cl-table"><thead><tr><th class="c-menu"></th>' . sort_th('Matrícula', 'matricula', $sort, $dir, 'num') . sort_th('Grau', 'grado', $sort, $dir)
        . sort_th('Irmão', 'hermano', $sort, $dir, 'wide') . sort_th('Estado', 'estado', $sort, $dir) . sort_th('Senha temporária', 'temporal', $sort, $dir) . sort_th('Último acesso', 'ingreso', $sort, $dir, 'num') . '</tr></thead><tbody>';
    foreach ($list as $r) {
        $m = '<a href="' . e(url('sistema/usuarios/editar?id=' . $r['id'])) . '">' . icon('edit') . 'Editar</a>'
            . '<form method="post" action="' . e(url('sistema/usuarios/' . $r['id'] . '/reset-password')) . '" data-confirm="Será gerada uma nova senha temporária e a atual deixará de funcionar. Continuar?">' . csrf_field() . $qsHidden . '<button>' . icon('key') . 'Redefinir senha</button></form>'
            . ((int) $r['id'] !== $me ? '<form method="post">' . csrf_field() . $qsHidden . '<input type="hidden" name="accion" value="toggle"><input type="hidden" name="id" value="' . $r['id'] . '"><button class="' . ($r['activo'] ? 'danger-item' : '') . '">' . icon('power') . ($r['activo'] ? 'Desativar' : 'Ativar') . '</button></form>' : '');
        $tags = ($r['rol'] === 'admin' ? '<span>Administrador</span>' : '') . ($r['totp_activo'] ? '<span>Dois fatores</span>' : '') . ($r['telegram_chat'] ? '<span>Telegram</span>' : '');
        $h .= '<tr><td class="c-menu">' . row_menu($m) . '</td><td class="num">' . e($r['matricula'] ?: '—') . '</td><td>' . grado_badge($r['grado']) . '</td>'
            . '<td class="wide"><div class="two-line"><span>' . e($r['apellido'] ? nombre_h($r) : $r['email']) . '</span>' . ($r['apellido'] ? '<small class="muted">' . e($r['email']) . '</small>' : '') . ($tags ? '<div class="tags">' . $tags . '</div>' : '') . '</div></td>'
            . '<td>' . ($r['activo'] ? '<span class="st-badge soft-green">Ativo</span>' : '<span class="st-badge soft-gray">Inativo</span>') . '</td>'
            . '<td>' . ($r['clave_temporal'] ? '<span class="st-badge soft-amber">Sim</span>' : '<span class="muted">-</span>') . '</td><td class="num nowrap">' . e($r['ultimo_login'] ? fdatetime($r['ultimo_login']) : 'Nunca') . '</td></tr>';
    }
    if (!$list) $h .= '<tr><td class="empty-cell" colspan="7">' . empty_state('Não há usuários para esta busca ou filtros', 'users') . '</td></tr>';
    $h .= '</tbody></table></div>' . list_foot(count($list), $total, $page, $pages, $per, 'usuários') . '</section>';
    $h .= temp_pw_dialog();
    page('Usuários', $h);
}
// Muestra una sola vez las claves temporales recién generadas
function temp_pw_dialog() {
    $c = $_SESSION['temp_pw'] ?? null; unset($_SESSION['temp_pw']);
    if (!$c) return '';
    $txt = implode("\n", array_map(fn($x) => "{$x[0]} — {$x[1]} — senha: {$x[2]}", $c));
    return '<dialog class="dlg" id="dlg-pw" data-autoopen><h3>' . (count($c) === 1 ? 'Senha temporária gerada' : count($c) . ' usuários criados') . '</h3>'
        . '<p class="muted">Copie agora e entregue ao Irmão por um meio seguro: ela não é exibida novamente. Ao entrar, o sistema pedirá que escolha uma senha própria.</p>'
        . table_html(['Irmão', 'E-mail', 'Senha temporária'], array_map(fn($x) => [e($x[0]), e($x[1]), '<code>' . e($x[2]) . '</code>'], $c))
        . '<textarea id="pw-copy" class="vh" readonly>' . e($txt) . '</textarea>'
        . '<div class="dlg-actions"><button class="btn ghost" type="button" data-copy="pw-copy">' . icon('copy') . 'Copiar</button><button class="btn" type="button" data-cerrar-dialog>Pronto</button></div></dialog>';
}
function p_usuario_form() {
    require_perm('sistema/usuarios', 'editar');
    $id = (int) get('id'); $ed = $id ? row('SELECT * FROM usuarios WHERE id = ?', [$id]) : null;
    if ($id && !$ed) { flash('Usuário não encontrado.', 'err'); redirect('sistema/usuarios'); }
    $hs = []; foreach (rows('SELECT h.id, h.apellido, h.nombres, h.matricula FROM hermanos h LEFT JOIN usuarios u ON u.hermano_id = h.id WHERE u.id IS NULL OR u.id = ? ORDER BY h.apellido, h.nombres', [$id]) as $x)
        $hs[$x['id']] = nombre_h($x) . ($x['matricula'] ? ' · ' . $x['matricula'] : '');
    $f = ['email' => f('E-mail de acesso', 'email', ['req' => 1]), 'hermano_id' => f('Irmão vinculado', 'select', ['options' => $hs, 'help' => 'Suas permissões vêm do grau e dos cargos deste Irmão.']),
        'rol' => f('Papel', 'select', ['req' => 1, 'options' => ['usuario' => 'Usuário (permissões por grau e cargo)', 'admin' => 'Administrador (acesso total)']]),
        'activo' => f('Usuário ativo', 'checkbox', ['help' => 'Se desativar, não pode acessar.'])];
    if (!$ed) $f['clave'] = f('Senha inicial', 'text', ['help' => 'Opcional. Se deixar em branco, será gerada uma senha temporária. No primeiro acesso será solicitado escolher uma própria.']);
    if ($ed && $ed['totp_activo']) $f['quitar_2fa'] = f('Desativar a autenticação em dois fatores', 'checkbox', ['help' => 'Use se o Irmão perdeu o celular com o aplicativo.']);
    $rec = $ed ?: ['rol' => 'usuario', 'activo' => 1]; $errors = [];
    if (is_post()) {
        csrf_check();
        $data = ['email' => mb_strtolower(post('email')), 'hermano_id' => post('hermano_id') ?: null, 'rol' => post('rol') === 'admin' ? 'admin' : 'usuario', 'activo' => post('activo') ? 1 : 0];
        if ($ed && (int) $ed['id'] === (int) user()['id']) { $data['activo'] = 1; $data['rol'] = $ed['rol']; }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Informe um e-mail válido.';
        elseif (val('SELECT COUNT(*) FROM usuarios WHERE LOWER(email) = ? AND id <> ?', [$data['email'], $id])) $errors[] = 'Já existe um usuário com esse e-mail.';
        if (!$ed && post('clave') !== '' && (mb_strlen(post('clave')) < 12 || strlen(post('clave')) > PW_MAX_BYTES)) $errors[] = 'A senha inicial deve ter entre 12 caracteres e 72 bytes.';
        if (!$errors) {
            if (post('quitar_2fa')) $data += ['totp_activo' => 0, 'totp_secret' => null, 'totp_recuperacion' => null];
            $cambioMail = $ed && mb_strtolower((string) $ed['email']) !== $data['email'];
            if ($cambioMail) $data['email_verificado'] = null; // hasta que el titular lo confirme desde Mi perfil
            if ($ed) {
                update('usuarios', $data, $id); audit('editar', 'usuarios', $id, json_encode($data, JSON_UNESCAPED_UNICODE), $cambioMail ? ['email' => $ed['email']] : null, $ed['hermano_id'] ?: null);
                flash('Usuário salvo.' . ($cambioMail ? ' O novo e-mail fica sem verificação até o Irmão confirmá-lo em Meu perfil → E-mail de segurança.' : ''));
            }
            else {
                $pw = post('clave') ?: clave_temporal();
                $nid = insert('usuarios', $data + ['pass_hash' => password_hash($pw, PASSWORD_DEFAULT), 'clave_temporal' => 1]);
                audit('crear', 'usuarios', $nid, json_encode($data, JSON_UNESCAPED_UNICODE));
                $hx = $data['hermano_id'] ? row('SELECT apellido, nombres FROM hermanos WHERE id = ?', [$data['hermano_id']]) : null;
                $_SESSION['temp_pw'] = [[$hx ? nombre_corto($hx) : $data['email'], $data['email'], $pw]];
            }
            redirect('sistema/usuarios');
        }
        $rec = array_merge($rec, $data);
    }
    $h = '<div class="form-wrap narrow-form"><form method="post">' . csrf_field() . ($errors ? '<div class="flash err">' . implode('<br>', array_map('e', $errors)) . '</div>' : '')
        . form_section('Dados de acesso', form_fields_html($f, array_keys($f), $rec))
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('sistema/usuarios')) . '">Voltar</a><button class="btn">' . ($ed ? icon('save') . 'Salvar alterações' : icon('plus') . 'Adicionar usuário') . '</button></div></form></div>';
    render('page', ['title' => $ed ? 'Editar usuário' : 'Adicionar usuário', 'html' => $h, 'actions' => '', 'crumb_trail' => [['sistema/usuarios', 'Usuários']]]);
}

/* ================= PERMISOS ================= */
function p_permisos($tipo, $m = null) {
    $mod = "sistema/permisos-$tipo";
    require_perm($mod);
    $edit = can($mod, 'editar');
    $tipoLbl = $tipo === 'grado' ? 'grau' : 'cargo';
    $titulo = 'Permissões por ' . $tipoLbl;
    $refs = $tipo === 'grado' ? GRADOS : cargos_options();
    $mods = all_modules(); foreach (PUBLIC_MODULES as $pm) unset($mods[$pm]);
    if (is_post() && $edit && post('accion') === 'reset') {
        csrf_check(); seed_permisos($tipo); audit('restablecer', 'permisos', null, $tipo);
        flash('As permissões por ' . $tipoLbl . ' foram restauradas para os valores padrão.'); redirect($mod);
    }
    // Las secciones tienen dirección propia: sistema/permisos-{tipo}/{sección}. La forma vieja ?m= redirige.
    if ($m === null && get('m') !== '') redirect("$mod/" . get('m'));
    if ($m !== null) {
        if (!isset($mods[$m])) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Essa seção não existe.']); return; }
        if ($m === 'tesoreria/tesoro') { p_permisos_tesoro($tipo, $refs, $edit); return; }
        // Versión de lo que se abrió: si otro lo cambió mientras tanto, no se pisa.
        $version = version_de(rows('SELECT ref_id, ver, editar FROM permisos WHERE tipo = ? AND modulo = ? ORDER BY ref_id', [$tipo, $m]));
        if (is_post()) {
            csrf_check(); require_perm($mod, 'editar');
            if (!version_ok($version)) { flash(VERSION_MSG, 'err'); redirect("$mod/$m"); }
            $permTxt = fn() => implode(', ', array_map(fn($p) => ($refs[$p['ref_id']] ?? $p['ref_id']) . ($p['editar'] ? ' (editar)' : ' (ver)'), rows('SELECT * FROM permisos WHERE tipo = ? AND modulo = ?', [$tipo, $m]))) ?: 'Sem acesso';
            $antes = $permTxt();
            q('DELETE FROM permisos WHERE tipo = ? AND modulo = ?', [$tipo, $m]);
            foreach ($refs as $rid => $_) {
                $v = !empty($_POST['v'][$rid]); $ed = !empty($_POST['e'][$rid]);
                if ($v || $ed) insert('permisos', ['modulo' => $m, 'tipo' => $tipo, 'ref_id' => $rid, 'ver' => 1, 'editar' => $ed ? 1 : 0]);
            }
            audit('editar', 'permisos', null, json_encode(['tipo' => $tipo, 'modulo' => $m, 'permisos' => $permTxt()], JSON_UNESCAPED_UNICODE), ['permisos' => $antes]); flash('Permissões de ' . $mods[$m] . ' salvas.'); redirect("$mod/$m");
        }
        $cur = []; foreach (rows('SELECT * FROM permisos WHERE tipo = ? AND modulo = ?', [$tipo, $m]) as $p) $cur[$p['ref_id']] = $p;
        $dis = $edit ? '' : ' disabled';
        $rowsH = '';
        foreach ($refs as $rid => $nom) {
            $p = $cur[$rid] ?? null;
            $rowsH .= '<tr><td>' . e($nom) . '</td><td class="c"><label class="switch"><input type="checkbox" name="v[' . $rid . ']" value="1" data-ver' . ($p ? ' checked' : '') . $dis . '><i></i></label></td>'
                . '<td class="c"><label class="switch"><input type="checkbox" name="e[' . $rid . ']" value="1" data-editar' . ($p && $p['editar'] ? ' checked' : '') . $dis . '><i></i></label></td></tr>';
        }
        $h = '<div class="form-wrap narrow-form"><form method="post">' . csrf_field() . version_campo($version) . '<section class="card panel form-sec"><div class="panel-head"><h3>' . icon('shield') . e($mods[$m]) . '</h3></div>'
            . '<div class="sec-body"><p class="muted">Marque o que cada ' . $tipoLbl . ' pode <b>ver</b> e <b>editar</b> nesta seção. Editar inclui ver. As permissões são somadas: cada Irmão tem as do seu grau mais as dos seus cargos vigentes. Os administradores veem tudo.</p></div>'
            . '<table class="cl-table perm-table"><thead><tr><th>' . ($tipo === 'grado' ? 'Grau' : 'Cargo') . '</th><th class="c">Ver</th><th class="c">Editar</th></tr></thead><tbody>' . $rowsH . '</tbody></table></section>'
            . '<div class="form-actions"><a class="btn ghost" href="' . e(url($mod)) . '">Voltar</a>' . ($edit ? '<button class="btn">' . icon('save') . 'Salvar alterações</button>' : '') . '</div></form></div>';
        render('page', ['title' => $mods[$m], 'html' => $h, 'actions' => '', 'crumb_trail' => [[$mod, $titulo]], 'subtitle' => $titulo]);
        return;
    }
    $cnt = []; foreach (rows('SELECT modulo, COUNT(*) n, SUM(editar) e FROM permisos WHERE tipo = ? GROUP BY modulo', [$tipo]) as $r) $cnt[$r['modulo']] = $r;
    $tesN = (int) val('SELECT COUNT(DISTINCT ref_id) FROM permisos WHERE tipo = ? AND modulo IN (' . implode(',', array_fill(0, count(TES_PERMISOS), '?')) . ')', [$tipo, ...array_keys(TES_PERMISOS)]);
    $tot = count($refs);
    $h = '<div class="hub"><p class="muted">Escolha uma seção para configurar suas permissões por ' . $tipoLbl . '.</p>';
    foreach (menu() as [$sec, $items]) {
        $its = array_filter($items, fn($i) => isset($mods[$i[0]]));
        if (!$its) continue;
        $h .= '<section class="card panel hub-sec"><div class="panel-head"><h3>' . e($sec) . '</h3></div><div class="hub-grid">';
        foreach ($its as [$path, $label]) {
            $c = $cnt[$path] ?? null;
            $res = $path === 'tesoreria/tesoro' ? ($tesN ? 'Com alguma permissão: ' . $tesN . ' de ' . $tot . ' · 7 permissões próprias' : 'Sem acesso') : ($c ? 'Ver: ' . $c['n'] . ' de ' . $tot . ' · Editar: ' . (int) $c['e'] : 'Sem acesso');
            $h .= '<a class="hub-btn" href="' . e(url("$mod/$path")) . '">' . icon('shield') . '<span>' . e($label) . '<small>' . e($res) . '</small></span>' . icon('arrow', 'go') . '</a>';
        }
        $h .= '</div></section>';
    }
    if ($edit) $h .= '<section class="card panel hub-sec"><div class="panel-head"><h3>Restaurar todas as permissões</h3></div><div class="sec-body"><p class="muted">Substitui as permissões por ' . $tipoLbl . ' de todas as seções pelos seus valores padrão.</p>'
        . '<form method="post" data-confirm="As alterações feitas nas permissões por ' . $tipoLbl . ' serão perdidas. Continuar?">' . csrf_field() . '<input type="hidden" name="accion" value="reset"><button class="btn danger-outline">Restaurar todas as permissões</button></form></div></section>';
    page($titulo, $h . '</div>');
}

// Tesoro: siete permisos por grado o por cargo (ver todo/propio, detalle de todo/propio, agregar, editar, borrar).
function p_permisos_tesoro($tipo, array $refs, $edit) {
    $mod = "sistema/permisos-$tipo"; $keys = array_keys(TES_PERMISOS); $in = implode(',', array_fill(0, count($keys), '?'));
    $tipoLbl = $tipo === 'grado' ? 'grau' : 'cargo';
    $leer = fn() => rows("SELECT modulo, ref_id FROM permisos WHERE tipo = ? AND modulo IN ($in) ORDER BY modulo, ref_id", [$tipo, ...$keys]);
    $txt = function (array $rs) use ($refs) { $o = []; foreach ($rs as $r) $o[$refs[$r['ref_id']] ?? $r['ref_id']][] = TES_PERMISOS[$r['modulo']][0]; return $o ? implode('; ', array_map(fn($k, $v) => "$k: " . implode(', ', $v), array_keys($o), $o)) : 'Sem acesso'; };
    $actual = $leer(); $version = version_de($actual);
    if (is_post()) {
        csrf_check(); require_perm($mod, 'editar');
        if (!version_ok($version)) { flash(VERSION_MSG, 'err'); redirect("$mod/tesoreria/tesoro"); }
        db()->beginTransaction();
        q("DELETE FROM permisos WHERE tipo = ? AND modulo IN ($in)", [$tipo, ...$keys]);
        foreach ($refs as $rid => $_) {
            $sel = array_values(array_intersect($keys, array_keys((array) ($_POST['p'][$rid] ?? []))));
            // «Ver propio» necesita «Detalle propio» (como «Editar» incluye «Ver»).
            if (in_array('tesoreria/ver_propio', $sel, true) && !in_array('tesoreria/detalle_propio', $sel, true)) $sel[] = 'tesoreria/detalle_propio';
            foreach ($sel as $k) insert('permisos', ['modulo' => $k, 'tipo' => $tipo, 'ref_id' => $rid, 'ver' => 1, 'editar' => 0]);
        }
        db()->commit();
        audit('editar', 'permisos', null, json_encode(['tipo' => $tipo, 'modulo' => 'tesoreria/tesoro', 'permisos' => $txt($leer())], JSON_UNESCAPED_UNICODE), ['permisos' => $txt($actual)]);
        flash('Permissões do Tesouro salvas.'); redirect("$mod/tesoreria/tesoro");
    }
    $on = []; foreach ($actual as $r) $on[$r['ref_id']][$r['modulo']] = 1;
    $dis = $edit ? '' : ' disabled';
    $head = '<th>' . ($tipo === 'grado' ? 'Grau' : 'Cargo') . '</th>' . implode('', array_map(fn($k) => '<th class="c" title="' . e(TES_PERMISOS[$k][1]) . '">' . e(TES_PERMISOS[$k][0]) . '</th>', $keys));
    $rowsH = '';
    foreach ($refs as $rid => $nom) {
        $rowsH .= '<tr><td>' . e($nom) . '</td>';
        foreach ($keys as $k) $rowsH .= '<td class="c"><label class="switch"><input type="checkbox" name="p[' . $rid . '][' . e($k) . ']" value="1" data-tes="' . e(substr($k, 10)) . '"' . (!empty($on[$rid][$k]) ? ' checked' : '') . $dis . '><i></i></label></td>';
        $rowsH .= '</tr>';
    }
    $ayuda = '<ul class="muted small tes-perm-help">' . implode('', array_map(fn($k) => '<li><b>' . e(TES_PERMISOS[$k][0]) . ':</b> ' . e(TES_PERMISOS[$k][1]) . '</li>', $keys)) . '</ul>';
    $h = '<div class="form-wrap"><form method="post" data-tes-perm>' . csrf_field() . version_campo($version) . '<section class="card panel form-sec"><div class="panel-head"><h3>' . icon('shield') . 'Tesouro</h3></div>'
        . '<div class="sec-body"><p class="muted">O Tesouro tem permissões separadas para ver o livro, abrir cada lançamento e seu comprovante, e lançar, modificar ou excluir. «Próprio» é o que corresponde ao Irmão do usuário. '
        . 'As permissões são somadas: cada Irmão tem as do seu grau mais as dos seus cargos vigentes.</p>' . $ayuda . '</div>'
        . '<div class="table-scroll"><table class="cl-table perm-table tes-perm"><thead><tr>' . $head . '</tr></thead><tbody>' . $rowsH . '</tbody></table></div></section>'
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url($mod)) . '">Voltar</a>' . ($edit ? '<button class="btn">' . icon('save') . 'Salvar alterações</button>' : '') . '</div></form></div>';
    render('page', ['title' => 'Tesouro', 'html' => $h, 'actions' => '', 'crumb_trail' => [[$mod, 'Permissões por ' . $tipoLbl]], 'subtitle' => 'Permissões por ' . $tipoLbl]);
}

/* ================= NOVEDADES Y ACERCA DE ================= */
const APP_VERSION = '1.10.0';
function novedades() {
    return [
        ['1.10.0', '2026-12-09', [
            ['Segurança', 'O Tesouro completo (livro, saldos e a conta corrente dos demais) deixa de ser visível para todos os Mestres: cada Irmão vê só o seu, e o resto fica com o Venerável Mestre e os cargos da tesouraria.', 'sistema/permisos'],
            ['Novo', 'O Tesoureiro passa a ver e manejar o Tronco de Beneficência (saco da viúva), junto com o Hospitaleiro, e a Administração da tesouraria.', 'sistema/permisos'],
            ['Novo', 'Permissões por padrão para o Primeiro e o Segundo Vigilante, o Primeiro e o Segundo Experto e o Guarda do Templo.', 'sistema/permisos'],
            ['Segurança', 'As sessões, pranchas e documentos de um grau superior não aparecem mais no Início, no livro de presença, na lista de presença, no Histórico Maçônico nem no Balanço Anual de quem não tem esse grau.', 'sistema/permisos'],
        ]],
        ['1.9.0', '2026-12-01', [
            ['Novo', 'Águia Bicéfala: o assistente da barra superior. Mostra a ajuda da tela em que você está, busca no Guia de uso e responde consultas sobre seu saldo, suas mensalidades, seu último pagamento, sua presença, as próximas sessões e eventos, os aniversários do mês e seus chamados, sempre com suas permissões.', 'general/aguila-bicefala'],
            ['Novo', 'Ao tocar a águia aparece a coroa imperial sobre as duas cabeças, a águia desce voando e o painel se abre a partir dela. Minimizada, a águia espera em um canto e olha para o ponteiro; ao fechar, volta para a barra. Com «reduzir movimento» ativado no dispositivo, tudo aparece direto.', 'general/aguila-bicefala'],
            ['Novo', 'O painel da Águia se minimiza em um botão no canto e mantém a conversa enquanto você navega. No celular ocupa a tela e se ajusta ao teclado.', 'general/aguila-bicefala'],
            ['Novo', 'Histórico pessoal de conversas com a Águia, com 👍/👎 e «Denunciar resposta» em cada resposta.', 'general/aguila-bicefala'],
            ['Novo', 'Sistema → Águia Bicéfala: consumo do assistente por mês e respostas denunciadas, para administradores.', 'sistema/aguila-reportes'],
            ['Novo', 'Configuração → Águia Bicéfala: complemento da apresentação e a conversa com IA (desativada por padrão) com cota mensal e limites por minuto. Ainda não há um provedor de IA escolhido.', 'sistema/configuracion'],
            ['Melhoria', 'O Guia de uso tem um tema para Início.', 'general/inicio'],
        ]],
        ['1.8.0', '2026-11-03', [
            ['Segurança', 'Todos os arquivos (fotos de perfil, comprovantes, fotos da galeria, atas, documentos e o logo) são salvos fora da pasta pública e só são abertos com sessão e com permissão para ver a seção e o grau do registro. Os links antigos para /uploads levam ao novo endereço para quem tem sessão. Ao atualizar, os arquivos anteriores são movidos automaticamente.', 'general/archivos'],
            ['Melhoria', 'Os arquivos novos são salvos com um nome interno único (seção, data e código); ao baixá-los mantêm o nome com que foram enviados.', 'general/archivos'],
            ['Novo', 'Se um formulário volta com um erro, o arquivo que você escolheu fica pronto para salvar: não é preciso escolhê-lo de novo.', 'general/archivos'],
            ['Novo', 'Aviso «X está editando isto» quando duas pessoas abrem o mesmo registro, com a opção «Editar mesmo assim». Nas listagens são marcadas as linhas que alguém está editando.', 'general/edicion-simultanea'],
            ['Novo', 'Várias Lojas na mesma instalação: cada uma com seus dados e arquivos. Quem tem conta em mais de uma troca de Loja pela barra superior.', 'cuenta/varias-logias'],
            ['Segurança', 'Para passar de uma Loja para outra, o e-mail de acesso tem que estar verificado nas duas contas. Se um administrador altera o e-mail de um usuário, ele fica não verificado até que o titular o confirme em Meu perfil.', 'cuenta/varias-logias'],
            ['Segurança', 'Telegram: cada Loja tem sua própria chave secreta para o webhook; as mensagens que chegam sem ela são rejeitadas.', 'sistema/configuracion'],
            ['Melhoria', 'O logo da Loja aparece na tela de acesso e vai dentro dos e-mails (com uma versão formatada além do texto). É o único arquivo público.', 'general/archivos'],
            ['Novo', 'Permissões da Tesouraria separadas: ver tudo ou só o próprio, abrir o detalhe de tudo ou do próprio, adicionar, editar e excluir, por grau e por cargo. Novos cargos Tesoureiro Adjunto, Subtesoureiro e Arquiteto Revisor.', 'tesoreria/tesoro'],
            ['Novo', 'Permissão própria para o Balanço oficial com assinaturas (Venerável Mestre e Secretário). O PDF comum continua sem assinaturas.', 'logia/balance-anual'],
            ['Novo', 'Os avisos de cada seção podem ser enviados também ao Irmão afetado, a um ou vários cargos e a e-mails que não são usuários.', 'sistema/notificaciones'],
            ['Novo', 'Fila de envios: os envios em massa são salvos e a página responde na hora; saem em segundo plano com novas tentativas após 1, 5 e 15 minutos. Estado da fila no Registro técnico.', 'sistema/correos'],
            ['Melhoria', '«E-mails enviados» passa a se chamar Envios e inclui as mensagens de Telegram, com canal, seção, ação e tentativas. Estados mais precisos: aceito pelo servidor, falhou, marcado como devolvido.', 'sistema/correos'],
            ['Novo', 'E-mail por SMTP (configurado no servidor, não na tela), com botão para enviar um teste em Configuração.', 'sistema/configuracion'],
            ['Melhoria', 'O sino e a mensageria se atualizam sozinhos a cada 30 segundos enquanto a aba está visível.', 'sistema/notificaciones'],
            ['Melhoria', 'Auditoria: navegador e Irmão afetado em cada evento, com filtro; ficam registrados os acessos, os acessos com falha, os encerramentos de sessão, as redefinições de senha e as alterações de dois fatores e de Telegram.', 'sistema/auditoria'],
            ['Segurança', 'As senhas, os segredos de dois fatores, os códigos de recuperação e os tokens nunca são salvos na Auditoria: aparece «(alterado)».', 'sistema/auditoria'],
            ['Segurança', 'Se outra pessoa alterou as permissões, a Configuração ou os avisos de uma seção enquanto você os tinha abertos, as alterações dela não são sobrescritas: você é avisado.', 'sistema/permisos'],
            ['Segurança', 'Senhas novas de 12 caracteres a 72 bytes, verificado também enquanto você digita. Meu perfil mostra quantos códigos de recuperação restam e avisa quando são 2 ou menos.', 'cuenta/seguridad'],
            ['Melhoria', 'Tarefas agendadas a cada 5 minutos (php bin/tareas.php), sem rodar duas vezes ao mesmo tempo; cada tarefa deixa seu resultado no Registro técnico.', 'sistema/registros'],
            ['Melhoria', 'Sobre cita a fonte dos dados de províncias, departamentos e localidades (datos.gob.ar, CC-BY 4.0).', 'sistema/configuracion'],
        ]],
        ['1.7.0', '2026-10-06', [
            ['Novo', 'O sino se atualiza sem recarregar a página: o número conta os avisos novos e se apaga ao abri-lo; os avisos podem ser removidos do painel um por um. Ao voltar para a aba, o número se atualiza sozinho.', 'sistema/notificaciones'],
            ['Novo', 'Cada seção tem sua página de avisos (Configuração → Notificações): inclusões, alterações e exclusões, seus eventos próprios (convocação, resposta de presença, pagamento registrado, sindicância, difusão, chamados) e os canais: sino, Telegram e e-mail.', 'sistema/notificaciones'],
            ['Novo', 'Modelos de e-mail editáveis para os e-mails automáticos (convocação, lembrete de mensalidade, pagamento registrado, aniversário, aviso do sistema e avisos de segurança), com variáveis como {nombre} e {fecha}, pré-visualização e envio de teste.', 'sistema/avisos-correo'],
            ['Novo', 'E-mails enviados: o registro de cada e-mail com destinatário, assunto, estado (enviado, falhou ou devolvido) e data, com filtros e exportação para CSV.', 'sistema/correos'],
            ['Novo', 'Lembrete de mensalidades por e-mail em Mensalidades e pagamentos, e saudação de aniversário automática (opcional, em Configuração → E-mail).', 'sistema/configuracion'],
            ['Novo', 'Auditoria: cada evento tem sua página de detalhe com os valores anteriores e novos de cada campo modificado; a exportação respeita os filtros e inclui os valores anteriores.', 'sistema/auditoria'],
            ['Novo', 'Registro técnico para o administrador: erros do sistema, e-mails e mensagens de Telegram que não saíram e tarefas diárias.', 'sistema/registros'],
            ['Novo', 'Códigos de recuperação para a autenticação de dois fatores: são mostrados uma vez ao ativá-la e podem ser regenerados em Meu perfil com a senha.', 'cuenta/seguridad'],
            ['Novo', 'Pedir ajuda em qualquer tela: o chamado leva a tela de origem. O ícone de ajuda mostra os chamados com respostas não lidas.', 'sistema/mesa-de-ayuda'],
            ['Melhoria', 'Permissões por grau e por cargo com uma página por seção, com endereço próprio.', 'sistema/permisos'],
            ['Melhoria', 'Endereço: ao escolher a província são sugeridos seus departamentos ou municípios e suas localidades (dados oficiais de datos.gob.ar incluídos no sistema).', 'cuenta/mi-perfil'],
            ['Segurança', 'Redefinir a senha de um usuário gera uma senha temporária de troca obrigatória e avisa o usuário por e-mail (sem a senha).', 'sistema/usuarios'],
            ['Segurança', 'As fotos de perfil novas são salvas fora da pasta pública e só são vistas com sessão iniciada.', 'cuenta/mi-perfil'],
            ['Correção', '«Marcar todas como lidas» não afeta mais avisos de outros usuários.', 'sistema/notificaciones'],
        ]],
        ['1.6.0', '2026-09-08', [
            ['Novo', 'Ficha de cada Irmão em uma página somente leitura, separada da edição, com abas para dados complementares, documentação, assinatura, histórico maçônico e conta corrente. Mostra o processo de origem (iniciação, filiação ou regularização) com link para o processo.', 'hermanos/ficha'],
            ['Novo', 'Dados complementares do Irmão: família, estudos e trabalho, saúde e contato de emergência. Cada Irmão pode preencher os seus.', 'hermanos/complementarios'],
            ['Novo', 'Documentação de cada Irmão (RG, certidões, diplomas): os arquivos são salvos fora da pasta pública e só são vistos com permissão; cada consulta fica na Auditoria.', 'hermanos/documentacion'],
            ['Novo', 'Assinatura digitalizada do Irmão, enviada como imagem ou desenhada na tela. O Balanço anual em PDF leva as assinaturas do Venerável Mestre e do Secretário.', 'hermanos/firma'],
            ['Novo', 'Importação do cadastro a partir do arquivo da Grande Loja, com escolha de colunas, reconhecimento dos Irmãos existentes e pré-visualização de inclusões e atualizações com o valor anterior e o novo de cada dado.', 'hermanos/importar-gran-logia'],
            ['Novo', 'Página de detalhe de cada registro de Cargos, Atividade e Membros Especiais.', 'hermanos/detalle-registros'],
            ['Segurança', 'As sessões de um grau superior não podem mais ser abertas digitando seu endereço: o filtro por grau se aplica também ao ver, editar e exportar.', 'tenidas/convocatorias'],
            ['Segurança', 'A assinatura de cada Irmão é vista só por ele, pelo Secretário e pelo Venerável Mestre (permissão «Assinaturas dos Irmãos»). O Balanço anual é baixado sem assinaturas; a versão oficial assinada é para quem pode editá-lo.', 'hermanos/firma'],
            ['Melhoria', 'Os seletores de Irmão mostram os vigentes e permitem incluir desligados e Irmãos no Oriente Eterno para registros históricos.', 'hermanos/padron'],
            ['Novo', 'Conta corrente de cada Irmão: cada um vê a sua pela ficha; a dos demais, só a Tesouraria (Mensalidades e pagamentos). Débitos, pagamentos, saldo e link para cada lançamento.', 'tesoreria/cuenta-corriente'],
            ['Novo', 'O livro da Tesouraria pode ser visto como lista, por conta ou por mês, com saldos iniciais, finais e acumulados.', 'tesoreria/tesoro'],
            ['Novo', 'Página de comprovante de cada lançamento da Tesouraria, para ver, anexar, substituir ou remover a foto ou o PDF. Os comprovantes novos são salvos fora da pasta pública e só são abertos com permissão.', 'tesoreria/tesoro'],
            ['Novo', 'Cada evento do calendário tem sua página; adicionar e editar eventos é feito pelo próprio calendário.', 'logia/calendario'],
            ['Melhoria', 'A edição das informações da Loja fica em uma página separada da visualização.', 'logia/informacion'],
            ['Novo', 'A Galeria se organiza em álbuns: cada álbum tem capa, descrição e suas fotos, que são enviadas várias de uma vez assim que o álbum é criado e vistas em um visualizador com setas. As imagens anteriores ficaram como álbuns de uma foto e podem ser agrupadas por data ou evento (com opção de desfazer).', 'logia/galeria'],
        ]],
        ['1.5.0', '2026-08-11', [
            ['Novo', 'Confirmação de presença nas sessões: cada Irmão convocado responde Vou, Não vou ou Talvez, com um comentário, e pode alterá-la até o dia da sessão. A Secretaria recebe um aviso com cada resposta.', 'tenidas/confirmar-asistencia'],
            ['Novo', 'Cada convocação tem sua página com os contadores e a lista de respostas, e o botão «Atualizar convocados» para incluir ou remover Irmãos após alterações no cadastro sem perder as respostas.', 'tenidas/confirmar-asistencia'],
            ['Novo', 'Resumo de presença de cada sessão em PDF: convocados, respostas, presentes, justificados e ausentes.', 'tenidas/confirmar-asistencia'],
            ['Novo', 'Mensageria com grupos (com nome e membros que podem ser adicionados ou removidos) e difusões de via única por grau, por cargo ou para todos.', 'cuenta/mensajeria'],
            ['Novo', 'Exportar PDF gera um arquivo para baixar com o logo da Loja e os filtros aplicados, em vez de abrir a impressão do navegador. O Balanço anual também é baixado em PDF.', 'general/exportar-pdf'],
            ['Novo', 'Importação com modelo CSV ou Excel e pré-visualização: antes de salvar se vê quais linhas têm erros e por quê.', 'general/importar'],
            ['Melhoria', 'Alterar o e-mail de acesso (Meu perfil → E-mail de segurança) agora exige confirmação com um link enviado ao novo e-mail, que expira em 24 horas. O e-mail anterior recebe um aviso ao ser pedida a alteração e outro ao ser confirmada. O e-mail de contato da ficha do cadastro não muda.', 'cuenta/correo-de-seguridad'],
            ['Melhoria', 'O painel de Mensageria da barra superior mostra as últimas conversas, incluindo grupos e difusões, com suas mensagens não lidas.', 'cuenta/mensajeria'],
        ]],
        ['1.4.0', '2026-07-14', [
            ['Novo', 'Meu perfil com abas: dados de contato e endereço, senha com requisitos visíveis, autenticação de dois fatores, Telegram, e-mail de acesso e Lojas.', 'cuenta/mi-perfil'],
            ['Novo', 'Autenticação de dois fatores com qualquer aplicativo de códigos (Google Authenticator, Microsoft Authenticator, Authy).', 'cuenta/seguridad'],
            ['Novo', 'Central de ajuda com chamados, referência, categorias e conversa com a equipe.', 'sistema/mesa-de-ayuda'],
            ['Novo', 'Guia de uso por seções, com busca e temas passo a passo.', null],
            ['Novo', 'Secretaria → Administração: catálogos editáveis (tipos de sessão, categorias, situações com cores, cargos).', 'secretaria/administracion'],
            ['Novo', 'Avisos configuráveis por seção e destinatários em Configuração → Notificações.', 'sistema/notificaciones'],
            ['Melhoria', 'Auditoria com descrições legíveis, filtros por data, seção e ação, e detalhe de cada evento.', 'sistema/auditoria'],
            ['Melhoria', 'Usuários: senhas temporárias, redefinir senha, ativar ou desativar e filtros.', 'sistema/usuarios'],
            ['Melhoria', 'Permissões por grau e por cargo, seção por seção, e botão para voltar aos valores padrão.', 'sistema/permisos'],
            ['Melhoria', 'Admissões com sindicâncias e votações; Filiações com ficha completa e incorporação ao cadastro.', 'secretaria/admisiones'],
        ]],
        ['1.3.0', '2026-06-16', [
            ['Novo', 'Calendário com visualização mensal e de lista, fontes com cor (graus, aniversários, iniciações, Oriente Eterno, efemérides) e eventos de vários dias.', 'logia/calendario'],
            ['Novo', 'Fatos relevantes com lembrete anual e arquivo anexo; Galeria em grade.', 'logia/hechos-relevantes'],
            ['Melhoria', 'Todas as listagens: busca, filtros, ordenação por coluna, importação e exportação para CSV ou PDF.', null],
        ]],
        ['1.2.0', '2026-05-19', [['Novo', 'Quadro de Obreiros com grau, cargo, contato, filtros, informações da Loja e exportação.', 'hermanos/cuadro-logico']]],
        ['1.1.0', '2026-04-28', [['Melhoria', 'Novo design escuro, menu lateral recolhível e Início com indicadores, aniversários e próximos eventos.', null]]],
        ['1.0.0', '2026-04-07', [['Novo', 'Primeira versão: Loja, Irmãos, Sessões, Biblioteca, Tesouraria, Hospitalaria, Secretaria e Sistema, com permissões por grau e por cargo.', null]]],
    ];
}
function p_novedades() {
    $tone = ['Novo' => 'soft-green', 'Melhoria' => 'soft-blue', 'Correção' => 'soft-amber', 'Segurança' => 'soft-red'];
    $h = '<div class="form-wrap"><div class="rel-head"><h2>Novidades do sistema</h2><span class="tag-gray">Versão atual ' . APP_VERSION . '</span></div>';
    foreach (novedades() as $i => [$v, $f, $items]) {
        $h .= '<details class="card rel"' . ($i === 0 ? ' open' : '') . '><summary>' . icon('tag') . '<strong>Versão ' . e($v) . '</strong><span class="muted">' . e(fdate($f)) . '</span>' . icon('chevron', 'chev') . '</summary><ul>';
        foreach ($items as [$t, $txt, $link]) $h .= '<li><span class="st-badge ' . $tone[$t] . '">' . e($t) . '</span><div><p>' . e($txt) . '</p>' . ($link ? '<a class="ul small" href="' . e(url('guia-de-uso/' . $link)) . '">Ver como se usa</a>' : '') . '</div></li>';
        $h .= '</ul></details>';
    }
    page('Novidades', $h . '</div>');
}
function p_acerca() {
    $lg = row('SELECT nombre, numero FROM logia WHERE id = 1');
    $h = '<div class="form-wrap"><section class="card panel"><div class="panel-head"><h3>' . e(cfg('app_name')) . '</h3><span class="tag-gray">Versão ' . APP_VERSION . '</span></div><div class="sec-body prose-lite">'
        . '<p>É uma plataforma para a administração de Lojas. Reúne em um só lugar o cadastro e o histórico maçônico de cada Irmão, as sessões e a presença, a tesouraria e as mensalidades, a hospitalaria, a biblioteca e a secretaria.</p>'
        . '<p>Esta instalação pertence à <b>' . e($lg['nombre'] . ($lg['numero'] ? ' n.º ' . $lg['numero'] : '')) . '</b>.</p>'
        . '<p>Para consultas, sugestões ou relatos de erros, abra um chamado na <a class="ul" href="' . e(url('mesa-de-ayuda/nuevo')) . '">Central de ajuda</a>.</p>'
        . '<p class="muted small">PHP ' . e(PHP_VERSION) . ' · Banco de dados ' . e(db_driver()) . '</p></div></section>'
        . '<section class="card panel"><div class="panel-head"><h3>Fontes de dados</h3></div><div class="sec-body prose-lite">'
        . '<p>Dados de províncias, departamentos e localidades: <a class="ul" href="https://datos.gob.ar/dataset/jgm-servicio-normalizacion-datos-geograficos" target="_blank" rel="noopener">datos.gob.ar</a>, '
        . 'licença <a class="ul" href="https://creativecommons.org/licenses/by/4.0/deed.pt_BR" target="_blank" rel="noopener">CC-BY 4.0</a>. '
        . 'Serviço de Normalização de Dados Geográficos da Argentina (Georef). Estão incluídos no sistema sem alterações em seu conteúdo; não são consultados on-line.</p></div></section></div>';
    page('Sobre', $h);
}
