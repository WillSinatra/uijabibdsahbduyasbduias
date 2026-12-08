<?php
// Uso: php tests/auditoria_secretos.php [URL]   (por defecto http://localhost:8000; también ACACIA_URL)
// SÓLO sobre una instalación de demostración (php bin/install.php): usa admin@acacia.local y aprendiz@ejemplo.com, y al final deja todo como estaba.
// Prueba de la lista negra de la Auditoría: hace cambios reales (por HTTP) sobre campos secretos y busca cada valor en la tabla auditoria.
if (PHP_SAPI !== 'cli') exit;
chdir(__DIR__ . '/..');
require 'src/core.php'; require 'src/auth.php';
$B = rtrim($argv[1] ?? (getenv('ACACIA_URL') ?: 'http://localhost:8000'), '/'); $SP = sys_get_temp_dir();
$desde = (int) val('SELECT COALESCE(MAX(id), 0) FROM auditoria');
function http($m, $u, $jar, $data = null) {
    global $B; $c = curl_init($B . $u);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_USERAGENT => 'prueba-auditoria']);
    if ($m === 'POST') { curl_setopt($c, CURLOPT_POST, 1); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($data)); }
    $r = curl_exec($c); return $r;
}
function tok($html) { preg_match('/name="_csrf" value="([^"]+)"/', $html, $m); return $m[1] ?? ''; }
function login($email, $pw, $jar) { @unlink($jar); $t = tok(http('GET', '/login', $jar)); return http('POST', '/login', $jar, ['_csrf' => $t, 'email' => $email, 'password' => $pw]); }
$sent = [];
// 1) Cambio de clave en el perfil
$jar = "$SP/aud.jar"; login('aprendiz@ejemplo.com', 'demo1234', $jar);
$nueva = 'Centinela#Clave2026';
$h = http('GET', '/perfil?tab=clave', $jar);
http('POST', '/perfil', $jar, ['_csrf' => tok($h), 'accion' => 'clave', 'actual' => 'demo1234', 'nueva' => $nueva, 'repetir' => $nueva]);
$sent['senha nova (perfil)'] = $nueva; $sent['senha atual (perfil)'] = 'demo1234';
echo 'Senha alterada: ', password_verify($nueva, (string) val("SELECT pass_hash FROM usuarios WHERE email='aprendiz@ejemplo.com'")) ? 'sim' : 'NÃO', "\n";
// 2) Activar 2FA (secreto TOTP) y regenerar códigos de recuperación
$h = http('GET', '/perfil?tab=2fa', $jar);
$h = http('POST', '/perfil', $jar, ['_csrf' => tok($h), 'accion' => '2fa', 'actual' => $nueva]);
preg_match('/id="totp-sec" readonly value="([^"]+)"/', $h, $m); $sec = str_replace(' ', '', $m[1] ?? '');
$h = http('POST', '/perfil', $jar, ['_csrf' => tok($h), 'accion' => '2fa', 'paso' => 'confirmar', 'codigo' => totp_code($sec, intdiv(time(), 30))]);
preg_match_all('#<code>([a-z2-9]{4}-[a-z2-9]{4})</code>#', $h, $mm); $codigos = array_values(array_unique($mm[1]));
echo '2FA ativada: ', val("SELECT totp_activo FROM usuarios WHERE email='aprendiz@ejemplo.com'") ? 'sim' : 'NÃO', ' · códigos vistos na tela: ', count($codigos), "\n";
$sent['segredo TOTP'] = $sec; foreach ($codigos as $i => $c) $sent["código de recuperação $i"] = $c;
$h = http('POST', '/perfil', $jar, ['_csrf' => tok($h), 'accion' => '2fa_recovery', 'actual' => $nueva]);
preg_match_all('#<code>([a-z2-9]{4}-[a-z2-9]{4})</code>#', $h, $mm); foreach (array_unique($mm[1]) as $i => $c) $sent["código regenerado $i"] = $c;
// 3) Código de vinculación de Telegram
$h = http('POST', '/perfil', $jar, ['_csrf' => tok(http('GET', '/perfil?tab=telegram', $jar)), 'accion' => 'telegram']);
if ($tc = val("SELECT telegram_codigo FROM usuarios WHERE email='aprendiz@ejemplo.com'")) $sent['código de Telegram'] = $tc;
// 4) Cambio de correo (token de verificación)
http('POST', '/perfil', $jar, ['_csrf' => tok(http('GET', '/perfil?tab=correo', $jar)), 'accion' => 'correo_solicitar', 'email' => 'aprendiz.nuevo@ejemplo.com', 'actual' => $nueva]);
if ($et = val("SELECT email_token FROM usuarios WHERE email='aprendiz@ejemplo.com'")) $sent['hash do token de e-mail'] = $et;
if (preg_match('/token=([a-f0-9]{64})/', (string) val("SELECT cuerpo FROM correos WHERE destino='aprendiz.nuevo@ejemplo.com' ORDER BY id DESC LIMIT 1"), $m)) $sent['token de e-mail (link)'] = $m[1];
// 5) Alta de usuario con clave inicial (admin) y reseteo de clave
$ja = "$SP/aud_a.jar"; login('admin@acacia.local', 'admin1234', $ja);
$ini = 'Inicial#Centinela99';
$h = http('GET', '/sistema/usuarios/nuevo', $ja);
http('POST', '/sistema/usuarios/nuevo', $ja, ['_csrf' => tok($h), 'email' => 'centinela@ejemplo.com', 'rol' => 'usuario', 'activo' => 1, 'clave' => $ini]);
$sent['senha inicial (inclusão)'] = $ini;
$nid = (int) val("SELECT id FROM usuarios WHERE email='centinela@ejemplo.com'");
$h = http('POST', "/sistema/usuarios/$nid/reset-password", $ja, ['_csrf' => tok(http('GET', '/sistema/usuarios', $ja))]);
if (preg_match('/[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}/', $h, $m)) $sent['senha temporária (redefinição)'] = $m[0];
// 6) Llamadas directas con cada clave de la lista negra (en el detalle JSON, en «antes» y anidadas)
foreach (AUDIT_SECRETOS as $k) {
    $v = 'SECRETO_' . strtoupper($k) . '_' . bin2hex(random_bytes(4));
    audit('editar', 'prueba', 1, json_encode(['campo_normal' => 'visible', $k => $v, 'anidado' => [$k => $v . '_n']]), [$k => $v . '_antes', 'campo_normal' => 'visible']);
    $sent["audit() com «{$k}»"] = $v;
}
// Hashes y secretos guardados en la base (no deben aparecer en ningún evento)
foreach (rows('SELECT email, pass_hash, totp_secret, totp_recuperacion FROM usuarios') as $u) {
    $sent["hash de senha de {$u['email']}"] = $u['pass_hash'];
    if ($u['totp_secret']) $sent["segredo TOTP salvo de {$u['email']}"] = $u['totp_secret'];
    foreach (json_decode((string) $u['totp_recuperacion'], true) ?: [] as $i => $hc) $sent["hash de código de recuperação $i de {$u['email']}"] = is_array($hc) ? json_encode($hc) : $hc;
}
// Búsqueda
$ev = rows('SELECT id, accion, entidad, detalle, antes, user_agent FROM auditoria WHERE id > ?', [$desde]);
echo 'Eventos novos na Auditoria: ', count($ev), ' · valores buscados: ', count($sent), "\n";
$fallas = 0;
foreach ($sent as $que => $v) {
    if ($v === '' || $v === null) continue;
    foreach (rows('SELECT id, accion, entidad FROM auditoria WHERE detalle LIKE ? OR antes LIKE ? OR user_agent LIKE ?', ["%$v%", "%$v%", "%$v%"]) as $r) { $fallas++; echo "  APARECE «{$que}» no evento #{$r['id']} ({$r['accion']} {$r['entidad']})\n"; }
}
$vis = (int) val("SELECT COUNT(*) FROM auditoria WHERE id > ? AND entidad = 'prueba' AND detalle LIKE '%visible%' AND antes LIKE '%(alterado)%'", [$desde]);
echo "Eventos de teste que conservam o campo normal e marcam «(alterado)»: $vis de " . count(AUDIT_SECRETOS) . "\n";
echo $fallas ? "RESULTADO: $fallas ocorrências\n" : "RESULTADO: nenhum segredo aparece na Auditoria\n";
foreach (rows("SELECT accion, entidad, detalle FROM auditoria WHERE id > ? AND entidad <> 'prueba' ORDER BY id", [$desde]) as $r) echo "  · {$r['accion']} {$r['entidad']}: ", mb_strimwidth((string) $r['detalle'], 0, 110, '…'), "\n";
// Deja la cuenta de prueba como estaba
q('UPDATE usuarios SET pass_hash = ?, totp_activo = 0, totp_secret = NULL, totp_recuperacion = NULL, email_nuevo = NULL, email_token = NULL, email_token_vence = NULL, telegram_codigo = NULL WHERE email = ?', [password_hash('demo1234', PASSWORD_DEFAULT), 'aprendiz@ejemplo.com']);
q('DELETE FROM usuarios WHERE email = ?', ['centinela@ejemplo.com']);
q('DELETE FROM auditoria WHERE entidad = ? AND id > ?', ['prueba', $desde]);
@unlink("$SP/aud.jar"); @unlink("$SP/aud_a.jar");
exit($fallas ? 1 : 0);
