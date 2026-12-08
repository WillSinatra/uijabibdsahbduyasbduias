<div class="login-wrap">
  <form class="card login" method="post">
    <?php $lgLogo = (string) val('SELECT logo FROM logia WHERE id = 1'); if ($lgLogo && preg_match('/\.(jpe?g|png|gif|webp)$/i', $lgLogo)): ?><img class="login-logo" src="<?= e(logo_url($lgLogo)) ?>" alt=""><?php else: ?><div class="logo big">△</div><?php endif; ?>
    <h1><?= e(cfg('app_name')) ?></h1>
    <p class="muted"><?= e(val('SELECT nombre FROM logia WHERE id = 1') ?: 'Gestão de Lojas') ?></p>
    <?php foreach (take_flashes() as [$t, $m]): ?><div class="flash <?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
    <?= csrf_field() ?>
    <?php if (!empty($totp)): ?>
    <p class="small">Abra seu aplicativo de autenticação e digite o código de 6 dígitos. Se você perdeu o telefone, digite um dos seus códigos de recuperação.</p>
    <label><span>Código de verificação</span><input name="codigo" required autofocus autocomplete="one-time-code" maxlength="11" autocapitalize="off" spellcheck="false" placeholder="123456"></label>
    <button class="btn block">Verificar</button>
    <button class="btn ghost block" name="accion" value="cancelar" formnovalidate>Cancelar</button>
    <?php else: ?>
    <?php if (count(logias_conf()) > 1): ?>
    <label><span>Loja</span><select name="logia"><?php foreach (array_keys(logias_conf()) as $lk): ?><option value="<?= e($lk) ?>"<?= $lk === logia_actual() ? ' selected' : '' ?>><?= e(logia_nombre($lk)) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label><span>E-mail</span><input type="email" name="email" required autofocus value="<?= e(post('email')) ?>"></label>
    <label><span>Senha</span><input type="password" name="password" required></label>
    <button class="btn block">Entrar</button>
    <?php endif; ?>
  </form>
</div>
