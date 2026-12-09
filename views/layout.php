<?php
$u = user();
$logiaNombre = val('SELECT nombre FROM logia WHERE id = 1') ?: 'Minha Loja';
$logiaNum = val('SELECT numero FROM logia WHERE id = 1');
$logiaLogo = val('SELECT logo FROM logia WHERE id = 1');
$current = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
$current = BASE_URL ? trim(substr('/' . $current, strlen(BASE_URL)), '/') : $current;
// El número de la campana cuenta las notificaciones que todavía no viste (se apaga al abrirla); las no leídas siguen resaltadas.
$noLeidas = $u ? notif_cuentas($u['id'])['no_vistas'] : 0;
$msgs = $u ? mensajes_no_leidos((int) $u['id']) : 0;
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ? "$title · " : '') . e(cfg('app_name')) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<script nonce="<?= e(csp_nonce()) ?>">(() => { const t = localStorage.getItem('theme') || 'system'; const l = t === 'light' || (t === 'system' && matchMedia('(prefers-color-scheme: light)').matches); document.documentElement.dataset.theme = l ? 'light' : 'dark'; })();</script>
</head>
<body class="<?= $bare ? 'bare' : '' ?>">
<?php if ($bare): ?>
<?= $content ?>
<?php else: ?>
<?php
$secIcons = ['Loja' => 'logia', 'Irmãos' => 'users', 'Sessões' => 'calendar', 'Biblioteca' => 'book', 'Tesouraria' => 'wallet',
    'Hospitalaria' => 'heart', 'Secretaria' => 'folder', 'Sistema' => 'settings'];
$isHome = $current === 'dashboard' || $current === '';
$navA = fn($path, $label, $ico, $extra = '') => '<a class="nav-link ' . ($current === $path || str_starts_with($current, "$path/") ? 'active' : '') . '" href="' . e(url($path)) . '">'
    . icon($ico) . e($label) . $extra . '</a>';
$crumbSec = '';
$trail = $crumb_trail ?? (!empty($crumb_parent[1]) ? [$crumb_parent] : []);
foreach (menu() as [$sec, $items]) foreach ($items as $it) if ($current === $it[0] || str_starts_with($current, $it[0] . '/') || (!empty($trail[0][0]) && ($trail[0][0] === $it[0] || str_starts_with($trail[0][0], $it[0] . '/')))) $crumbSec = $sec;
// Páginas internas (ej. una elección) marcan en el menú la sección de su ruta de migas.
$navCur = $current;
$inMenu = false; foreach (menu() as [, $items]) foreach ($items as $it) if ($current === $it[0] || str_starts_with($current, $it[0] . '/')) $inMenu = true;
if (!$inMenu && !empty($trail[0][0])) $navCur = $trail[0][0];
$nombreU =$u['apellido'] ? nombre_h($u) : $u['email'];
$ini = $u['apellido'] ? mb_strtoupper(mb_substr($u['apellido'], 0, 1) . mb_substr($u['nombres'] ?? '', 0, 1)) : mb_strtoupper(mb_substr($u['email'], 0, 1));
?>
<script nonce="<?= e(csp_nonce()) ?>">if (localStorage.getItem('sb-collapsed') === '1' && innerWidth > 980) document.body.classList.add('sb-collapsed');</script>
<a class="skip" href="#main">Ir para o conteúdo</a>
<aside class="sidebar" id="sidebar" aria-label="Navegação principal">
  <div class="brand">
    <?php if ($logiaLogo): ?><img class="logo img" src="<?= e(logo_url($logiaLogo)) ?>" alt=""><?php else: ?><div class="logo">△</div><?php endif; ?>
    <div><strong><?= e(cfg('app_name')) ?></strong><small><?= e($logiaNombre) ?><?= $logiaNum ? ' N° ' . e($logiaNum) : '' ?></small></div>
  </div>
  <nav>
    <a class="nav-link <?= $isHome ? 'active' : '' ?>" href="<?= e(url('dashboard')) ?>"><?= icon('home') ?>Início</a>
    <?php foreach (menu() as [$sec, $items]):
        $vis = array_filter($items, fn($i) => empty($i[3]) && can($i[0]));
        if (!$vis) continue;
        $open = (bool) array_filter($vis, fn($i) => $navCur === $i[0] || str_starts_with($navCur, $i[0] . '/')); ?>
      <details class="nav-group <?= $open ? 'has-active' : '' ?>" <?= $open ? 'open' : '' ?>>
        <summary><?= icon($secIcons[$sec] ?? 'folder') ?><?= e($sec) ?><?= icon('chevron', 'chev') ?></summary>
        <div class="nav-sub">
        <?php foreach ($vis as [$path, $label]): ?>
          <a class="nav-link <?= $navCur === $path || str_starts_with($navCur, "$path/") ? 'active' : '' ?>" href="<?= e(url($path)) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        </div>
      </details>
    <?php endforeach; ?>
    <div class="nav-label">Conta</div>
    <?= $navA('mis-aplomos', 'Minhas sindicâncias', 'receipt') ?>
    <?= $navA('perfil', 'Meu perfil', 'user') ?>
    <?= $navA('mensajeria', 'Mensagens', 'mail', $msgs ? '<b class="pill">' . $msgs . '</b>' : '') ?>
    <?= $navA('cambiar-clave', 'Alterar senha', 'key') ?>
    <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="nav-link as-link logout"><?= icon('logout') ?>Sair</button></form>
  </nav>
</aside>
<div class="main-wrap">
  <header class="topbar">
    <button class="icon-btn sb-toggle" type="button" aria-label="Mostrar ou ocultar menu"><?= icon('sidebar') ?></button>
    <h1 class="crumbs"><span class="root"><?= e($logiaNombre) ?><?= $logiaNum ? ' N° ' . e($logiaNum) : '' ?></span><span class="sep">/</span><?php if ($crumbSec): ?><span class="root"><?= e($crumbSec) ?></span><span class="sep">/</span><?php endif; ?><?php foreach ($trail as [$tp, $tl]): ?><a class="root" href="<?= e(url($tp)) ?>"><?= e($tl) ?></a><span class="sep">/</span><?php endforeach; ?><strong><?= e($title) ?></strong></h1>
    <div class="top-right">
    <?= function_exists('logia_selector_html') ? logia_selector_html() : '' ?>
<?php
// Mensajería: últimas conversaciones (app.js las vuelve a pedir a /mensajeria/recientes al abrir el panel)
$b = '';
foreach (array_slice(conversaciones_de((int) $u['id']), 0, 6) as $c) $b .= '<a class="tpop-item' . ($c['n'] ? ' unread' : '') . '" href="' . e(url($c['url'])) . '"><strong>' . e($c['nombre']) . ($c['n'] ? ' <b class="pill">' . $c['n'] . '</b>' : '') . '</strong><span>' . e(mb_strimwidth((string) $c['texto'], 0, 70, '…')) . '</span><small>' . e(hace($c['fecha'])) . '</small></a>';
echo str_replace('<details class="dd right tpop" id="pop-msg">', '<details class="dd right tpop" id="pop-msg" data-recientes="' . e(url('mensajeria/recientes')) . '">', top_pop('pop-msg', 'Mensagens', icon('chat') . ($msgs ? '<b class="pill">' . $msgs . '</b>' : ''), $b ?: '<p class="tpop-empty">Não há conversas.</p>',
    '<a class="btn ghost" href="' . e(url('mensajeria')) . '">Ver mensagens</a><button type="button" class="btn" data-open="dlg-conv">' . icon('plus') . 'Nova mensagem</button>'));

// Mesa de ayuda: tickets con respuestas sin leer (se actualiza al abrir el panel: GET /mesa-de-ayuda/actividad/navbar)
$b = ''; $act = ayuda_actividad((int) $u['id'], is_admin());
foreach ($act['items'] as $t) $b .= '<a class="tpop-item' . ($t['sin_leer'] ? ' unread' : '') . '" href="' . e($t['url']) . '"><strong>' . e($t['asunto']) . '</strong><span>' . e($t['referencia']) . ' · ' . e($t['evento']) . '</span><small>' . e($t['fecha'] ? hace($t['fecha']) : '') . '</small></a>';
$tkAb = $act['sin_leer'];
$ayudaQs = $current !== '' && !str_starts_with($current, 'mesa-de-ayuda') ? '?' . http_build_query(['origen' => $current . (!empty($_GET) ? '?' . http_build_query(array_diff_key($_GET, ['_csrf' => 1])) : ''), 'pantalla' => (string) $title]) : '';
echo str_replace('<details class="dd right tpop" id="pop-ayuda">', '<details class="dd right tpop" id="pop-ayuda" data-actividad="' . e(url('mesa-de-ayuda/actividad/navbar')) . '">', top_pop('pop-ayuda', 'Central de ajuda', icon('help') . ($tkAb ? '<b class="pill">' . $tkAb . '</b>' : ''), $b ?: '<p class="tpop-empty">Não há novidades.</p>',
    '<a class="btn ghost" href="' . e(url('mesa-de-ayuda')) . '">Ver central de ajuda</a><a class="btn" href="' . e(url('mesa-de-ayuda/nuevo') . $ayudaQs) . '" title="O ticket inclui a tela em que você está">' . icon('plus') . ($ayudaQs ? 'Ajuda com esta tela' : 'Novo ticket') . '</a>'));

// Águila Bicéfala: junto a la ayuda (src/aguila.php)
echo function_exists('aguila_boton_html') ? aguila_boton_html() : '';

// Notificaciones
$b = '';
foreach (rows('SELECT * FROM notificaciones WHERE (usuario_id = ? OR usuario_id IS NULL) AND COALESCE(oculta, 0) = 0 ORDER BY id DESC LIMIT 15', [$u['id']]) as $n) {
    $b .= '<div class="tpop-item notif' . ($n['leida'] ? '' : ' unread') . '"><a href="' . e(url('sistema/notificaciones?abrir=' . $n['id'])) . '"><strong>' . e($n['titulo']) . '</strong>'
        . ($n['texto'] !== '' && $n['texto'] !== null ? '<span>' . e(mb_strimwidth((string) $n['texto'], 0, 90, '…')) . '</span>' : '')
        . '<small>' . e(hace($n['fecha'])) . '</small><small>' . e(fdatetime($n['fecha'])) . '</small></a>'
        . ($n['usuario_id'] ? '<button type="button" class="icon-btn sm" data-notif-x="' . (int) $n['id'] . '" title="Remover" aria-label="Remover">' . icon('x') . '</button>' : '') . '</div>';
}
echo str_replace('<details class="dd right tpop" id="pop-notif">', '<details class="dd right tpop" id="pop-notif" data-contador="' . e(url('notificaciones/contador')) . '" data-visto="' . e(url('notificaciones/visto')) . '" data-descartar="' . e(url('notificaciones/descartar/')) . '" data-csrf="' . e($_SESSION['csrf'] ?? '') . '">',
    top_pop('pop-notif', 'Notificações', icon('bell') . ($noLeidas ? '<b class="pill">' . $noLeidas . '</b>' : ''), $b ?: '<p class="tpop-empty">Não há notificações.</p>',
    '<a class="btn ghost" href="' . e(url('sistema/notificaciones')) . '">Ver notificações</a>'));

// Perfil
$foto = $u['hermano_id'] ? val('SELECT foto FROM hermanos WHERE id = ?', [$u['hermano_id']]) : null;
$cargosU = $u['hermano_id'] ? array_column(rows("SELECT c.nombre FROM cargo_asignaciones a JOIN cargos c ON c.id = a.cargo_id WHERE a.hermano_id = ? AND (a.desde IS NULL OR a.desde = '' OR a.desde <= ?) AND (a.hasta IS NULL OR a.hasta = '' OR a.hasta >= ?) ORDER BY c.orden", [$u['hermano_id'], today(), today()]), 'nombre') : [];
$rolU = implode(' · ', array_filter([$u['apellido'] ? grado($u['grado'] ?? 1) : '', implode(', ', $cargosU), is_admin() ? 'Administrador' : '']));
?>
      <button type="button" class="icon-btn theme-toggle" data-theme-toggle title="Alterar tema" aria-label="Alternar entre tema claro e escuro"><?= icon('moon', 'i-moon') ?><?= icon('sun', 'i-sun') ?></button>
      <details class="dd right tpop" id="pop-user">
        <summary class="avatar-btn" title="<?= e($nombreU) ?>" aria-label="Menu do usuário"><?php if ($foto): ?><img src="<?= e(avatar_url($u['hermano_id'], $foto)) ?>" alt=""><?php else: ?><?= e($ini) ?><?php endif; ?></summary>
        <div class="tpop-panel user-panel">
          <div class="user-head"><strong><?= e($u['apellido'] ? $u['apellido'] . ', ' . $u['nombres'] : $u['email']) ?></strong><?php if ($rolU): ?><small><?= e($rolU) ?></small><?php endif; ?><small><?= e($logiaNombre) ?><?= $logiaNum ? ' N° ' . e($logiaNum) : '' ?></small></div>
          <div class="user-links">
            <a href="<?= e(url('perfil')) ?>"><?= icon('user') ?>Meu perfil</a>
            <a href="<?= e(url('mis-aplomos')) ?>"><?= icon('clipboard') ?>Minhas sindicâncias</a>
            <a href="<?= e(url('cambiar-clave')) ?>"><?= icon('key') ?>Alterar senha</a>
          </div>
          <div class="user-theme"><span>Tema</span><div class="seg" role="radiogroup" aria-label="Tema">
            <button type="button" data-theme-set="light" title="Claro" aria-label="Claro"><?= icon('sun') ?></button><button type="button" data-theme-set="dark" title="Escuro" aria-label="Escuro"><?= icon('moon') ?></button><button type="button" data-theme-set="system" title="Conforme o sistema" aria-label="Conforme o sistema"><?= icon('monitor') ?></button>
          </div></div>
          <form method="post" action="<?= e(url('logout')) ?>" class="user-out"><?= csrf_field() ?><button><?= icon('logout') ?>Sair</button></form>
        </div>
      </details>
    </div>
  </header>
  <main id="main">
    <?php foreach (take_flashes() as [$t, $m]): ?><div class="flash <?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
<?php
$convOpts = [];
foreach (rows('SELECT u.id, u.email, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.activo = 1 AND u.id <> ? ORDER BY h.apellido, h.nombres, u.email', [$u['id']]) as $r) $convOpts[$r['id']] = $r['apellido'] ? $r['apellido'] . ', ' . $r['nombres'] : $r['email'];
?>
  <dialog class="dlg dlg-sm dlg-conv" id="dlg-conv">
    <form method="get" action="<?= e(url('mensajeria/nuevo')) ?>">
      <input type="hidden" name="tipo" value="privada">
      <div class="dlg-title"><h3>Nova conversa</h3><button type="button" class="icon-btn sm" data-cerrar-dialog aria-label="Fechar"><?= icon('x') ?></button></div>
      <label class="dlg-field"><span>Selecionar Irmão <b class="req">*</b></span>
        <select name="para" id="conv-para" data-combo data-ph="Buscar Irmão pelo nome…" data-none="Não encontramos Irmãos com esse nome."><option value=""></option><?php foreach ($convOpts as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
      </label>
      <small class="muted">Digite para buscar pelo nome ou sobrenome. Vários Irmãos? <a class="ul" href="<?= e(url('mensajeria/nuevo?tipo=grupo')) ?>">Crie um grupo</a><?php if (puede_difundir()): ?> ou <a class="ul" href="<?= e(url('mensajeria/nuevo?tipo=broadcast')) ?>">envie uma difusão</a><?php endif; ?>.</small>
      <div class="dlg-actions"><button type="button" class="btn ghost" data-cerrar-dialog>Cancelar</button><button class="btn" data-conv-go disabled>Iniciar conversa</button></div>
    </form>
  </dialog>
  <?= function_exists('aguila_panel_html') ? aguila_panel_html() : '' ?>
</div>
<?php endif; ?>
<?php if ($u && str_contains((string) $content, 'name="provincia"')): // combos de domicilio (provincia → partido → localidad) ?><script type="application/json" id="geo-prov" data-base="<?= e(url('catalogos/geografia/provincias/')) ?>"><?= json_encode(geo_provincias_mapa(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
