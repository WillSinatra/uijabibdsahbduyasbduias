<?php
// Autenticación y permisos por grado y por cargo.

// Menú principal: [sección, [[ruta, título, ícono], ...]]
function menu() {
    return [
        ['Loja', [
            ['logia/informacion', 'Informações', 'ℹ'], ['hermanos/cuadro-logico', 'Quadro de Obreiros', '☰'],
            ['hermanos/elecciones', 'Eleições', '☑'], ['logia/hechos-relevantes', 'Fatos Relevantes', '★'],
            ['logia/calendario', 'Calendário', '▦'], ['logia/galeria', 'Galeria', '▣'],
            ['logia/balance-anual', 'Balanço Anual', '∑'], ['logia/resoluciones', 'Resoluções', '§'],
            // PDF oficial del Balance con las firmas del Venerable Maestro y del Secretario: se descarga desde Balance Anual.
            ['logia/balance-oficial', 'Balanço oficial com assinaturas', '∑', 'oculto'],
        ]],
        ['Irmãos', [
            ['hermanos/incorporaciones', 'Incorporações', '↑'],
            ['hermanos/actividad', 'Atividade', '↻'], ['hermanos/cargos', 'Cargos', '◆'],
            ['hermanos/miembros-especiales', 'Membros Especiais', '✦'], ['hermanos/delegados', 'Delegados', '⇄'],
            ['hermanos/hoja-de-vida', 'Histórico Maçônico', '▤'],
            // Oculto en la barra lateral (se llega desde Cuadro Lógico); conserva su permiso.
            ['hermanos/padron', 'Cadastro', '✎', 'oculto'],
            // Documentos adjuntos de cada Hermano (DNI, certificados, diplomas): se llega desde la ficha del Hermano.
            ['hermanos/documentacion', 'Documentação de Irmãos', '▧', 'oculto'],
            // Firma digitalizada de cada Hermano: además del propio Hermano, la ven y la cambian quienes tienen este permiso.
            ['hermanos/firma', 'Assinaturas de Irmãos', '✎', 'oculto'],
        ]],
        ['Sessões', [
            ['tenidas/convocatorias', 'Convocações', '✉'], ['tenidas/realizadas', 'Sessões Realizadas', '✔'],
            ['tenidas/resumen', 'Resumo de Sessões', '%'],
        ]],
        ['Biblioteca', [
            ['biblioteca/documentos', 'Documentos', '▭'], ['biblioteca/planchas', 'Pranchas', '✍'],
            ['biblioteca/videos', 'Vídeos', '▶'],
        ]],
        ['Tesouraria', [
            ['tesoreria/tesoro', 'Tesouro', '$'], ['tesoreria/inventario', 'Inventário', '▥'],
            ['tesoreria/administracion', 'Mensalidades e pagamentos', '⚖'], ['tesoreria/catalogos', 'Administração', '⚙'],
        ]],
        ['Hospitalaria', [
            ['hospitalia/beneficencia', 'Tronco de Beneficência', '♥'], ['hospitalia/acciones-filantropicas', 'Ações Filantrópicas', '✚'],
        ]],
        ['Secretaria', [
            ['secretaria/admisiones', 'Admissões', '＋'], ['secretaria/afiliaciones', 'Filiações', '⇲'],
            ['secretaria/administracion', 'Administração', '⚙'], ['secretaria/correspondencia', 'Correspondência', '✉'],
            // Oculto en la barra lateral (se usa desde Mensajería → Nueva difusión); conserva su permiso.
            ['mensajeria/difusion', 'Mensagens de difusão', '✉', 'oculto'],
        ]],
        ['Sistema', [
            ['sistema/auditoria', 'Auditoria', '⌕'], ['sistema/notificaciones', 'Notificações', '♪'],
            ['sistema/correos', 'Envios', '✉'], ['sistema/avisos-correo', 'Modelos de e-mail', '✎'], ['sistema/registros', 'Registro técnico', '⚠'],
            ['sistema/configuracion', 'Configuração', '⚙'], ['mesa-de-ayuda', 'Central de ajuda', '?'], ['guia-de-uso', 'Guia de uso', '☷'],
            ['sistema/usuarios', 'Usuários', '☺'], ['sistema/permisos-grado', 'Permissões por grau', '⛨'], ['sistema/permisos-cargo', 'Permissões por cargo', '⛨'],
            ['sistema/aguila-reportes', 'Águia Bicéfala', '✠'],
            ['sistema/changelog', 'Novidades', '✧'], ['sistema/acerca-de', 'Sobre', 'ⓘ'],
            // El asistente (botón de la barra superior): quien tenga este permiso lo puede usar; cada consulta exige además el permiso de su pantalla.
            ['sistema/aguila', 'Águia Bicéfala (usar o assistente)', '✠', 'oculto'],
        ]],
    ];
}
function all_modules() { $m = []; foreach (menu() as [, $items]) foreach ($items as $i) $m[$i[0]] = $i[1]; return $m; }

// Rutas personales accesibles por cualquier usuario logueado
const PUBLIC_MODULES = ['dashboard', 'perfil', 'mis-aplomos', 'mensajeria', 'cambiar-clave', 'mesa-de-ayuda', 'guia-de-uso', 'sistema/changelog', 'sistema/acerca-de', 'sistema/notificaciones'];

function user() {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $u = row('SELECT u.*, h.apellido, h.nombres, h.grado, h.estado AS h_estado FROM usuarios u
                  LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ? AND u.activo = 1', [$_SESSION['uid']]);
    }
    return $u;
}
function is_admin() { return (user()['rol'] ?? '') === 'admin'; }
function user_grado() { return (int) (user()['grado'] ?? 0) ?: (is_admin() ? 3 : 1); }

function cargos_vigentes($hid) {
    if (!$hid) return [];
    return array_column(rows('SELECT cargo_id FROM cargo_asignaciones WHERE hermano_id = ? AND (desde IS NULL OR desde = \'\' OR desde <= ?) AND (hasta IS NULL OR hasta = \'\' OR hasta >= ?)',
        [$hid, today(), today()]), 'cargo_id');
}

function can($modulo, $accion = 'ver') {
    $u = user(); if (!$u) return false;
    if (is_admin()) return true;
    if ($accion === 'ver' && in_array($modulo, PUBLIC_MODULES, true)) return true;
    // El Tesoro tiene siete permisos propios (TES_PERMISOS): «ver» la sección es ver todo o lo propio; «editar», agregar, editar o borrar.
    if ($modulo === 'tesoreria/tesoro') return $accion === 'editar' ? can('tesoreria/agregar') || can('tesoreria/editar') || can('tesoreria/borrar') : can('tesoreria/ver_todo') || can('tesoreria/ver_propio');
    static $cache = [];
    $key = "$modulo|$accion";
    if (isset($cache[$key])) return $cache[$key];
    $col = $accion === 'editar' ? 'editar' : 'ver';
    $ok = (bool) val("SELECT COUNT(*) FROM permisos WHERE modulo = ? AND tipo = 'grado' AND ref_id = ? AND ($col = 1 OR editar = 1)", [$modulo, user_grado()]);
    if (!$ok && ($cargos = cargos_vigentes($u['hermano_id']))) {
        $in = implode(',', array_map('intval', $cargos));
        $ok = (bool) val("SELECT COUNT(*) FROM permisos WHERE modulo = ? AND tipo = 'cargo' AND ref_id IN ($in) AND ($col = 1 OR editar = 1)", [$modulo]);
    }
    return $cache[$key] = $ok;
}
function require_perm($modulo, $accion = 'ver') {
    if (!can($modulo, $accion)) { http_response_code(403); render('error', ['title' => 'Sem permissão', 'msg' => 'Você não tem permissão para acessar esta seção.']); exit; }
}
function require_login() { if (!user()) redirect('login'); }

/* ---------- Freno contra ataques de fuerza bruta en el ingreso ---------- */
// IP real del visitante. Detrás de un proxy (Render), REMOTE_ADDR es el proxy: se toma la última dirección pública de
// X-Forwarded-For, la que agregó el proxy de confianza (las anteriores las puede inventar el visitante).
function cliente_ip() {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $publica = fn($x) => (bool) filter_var($x, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if (!$publica($ip) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (array_reverse(array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']))) as $x) if ($publica($x)) return $x;
    }
    return $ip;
}
// Límites: 5 fallos por correo y dirección en 15 minutos, 30 por dirección en 15 minutos, 50 por correo en una hora.
const LOGIN_LIMITES = [['ei', 900, 5], ['ip', 900, 30], ['e', 3600, 50]];
function login_intentos_tabla() {
    static $ok = false;
    if (!$ok) { q('CREATE TABLE IF NOT EXISTS login_intentos (clave VARCHAR(64) NOT NULL, t INTEGER NOT NULL)'); $ok = true; }
}
function login_claves($email) {
    $e = mb_strtolower(trim((string) $email)); $ip = cliente_ip();
    // Se guarda un resumen (hash): la tabla no conserva correos ni direcciones.
    return ['ei' => hash('sha256', "ei|$e|$ip"), 'ip' => hash('sha256', "ip|$ip"), 'e' => hash('sha256', "e|$e")];
}
// Segundos que faltan para poder intentar de nuevo (0 = puede intentar).
function login_bloqueado($email) {
    login_intentos_tabla(); $k = login_claves($email); $t = time(); $espera = 0;
    foreach (LOGIN_LIMITES as [$tipo, $ventana, $max]) {
        $ts = array_map('intval', array_column(rows('SELECT t FROM login_intentos WHERE clave = ? AND t > ? ORDER BY t DESC LIMIT ' . (int) $max, [$k[$tipo], $t - $ventana]), 't'));
        if (count($ts) >= $max) $espera = max($espera, min($ts) + $ventana - $t);
    }
    return max(0, $espera);
}
function login_fallo($email) {
    login_intentos_tabla(); $t = time();
    foreach (login_claves($email) as $c) q('INSERT INTO login_intentos (clave, t) VALUES (?, ?)', [$c, $t]);
    if (random_int(1, 20) === 1) q('DELETE FROM login_intentos WHERE t < ?', [$t - 3600]);
    usleep(random_int(300000, 700000)); // cada fallo demora: frena los intentos en serie
}
function login_exito($email) { login_intentos_tabla(); q('DELETE FROM login_intentos WHERE clave = ?', [login_claves($email)['ei']]); }

// Devuelve false (datos incorrectos), 'bloqueado' (demasiados intentos), 'totp' (falta el código de 2 pasos) o true (sesión iniciada).
function attempt_login($email, $pass) {
    $email = is_string($email) ? mb_substr(trim($email), 0, 190) : ''; $pass = is_string($pass) ? $pass : '';
    if (login_bloqueado($email)) return 'bloqueado';
    $u = $email !== '' ? row('SELECT * FROM usuarios WHERE LOWER(email) = LOWER(?) AND activo = 1', [$email]) : null;
    // Sin usuario se verifica igual contra un hash de relleno: el tiempo de respuesta no revela qué correos existen.
    $ok = password_verify($pass, $u['pass_hash'] ?? '$2y$10$C2nJybbjz83FzqbVY8BwnuaaPrGzDkeGMELLiaMJLIOjG2mHyIWbu');
    // Ingreso fallido: queda el correo intentado (nunca la clave).
    if (!$u || !$ok) { login_fallo($email); audit('login_fallido', 'usuarios', $u['id'] ?? null, 'e-mail tentado: ' . mb_substr($email, 0, 150)); return false; }
    login_exito($email);
    if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) update('usuarios', ['pass_hash' => password_hash($pass, PASSWORD_DEFAULT)], $u['id']);
    $_SESSION['login_email'] = $email;
    if (!empty($u['totp_activo']) && $u['totp_secret']) { $_SESSION['totp_uid'] = $u['id']; $_SESSION['totp_t'] = time(); return 'totp'; }
    login_as($u['id']);
    return true;
}
function login_as($uid, $mfa = false) {
    session_regenerate_id(true);
    unset($_SESSION['totp_uid'], $_SESSION['totp_t'], $_SESSION['login_email']);
    $_SESSION['uid'] = $uid; $_SESSION['mfa'] = (bool) $mfa; $_SESSION['logia'] = logia_actual(); unset($_SESSION['logia_ingreso'], $_SESSION['logias_disp']);
    if (function_exists('logia_recordar')) logia_recordar(logia_actual());
    update('usuarios', ['ultimo_login' => now()], $uid);
    audit('login', 'usuarios', $uid);
}

/* ---------- Autenticación de dos pasos (TOTP, RFC 6238) ---------- */
function b32_encode($bin) {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $ch) $out .= $a[bindec(str_pad($ch, 5, '0'))];
    return $out;
}
function b32_decode($s) {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s))) as $c) $bits .= str_pad(decbin(strpos($a, $c)), 5, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 8) as $by) if (strlen($by) === 8) $out .= chr(bindec($by));
    return $out;
}
function totp_code($secret, $step) {
    $h = hash_hmac('sha1', pack('N2', 0, $step), b32_decode($secret), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
// Acepta el código actual y el de 30 s antes o después (relojes desfasados).
function totp_verify($secret, $code) {
    $code = preg_replace('/\D/', '', (string) $code);
    if (strlen($code) !== 6) return false;
    $t = intdiv(time(), 30);
    foreach ([-1, 0, 1] as $d) if (hash_equals(totp_code($secret, $t + $d), $code)) return true;
    return false;
}

/* ---------- Permisos predeterminados ---------- */
// Usado por la instalación y por «Restablecer todos los permisos». $tipo: 'grado', 'cargo' o null (ambos).
function seed_permisos($tipo = null) {
    if ($tipo === null || $tipo === 'grado') {
        q("DELETE FROM permisos WHERE tipo = 'grado'");
        $todos = ['logia/informacion', 'logia/hechos-relevantes', 'logia/calendario', 'logia/galeria', 'logia/resoluciones', 'hermanos/cuadro-logico',
            'hermanos/elecciones', 'tenidas/convocatorias', 'tenidas/realizadas', 'tenidas/resumen', 'biblioteca/documentos', 'biblioteca/planchas',
            'biblioteca/videos', 'hospitalia/acciones-filantropicas', 'sistema/aguila'];
        $maestros = ['hermanos/hoja-de-vida', 'hermanos/incorporaciones', 'hermanos/cargos', 'hermanos/miembros-especiales', 'hermanos/delegados', 'logia/balance-anual'];
        foreach ([1, 2, 3] as $g) foreach ($todos as $m) insert('permisos', ['modulo' => $m, 'tipo' => 'grado', 'ref_id' => $g, 'ver' => 1, 'editar' => 0]);
        foreach ($maestros as $m) insert('permisos', ['modulo' => $m, 'tipo' => 'grado', 'ref_id' => 3, 'ver' => 1, 'editar' => 0]);
        foreach (TES_PERMISOS_GRADO as $g => $mods) foreach ($mods as $m) insert('permisos', ['modulo' => $m, 'tipo' => 'grado', 'ref_id' => $g, 'ver' => 1, 'editar' => 0]);
    }
    if ($tipo === null || $tipo === 'cargo') {
        q("DELETE FROM permisos WHERE tipo = 'cargo'");
        $porCargo = [
            'Venerável Mestre' => array_keys(all_modules()),
            'Secretário' => ['logia/informacion', 'logia/hechos-relevantes', 'logia/calendario', 'logia/galeria', 'logia/resoluciones', 'hermanos/cuadro-logico', 'hermanos/padron', 'hermanos/elecciones',
                'hermanos/incorporaciones', 'hermanos/actividad', 'hermanos/cargos', 'hermanos/miembros-especiales', 'hermanos/delegados', 'hermanos/hoja-de-vida',
                'tenidas/convocatorias', 'tenidas/realizadas', 'tenidas/resumen', 'secretaria/admisiones', 'secretaria/afiliaciones', 'secretaria/administracion', 'secretaria/correspondencia', 'biblioteca/documentos',
                'mensajeria/difusion', 'hermanos/documentacion', 'hermanos/firma', 'sistema/avisos-correo', 'logia/balance-oficial'],
            // O Tesouro e o Tronco de Beneficência (saco da viúva) só os manejam os cargos: Tesoureiro e Hospitaleiro (e o Venerável).
            'Tesoureiro' => ['tesoreria/inventario', 'tesoreria/administracion', 'tesoreria/catalogos', 'logia/balance-anual', 'hermanos/padron', 'hospitalia/beneficencia'],
            'Hospitaleiro' => ['hospitalia/beneficencia', 'hospitalia/acciones-filantropicas'],
            'Bibliotecário' => ['biblioteca/documentos', 'biblioteca/planchas', 'biblioteca/videos'],
            'Orador' => ['biblioteca/planchas', 'logia/resoluciones'],
            'Mestre de Cerimônias' => ['tenidas/convocatorias', 'tenidas/realizadas', 'logia/calendario'],
            // Vigilantes: instrução das Colunas (recebem as pranchas) e acompanhamento da presença.
            'Primeiro Vigilante' => ['biblioteca/planchas', 'tenidas/resumen', 'hermanos/actividad'],
            'Segundo Vigilante' => ['biblioteca/planchas', 'tenidas/resumen', 'hermanos/actividad'],
            // Expertos e Guarda do Templo: preparam as sessões e controlam a entrada (presença).
            'Primeiro Experto' => ['tenidas/convocatorias', 'tenidas/realizadas'],
            'Segundo Experto' => ['tenidas/convocatorias', 'tenidas/realizadas'],
            'Guarda do Templo' => ['tenidas/realizadas'],
        ];
        // Estes cargos só consultam: não editam o que recebem aqui (o Tesoureiro edita o Tronco junto com o Hospitaleiro).
        $soloVer = ['Primeiro Vigilante' => ['tenidas/resumen', 'hermanos/actividad'], 'Segundo Vigilante' => ['tenidas/resumen', 'hermanos/actividad'],
            'Primeiro Experto' => ['tenidas/convocatorias', 'tenidas/realizadas'], 'Segundo Experto' => ['tenidas/convocatorias', 'tenidas/realizadas'], 'Guarda do Templo' => ['tenidas/realizadas']];
        $soloAdmin = ['sistema/usuarios', 'sistema/permisos-grado', 'sistema/permisos-cargo', 'sistema/configuracion', 'sistema/registros'];
        $cid = []; foreach (rows('SELECT id, nombre FROM cargos') as $c) $cid[$c['nombre']] = $c['id'];
        foreach ($porCargo as $c => $mods) {
            if (!isset($cid[$c])) continue;
            foreach ($mods as $m) {
                if ($m === 'tesoreria/tesoro') continue; // sus permisos salen de TES_PERMISOS_CARGO
                if (in_array($m, PUBLIC_MODULES, true) || ($c === 'Venerável Mestre' && $m === 'sistema/usuarios')) continue;
                $ed = !($c === 'Venerável Mestre' && in_array($m, $soloAdmin, true)) && !($c === 'Tesoureiro' && $m === 'hermanos/padron') && !in_array($m, $soloVer[$c] ?? [], true);
                insert('permisos', ['modulo' => $m, 'tipo' => 'cargo', 'ref_id' => $cid[$c], 'ver' => 1, 'editar' => $ed ? 1 : 0]);
            }
        }
        foreach (TES_PERMISOS_CARGO as $c => $mods) if (isset($cid[$c])) foreach ($mods as $m) insert('permisos', ['modulo' => $m, 'tipo' => 'cargo', 'ref_id' => $cid[$c], 'ver' => 1, 'editar' => 0]);
    }
}

// Histórico Maçônico: lo ve quien tiene el permiso, y cada Hermano el suyo. Sin acceso, los listados muestran el nombre sin enlace.
function hoja_link_ok($hid) { return can('hermanos/hoja-de-vida') || ((int) $hid && (int) $hid === (int) (user()['hermano_id'] ?? 0)); }
function hoja_url($hid) { return hoja_link_ok($hid) ? 'hermanos/hoja-de-vida?id=' . (int) $hid : ''; }
