<?php
$cols = isset($def['columns']) ? array_intersect_key(array_replace(array_flip($def['columns']), $def['fields']), array_flip($def['columns'])) : array_filter($def['fields'], fn($fd) => !empty($fd['list']));
$sing = def_singular($def); $plural = def_plural($def);
$qs = fn($extra) => '?' . http_build_query(array_filter(array_merge($_GET, $extra), fn($v) => $v !== null && $v !== ''));
$grid = ($def['view'] ?? '') === 'grid';
// Agregar y borrar pueden tener permiso propio (por ejemplo, el Tesoro); si la pantalla no los indica, siguen a «editar».
$can_add ??= $can_edit; $can_del ??= $can_edit; $reservas_url ??= '';
$rowMenu = function ($r) use ($def, $path, $can_edit, $can_del) {
    if (!empty($def['locked']) && ($def['locked'])($r)) return '';
    $m = '';
    foreach ($def['row_actions'] ?? [] as $ra) {
        if (($ra[2] ?? 'ver') === 'editar' && !$can_edit) continue;
        if (isset($ra[3]) && !can($ra[3])) continue; // acción que lleva a otro módulo: sólo con su permiso
        $m .= '<a href="' . e(url(str_replace('{id}', $r['id'], $ra[1]))) . '">' . icon('arrow') . e($ra[0]) . '</a>';
    }
    foreach ($def['fields'] as $k => $fd) if (in_array($fd['type'], ['file', 'image'], true) && !empty($r[$k]))
        $m .= '<a href="' . e(archivo_url($r[$k], $fd, $r['id'])) . '" target="_blank">' . icon('file') . 'Ver ' . e(mb_strtolower($fd['type'] === 'image' ? 'imagem' : 'arquivo')) . '</a>';
    if ($can_edit) $m .= '<a href="' . e(url("$path/{$r['id']}/editar")) . '">' . icon('edit') . 'Editar</a>';
    if ($can_del) {
        $m .= '<form method="post" action="' . e(url("$path/{$r['id']}/borrar")) . '" onsubmit="return confirm(\'Excluir este registro? Não é possível desfazer.\')">' . csrf_field()
            . '<input type="hidden" name="_back" value="' . e($path . (($_SERVER['QUERY_STRING'] ?? '') ? '?' . $_SERVER['QUERY_STRING'] : '')) . '">'
            . '<button class="danger-item">' . icon('trash') . 'Excluir</button></form>';
    }
    return $m ? '<details class="dd"><summary class="icon-btn sm" title="Ações">' . icon('dots') . '</summary><div class="dd-menu">' . $m . '</div></details>' : '';
};
// Menú ⋮: filtros
$fdefs = $def['filters'] ?? [];
$chk = fn($on) => '<span class="chk-box ' . ($on ? 'on' : '') . '">' . ($on ? icon('check') : '') . '</span>';
$filtersHtml = ''; $chips = [];
foreach ($fdefs as $fl) {
    [$k, $type, $label] = $fl;
    $cur = $fstate[$k] ?? null;
    if ($type === 'eq') {
        if ($cur !== null) $chips[] = [$def['fields'][$k]['list_label'] ?? $def['fields'][$k]['label'], ["f_$k" => null, 'p' => null]];
        if ($cur !== null) $chips[count($chips) - 1][0] .= ': ' . $fl[3][$cur];
        $filtersHtml .= dd_filter($label, "f_$k", $fl[3], (string) $cur);
        continue;
    }
    if ($type === 'range') {
        $sub = $cur ? trim(($cur[0] ? fdate($cur[0]) : '…') . ' – ' . ($cur[1] ? fdate($cur[1]) : '…')) : 'Todas';
        if ($cur) $chips[] = [$def['fields'][$k]['label'] . ': ' . $sub, ["f_{$k}_desde" => null, "f_{$k}_hasta" => null, 'f_all' => '1', 'p' => null]];
        $hidden = '';
        foreach ($_GET as $gk => $gv) if (!in_array($gk, ["f_{$k}_desde", "f_{$k}_hasta", 'p', 'f_all'], true) && is_string($gv)) $hidden .= '<input type="hidden" name="' . e($gk) . '" value="' . e($gv) . '">';
        $filtersHtml .= '<details class="dd-sub"><summary>' . icon('filter') . '<span>' . e($label) . '<small>' . e($sub) . '</small></span>' . icon('chevron', 'chev') . '</summary>'
            . '<form method="get" class="dd-subm range">' . $hidden
            . '<label>De<input type="date" name="f_' . e($k) . '_desde" value="' . e($cur[0] ?? '') . '"></label>'
            . '<label>Até<input type="date" name="f_' . e($k) . '_hasta" value="' . e($cur[1] ?? '') . '"></label>'
            . '<div class="range-actions"><a href="' . e($qs(["f_{$k}_desde" => null, "f_{$k}_hasta" => null, 'f_all' => '1', 'p' => null])) . '">Limpar</a><button class="btn">Aplicar</button></div></form></details>';
    } else {
        $opts = $type === 'bool' ? ['' => 'Todos', '1' => 'Sim', '0' => 'Não'] : ['' => 'Todos', '1' => 'Com ' . mb_strtolower($def['fields'][$k]['label']), '0' => 'Sem ' . mb_strtolower($def['fields'][$k]['label'])];
        if ($cur !== null) $chips[] = [$def['fields'][$k]['label'] . ': ' . $opts[$cur], ["f_$k" => null, 'p' => null]];
        $items = '';
        foreach ($opts as $v => $l) $items .= '<a href="' . e($qs(["f_$k" => $v, 'p' => null])) . '">' . $chk((string) $cur === (string) $v && ($cur !== null || $v === '')) . e($l) . '</a>';
        $filtersHtml .= '<details class="dd-sub"><summary>' . icon('filter') . '<span>' . e($label) . '<small>' . e($cur !== null ? $opts[$cur] : 'Todos') . '</small></span>' . icon('chevron', 'chev') . '</summary><div class="dd-subm">' . $items . '</div></details>';
    }
}
$chips = array_merge($chips, $extra_chips ?? []);
$perItems = '';
foreach ([0 => 'Auto (15)', 10 => '10', 25 => '25', 50 => '50', 100 => '100'] as $v => $l)
    $perItems .= '<a href="' . e($qs(['per' => $v ?: 'auto', 'p' => null])) . '">' . $chk($v ? (!$per_auto && $per === $v) : $per_auto) . e($l) . '</a>';
$sortLink = function ($k) use ($sort, $dir, $qs) {
    $on = $sort === $k; $nd = $on && $dir === 'ASC' ? 'desc' : ($on ? 'asc' : 'asc');
    return e($qs(['sort' => $k, 'dir' => $nd, 'p' => null]));
};
?>
<?= $header ?>
<?php if ($print): ?><h2 class="print-title"><?= e($def['title']) ?></h2><?php endif; ?>
<section class="card panel cl">
  <div class="cl-bar">
    <?php if (!empty($def['tabs'])): $vcur = get('vista') === 'lista' ? '' : get('vista'); ?><nav class="seg-tabs"><?php foreach ($def['tabs'] as $tab): [$tl, $tv] = $tab; if (isset($tab[2]) && !can($tab[2])) continue; ?><a class="<?= $vcur === $tv ? 'on' : '' ?>" href="<?= e(url($path) . ($tv !== '' ? '?vista=' . $tv : '')) ?>"><?= e($tl) ?></a><?php endforeach; ?></nav><?php endif; ?>
    <form class="search-box" method="get" data-autosubmit>
      <?= icon('search') ?>
      <?php foreach ($_GET as $gk => $gv) if (!in_array($gk, ['q', 'p'], true) && is_string($gv)): ?><input type="hidden" name="<?= e($gk) ?>" value="<?= e($gv) ?>"><?php endif; ?>
      <input type="search" name="q" value="<?= e(get('q')) ?>" placeholder="<?= e($def['search_ph'] ?? 'Buscar em ' . $def['title'] . '…') ?>" autocomplete="off" <?= get('q') !== '' ? 'autofocus' : '' ?>>
    </form>
    <div class="spacer"></div>
    <?= isset($def['toolbar']) ? ($def['toolbar'])($path, $can_edit) : '' ?>
    <?php if ($can_add): ?><a class="btn" href="<?= e(url("$path/nuevo")) ?>"><?= icon('plus') ?><?= e($def['add_label'] ?? 'Adicionar ' . $sing) ?></a><?php endif; ?>
    <details class="dd right"><summary class="icon-btn bordered" title="Mais opções"><?= icon('dots-v') ?><?= $chips ? '<b class="pill">' . count($chips) . '</b>' : '' ?></summary><div class="dd-menu wide">
      <?php if ($can_add && empty($def['no_import'])): ?><div class="dd-label">Ações</div><a href="<?= e(url("$path/importar")) ?>"><?= icon('upload') ?>Importar</a><?php endif; ?>
      <?php if ($can_edit) foreach ($def['list_actions'] ?? [] as [$la, $lu, $li]): ?><a href="<?= e(url($lu)) ?>"><?= icon($li) ?><?= e($la) ?></a><?php endforeach; ?>
      <?php if ($filtersHtml): ?><div class="dd-label">Filtros</div><?= $filtersHtml ?><?php endif; ?>
      <div class="dd-label">Exportar</div>
      <a href="<?= e($qs(['export' => 'csv'])) ?>"><?= icon('sheet') ?>Exportar CSV</a>
      <a href="<?= e(url("export/$path/pdf") . $qs(['p' => null, 'export' => null])) ?>"><?= icon('file') ?>Exportar PDF</a>
      <div class="dd-label">Visualização</div>
      <details class="dd-sub"><summary><?= icon('rows') ?><span>Registros por página</span><em class="muted"><?= $per_auto ? 'Auto (15)' : $per ?></em><?= icon('chevron', 'chev') ?></summary><div class="dd-subm"><?= $perItems ?></div></details>
    </div></details>
  </div>
<?php $clear = ['p' => null, 'f_hermano' => null]; foreach ($fdefs as [$fk, $ft]) $clear += $ft === 'range' ? ["f_{$fk}_desde" => null, "f_{$fk}_hasta" => null, 'f_all' => '1'] : ["f_$fk" => null]; ?>
  <?= filter_chips($chips, $clear) ?>

<?php if (($def['view'] ?? '') === 'videos'): ?>
  <div class="vid-grid">
    <?php foreach ($rows as $r): $th = video_thumb($r); ?>
      <article class="vid-card">
        <a class="vid-thumb" href="<?= e($r['url'] ?: '#') ?>" target="_blank" rel="noopener" title="Ver vídeo">
          <?php if ($th): ?><img src="<?= e($th) ?>" alt="" loading="lazy"><?php endif; ?>
          <span class="vid-play"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l11-6.5z"/></svg></span>
        </a>
        <div class="vid-body">
          <div class="vid-top"><strong><?= e($r['titulo']) ?></strong><?= $rowMenu($r) ?></div>
          <?= grado_badge($r['grado_min']) ?>
          <?php if ($r['descripcion']): ?><p class="muted"><?= e(mb_strimwidth($r['descripcion'], 0, 160, '…')) ?></p><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
    <?php if (!$rows): ?><div class="empty"><?= empty_state(get('q') || $fstate ? 'Não há vídeos para esta busca ou filtros' : 'Ainda não há vídeos', 'image') ?></div><?php endif; ?>
  </div>
<?php elseif ($grid): ?>
  <div class="grid-gallery">
    <?php foreach ($rows as $r): ?>
      <figure class="gal-item">
        <?php $imgCampo = $def['fields']['archivo'] ?? [];
              $gl = !empty($def['row_link']) ? url(str_replace('{id}', $r['id'], $def['row_link'])) : ($r['archivo'] ? archivo_url($r['archivo'], $imgCampo, $r['id']) : '');
              $img = $r['archivo'] ? archivo_url($r['archivo'], $imgCampo, $r['id']) : (!empty($def['row_link']) && $def['table'] === 'galeria' ? album_portada_url($r) : '');
              $nf = !empty($def['row_link']) && function_exists('album_cantidad') ? album_cantidad($r['id']) : null; ?>
        <?php if ($img): ?><a class="gal-img" href="<?= e($gl) ?>"<?= empty($def['row_link']) ? ' target="_blank"' : '' ?>><img src="<?= e($img) ?>" alt="<?= e($r['titulo']) ?>" loading="lazy"></a>
        <?php else: ?><a class="gal-img ph" href="<?= e($gl) ?>"><?= icon('image') ?></a><?php endif; ?>
        <figcaption><div><strong><?php if (!empty($def['row_link'])): ?><a href="<?= e($gl) ?>"><?= e($r['titulo']) ?></a><?php else: ?><?= e($r['titulo']) ?><?php endif; ?></strong><span class="muted small"><?= e(fdate($r['fecha'])) ?><?= $nf !== null ? ' · ' . $nf . ' foto' . ($nf === 1 ? '' : 's') : '' ?></span></div><?= $rowMenu($r) ?></figcaption>
      </figure>
    <?php endforeach; ?>
    <?php if (!$rows): ?><div class="empty"><?= empty_state(get('q') || $fstate ? 'Não há imagens para esta busca ou filtros' : (!empty($def['row_link']) ? 'Ainda não há álbuns' : 'Ainda não há imagens'), 'image') ?></div><?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-scroll">
  <table class="cl-table"<?= $reservas_url ? ' data-reservas="' . e($reservas_url) . '"' : '' ?>>
    <thead><tr><th class="c-menu"></th>
      <?php foreach ($cols as $k => $fd): $isIco = in_array($fd['type'], ['file', 'image'], true); ?>
        <th class="<?= $isIco ? 'c-ico' : '' ?> <?= $fd['type'] === 'checkbox' ? 'c-short' : '' ?> <?= $fd['type'] === 'number' ? 'num' : '' ?>">
          <?php if ($isIco || !empty($fd['nosort']) || !empty($fd['virtual'])): ?><?php if (!$isIco): ?><?= e($fd['list_label'] ?? $fd['label']) ?><?php endif; ?><?php endif; ?>
          <?php if ($isIco): ?><?= e($fd['type'] === 'file' ? 'Arquivo' : ($fd['list_label'] ?? $fd['label'])) ?>
          <?php elseif (empty($fd['nosort']) && empty($fd['virtual'])): ?><a class="th-sort <?= $sort === $k ? 'on' : '' ?>" href="<?= $sortLink($k) ?>"><?= e($fd['list_label'] ?? $fd['label']) ?><?= $sort === $k ? icon($dir === 'ASC' ? 'arrow-up' : 'arrow-down', 'sdir') : icon('sort', 'sdir idle') ?></a><?php endif; ?>
        </th>
      <?php endforeach; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr data-id="<?= (int) $r['id'] ?>">
        <td class="c-menu"><?= $rowMenu($r) ?></td>
        <?php foreach ($cols as $k => $fd): ?>
          <td class="<?= in_array($fd['type'], ['file', 'image'], true) ? 'c-ico' : '' ?> <?= in_array($fd['type'], ['date', 'datetime', 'money', 'hermano'], true) ? 'nowrap' : '' ?> <?= $fd['type'] === 'number' ? 'num' : '' ?> <?= !empty($fd['list_full']) ? 'wide' : '' ?>"><?= field_display($fd, $r[$k] ?? '', $r) ?></td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td class="empty-cell" colspan="<?= count($cols) + 1 ?>"><?= empty_state(get('q') || $fstate ? 'Não há ' . $plural . ' para esta busca ou filtros' : 'Ainda não há ' . $plural) ?></td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
<?php endif; ?>
  <?= list_foot(count($rows), $total, $page, $pages, $per, $total === 1 ? $sing : $plural) ?>
</section>
<?php if ($print): ?><script>addEventListener('load', () => setTimeout(() => print(), 300));</script><?php endif; ?>
