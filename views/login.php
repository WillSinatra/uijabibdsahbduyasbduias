<div class="login-theme seg" role="radiogroup" aria-label="Tema">
  <button type="button" data-theme-set="light" title="Claro" aria-label="Claro"><?= icon('sun') ?></button><button type="button" data-theme-set="dark" title="Escuro" aria-label="Escuro"><?= icon('moon') ?></button><button type="button" data-theme-set="system" title="Conforme o sistema" aria-label="Conforme o sistema"><?= icon('monitor') ?></button>
</div>
<div class="login-wrap">
  <form class="card login" method="post">
    <div class="login-brand">
      <?php $lgLogo = (string) val('SELECT logo FROM logia WHERE id = 1'); if ($lgLogo && preg_match('/\.(jpe?g|png|gif|webp)$/i', $lgLogo)): ?><img class="login-logo" src="<?= e(logo_url($lgLogo)) ?>" alt=""><?php else: ?><img class="login-logo" src="<?= e(asset('favicon.svg')) ?>" alt=""><?php endif; ?>
      <div><strong><?= e(cfg('app_name')) ?></strong><span><?= e(val('SELECT nombre FROM logia WHERE id = 1') ?: 'Gestão de Lojas') ?></span></div>
    </div>
    <?php if (!empty($totp)): ?>
    <h1>Verificação em duas etapas</h1>
    <p class="login-sub">Falta só um passo para entrar.</p>
    <?php else: ?>
    <h1>Entrar</h1>
    <p class="login-sub">Acesse com seu e-mail e sua senha.</p>
    <?php endif; ?>
    <?php foreach (take_flashes() as [$t, $m]): ?><div class="flash <?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
    <?= csrf_field() ?>
    <?php if (!empty($totp)): ?>
    <p class="small muted">Abra seu aplicativo de autenticação e digite o código de 6 dígitos. Se você perdeu o telefone, digite um dos seus códigos de recuperação.</p>
    <label><span>Código de verificação <b class="req">*</b></span><input name="codigo" required autofocus autocomplete="one-time-code" maxlength="11" autocapitalize="off" spellcheck="false" placeholder="123456"></label>
    <button class="btn block">Verificar</button>
    <button class="btn ghost block" name="accion" value="cancelar" formnovalidate>Cancelar</button>
    <?php else: ?>
    <?php if (count(logias_conf()) > 1): ?>
    <label><span>Loja</span><select name="logia"><?php foreach (array_keys(logias_conf()) as $lk): ?><option value="<?= e($lk) ?>"<?= $lk === logia_actual() ? ' selected' : '' ?>><?= e(logia_nombre($lk)) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label><span>E-mail <b class="req">*</b></span><input type="email" name="email" required autofocus autocomplete="username" value="<?= e(post('email')) ?>"></label>
    <label><span>Senha <b class="req">*</b></span><div class="pw-wrap"><input type="password" name="password" required autocomplete="current-password"><button type="button" class="pw-eye" data-eye title="Mostrar ou ocultar" aria-label="Mostrar ou ocultar senha"><?= icon('eye') ?></button></div></label>
    <button class="btn block">Entrar</button>
    <p class="login-foot">Esqueceu a senha? Peça ao Secretário ou ao administrador da Loja que a redefina.</p>
    <?php endif; ?>
  </form>
</div>
