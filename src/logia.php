<?php
// v2.3 (Fase 2): eventos del calendario con su propia ruta, edición de la información de la Logia y álbumes de la galería.

/* ---------- /logia/calendario/nuevo, /logia/calendario/{id}, /logia/calendario/{id}/editar ---------- */
function calendario_def() {
    $def = crud_defs()['logia/eventos'];
    return ['back' => 'logia/calendario', 'back_title' => 'Calendário'] + $def;
}
function p_calendario_evento_nuevo() { crud_dispatch('logia/eventos', calendario_def(), 'new', null); }
function p_calendario_evento_editar($id) {
    // Al guardar (o al volver), regresa al evento.
    $def = ['back' => "logia/calendario/$id"] + calendario_def();
    crud_dispatch('logia/eventos', $def, 'edit', (int) $id);
}
function p_calendario_evento($id) {
    require_perm('logia/calendario');
    $ev = row('SELECT * FROM eventos WHERE id = ?', [(int) $id]);
    if (!$ev || (!is_admin() && (int) $ev['grado_min'] > user_grado())) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse evento não existe ou você não tem acesso.']); return; }
    $ini = str_replace('T', ' ', (string) ($ev['inicio'] ?: $ev['fecha'] . ' ' . ($ev['hora'] ?: '00:00')));
    $fin = str_replace('T', ' ', (string) $ev['fin']);
    $mismoDia = $fin && substr($fin, 0, 10) === substr($ini, 0, 10);
    $cuando = fdatetime($ini) . ($fin ? ' a ' . ($mismoDia ? substr($fin, 11, 5) : fdatetime($fin)) : '');
    $items = info_item('Quando', e($cuando)) . info_item('Local', e($ev['lugar'])) . info_item('Categoria', e($ev['categoria'])) . info_item('Visível para', grado_badge($ev['grado_min']) . ' <span class="muted small">e graus superiores</span>')
        . info_item('Descrição', nl2br(e($ev['descripcion'])));
    $h = '<div class="form-wrap info-wrap">' . form_section($ev['titulo'], '<div class="info-grid">' . $items . '</div>', 'calendar', '', false) . '</div>';
    $acts = '';
    if (can('logia/calendario', 'editar'))
        $acts = '<a class="btn" href="' . e(url("logia/calendario/$id/editar")) . '">' . icon('edit') . 'Editar</a>'
            . '<form method="post" class="inline" action="' . e(url("logia/eventos/$id/borrar")) . '" onsubmit="return confirm(\'Excluir este evento? Não é possível desfazer.\')">' . csrf_field()
            . '<input type="hidden" name="_back" value="logia/calendario"><button class="btn ghost danger-text">' . icon('trash') . 'Excluir</button></form>';
    $mes = substr($ini, 0, 7);
    render('page', ['title' => 'Evento', 'html' => $h, 'actions' => $acts, 'crumb_trail' => [['logia/calendario' . ($mes ? "?m=$mes" : ''), 'Calendário']]]);
}

/* ---------- GET|POST /logia/informacion/editar ---------- */
function p_logia_informacion_editar() {
    require_perm('logia/informacion', 'editar');
    p_logia_informacion(true);
}

/* ---------- GET|POST /logia/galeria/{id}: álbum con sus fotos ---------- */
const GALERIA_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
function album_fotos($id) { return rows('SELECT * FROM galeria_fotos WHERE album_id = ? ORDER BY orden, id', [(int) $id]); }
function album_cantidad($id) { return (int) val('SELECT COUNT(*) FROM galeria_fotos WHERE album_id = ?', [(int) $id]); }
function album_portada($id) { return (string) val('SELECT archivo FROM galeria_fotos WHERE album_id = ? ORDER BY orden, id LIMIT 1', [(int) $id]); }
// Si se crea un álbum con portada y todavía no tiene fotos, la portada es su primera foto.
function galeria_after_save($data, $id) {
    if (!empty($data['archivo']) && !album_cantidad($id))
        insert('galeria_fotos', ['album_id' => $id, 'archivo' => $data['archivo'], 'titulo' => '', 'orden' => 0, 'fecha' => now()]);
}
// Al borrar un álbum se borran sus fotos (y los archivos que nadie más usa).
function galeria_after_delete($r) {
    $arch = array_column(album_fotos($r['id']), 'archivo'); if ($r['archivo']) $arch[] = $r['archivo'];
    q('DELETE FROM galeria_fotos WHERE album_id = ?', [$r['id']]);
    foreach (array_unique($arch) as $a) galeria_borrar_archivo($a);
}
function galeria_borrar_archivo($a) {
    if (!$a || basename(archivo_nombre($a)) !== archivo_nombre($a)) return;
    if (val('SELECT COUNT(*) FROM galeria_fotos WHERE archivo = ?', [$a]) || val('SELECT COUNT(*) FROM galeria WHERE archivo = ?', [$a])) return;
    if (archivo_privado($a)) { privado_borrar('archivos', archivo_nombre($a)); q('DELETE FROM archivos WHERE nombre = ?', [archivo_nombre($a)]); }
    else @unlink(cfg('upload_dir') . '/' . $a);
}
function p_galeria_album($id) {
    require_perm('logia/galeria');
    $al = row('SELECT * FROM galeria WHERE id = ?', [(int) $id]);
    if (!$al) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse álbum não existe.']); return; }
    $edit = can('logia/galeria', 'editar'); $self = "logia/galeria/$id";
    if (is_post()) {
        csrf_check(); require_perm('logia/galeria', 'editar');
        $acc = post('accion');
        if ($acc === 'subir') {
            $n = 0; $errs = []; $orden = (int) val('SELECT COALESCE(MAX(orden), 0) FROM galeria_fotos WHERE album_id = ?', [$id]);
            $files = $_FILES['fotos'] ?? null; $cant = $files ? count((array) $files['name']) : 0;
            if ($cant > 40) { flash('Envie até 40 fotos por vez.', 'err'); redirect($self); }
            for ($i = 0; $i < $cant; $i++) {
                $nombre = (string) $files['name'][$i];
                if ($nombre === '' || $files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                try {
                    if ($files['error'][$i] !== UPLOAD_ERR_OK) throw new RuntimeException('não foi possível enviar');
                    $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
                    if (!in_array($ext, GALERIA_EXT, true)) throw new RuntimeException('não é uma imagem JPG, PNG, GIF ou WebP');
                    // Fuera de public/, con nombre Logia_<fecha>_<uuid>; se ve por /archivo/ver/galeria-foto/{id}.
                    $pf = privado_guardar('fotos', 'archivos', GALERIA_EXT, 10, $i, 'Logia');
                    if (!$pf) continue;
                    $f = 'p:' . $pf[0];
                    insert('galeria_fotos', ['album_id' => $id, 'archivo' => $f, 'titulo' => mb_substr(pathinfo($nombre, PATHINFO_FILENAME), 0, 200), 'orden' => ++$orden, 'fecha' => now()]); $n++;
                } catch (RuntimeException $ex) { $errs[] = '«' . mb_strimwidth($nombre, 0, 40, '…') . '»: ' . $ex->getMessage(); }
            }
            if ($n) audit('subir', 'galeria', $id, "$n foto" . ($n === 1 ? '' : 's') . " ao álbum «{$al['titulo']}»");
            if ($n) flash("Foram adicionadas $n foto" . ($n === 1 ? '' : 's') . '.');
            if ($errs) flash('Não foram adicionadas: ' . implode('; ', array_slice($errs, 0, 5)) . (count($errs) > 5 ? ' e mais ' . (count($errs) - 5) . '.' : '.'), 'err');
            if (!$n && !$errs) flash('Escolha pelo menos uma foto.', 'err');
        } elseif (in_array($acc, ['quitar', 'portada', 'titulo'], true) && ($fo = row('SELECT * FROM galeria_fotos WHERE id = ? AND album_id = ?', [(int) post('foto'), $id]))) {
            if ($acc === 'quitar') {
                delete_row('galeria_fotos', $fo['id']);
                if ($al['archivo'] === $fo['archivo']) update('galeria', ['archivo' => null], $id);
                galeria_borrar_archivo($fo['archivo']);
                audit('borrar', 'galeria_fotos', $fo['id'], "foto do álbum «{$al['titulo']}»"); flash('Foto excluída.');
            } elseif ($acc === 'portada') {
                update('galeria', ['archivo' => $fo['archivo']], $id);
                audit('editar', 'galeria', $id, 'nova capa'); flash('Capa atualizada.');
            } else {
                update('galeria_fotos', ['titulo' => mb_substr((string) post('titulo'), 0, 200)], $fo['id']);
                audit('editar', 'galeria_fotos', $fo['id'], 'legenda'); flash('Legenda salva.');
            }
        }
        redirect($self);
    }
    $fotos = album_fotos($id);
    $grid = '';
    foreach ($fotos as $i => $fo) {
        $u = archivo_ver_url('galeria-foto', $fo['id']); $esPortada = $al['archivo'] === $fo['archivo'];
        $menu = $edit ? '<details class="dd"><summary class="icon-btn sm" title="Ações">' . icon('dots') . '</summary><div class="dd-menu">'
            . (!$esPortada ? '<form method="post">' . csrf_field() . '<input type="hidden" name="accion" value="portada"><input type="hidden" name="foto" value="' . (int) $fo['id'] . '"><button>' . icon('star') . 'Usar como capa</button></form>' : '')
            . '<form method="post" class="dd-form">' . csrf_field() . '<input type="hidden" name="accion" value="titulo"><input type="hidden" name="foto" value="' . (int) $fo['id'] . '"><input name="titulo" maxlength="200" value="' . e($fo['titulo']) . '" placeholder="Legenda" aria-label="Legenda"><button>' . icon('save') . 'Salvar legenda</button></form>'
            . '<form method="post" onsubmit="return confirm(\'Excluir esta foto?\')">' . csrf_field() . '<input type="hidden" name="accion" value="quitar"><input type="hidden" name="foto" value="' . (int) $fo['id'] . '"><button class="danger-item">' . icon('trash') . 'Excluir foto</button></form>'
            . '</div></details>' : '';
        $grid .= '<figure class="gal-item"><a class="gal-img" href="' . e($u) . '" data-lightbox="' . $i . '" data-cap="' . e($fo['titulo']) . '"><img src="' . e($u) . '" alt="' . e($fo['titulo'] ?: $al['titulo']) . '" loading="lazy"></a>'
            . '<figcaption><div>' . ($fo['titulo'] !== '' ? '<span class="small">' . e($fo['titulo']) . '</span>' : '') . ($esPortada ? ' ' . badge('Capa', 'gold') : '') . '</div>' . $menu . '</figcaption></figure>';
    }
    if (!$fotos) $grid = '<div class="empty">' . empty_state('Ainda não há fotos neste álbum', 'image') . '</div>';
    $h = '<div class="album-head"><div><span class="muted">' . e(fdate($al['fecha'])) . ' · ' . count($fotos) . ' foto' . (count($fotos) === 1 ? '' : 's') . '</span>'
        . ($al['descripcion'] ? '<p>' . nl2br(e($al['descripcion'])) . '</p>' : '') . '</div></div>';
    if ($edit) $h .= '<form class="card album-up" method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="accion" value="subir">'
        . '<label class="btn ghost">' . icon('upload') . 'Escolher fotos<input type="file" class="vh" name="fotos[]" multiple required accept=".jpg,.jpeg,.png,.gif,.webp" data-autosubmit-file></label>'
        . '<small class="help">Você pode escolher várias de uma vez (até 40). JPG, PNG, GIF ou WebP, máximo 10 MB cada uma.</small></form>';
    $h .= '<div class="grid-gallery album-grid">' . $grid . '</div>'
        . '<dialog class="lightbox" id="lightbox"><button type="button" class="icon-btn lb-close" aria-label="Fechar">' . icon('x') . '</button><button type="button" class="icon-btn lb-prev" aria-label="Anterior">' . icon('chevron-l') . '</button>'
        . '<figure><img alt=""><figcaption></figcaption></figure><button type="button" class="icon-btn lb-next" aria-label="Próxima">' . icon('chevron') . '</button></dialog>';
    $acts = $edit ? '<a class="btn ghost" href="' . e(url("logia/galeria/$id/editar")) . '">' . icon('edit') . 'Editar álbum</a>' : '';
    render('page', ['title' => $al['titulo'], 'html' => $h, 'actions' => $acts, 'crumb_trail' => [['logia/galeria', 'Galeria']]]);
}

/* ---------- GET|POST /logia/galeria/agrupar ---------- */
// Las imágenes anteriores a los álbumes quedaron como un álbum por foto (v23). Esta página propone juntar las del mismo día
// en un álbum con el nombre del evento o tenida de esa fecha, y permite deshacerlo (la tabla original quedó en galeria_respaldo).
function galeria_respaldo($id) { try { return row('SELECT * FROM galeria_respaldo WHERE id = ?', [(int) $id]); } catch (Throwable $e) { return null; } }
// Álbumes heredados sin tocar: una sola foto, la que vino de la imagen anterior.
function galeria_heredados() {
    return rows("SELECT g.*, f.id foto_id, f.archivo foto FROM galeria g JOIN galeria_fotos f ON f.album_id = g.id AND f.legado_id = g.id
        WHERE (SELECT COUNT(*) FROM galeria_fotos x WHERE x.album_id = g.id) = 1 ORDER BY g.fecha, g.id");
}
// Nombre propuesto para las fotos de un día: el evento del calendario o la tenida de esa fecha; si no, el título común o «Fotos del …».
function galeria_nombre_dia($fecha, array $titulos) {
    if ($ev = val("SELECT titulo FROM eventos WHERE substr(inicio, 1, 10) = ? ORDER BY inicio LIMIT 1", [$fecha])) return $ev;
    if ($t = row("SELECT tipo, grado FROM tenidas WHERE fecha = ? ORDER BY id LIMIT 1", [$fecha])) return 'Sessão ' . mb_strtolower((string) $t['tipo']) . ' de ' . grado($t['grado']);
    $u = array_values(array_unique(array_filter(array_map('trim', $titulos))));
    return count($u) === 1 ? $u[0] : 'Fotos de ' . fdate($fecha);
}
function galeria_grupos() {
    $g = [];
    foreach (galeria_heredados() as $a) if ($a['fecha']) $g[$a['fecha']][] = $a;
    $g = array_filter($g, fn($x) => count($x) > 1);
    foreach ($g as $f => &$x) $x = ['fecha' => $f, 'titulo' => galeria_nombre_dia($f, array_column($x, 'titulo')), 'albumes' => $x];
    return $g;
}
function p_galeria_agrupar() {
    require_perm('logia/galeria', 'editar');
    $self = 'logia/galeria/agrupar';
    $agrupados = rows('SELECT f.*, g.titulo album_titulo FROM galeria_fotos f JOIN galeria g ON g.id = f.album_id WHERE f.legado_id IS NOT NULL AND f.legado_id <> f.album_id');
    if (is_post()) {
        csrf_check();
        if (post('accion') === 'agrupar') {
            $grupos = galeria_grupos(); $sel = array_flip((array) ($_POST['grupo'] ?? [])); $n = 0; $nf = 0;
            db()->beginTransaction();
            try {
                foreach ($grupos as $f => $gr) {
                    if (!isset($sel[$f])) continue;
                    $dest = $gr['albumes'][0]; $titulo = mb_substr(trim((string) ($_POST['titulo'][$f] ?? '')) ?: $gr['titulo'], 0, 200);
                    update('galeria', ['titulo' => $titulo], $dest['id']);
                    $orden = 0;
                    foreach ($gr['albumes'] as $a) {
                        // Cada foto conserva su título anterior como epígrafe; los álbumes vacíos se borran (sus filas siguen en galeria_respaldo).
                        update('galeria_fotos', ['album_id' => $dest['id'], 'orden' => $orden++, 'titulo' => $a['titulo']], $a['foto_id']);
                        if ($a['id'] !== $dest['id']) delete_row('galeria', $a['id']);
                        $nf++;
                    }
                    audit('editar', 'galeria', $dest['id'], "Agrupou $orden fotos de " . fdate($f) . " em «{$titulo}»");
                    $n++;
                }
                db()->commit();
            } catch (Throwable $e) { db()->rollBack(); throw $e; }
            flash($n ? "Foram criados $n álbuns com $nf fotos. Você pode desfazer nesta mesma página." : 'Você não escolheu nenhum grupo.', $n ? 'ok' : 'err');
            redirect($n ? 'logia/galeria' : $self);
        }
        if (post('accion') === 'deshacer' && $agrupados) {
            db()->beginTransaction();
            try {
                $destinos = [];
                foreach ($agrupados as $f) {
                    $orig = galeria_respaldo($f['legado_id']);
                    if (!row('SELECT id FROM galeria WHERE id = ?', [$f['legado_id']])) {
                        if (!$orig) continue; // sin respaldo no se puede volver a armar
                        insert('galeria', $orig);
                    }
                    $destinos[$f['album_id']] = 1;
                    update('galeria_fotos', ['album_id' => $f['legado_id'], 'orden' => 0], $f['id']);
                }
                // El álbum que recibió las fotos recupera su título original.
                foreach (array_keys($destinos) as $d) if ($o = galeria_respaldo($d)) update('galeria', ['titulo' => $o['titulo']], $d);
                db()->commit();
            } catch (Throwable $e) { db()->rollBack(); throw $e; }
            audit('editar', 'galeria', null, 'Desfez o agrupamento de ' . count($agrupados) . ' fotos anteriores');
            flash('Pronto: cada foto anterior voltou ao seu álbum original.'); redirect('logia/galeria');
        }
        redirect($self);
    }
    $grupos = galeria_grupos();
    $h = '<div class="form-wrap">';
    if ($grupos) {
        $rows = '';
        foreach ($grupos as $f => $gr) {
            $th = ''; foreach (array_slice($gr['albumes'], 0, 8) as $a) $th .= '<img class="thumb" src="' . e(archivo_ver_url('galeria-foto', $a['foto_id'])) . '" alt="' . e($a['titulo']) . '" title="' . e($a['titulo']) . '" loading="lazy">';
            $rows .= '<tr><td><input type="checkbox" name="grupo[]" value="' . e($f) . '" checked aria-label="Agrupar as fotos de ' . e(fdate($f)) . '"></td><td class="nowrap">' . e(fdate($f)) . '</td>'
                . '<td><input name="titulo[' . e($f) . ']" value="' . e($gr['titulo']) . '" maxlength="200" aria-label="Nome do álbum"></td><td class="num">' . count($gr['albumes']) . '</td><td class="gal-thumbs">' . $th . '</td></tr>';
        }
        $h .= '<form method="post" class="form">' . csrf_field() . '<input type="hidden" name="accion" value="agrupar">'
            . form_section('Fotos anteriores do mesmo dia', '<p class="full-row muted">As imagens que existiam antes dos álbuns ficaram cada uma como um álbum. Aqui se propõe juntar as do mesmo dia em um álbum, com o nome do evento ou da sessão dessa data. Cada foto mantém seu título como legenda. É possível desfazer.</p>'
                . '<div class="full-row table-scroll"><table class="cl-table"><thead><tr><th></th><th>Data</th><th>Nome do álbum</th><th class="num">Fotos</th><th>Pré-visualização</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
                . '<div class="full-row"><button class="btn">' . icon('image') . 'Agrupar os escolhidos</button></div>', 'image') . '</form>';
    } else $h .= form_section('Fotos anteriores', '<p class="full-row muted">Não há fotos anteriores do mesmo dia para agrupar.</p>', 'image');
    if ($agrupados)
        $h .= '<form method="post" class="form" onsubmit="return confirm(\'Devolver cada foto anterior ao seu álbum original?\')">' . csrf_field() . '<input type="hidden" name="accion" value="deshacer">'
            . form_section('Desfazer', '<p class="full-row muted">' . count($agrupados) . ' fotos anteriores estão agrupadas. Ao desfazer, cada uma volta ao seu álbum original com seu título; as fotos enviadas depois ficam onde estão.</p><div class="full-row"><button class="btn ghost">' . icon('refresh') . 'Desfazer o agrupamento</button></div>', 'refresh') . '</form>';
    render('page', ['title' => 'Agrupar as fotos anteriores', 'html' => $h . '</div>', 'crumb_trail' => [['logia/galeria', 'Galeria']]]);
}
