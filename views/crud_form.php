<?php
// Formulario en secciones. $def['sections'] = [[título, [campos], ícono?]]; si no hay, una sola sección con todos.
// Con 3 o más secciones se muestra un índice lateral «En este formulario».
$sing = def_singular($def);
$sections = $def['sections'] ?? [['Dados do ' . $sing, array_keys($def['fields'])]];
foreach ($sections as $i => $sec) $sections[$i][1] = array_values(array_filter($sec[1], fn($k) => field_in_form($def['fields'][$k], $is_new)));
$draft = !is_post() ? draft_get(draft_key()) : null;
if (!empty($def['fem']) && !isset($def['sections'])) $sections[0][0] = 'Dados da ' . $sing;
$otro = !empty($def['btn_fem'] ?? $def['fem'] ?? 0) ? 'outra' : 'outro';
$bsing = $def['btn_sing'] ?? $sing;
$toc = count($sections) >= 3 && empty($def['no_toc']);
?>
<div class="form-wrap <?= $toc ? 'with-toc' : '' ?>">
<div class="form-main">
<?php if (false && $is_new && empty($def['no_import']) && can($def['perm'] ?? $path, 'editar')): ?>
  <a class="btn ghost import-link" href="<?= e(url("$path/importar")) ?>"><?= icon('upload') ?>Importar de um arquivo</a>
<?php endif; ?>
<?php if ($errors): ?><div class="flash err"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
<form class="form" method="post" enctype="multipart/form-data"<?= !empty($def['lock']) ? ' data-lock' : '' ?><?= !empty($reserva) ? reserva_attrs($reserva) : '' ?> <?= draft_attrs($draft) ?>>
  <?= csrf_field() ?>
  <?php foreach ($sections as $sec): ?>
    <?= form_section($sec[0], form_fields_html($def['fields'], $sec[1], $rec, $is_new), $sec[2] ?? '', $toc ? 's-' . slugify($sec[0]) : '') ?>
  <?php endforeach; ?>
  <div class="form-actions">
    <a class="btn ghost" href="<?= e(url($back)) ?>" data-guard-back>Voltar</a>
    <?php if ($is_new): ?>
      <button class="btn ghost" name="_otro" value="1">Adicionar <?= e($bsing) ?> e criar <?= $otro ?></button>
      <button class="btn">Adicionar <?= e($bsing) ?> e voltar</button>
    <?php else: ?>
      <button class="btn"><?= icon('save') ?>Salvar alterações</button>
    <?php endif; ?>
  </div>
</form>
</div>
<?php if ($toc): ?>
<nav class="toc" aria-label="Neste formulário">
  <div class="toc-title">Neste formulário</div>
  <?php foreach ($sections as $sec): ?><a href="#s-<?= e(slugify($sec[0])) ?>"><?= e($sec[0]) ?></a><?php endforeach; ?>
</nav>
<?php endif; ?>
</div>
