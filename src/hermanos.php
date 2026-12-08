<?php
// v2.3 (Fase 2): ficha de cada Hermano (detalle, datos complementarios, documentación y firma), selector histórico,
// trámite de origen, importación del padrón de la Gran Logia y detalle de los registros de Cargos, Actividad y Miembros Especiales.

const ESTADOS_HISTORICOS = ['renuncia', 'renuncia_honorario', 'quite', 'irradiado', 'fallecido'];
const DOC_TIPOS = ['dni' => 'RG / documento de identidade', 'pasaporte' => 'Passaporte', 'partida' => 'Certidão de nascimento', 'antecedentes' => 'Certidão de antecedentes criminais',
    'medico' => 'Atestado médico', 'diploma' => 'Diploma de grau', 'titulo' => 'Título profissional', 'carta' => 'Carta ou prancha', 'foto' => 'Foto 3x4', 'otro' => 'Outro'];
const DOC_EXT = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

function hermano_o_404($id) {
    $h = row('SELECT * FROM hermanos WHERE id = ?', [(int) $id]);
    if (!$h) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse Irmão não existe no cadastro.']); exit; }
    return $h;
}
function es_yo($hid) { return $hid && (int) (user()['hermano_id'] ?? 0) === (int) $hid; }
// La ficha la ven quienes ven el padrón y el propio Hermano; la editan quienes editan el padrón.
function hermano_puede_ver($hid) { return can('hermanos/padron') || es_yo($hid); }
function hermano_requiere_ver($hid) { if (!hermano_puede_ver($hid)) require_perm('hermanos/padron'); }
function hermano_puede_editar_propio($hid) { return can('hermanos/padron', 'editar') || es_yo($hid); }
function doc_puede_ver($hid) { return can('hermanos/documentacion') || es_yo($hid); }
function doc_puede_editar() { return can('hermanos/documentacion', 'editar'); }
// Cuenta corriente: la propia, o la de cualquiera con permiso de Cuotas y pagos (Tesorero y Venerable Maestro por defecto).
// Cuenta corriente: la propia con «Detalle propio» del Tesoro; la de cualquier otro Hermano, con «Detalle de todo».
function cuenta_puede_ver($hid) { return can('tesoreria/detalle_todo') || (es_yo($hid) && can('tesoreria/detalle_propio')); }
// Firma: la ven y la cambian el propio Hermano y quienes tienen el permiso «Firmas de Hermanos» (Secretario y Venerable Maestro por defecto).
function firma_puede_ver($hid) { return es_yo($hid) || can('hermanos/firma'); }
function firma_puede_editar($hid) { return es_yo($hid) || can('hermanos/firma', 'editar'); }

// Encabezado común de la ficha (foto, nombre, grado y situación) y pestañas.
function hermano_cabecera($x, $tab) {
    $av = $x['foto'] ? '<img class="avatar" src="' . e(avatar_url($x['id'], $x['foto'])) . '" alt="">' : '<div class="avatar ph">' . e(mb_substr($x['nombres'], 0, 1) . mb_substr($x['apellido'], 0, 1)) . '</div>';
    $h = '<div class="profile card">' . $av . '<div><h2>' . e(nombre_h($x)) . '</h2><p>' . grado_badge($x['grado']) . ' ' . situacion_badge($x['estado'])
        . ($x['matricula'] ? ' <span class="muted small">Matrícula ' . e($x['matricula']) . '</span>' : '') . '</p></div></div>';
    $id = (int) $x['id'];
    $tabs = [['detalle', 'Ficha', 'user'], ['complementarios', 'Dados complementares', 'clipboard']];
    if (doc_puede_ver($id)) $tabs[] = ['documentacion', 'Documentação', 'paperclip'];
    if (firma_puede_ver($id)) $tabs[] = ['firma', 'Assinatura', 'edit'];
    $nav = '<nav class="seg-tabs hm-tabs">';
    foreach ($tabs as [$k, $l, $ic]) $nav .= '<a class="' . ($tab === $k ? 'on' : '') . '" href="' . e(url("hermanos/$id/$k")) . '">' . icon($ic) . e($l) . '</a>';
    $nav .= '<a href="' . e(url("hermanos/hoja-de-vida?id=$id")) . '">' . icon('book-open') . 'Histórico Maçônico</a>';
    if (cuenta_puede_ver($id)) $nav .= '<a href="' . e(url("tesoreria/tesoro/hermano/$id")) . '">' . icon('wallet') . 'Conta corrente</a>';
    return $h . $nav . '</nav>';
}
function hermano_trail() { return can('hermanos/padron') ? [['hermanos/padron', 'Cadastro']] : []; }
function info_item($lab, $html) { return '<div class="info-item"><div class="info-lbl">' . e($lab) . '</div><div class="info-val">' . ($html === '' ? '<span class="muted">—</span>' : $html) . '</div></div>'; }

/* ---------- GET /hermanos/{id}/detalle ---------- */
function p_hermano_detalle($id) {
    $x = hermano_o_404($id); hermano_requiere_ver($id);
    $def = crud_defs()['hermanos/padron'];
    $h = hermano_cabecera($x, 'detalle');
    foreach ($def['sections'] as [$titulo, $keys, $ic]) {
        if ($keys === ['notas'] && !can('hermanos/padron', 'editar')) continue;
        $items = '';
        foreach ($keys as $k) {
            if ($k === 'foto') continue;
            $fd = $def['fields'][$k]; $v = $x[$k] ?? '';
            $html = $v === '' || $v === null ? '' : ($fd['type'] === 'email' ? '<a class="ul" href="mailto:' . e($v) . '">' . e($v) . '</a>' : ($fd['type'] === 'textarea' ? nl2br(e($v)) : field_display(['list_fn' => null] + $fd, $v)));
            $items .= info_item($fd['label'], $html);
        }
        $h .= form_section($titulo, '<div class="info-grid">' . $items . '</div>', $ic, '', false);
    }
    // Trámite de origen, firma, documentación y datos complementarios.
    $t = tramite_origen($id);
    $ori = $t ? e($t['tipo_label']) . ($t['fecha'] ? ' · ' . e(fdate($t['fecha'])) : '') . ($t['acta'] ? ' · Ata ' . e($t['acta']) : '')
        . ($t['expediente'] ? ' · ' . ($t['expediente']['url'] ? '<a class="ul" href="' . e(url($t['expediente']['url'])) . '">' . e($t['expediente']['label']) . '</a>' : e($t['expediente']['label'])) : '') : '';
    $nd = doc_puede_ver($id) ? (int) val('SELECT COUNT(*) FROM hermano_documentos WHERE hermano_id = ?', [$id]) : null;
    $comp = row('SELECT * FROM hermano_complementarios WHERE hermano_id = ?', [$id]);
    $emerg = $comp && $comp['emergencia_nombre'] ? e($comp['emergencia_nombre']) . ($comp['emergencia_relacion'] ? ' (' . e($comp['emergencia_relacion']) . ')' : '') . ($comp['emergencia_telefono'] ? ' · ' . e($comp['emergencia_telefono']) : '') : '';
    $items = info_item('Processo de origem', $ori) . info_item('Contato de emergência', $emerg)
        . info_item('Assinatura digitalizada', $x['firma'] ? 'Enviada em ' . e(fdatetime($x['firma_fecha'])) : '')
        . ($nd !== null ? info_item('Documentação', $nd ? '<a class="ul" href="' . e(url("hermanos/$id/documentacion")) . '">' . $nd . ' documento' . ($nd === 1 ? '' : 's') . '</a>' : '') : '');
    if (is_admin()) { $u = row('SELECT email, activo FROM usuarios WHERE hermano_id = ?', [$id]); $items .= info_item('Usuário', $u ? e($u['email']) . ($u['activo'] ? '' : ' <span class="muted">(inativo)</span>') : ''); }
    $h .= form_section('Outros dados', '<div class="info-grid">' . $items . '</div>', 'info', '', false);
    $acts = can('hermanos/padron', 'editar') ? '<a class="btn" href="' . e(url("hermanos/padron/$id/editar")) . '">' . icon('edit') . 'Editar dados</a>' : '';
    render('page', ['title' => 'Ficha do Irmão', 'html' => '<div class="form-wrap info-wrap">' . $h . '</div>', 'actions' => $acts, 'crumb_trail' => hermano_trail()]);
}

/* ---------- GET|POST /hermanos/{id}/complementarios ---------- */
function complementarios_def() {
    $estudios = ['' => '', 'Fundamental' => 'Fundamental', 'Médio' => 'Médio', 'Técnico' => 'Técnico', 'Superior' => 'Superior', 'Pós-graduação' => 'Pós-graduação'];
    $civil = ['' => '', 'Solteiro' => 'Solteiro', 'Casado' => 'Casado', 'União estável' => 'União estável', 'Divorciado' => 'Divorciado', 'Viúvo' => 'Viúvo'];
    $sangre = ['' => ''] + array_combine($g = ['0+', '0-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'], $g);
    return ['sections' => [['Família', ['estado_civil', 'conyuge', 'padre', 'madre', 'hijos'], 'users'], ['Formação e trabalho', ['estudios', 'titulo', 'lugar_trabajo', 'puesto', 'telefono_laboral'], 'book'],
            ['Contato de emergência', ['emergencia_nombre', 'emergencia_relacion', 'emergencia_telefono'], 'phone'], ['Saúde', ['grupo_sanguineo', 'cobertura_medica', 'salud'], 'heart'], ['Outros', ['idiomas', 'notas'], 'message']],
        'fields' => [
            'estado_civil' => f('Estado civil', 'select', ['options' => $civil, 'w' => 3]), 'conyuge' => f('Cônjuge ou companheira', 'text', ['max' => 150, 'w' => 3]),
            'padre' => f('Pai', 'text', ['max' => 150, 'w' => 3]), 'madre' => f('Mãe', 'text', ['max' => 150, 'w' => 3]),
            'hijos' => f('Filhos', 'textarea', ['max' => 1000, 'full' => 1, 'placeholder' => 'Nome e data de nascimento de cada um']),
            'estudios' => f('Escolaridade', 'select', ['options' => $estudios, 'w' => 3]), 'titulo' => f('Título', 'text', ['max' => 150, 'w' => 3]),
            'lugar_trabajo' => f('Local de trabalho', 'text', ['max' => 150, 'w' => 3]), 'puesto' => f('Cargo/função', 'text', ['max' => 100, 'w' => 3]),
            'telefono_laboral' => f('Telefone comercial', 'text', ['max' => 50, 'w' => 3]),
            'emergencia_nombre' => f('Nome', 'text', ['max' => 150, 'w' => 3]), 'emergencia_relacion' => f('Parentesco', 'text', ['max' => 60, 'w' => 3, 'placeholder' => 'Por exemplo: esposa, filho']),
            'emergencia_telefono' => f('Telefone', 'text', ['max' => 50, 'w' => 3]),
            'grupo_sanguineo' => f('Tipo sanguíneo', 'select', ['options' => $sangre, 'w' => 2]), 'cobertura_medica' => f('Plano de saúde', 'text', ['max' => 100, 'w' => 4]),
            'salud' => f('Observações de saúde', 'textarea', ['max' => 1000, 'full' => 1, 'placeholder' => 'Alergias, medicação ou outros dados úteis em uma emergência']),
            'idiomas' => f('Idiomas', 'text', ['max' => 150, 'full' => 1]), 'notas' => f('Notas', 'textarea', ['max' => 2000, 'full' => 1]),
        ]];
}
function p_hermano_complementarios($id) {
    $x = hermano_o_404($id); hermano_requiere_ver($id);
    $def = complementarios_def(); $edit = hermano_puede_editar_propio($id);
    $cur = row('SELECT * FROM hermano_complementarios WHERE hermano_id = ?', [$id]) ?: [];
    $rec = []; foreach ($def['fields'] as $k => $fd) $rec[$k] = $cur[$k] ?? '';
    $errors = [];
    if (is_post()) {
        csrf_check();
        if (!$edit) require_perm('hermanos/padron', 'editar');
        if (post('accion') !== 'guardar') redirect("hermanos/$id/complementarios");
        $data = []; $cambios = [];
        foreach ($def['fields'] as $k => $fd) {
            $v = (string) post($k);
            if ($fd['type'] === 'select' && !isset($fd['options'][$v])) $v = '';
            if (!empty($fd['max']) && mb_strlen($v) > $fd['max']) $errors[] = "«{$fd['label']}» excede {$fd['max']} caracteres.";
            $data[$k] = $v;
            if ((string) ($cur[$k] ?? '') !== $v) $cambios[] = $fd['label'];
        }
        if (!$errors) {
            $data += ['actualizado' => now(), 'actualizado_por' => user()['id']];
            if ($cur) update('hermano_complementarios', $data, $cur['id']); else insert('hermano_complementarios', ['hermano_id' => $id] + $data);
            if ($cambios) audit('editar', 'hermano_complementarios', $id, nombre_h($x) . ': ' . implode(', ', $cambios));
            flash($cambios ? 'Dados complementares salvos.' : 'Não havia alterações para salvar.'); redirect("hermanos/$id/complementarios");
        }
        $rec = array_merge($rec, $data);
    }
    $h = hermano_cabecera($x, 'complementarios');
    if ($edit) {
        $h .= ($errors ? '<div class="flash err">' . implode('<br>', array_map('e', $errors)) . '</div>' : '') . '<form class="form" method="post" data-lock>' . csrf_field() . '<input type="hidden" name="accion" value="guardar">';
        foreach ($def['sections'] as [$t, $keys, $ic]) $h .= form_section($t, form_fields_html($def['fields'], $keys, $rec), $ic);
        $h .= '<div class="form-actions">' . ($cur ? '<small class="muted">Última atualização: ' . e(fdatetime($cur['actualizado'])) . '</small>' : '') . '<button class="btn">' . icon('save') . 'Salvar</button></div></form>';
    } else {
        foreach ($def['sections'] as [$t, $keys, $ic]) {
            $items = ''; foreach ($keys as $k) $items .= info_item($def['fields'][$k]['label'], $def['fields'][$k]['type'] === 'textarea' ? nl2br(e($rec[$k])) : e($rec[$k]));
            $h .= form_section($t, '<div class="info-grid">' . $items . '</div>', $ic, '', false);
        }
    }
    render('page', ['title' => 'Dados complementares', 'html' => '<div class="form-wrap info-wrap">' . $h . '</div>', 'crumb_trail' => array_merge(hermano_trail(), [["hermanos/$id/detalle", nombre_h($x)]])]);
}

/* ---------- GET|POST /hermanos/{id}/documentacion ---------- */
function p_hermano_documentacion($id) {
    $x = hermano_o_404($id);
    if (!doc_puede_ver($id)) require_perm('hermanos/documentacion');
    $edit = doc_puede_editar(); $self = "hermanos/$id/documentacion";
    // Ver o descargar: sólo por esta ruta, con permiso, y queda en Auditoría.
    foreach (['ver' => true, 'descargar' => false] as $q => $inline) if (($did = (int) get($q)) > 0) {
        $d = row('SELECT * FROM hermano_documentos WHERE id = ? AND hermano_id = ?', [$did, $id]);
        if (!$d) { flash('Esse documento não existe mais.', 'err'); redirect($self); }
        audit($inline ? 'ver' : 'descargar', 'hermano_documentos', $did, nombre_h($x) . ': ' . (DOC_TIPOS[$d['tipo']] ?? $d['tipo']) . ' · ' . $d['nombre_original'], null, (int) $id);
        privado_enviar('hermanos', $d['archivo'], $d['nombre_original'], $d['mime'], $inline && in_array($d['mime'], ['application/pdf', 'image/jpeg', 'image/png'], true));
    }
    if (is_post()) {
        csrf_check();
        if (!$edit) require_perm('hermanos/documentacion', 'editar');
        $acc = post('accion');
        if ($acc === 'subir') {
            $tipo = isset(DOC_TIPOS[post('tipo')]) ? post('tipo') : 'otro';
            try {
                $f = privado_guardar('archivo', 'hermanos', DOC_EXT, 10);
                if (!$f) throw new RuntimeException('Escolha um arquivo.');
                [$name, $orig, $size, $mime] = $f;
                $did = insert('hermano_documentos', ['hermano_id' => $id, 'tipo' => $tipo, 'titulo' => mb_substr(post('titulo') ?: DOC_TIPOS[$tipo], 0, 200), 'archivo' => $name,
                    'nombre_original' => $orig, 'mime' => $mime, 'tamano' => $size, 'fecha' => now(), 'usuario_id' => user()['id'], 'notas' => mb_substr((string) post('notas'), 0, 1000)]);
                audit('subir', 'hermano_documentos', $did, nombre_h($x) . ': ' . DOC_TIPOS[$tipo] . " · $orig");
                flash('Documento adicionado.');
            } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
        } elseif ($acc === 'borrar') {
            $d = row('SELECT * FROM hermano_documentos WHERE id = ? AND hermano_id = ?', [(int) post('doc'), $id]);
            if ($d) {
                delete_row('hermano_documentos', $d['id']); privado_borrar('hermanos', $d['archivo']);
                audit('borrar', 'hermano_documentos', $d['id'], nombre_h($x) . ': ' . (DOC_TIPOS[$d['tipo']] ?? $d['tipo']) . ' · ' . $d['nombre_original']);
                flash('Documento excluído.');
            }
        }
        redirect($self);
    }
    $docs = rows('SELECT d.*, u.email FROM hermano_documentos d LEFT JOIN usuarios u ON u.id = d.usuario_id WHERE d.hermano_id = ? ORDER BY d.fecha DESC, d.id DESC', [$id]);
    $body = [];
    foreach ($docs as $d) {
        $ver = in_array($d['mime'], ['application/pdf', 'image/jpeg', 'image/png'], true);
        $acts = ($ver ? '<a class="icon-btn sm" href="' . e(url("$self?ver={$d['id']}")) . '" target="_blank" rel="noopener" title="Ver">' . icon('eye') . '</a>' : '')
            . '<a class="icon-btn sm" href="' . e(url("$self?descargar={$d['id']}")) . '" title="Baixar">' . icon('download') . '</a>'
            . ($edit ? '<form method="post" class="inline" onsubmit="return confirm(\'Excluir este documento? Não é possível desfazer.\')">' . csrf_field() . '<input type="hidden" name="accion" value="borrar"><input type="hidden" name="doc" value="' . (int) $d['id'] . '"><button class="icon-btn sm" title="Excluir">' . icon('trash') . '</button></form>' : '');
        $body[] = [badge(DOC_TIPOS[$d['tipo']] ?? $d['tipo']), '<strong>' . e($d['titulo']) . '</strong>' . ($d['notas'] ? '<div class="muted small">' . e($d['notas']) . '</div>' : ''),
            '<span class="small">' . e($d['nombre_original']) . '</span> <span class="muted small">' . e(tamano_txt($d['tamano'])) . '</span>', e(fdatetime($d['fecha'])), '<div class="row-acts">' . $acts . '</div>'];
    }
    $h = hermano_cabecera($x, 'documentacion');
    if ($edit) {
        $fd = ['tipo' => f('Tipo', 'select', ['req' => 1, 'options' => DOC_TIPOS, 'w' => 3]), 'titulo' => f('Título', 'text', ['max' => 200, 'w' => 3, 'placeholder' => 'Se deixar vazio, usa-se o tipo']),
            'archivo' => f('Arquivo', 'file', ['req_new' => 1, 'accept' => DOC_EXT, 'help' => 'PDF, JPG/JPEG, PNG, DOC ou DOCX. Máximo 10 MB. É salvo fora da pasta pública: só pode ser visto nesta tela.']),
            'notas' => f('Observações', 'text', ['max' => 1000, 'full' => 1])];
        $h .= '<form class="form" method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="accion" value="subir">'
            . form_section('Adicionar documento', form_fields_html($fd, array_keys($fd), ['tipo' => 'dni']) . '<div class="full-row"><button class="btn">' . icon('upload') . 'Enviar documento</button></div>', 'paperclip') . '</form>';
    }
    $h .= '<section class="card panel"><div class="panel-head"><h3>Documentos (' . count($docs) . ')</h3></div>' . table_html(['Tipo', 'Título', 'Arquivo', 'Enviado', ''], $body, 'Ainda não há documentos enviados.') . '</section>';
    render('page', ['title' => 'Documentação', 'html' => '<div class="form-wrap info-wrap">' . $h . '</div>', 'crumb_trail' => array_merge(hermano_trail(), [["hermanos/$id/detalle", nombre_h($x)]])]);
}

/* ---------- GET|POST /hermanos/{id}/firma ---------- */
function p_hermano_firma($id) {
    $x = hermano_o_404($id); if (!firma_puede_ver($id)) require_perm('hermanos/firma');
    $edit = firma_puede_editar($id); $self = "hermanos/$id/firma";
    if (get('ver')) { if (!$x['firma']) { http_response_code(404); exit; } privado_enviar('firmas', $x['firma'], 'firma.png', '', true); }
    if (is_post()) {
        csrf_check();
        if (!$edit) require_perm('hermanos/firma', 'editar');
        $acc = post('accion'); $nueva = null;
        try {
            if ($acc === 'subir') {
                $f = privado_guardar('firma', 'firmas', ['png', 'jpg', 'jpeg'], 2);
                if (!$f) throw new RuntimeException('Escolha uma imagem.');
                $dim = @getimagesize(privado_path('firmas', $f[0]));
                if (!$dim || $dim[0] < 150 || $dim[1] < 40 || $dim[0] > 4000 || $dim[1] > 4000) { privado_borrar('firmas', $f[0]); throw new RuntimeException('A imagem da assinatura deve medir entre 150×40 e 4000×4000 pixels.'); }
                $nueva = $f[0];
            } elseif ($acc === 'dibujar') {
                if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', (string) post('dibujo'), $m)) throw new RuntimeException('Desenhe a assinatura antes de salvar.');
                $bin = base64_decode($m[1], true);
                if ($bin === false || strlen($bin) > 600000 || !str_starts_with($bin, "\x89PNG")) throw new RuntimeException('A assinatura desenhada não é válida.');
                $nueva = privado_guardar_bytes($bin, 'firmas', 'png');
            } elseif ($acc === 'quitar' && $x['firma']) {
                update('hermanos', ['firma' => null, 'firma_fecha' => null], $id); privado_borrar('firmas', $x['firma']);
                audit('editar', 'hermanos', $id, 'assinatura removida'); flash('Assinatura removida.'); redirect($self);
            }
            if ($nueva) {
                update('hermanos', ['firma' => $nueva, 'firma_fecha' => now()], $id);
                if ($x['firma']) privado_borrar('firmas', $x['firma']);
                audit('editar', 'hermanos', $id, $acc === 'dibujar' ? 'assinatura desenhada' : 'assinatura enviada'); flash('Assinatura salva.');
            }
        } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); }
        redirect($self);
    }
    $h = hermano_cabecera($x, 'firma');
    $actual = $x['firma'] ? '<div class="firma-box"><img src="' . e(url("$self?ver=1&v=" . substr(md5($x['firma']), 0, 8))) . '" alt="Assinatura de ' . e(nombre_h($x)) . '"></div><p class="muted small">Enviada em ' . e(fdatetime($x['firma_fecha'])) . '. É usada nos documentos PDF que o Irmão assina (por exemplo, o Balanço anual quando ocupa o cargo de Venerável Mestre ou de Secretário).</p>'
        . ($edit ? '<form method="post" onsubmit="return confirm(\'Remover a assinatura?\')">' . csrf_field() . '<input type="hidden" name="accion" value="quitar"><button class="btn ghost sm danger-text">' . icon('trash') . 'Remover assinatura</button></form>' : '')
        : '<p class="muted">Ainda não há uma assinatura enviada.</p>';
    $h .= form_section('Assinatura atual', '<div class="full-row">' . $actual . '</div>', 'edit');
    if ($edit) {
        $h .= '<form class="form" method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="accion" value="subir">'
            . form_section('Enviar uma imagem', form_fields_html(['firma' => f('Imagem da assinatura', 'file', ['req_new' => 1, 'accept' => ['png', 'jpg', 'jpeg'], 'help' => 'PNG (melhor com fundo transparente) ou JPG sobre fundo branco. Máximo 2 MB.'])], ['firma'], [])
                . '<div class="full-row"><button class="btn">' . icon('upload') . 'Enviar assinatura</button></div>', 'upload') . '</form>'
            . '<form class="form" method="post" data-firma>' . csrf_field() . '<input type="hidden" name="accion" value="dibujar"><input type="hidden" name="dibujo">'
            . form_section('Ou desenhá-la', '<div class="full-row"><canvas class="firma-pad" width="600" height="200" aria-label="Área para desenhar a assinatura"></canvas><small class="help">Assine com o mouse ou com o dedo no celular.</small></div>'
                . '<div class="full-row"><button type="button" class="btn ghost" data-firma-limpiar>Limpar</button> <button class="btn">' . icon('save') . 'Salvar assinatura</button></div>', 'edit') . '</form>';
    }
    render('page', ['title' => 'Assinatura', 'html' => '<div class="form-wrap info-wrap">' . $h . '</div>', 'crumb_trail' => array_merge(hermano_trail(), [["hermanos/$id/detalle", nombre_h($x)]])]);
}
// Hermano que ocupa hoy un cargo (por nombre).
function cargo_titular($cargo) {
    return row("SELECT h.* FROM cargo_asignaciones a JOIN cargos c ON c.id = a.cargo_id JOIN hermanos h ON h.id = a.hermano_id
        WHERE c.nombre = ? AND (a.desde IS NULL OR a.desde = '' OR a.desde <= ?) AND (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?) ORDER BY a.desde DESC LIMIT 1", [$cargo, today(), today()]);
}
// Bloque de firmas al pie de un PDF: una columna por cargo, con la firma cargada (si hay), el nombre y el cargo.
// $conImagen = false: sólo la línea, el nombre y el cargo (copia sin firmas).
function pdf_firmas(Pdf $pdf, array $cargos, $conImagen = true) {
    $titulares = array_filter(array_map(fn($c) => ($h = cargo_titular($c)) ? [$c, $h] : null, $cargos));
    if (!$titulares) return;
    $pdf->ensure(42); $pdf->y += 10;
    $w = $pdf->contentWidth() / count($titulares); $x0 = $pdf->lm; $y = $pdf->y;
    foreach (array_values($titulares) as $i => [$cargo, $h]) {
        $cx = $x0 + $i * $w;
        if ($conImagen && $h['firma'] && ($p = privado_path('firmas', $h['firma'])) && is_file($p) && ($dim = @getimagesize($p))) {
            $ih = 18; $iw = $ih * $dim[0] / max(1, $dim[1]);
            if ($iw > $w - 16) { $iw = $w - 16; $ih = $iw * $dim[1] / max(1, $dim[0]); }
            try { $pdf->image($p, $cx + ($w - $iw) / 2, $y + 19 - $ih, $ih); } catch (Throwable $e) {}
        }
        $pdf->line($cx + 12, $y + 20, $cx + $w - 12, $y + 20, [120, 120, 120], 0.3);
        $pdf->setFont(9, true); $pdf->text($cx + ($w - $pdf->textWidth(nombre_h($h))) / 2, $y + 25, nombre_h($h));
        $pdf->setFont(8); $pdf->setTextColor(90); $pdf->text($cx + ($w - $pdf->textWidth($cargo)) / 2, $y + 29, $cargo); $pdf->setTextColor(17);
    }
    $pdf->y = $y + 34;
}

/* ---------- GET /hermanos/selector-historico (AJAX) ---------- */
function puede_buscar_hermanos() {
    if (can('hermanos/padron')) return true;
    foreach (['hermanos/actividad', 'hermanos/incorporaciones', 'hermanos/cargos', 'hermanos/miembros-especiales', 'hermanos/delegados', 'tesoreria/tesoro', 'hospitalia/acciones-filantropicas', 'biblioteca/planchas', 'logia/hechos-relevantes'] as $m)
        if (can($m, 'editar')) return true;
    return false;
}
function p_hermanos_selector_historico() {
    header('Content-Type: application/json; charset=utf-8');
    if (!puede_buscar_hermanos()) { http_response_code(403); echo json_encode(['error' => 'Sem permissão']); exit; }
    $q = msnorm(get('q')); $solo = get('solo') === 'historicos'; $est = estados_hermano(); $out = [];
    foreach (rows('SELECT id, apellido, nombres, matricula, dni, grado, estado FROM hermanos ORDER BY apellido, nombres') as $h) {
        $hist = in_array($h['estado'], ESTADOS_HISTORICOS, true);
        if ($solo && !$hist) continue;
        if ($q !== '' && !str_contains(msnorm($h['apellido'] . ' ' . $h['nombres'] . ' ' . $h['nombres'] . ' ' . $h['apellido'] . ' ' . $h['matricula'] . ' ' . $h['dni']), $q)) continue;
        $out[] = ['id' => (int) $h['id'], 'nombre' => nombre_h($h), 'matricula' => (string) $h['matricula'], 'grado' => grado($h['grado']), 'estado' => $h['estado'],
            'estado_label' => $est[$h['estado']] ?? $h['estado'], 'historico' => $hist, 'texto' => nombre_h($h) . ($hist ? ' — ' . ($est[$h['estado']] ?? $h['estado']) : '')];
        if (count($out) >= ($q === '' ? 1000 : 50)) break;
    }
    echo json_encode(['items' => $out], JSON_UNESCAPED_UNICODE); exit;
}
// Opciones del selector de un Hermano: los vigentes (más el valor actual). Bajas y O∴E∴ se agregan con «Incluir bajas».
function hermanos_options_vigentes($actual = null) {
    $o = [];
    $in = implode(',', array_map(fn($e) => "'$e'", ESTADOS_HISTORICOS));
    foreach (rows("SELECT id, apellido, nombres, estado FROM hermanos WHERE estado NOT IN ($in) OR id = ? ORDER BY apellido, nombres", [(int) $actual]) as $h)
        $o[$h['id']] = nombre_h($h) . (in_array($h['estado'], ESTADOS_HISTORICOS, true) ? ' — ' . (estados_hermano()[$h['estado']] ?? $h['estado']) : '');
    return $o;
}

/* ---------- GET /hermanos/tramite-origen (AJAX) ---------- */
function tramite_origen($hid) {
    $tipos = ['iniciacion' => 'Iniciação', 'afiliacion' => 'Filiação', 'regularizacion' => 'Regularização'];
    $i = row("SELECT * FROM incorporaciones WHERE hermano_id = ? AND tipo IN ('iniciacion', 'afiliacion', 'regularizacion') ORDER BY fecha, id LIMIT 1", [$hid]);
    $x = row('SELECT dni, fecha_iniciacion FROM hermanos WHERE id = ?', [$hid]);
    if (!$i && !$x) return null;
    $origen = $i['origen'] ?? null; $oid = (int) ($i['origen_id'] ?? 0);
    // Altas anteriores al registro del expediente: se busca el candidato o la afiliación por documento.
    if (!$oid && $x && $x['dni']) {
        if ((!$i || $i['tipo'] === 'iniciacion') && ($a = val("SELECT id FROM admisiones WHERE dni = ? AND estado = 'Iniciado' ORDER BY id DESC LIMIT 1", [$x['dni']]))) { $origen = 'admision'; $oid = (int) $a; }
        elseif ((!$i || $i['tipo'] === 'afiliacion') && ($a = val("SELECT id FROM afiliaciones WHERE dni = ? AND estado = 'Afiliado' ORDER BY id DESC LIMIT 1", [$x['dni']]))) { $origen = 'afiliacion'; $oid = (int) $a; }
    }
    $tipo = $i['tipo'] ?? ($origen === 'afiliacion' ? 'afiliacion' : ($x['fecha_iniciacion'] || $origen === 'admision' ? 'iniciacion' : null));
    if (!$tipo) return null;
    $exp = null;
    if ($origen === 'admision' && $oid) $exp = ['label' => "Processo de admissão n.º $oid", 'url' => can('secretaria/admisiones', 'editar') ? "secretaria/admisiones/proceso?id=$oid" : null];
    if ($origen === 'afiliacion' && $oid) $exp = ['label' => "Processo de filiação n.º $oid", 'url' => can('secretaria/afiliaciones', 'editar') ? "secretaria/afiliaciones/$oid/editar" : null];
    return ['tipo' => $tipo, 'tipo_label' => $tipos[$tipo] ?? ucfirst($tipo), 'fecha' => $i['fecha'] ?? $x['fecha_iniciacion'], 'acta' => $i['acta'] ?? '', 'expediente' => $exp];
}
function p_hermanos_tramite_origen() {
    header('Content-Type: application/json; charset=utf-8');
    $id = (int) get('id');
    if (!$id || !row('SELECT id FROM hermanos WHERE id = ?', [$id])) { http_response_code(404); echo json_encode(['error' => 'Irmão não encontrado']); exit; }
    if (!hermano_puede_ver($id)) { http_response_code(403); echo json_encode(['error' => 'Sem permissão']); exit; }
    $t = tramite_origen($id);
    if ($t && $t['expediente'] && $t['expediente']['url']) $t['expediente']['url'] = url($t['expediente']['url']);
    echo json_encode(['hermano_id' => $id, 'tramite' => $t], JSON_UNESCAPED_UNICODE); exit;
}

/* ---------- GET|POST /hermanos/importar/gran-logia ---------- */
// Columnas habituales en los padrones que entrega la Gran Logia (y sus variantes), para proponer el mapeo.
function gl_alias() {
    return ['apellido_nombres' => ['apellido y nombre', 'apellido y nombres', 'apellidos y nombres', 'nombre completo', 'hermano', 'nombre y apellido', 'nome completo', 'irmao', 'nome e sobrenome', 'sobrenome e nome'],
        'apellido' => ['apellido', 'apellidos', 'sobrenome', 'sobrenomes'], 'nombres' => ['nombre', 'nombres', 'nome', 'nomes'],
        'matricula' => ['matricula', 'mat', 'nro matricula', 'n matricula', 'numero de matricula', 'nro de matricula', 'legajo', 'matricula gl'],
        'dni' => ['dni', 'documento', 'nro documento', 'nro de documento', 'doc', 'numero de documento', 'cuil', 'cuit', 'rg', 'cpf'],
        'nacimiento' => ['fecha de nacimiento', 'nacimiento', 'f nac', 'fecha nac', 'fec nac', 'data de nascimento', 'nascimento'], 'profesion' => ['profesion', 'ocupacion', 'profissao', 'ocupacao'],
        'grado' => ['grado', 'grado actual', 'grau', 'grau atual'], 'estado' => ['estado', 'situacion', 'condicion', 'situacao', 'condicao'],
        'fecha_iniciacion' => ['iniciacion', 'fecha iniciacion', 'fecha de iniciacion', 'f iniciacion', 'fec iniciacion', 'iniciacao', 'data de iniciacao'],
        'fecha_aumento' => ['aumento', 'aumento de salario', 'fecha aumento', 'fecha de aumento', 'elevacion', 'fecha elevacion', 'elevacao', 'data de elevacao'],
        'fecha_exaltacion' => ['exaltacion', 'fecha exaltacion', 'fecha de exaltacion', 'exaltacao', 'data de exaltacao'],
        'email' => ['email', 'e mail', 'correo', 'mail', 'correo electronico'], 'telefono' => ['telefono', 'celular', 'tel', 'movil', 'telefone'],
        'calle' => ['domicilio', 'direccion', 'calle', 'endereco', 'rua'], 'localidad' => ['localidad', 'ciudad', 'cidade', 'bairro'], 'partido' => ['partido', 'departamento', 'municipio'],
        'provincia' => ['provincia', 'estado uf', 'uf'], 'cp' => ['cp', 'codigo postal', 'c p', 'cep']];
}
function gl_norm($s) { return trim(preg_replace('/[^a-z0-9]+/', ' ', import_norm(str_replace(['∴', 'º', '°', '.'], ' ', (string) $s)))); }
// Grado y situación tal como suelen venir («M∴M∴», «Maestro Masón», «3», «Regular», «Baja», «Oriente Eterno»).
function gl_valor($campo, $x) {
    $n = gl_norm($x);
    if ($campo === 'grado') {
        if (preg_match('/^(1|a m|aprendiz)/', $n)) return 'Aprendiz';
        if (preg_match('/^(2|c m|companero|companheiro)/', $n)) return 'Companheiro';
        if (preg_match('/^(3|m m|maestro|mestre)/', $n)) return 'Mestre';
    }
    if ($campo === 'estado') {
        $map = ['regular' => 'activo', 'activo' => 'activo', 'cotizante' => 'activo', 'licencia' => 'licencia', 'en licencia' => 'licencia', 'inactivo' => 'inactivo', 'irregular' => 'inactivo',
            'baja' => 'renuncia', 'renuncia' => 'renuncia', 'quite' => 'quite', 'plancha de quite' => 'quite', 'irradiado' => 'irradiado', 'fallecido' => 'fallecido', 'oriente eterno' => 'fallecido', 'o e' => 'fallecido',
            'ativo' => 'activo', 'licenca' => 'licencia', 'em licenca' => 'licencia', 'inativo' => 'inactivo', 'desligado' => 'renuncia', 'falecido' => 'fallecido'];
        foreach ($map as $k => $v) if ($n === $k || str_starts_with($n, $k)) return $v;
    }
    return $x;
}
function gl_destinos() {
    $f = crud_defs()['hermanos/padron']['fields'];
    $o = ['' => '— Não importar —', 'apellido_nombres' => 'Sobrenome e nomes (em uma coluna)'];
    foreach (import_campos(['fields' => $f]) as $k => $fd) $o[$k] = $fd['label'];
    return $o;
}
function p_gran_logia_importar() {
    require_perm('hermanos/padron', 'editar');
    $self = 'hermanos/importar/gran-logia'; import_limpiar();
    $tmp = fn($t) => import_dir() . '/gl-' . preg_replace('/[^a-f0-9]/', '', $t) . '.json';
    $destinos = gl_destinos(); $fields = crud_defs()['hermanos/padron']['fields'];
    $crumb = [['hermanos/padron', 'Cadastro']];
    $acc = is_post() ? post('accion') : '';
    if (is_post()) csrf_check();

    if ($acc === 'cargar') {
        try {
            $f = $_FILES['archivo'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Escolha o arquivo do cadastro.');
            if ($f['size'] > 10 * 1048576) throw new RuntimeException('O arquivo excede 10 MB.');
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['csv', 'txt', 'xlsx'], true)) throw new RuntimeException('Use um arquivo .xlsx ou .csv (no Excel: Salvar como → CSV).');
            [$head, $rows] = import_leer($f['tmp_name'], $ext === 'xlsx' ? 'xlsx' : 'csv');
            if (!$rows) throw new RuntimeException('O arquivo não tem linhas abaixo do cabeçalho.');
            if (count($rows) > 5000) throw new RuntimeException('O arquivo tem mais de 5000 linhas.');
            $token = bin2hex(random_bytes(16));
            file_put_contents($tmp($token), json_encode(['head' => $head, 'rows' => $rows, 'nombre' => basename($f['name']), 'uid' => user()['id']], JSON_UNESCAPED_UNICODE));
            audit('vista_previa', 'hermanos', null, 'Cadastro da Grande Loja: ' . basename($f['name']) . ' (' . count($rows) . ' linhas)');
        } catch (RuntimeException $ex) { flash($ex->getMessage(), 'err'); redirect($self); }
        gl_mapeo_html($token, $head, $rows, $destinos); return;
    }
    $data = null; $token = (string) post('token');
    if (in_array($acc, ['mapear', 'previsualizar', 'confirmar'], true)) {
        $data = is_file($tmp($token)) ? json_decode((string) file_get_contents($tmp($token)), true) : null;
        if (!$data || (int) $data['uid'] !== (int) user()['id']) { flash('O envio expirou ou já foi usado. Envie o arquivo novamente.', 'err'); redirect($self); }
    }
    if ($data) {
        $map = []; foreach ((array) ($_POST['col'] ?? []) as $i => $k) if ($k !== '' && isset($destinos[$k])) $map[(int) $i] = $k;
        $modo = post('modo') === 'reemplazar' ? 'reemplazar' : (post('modo') === 'omitir' ? 'omitir' : 'completar');
        if ($acc === 'mapear') { gl_mapeo_html($token, $data['head'], $data['rows'], $destinos, $map, $modo); return; }
        $usados = array_count_values($map);
        $err = [];
        if (!isset($usados['apellido_nombres']) && !(isset($usados['apellido']) && isset($usados['nombres']))) $err[] = 'Escolha qual coluna tem o sobrenome e qual os nomes (ou a coluna «Sobrenome e nomes»).';
        if (!isset($usados['matricula']) && !isset($usados['dni'])) $err[] = 'Escolha a coluna de matrícula ou a de documento: são usadas para reconhecer os Irmãos que já estão no cadastro.';
        foreach ($usados as $k => $n) if ($n > 1) $err[] = '«' . $destinos[$k] . '» está escolhida em mais de uma coluna.';
        if ($err) { foreach ($err as $m) flash($m, 'err'); gl_mapeo_html($token, $data['head'], $data['rows'], $destinos, $map, $modo); return; }
        $res = gl_procesar($data['rows'], $map, $fields, $modo);
        if ($acc === 'previsualizar') { gl_preview_html($token, $data, $map, $modo, $res, $destinos); return; }
        // Confirmar
        $n = ['nuevo' => 0, 'actualiza' => 0];
        db()->beginTransaction();
        try {
            foreach ($res as $r) {
                if ($r['err'] || !in_array($r['accion'], ['nuevo', 'actualiza'], true)) continue;
                if ($r['accion'] === 'nuevo') {
                    $rec = $r['rec'] + ['created_at' => now()];
                    $rec['direccion'] = direccion_txt($rec);
                    $hid = insert('hermanos', $rec); hermano_after_save($rec, $hid, true);
                } else {
                    if (!$r['cambios']) continue;
                    update('hermanos', $r['cambios'], $r['hermano_id']);
                    if (array_intersect_key($r['cambios'], array_flip(['calle', 'localidad', 'partido', 'provincia', 'pais', 'cp', 'piso', 'depto'])))
                        update('hermanos', ['direccion' => direccion_txt(array_merge(row('SELECT * FROM hermanos WHERE id = ?', [$r['hermano_id']]), $r['cambios']))], $r['hermano_id']);
                }
                $n[$r['accion']]++;
            }
            db()->commit();
        } catch (Throwable $e) { db()->rollBack(); throw $e; }
        @unlink($tmp($token));
        audit('importar', 'hermanos', null, "Cadastro da Grande Loja ({$data['nombre']}): {$n['nuevo']} inclusões, {$n['actualiza']} atualizados (modo $modo)");
        flash("Importação concluída: {$n['nuevo']} Irmão" . ($n['nuevo'] === 1 ? '' : 's') . " novo" . ($n['nuevo'] === 1 ? '' : 's') . " e {$n['actualiza']} atualizado" . ($n['actualiza'] === 1 ? '' : 's') . '.');
        redirect('hermanos/padron');
    }
    // Paso 1: subir el archivo.
    $body = '<div class="full-row"><p>Envie o cadastro fornecido pela Grande Loja, em Excel (.xlsx) ou CSV. No passo seguinte você escolhe a qual dado do sistema corresponde cada coluna; '
        . 'as colunas habituais (Nome completo, Matrícula, Documento, Grau, Datas de iniciação, elevação e exaltação, Situação) são reconhecidas automaticamente.</p>'
        . '<p class="muted small">Os Irmãos que já estão no cadastro são reconhecidos pela matrícula ou, se não a tiverem, pelo documento. Antes de salvar você verá quais linhas são adicionadas, quais atualizam dados e quais têm erros.</p></div>'
        . '<label class="full"><span class="lbl">Arquivo do cadastro <b class="req">*</b></span><input type="file" name="archivo" required accept=".xlsx,.csv,.txt"></label>'
        . '<div class="full-row"><button class="btn">' . icon('upload') . 'Continuar</button></div>';
    render('page', ['title' => 'Importar cadastro da Grande Loja', 'html' => '<div class="form-wrap"><form class="form" method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="accion" value="cargar">'
        . form_section('Arquivo', $body, 'upload') . '</form></div>', 'crumb_trail' => $crumb]);
}
function gl_mapeo_html($token, $head, $rows, $destinos, ?array $map = null, $modo = 'completar') {
    if ($map === null) {
        $map = []; $alias = gl_alias(); $usado = [];
        foreach ($head as $i => $h) {
            $n = gl_norm($h); $junto = str_replace(' ', '', $n); // «D.N.I.» → «dni», «E-Mail» → «email»
            foreach ($alias as $k => $al) if (!isset($usado[$k]) && (in_array($n, $al, true) || in_array($junto, array_map(fn($a) => str_replace(' ', '', $a), $al), true))) { $map[$i] = $k; $usado[$k] = 1; break; }
            if (!isset($map[$i])) foreach ($destinos as $k => $l) if ($k !== '' && !isset($usado[$k]) && gl_norm($l) === $n) { $map[$i] = $k; $usado[$k] = 1; break; }
        }
    }
    $tr = '';
    foreach ($head as $i => $h) {
        $ej = array_slice(array_filter(array_map(fn($r) => trim((string) ($r[$i] ?? '')), array_slice($rows, 0, 30)), fn($v) => $v !== ''), 0, 3);
        $opts = ''; foreach ($destinos as $k => $l) $opts .= '<option value="' . e($k) . '"' . (($map[$i] ?? '') === $k ? ' selected' : '') . '>' . e($l) . '</option>';
        $tr .= '<tr><td><strong>' . e($h !== '' ? $h : 'Coluna ' . xlsx_col($i)) . '</strong></td><td class="muted small">' . e(implode(' · ', array_map(fn($v) => mb_strimwidth($v, 0, 30, '…'), $ej))) . '</td><td><select name="col[' . $i . ']">' . $opts . '</select></td></tr>';
    }
    $modos = ['completar' => 'Completar só os dados que faltam no sistema', 'reemplazar' => 'Substituir pelos dados do arquivo (os vazios do arquivo não apagam nada)', 'omitir' => 'Não alterá-los: importar só Irmãos novos'];
    $m = ''; foreach ($modos as $k => $l) $m .= '<label class="radio-line"><input type="radio" name="modo" value="' . $k . '"' . ($modo === $k ? ' checked' : '') . '> ' . e($l) . '</label>';
    $h = '<form class="form" method="post">' . csrf_field() . '<input type="hidden" name="accion" value="previsualizar"><input type="hidden" name="token" value="' . e($token) . '">'
        . form_section('Colunas do arquivo (' . count($rows) . ' linhas)', '<div class="full-row table-scroll"><table class="cl-table map-table"><thead><tr><th>Coluna</th><th>Exemplos</th><th>Dado do sistema</th></tr></thead><tbody>' . $tr . '</tbody></table></div>', 'sheet')
        . form_section('Irmãos que já estão no cadastro', '<div class="full-row">' . $m . '</div>', 'users')
        . '<div class="form-actions"><a class="btn ghost" href="' . e(url('hermanos/importar/gran-logia')) . '">Escolher outro arquivo</a><button class="btn">' . icon('eye') . 'Ver pré-visualização</button></div></form>';
    render('page', ['title' => 'Importar cadastro: colunas', 'html' => '<div class="form-wrap">' . $h . '</div>', 'crumb_trail' => [['hermanos/padron', 'Cadastro'], ['hermanos/importar/gran-logia', 'Importar da Grande Loja']]]);
}
// Valida cada fila y decide si es alta, actualización u omisión.
function gl_procesar(array $rows, array $map, array $fields, $modo) {
    $sub = []; foreach ($map as $k) if (isset($fields[$k])) { $fd = $fields[$k]; unset($fd['req'], $fd['default']); $sub[$k] = $fd; }
    $porMat = []; $porDni = [];
    foreach (rows('SELECT * FROM hermanos') as $h) {
        if (trim((string) $h['matricula']) !== '') $porMat[ltrim(gl_norm($h['matricula']), '0')] = $h;
        if (trim((string) $h['dni']) !== '') $porDni[preg_replace('/\D/', '', $h['dni'])] = $h;
    }
    $defs = []; foreach ($fields as $k => $fd) if (isset($fd['default']) && !in_array($fd['type'], ['image', 'file'], true)) $defs[$k] = $fd['default'];
    $vistos = []; $out = [];
    foreach ($rows as $n => $vals) {
        $vals = array_values($vals);
        foreach ($map as $i => $k) if (in_array($k, ['grado', 'estado'], true) && isset($vals[$i])) $vals[$i] = gl_valor($k, $vals[$i]);
        $m2 = array_filter($map, fn($k) => $k !== 'apellido_nombres');
        [$rec, $err] = import_fila($sub, $m2, $vals);
        if (($i = array_search('apellido_nombres', $map, true)) !== false && trim((string) ($vals[$i] ?? '')) !== '') {
            $an = trim((string) $vals[$i]);
            if (str_contains($an, ',')) [$ap, $no] = array_map('trim', explode(',', $an, 2));
            else { $p = preg_split('/\s+/', $an); $mayus = []; while ($p && mb_strtoupper($p[0]) === $p[0] && preg_match('/\p{L}/u', $p[0])) $mayus[] = array_shift($p); if (!$mayus || !$p) { $mayus = [array_shift($p)]; } $ap = implode(' ', $mayus); $no = implode(' ', $p); }
            $rec['apellido'] = $rec['apellido'] ?? '' ?: mb_convert_case(mb_strtolower($ap), MB_CASE_TITLE); $rec['nombres'] = $rec['nombres'] ?? '' ?: $no;
        }
        $rec = array_filter($rec, fn($v) => $v !== '' && $v !== null);
        $mat = isset($rec['matricula']) ? ltrim(gl_norm($rec['matricula']), '0') : ''; $dni = isset($rec['dni']) ? preg_replace('/\D/', '', $rec['dni']) : '';
        $ex = ($mat !== '' ? ($porMat[$mat] ?? null) : null) ?: ($dni !== '' ? ($porDni[$dni] ?? null) : null);
        $clave = $mat !== '' ? "m:$mat" : ($dni !== '' ? "d:$dni" : '');
        if ($clave !== '' && isset($vistos[$clave])) $err[] = 'Repetido no arquivo (linha ' . ($vistos[$clave] + 2) . ').';
        if ($clave !== '') $vistos[$clave] = $n;
        $r = ['fila' => $n + 2, 'rec' => $rec, 'err' => $err, 'hermano_id' => $ex['id'] ?? null, 'nombre' => trim(($rec['apellido'] ?? $ex['apellido'] ?? '') . ', ' . ($rec['nombres'] ?? $ex['nombres'] ?? ''), ', '), 'cambios' => [], 'antes' => []];
        if (!$ex) {
            if (empty($rec['apellido']) || empty($rec['nombres'])) $r['err'][] = 'Falta o sobrenome ou os nomes.';
            $r['rec'] = $rec + $defs; $r['accion'] = 'nuevo';
        } elseif ($modo === 'omitir') $r['accion'] = 'omitir';
        else {
            foreach ($rec as $k => $v) {
                $act = (string) ($ex[$k] ?? '');
                if ($act === (string) $v) continue;
                if ($modo === 'completar' && $act !== '') continue;
                $r['cambios'][$k] = $v; $r['antes'][$k] = $ex[$k] ?? null;
            }
            $r['accion'] = $r['cambios'] ? 'actualiza' : 'sin_cambios';
        }
        $out[] = $r;
    }
    return $out;
}
// Cada campo que cambia, con el valor que tiene hoy el padrón y el que trae el archivo.
function gl_diff_html(array $r, array $fields) {
    $val = function ($k, $v) use ($fields) {
        if ($v === null || $v === '') return '<span class="muted">(vazio)</span>';
        $fd = $fields[$k] ?? ['type' => 'text'];
        return trim(field_display(['list_fn' => null] + $fd, $v)) ?: e((string) $v);
    };
    $tr = '';
    foreach ($r['cambios'] as $k => $v)
        $tr .= '<tr><th scope="row">' . e($fields[$k]['label'] ?? $k) . '</th><td class="diff-old">' . $val($k, $r['antes'][$k] ?? null) . '</td><td aria-hidden="true">→</td><td class="diff-new">' . $val($k, $v) . '</td></tr>';
    return '<table class="diff-tbl"><thead class="vh"><tr><th>Campo</th><th>Antes</th><th></th><th>Agora</th></tr></thead><tbody>' . $tr . '</tbody></table>';
}
function gl_preview_html($token, $data, $map, $modo, $res, $destinos) {
    $c = ['nuevo' => 0, 'actualiza' => 0, 'sin_cambios' => 0, 'omitir' => 0, 'err' => 0];
    foreach ($res as $r) $r['err'] ? $c['err']++ : $c[$r['accion']]++;
    $lbl = ['nuevo' => ['Inclusão', 'green'], 'actualiza' => ['Atualiza', 'blue'], 'sin_cambios' => ['Sem alterações', 'gray'], 'omitir' => ['Ignorado', 'gray']];
    $fields = crud_defs()['hermanos/padron']['fields'];
    usort($res, fn($a, $b) => (int) !$a['err'] <=> (int) !$b['err'] ?: $a['fila'] <=> $b['fila']);
    $body = [];
    foreach (array_slice($res, 0, 400) as $r) {
        $det = $r['err'] ? '<ul class="imp-err">' . implode('', array_map(fn($m) => '<li>' . e($m) . '</li>', $r['err'])) . '</ul>'
            : ($r['accion'] === 'actualiza' ? gl_diff_html($r, $fields)
            : ($r['accion'] === 'nuevo' ? '<span class="muted small">É adicionado ao cadastro</span>' : ''));
        $body[] = ['<span class="num">' . (int) $r['fila'] . '</span>', e($r['nombre']), $r['err'] ? badge('Erro', 'red') : badge($lbl[$r['accion']][0], $lbl[$r['accion']][1]),
            $r['hermano_id'] ? '<a class="ul" href="' . e(url('hermanos/' . $r['hermano_id'] . '/detalle')) . '" target="_blank">Ver ficha</a>' : '', $det];
    }
    $hidden = '<input type="hidden" name="token" value="' . e($token) . '"><input type="hidden" name="modo" value="' . e($modo) . '">';
    foreach ($map as $i => $k) $hidden .= '<input type="hidden" name="col[' . (int) $i . ']" value="' . e($k) . '">';
    $ok = $c['nuevo'] + $c['actualiza'];
    $h = '<div class="cards">' . card('Inclusões', (string) $c['nuevo'], 'Irmãos novos', 'green') . card('Atualizações', (string) $c['actualiza'], $modo === 'completar' ? 'Só dados que faltavam' : 'Dados substituídos', 'blue')
        . card('Sem alterações ou ignorados', (string) ($c['sin_cambios'] + $c['omitir']), '', '') . card('Com erros', (string) $c['err'], 'São ignorados', $c['err'] ? 'red' : '') . '</div>'
        . '<section class="card panel"><div class="panel-head"><h3>Pré-visualização · ' . e($data['nombre']) . '</h3></div>' . table_html(['Linha', 'Irmão', 'Resultado', '', 'Detalhe'], $body, 'O arquivo não tem linhas.')
        . (count($res) > 400 ? '<p class="muted small">São exibidas as primeiras 400 linhas.</p>' : '') . '</section>'
        . '<div class="form-actions"><form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="mapear">' . $hidden . '<button class="btn ghost">Alterar colunas</button></form>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="confirmar">' . $hidden . '<button class="btn"' . ($ok ? '' : ' disabled') . '>' . icon('check') . 'Importar ' . $ok . ' linha' . ($ok === 1 ? '' : 's') . '</button></form></div>';
    render('page', ['title' => 'Importar cadastro: pré-visualização', 'html' => $h, 'crumb_trail' => [['hermanos/padron', 'Cadastro'], ['hermanos/importar/gran-logia', 'Importar da Grande Loja']]]);
}

/* ---------- GET /hermanos/{cargos|actividad|miembros-especiales}/{id}/detalle (y cualquier listado del motor CRUD) ---------- */
function p_crud_detalle($path, $def, $id) {
    require_perm($def['perm'] ?? $path);
    [$where, $params] = crud_base_where($def);
    $r = row("SELECT * FROM {$def['table']} WHERE id = ?" . ($where ? ' AND ' . implode(' AND ', $where) : ''), [$id, ...$params]);
    if (!$r) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse registro não existe ou você não tem acesso.']); return; }
    $sec = $def['sections'] ?? [[$def['title'], array_keys($def['fields'])]];
    $h = '';
    foreach ($sec as $s) {
        $items = '';
        foreach ($s[1] as $k) {
            $fd = $def['fields'][$k] ?? null;
            if (!$fd || !empty($fd['virtual']) || !array_key_exists($k, $r)) continue;
            $v = $r[$k];
            if ($fd['type'] === 'hermano' && $v) $html = hermano_puede_ver($v) ? '<a class="ul" href="' . e(url("hermanos/$v/detalle")) . '">' . e(hermano_nombre($v)) . '</a>' : e(hermano_nombre($v));
            elseif ($fd['type'] === 'textarea') $html = nl2br(e($v));
            elseif ($fd['type'] === 'file') $html = $v ? '<a class="ul" href="' . e(archivo_url($v, $fd, $r['id'])) . '" target="_blank">' . icon('download') . 'Baixar</a>' : '';
            else $html = $v === null || $v === '' ? '' : field_display(['list_fn' => null] + $fd, $v, $r);
            $items .= info_item($fd['label'], $html);
        }
        if ($items !== '') $h .= form_section($s[0], '<div class="info-grid">' . $items . '</div>', $s[2] ?? '', '', false);
    }
    $extra = '';
    if ($path === 'hermanos/cargos') {
        $vig = (!$r['desde'] || $r['desde'] <= today()) && (!$r['hasta'] || $r['hasta'] >= today());
        $extra = '<p>' . ($vig ? badge('Vigente', 'green') : badge($r['desde'] && $r['desde'] > today() ? 'Ainda não começou' : 'Finalizado', 'gray')) . '</p>';
    }
    $acts = can($def['perm'] ?? $path, 'editar') ? '<a class="btn" href="' . e(url("$path/$id/editar")) . '">' . icon('edit') . 'Editar</a>' : '';
    render('page', ['title' => 'Detalhe: ' . def_singular($def), 'html' => '<div class="form-wrap info-wrap">' . $extra . $h . '</div>', 'actions' => $acts, 'crumb_trail' => [[$path, $def['title']]]]);
}
