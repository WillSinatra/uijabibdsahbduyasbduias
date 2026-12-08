<?php
// v2.7 (Fase 4): control de versión de los formularios, cola de envíos, adjuntos temporales, reservas de edición,
// archivos protegidos (/archivo/ver|descargar/{tipo}/{id}) y cambio de Logia.

/* ================= VERSIÓN DE LO QUE SE ABRIÓ ================= */
// Los formularios de configuración llevan la huella de los datos que mostraron. Al guardar se compara con la de ahora:
// si otra persona los cambió mientras tanto, no se guarda nada (no se pisan sus cambios) y se avisa.
const VERSION_MSG = 'Outra pessoa alterou estes dados enquanto você os tinha abertos. Nada foi salvo, para não sobrescrever as alterações dela: revise os valores atuais e salve novamente.';
function version_de($datos) { return substr(hash('sha256', json_encode($datos, JSON_UNESCAPED_UNICODE)), 0, 20); }
function version_campo($v) { return '<input type="hidden" name="_version" value="' . e($v) . '">'; }
function version_ok($v) { $p = (string) ($_POST['_version'] ?? ''); return $p !== '' && hash_equals((string) $v, $p); }

/* ================= AYUDAS GENERALES ================= */
// Extensiones aceptadas en los campos de archivo que no declaran las suyas.
const ARCHIVO_EXT_GENERAL = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'mp3', 'mp4', 'zip'];
// Nombre para mostrar de un archivo guardado: el original (los anteriores a la v2.6 no lo tienen: se muestra el que tenían).
function archivo_original_txt($v) { return $v ? (archivo_privado($v) ? archivo_original($v) : basename((string) $v)) : ''; }
// Mensaje «N envíos en cola» después de una acción que encoló avisos.
function envios_flash() {
    $n = (int) ($GLOBALS['ENVIOS_ENCOLADOS'] ?? 0);
    if ($n) flash($n . ($n === 1 ? ' envio ficou' : ' envios ficaram') . ' na fila: saem em segundo plano (o detalhe, em Sistema → Envios).');
    $GLOBALS['ENVIOS_ENCOLADOS'] = 0;
}
// Ejecuta $fn con un bloqueo de archivo exclusivo (flock): si otro proceso de la misma Logia lo tiene, no espera y devuelve [false, null].
function con_bloqueo($nombre, callable $fn) {
    $dir = logia_data_dir() . '/bloqueos';
    if (!is_dir($dir)) @mkdir($dir, 0770, true);
    $fh = @fopen($dir . '/' . preg_replace('/[^a-z0-9_-]/', '', $nombre) . '.lock', 'c');
    if (!$fh) return [false, null];
    if (!flock($fh, LOCK_EX | LOCK_NB)) { fclose($fh); return [false, null]; }
    try { return [true, $fn()]; } finally { flock($fh, LOCK_UN); fclose($fh); }
}
// Lee el token CSRF de un pedido AJAX (campo _csrf o cabecera X-CSRF) y corta con JSON si no coincide.
function csrf_check_json() {
    $t = (string) ($_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? ''));
    if (!hash_equals($_SESSION['csrf'] ?? '', $t)) json_out(['error' => 'A sessão expirou. Recarregue a página.'], 419);
}

/* ================= COLA DE ENVÍOS ================= */
// Cada envío masivo (y cada aviso de notify()) se guarda «pendiente» y sale de a lotes de 20: al terminar cualquier pedido web
// (después de entregar la respuesta, hasta 10 segundos) o con el cron (php bin/tareas.php). Si falla, se reintenta a los 1, 5 y 15 minutos;
// si el cuarto intento (el original más tres reintentos) también falla, queda «fallido» con el motivo.
const COLA_LOTE = 20;
const COLA_ESPERAS = [1 => 60, 2 => 300, 3 => 900];
const COLA_MAX_INTENTOS = 4;
function cola_hay_pendientes() { return (bool) val("SELECT COUNT(*) FROM correos WHERE estado = 'pendiente' AND (proximo IS NULL OR proximo <= ?)", [now()]); }
function cola_procesar($maxSeg = 10, $lote = COLA_LOTE) {
    [$ok, $res] = con_bloqueo('cola', function () use ($maxSeg, $lote) {
        $t0 = microtime(true); $res = ['aceptados' => 0, 'reintentos' => 0, 'fallidos' => 0];
        do {
            $items = rows("SELECT * FROM correos WHERE estado = 'pendiente' AND (proximo IS NULL OR proximo <= ?) ORDER BY id LIMIT " . (int) $lote, [now()]);
            foreach ($items as $c) {
                if (microtime(true) - $t0 > $maxSeg) break 2;
                $n = (int) $c['intentos'] + 1;
                try { [$okE, $err] = envio_transportar($c['canal'] ?: 'correo', (string) ($c['destino'] ?: $c['destinatario']), (string) $c['asunto'], (string) $c['cuerpo']); }
                catch (Throwable $e) { $okE = false; $err = $e->getMessage(); }
                if ($okE) {
                    q("UPDATE correos SET estado = 'aceptado', intentos = ?, enviado = ?, proximo = NULL, error = NULL WHERE id = ?", [$n, now(), $c['id']]); $res['aceptados']++;
                } elseif ($n >= COLA_MAX_INTENTOS) {
                    q("UPDATE correos SET estado = 'fallido', intentos = ?, proximo = NULL, error = ? WHERE id = ?", [$n, mb_substr("Falhou $n vezes. Último motivo: $err", 0, 250), $c['id']]); $res['fallidos']++;
                    registro('aviso', $c['canal'] ?: 'correo', 'Um envio falhou depois de ' . $n . ' tentativas: ' . $err, ['envio' => (int) $c['id'], 'destinatario' => $c['destinatario']]);
                } else {
                    q('UPDATE correos SET intentos = ?, proximo = ?, error = ? WHERE id = ?', [$n, date('Y-m-d H:i:s', time() + COLA_ESPERAS[$n]), mb_substr((string) $err, 0, 250), $c['id']]); $res['reintentos']++;
                }
            }
        } while (count($items) === $lote && microtime(true) - $t0 < $maxSeg);
        if (array_sum($res) || PHP_SAPI === 'cli') setting_set('cola_ultimo', json_encode(['fecha' => now(), 'origen' => PHP_SAPI === 'cli' ? 'cron' : 'web'] + $res));
        return $res;
    });
    return $ok ? $res : null;
}
// Tarjeta de estado de la cola (Sistema → Registros).
function cola_estado_html() {
    $pend = (int) val("SELECT COUNT(*) FROM correos WHERE estado = 'pendiente'");
    $reint = (int) val("SELECT COUNT(*) FROM correos WHERE estado = 'pendiente' AND intentos > 0");
    $fall = (int) val("SELECT COUNT(*) FROM correos WHERE estado = 'fallido' AND fecha >= ?", [date('Y-m-d', strtotime('-7 days'))]);
    $u = json_decode((string) setting('cola_ultimo', ''), true) ?: null;
    $cron = setting('cron_ultimo');
    $ult = $u ? fdatetime($u['fecha']) : 'Nunca';
    $ultSub = $u ? ($u['origen'] === 'cron' ? 'pelo cron' : 'ao final de uma requisição web') . ' · ' . (int) $u['aceptados'] . ' aceitos, ' . (int) $u['reintentos'] . ' a tentar de novo, ' . (int) $u['fallidos'] . ' com falha' : '';
    $cronTxt = $cron && strtotime($cron) > time() - 900 ? 'O cron está ativo: rodou pela última vez ' . hace($cron) . '.'
        : ($cron ? 'O cron não roda desde ' . fdatetime($cron) . ': a fila é processada só ao final das requisições web.' : 'Não há cron configurado: a fila é processada ao final das requisições web. Ver README → «Tarefas agendadas».');
    return '<section class="card panel cola-card"><div class="panel-head"><h3>' . icon('send') . 'Fila de envios</h3><a class="btn ghost sm" href="' . e(url('sistema/correos')) . '">Ver envios</a></div>'
        . '<div class="cards">' . card('Pendentes', (string) $pend, $reint ? "$reint aguardando nova tentativa" : 'na fila', $pend ? 'gold' : '', 'sistema/correos?f_estado=pendiente')
        . card('Com falha', (string) $fall, 'últimos 7 dias', $fall ? 'red' : '', 'sistema/correos?f_estado=fallido')
        . card('Último processamento', e($ult), e($ultSub)) . '</div><p class="muted small">' . e($cronTxt) . '</p></section>';
}

/* ================= FIN DEL PEDIDO ================= */
// Después de entregar la respuesta: tareas diarias (una vez por día) y la cola de envíos (hasta 10 segundos).
function fin_de_pedido() {
    try {
        if (!installed()) return;
        $dia = setting('tareas_dia') !== today();
        $cola = cola_hay_pendientes();
        if (!$dia && !$cola) return;
        soltar_respuesta();
        if ($dia) con_bloqueo('tareas', fn() => tareas_diarias());
        if ($cola) cola_procesar(10);
    } catch (Throwable $e) { try { registro('error', 'tareas', 'Fim da requisição: ' . $e->getMessage()); } catch (Throwable $e2) { error_log($e2); } }
}
// Entrega lo que haya en el búfer y cierra la conexión, para que el navegador no espere los envíos.
function soltar_respuesta() {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    ignore_user_abort(true);
    @set_time_limit(40);
    if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); return; }
    if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
    // Sin FastCGI (mod_php, servidor de desarrollo): se avisa el largo de la respuesta y se cierra la conexión.
    $buf = ''; while (ob_get_level() > 0) $buf = ob_get_clean() . $buf;
    if (!headers_sent() && !ini_get('zlib.output_compression')) { header('Content-Length: ' . strlen($buf)); header('Connection: close'); }
    echo $buf; flush();
}

/* ================= ADJUNTOS TEMPORALES ================= */
// POST /ui/adjuntos-temporales: app.js sube el archivo apenas se elige. Si el formulario vuelve con errores, no hay que elegirlo de nuevo.
// Se guarda en la carpeta privada «tmp» y vence a las 24 horas (lo borra la tarea diaria).
function p_adjuntos_temporales() {
    if (!is_post()) json_out(['error' => 'Use POST.'], 405);
    csrf_check_json();
    $uid = (int) user()['id'];
    $f = $_FILES['archivo'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) json_out(['error' => 'Nenhum arquivo chegou.'], 422);
    if ($f['error'] !== UPLOAD_ERR_OK) json_out(['error' => in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'O arquivo excede o tamanho aceito pelo servidor.' : 'Não foi possível enviar o arquivo (código ' . (int) $f['error'] . ').'], 422);
    if ((int) val('SELECT COUNT(*) FROM adjuntos_temp WHERE usuario_id = ?', [$uid]) >= 30) json_out(['error' => 'Você tem arquivos demais escolhidos sem salvar. Salve ou cancele os formulários abertos.'], 429);
    try { [$ext, $mime] = archivo_validar($f['name'], $f['tmp_name'], (int) $f['size'], ARCHIVO_EXT_GENERAL, max(10, (int) cfg('max_upload_mb'))); }
    catch (RuntimeException $e) { json_out(['error' => $e->getMessage()], 422); }
    $name = archivo_nombre_nuevo('Temporal', $ext);
    if (!move_uploaded_file($f['tmp_name'], privado_dir('tmp') . '/' . $name)) json_out(['error' => 'Não foi possível salvar o arquivo.'], 500);
    $orig = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 255);
    $tok = bin2hex(random_bytes(24));
    insert('adjuntos_temp', ['token' => $tok, 'usuario_id' => $uid, 'nombre' => $name, 'original' => $orig, 'mime' => $mime ?: 'application/octet-stream', 'tamano' => (int) $f['size'], 'fecha' => now()]);
    audit('subir', 'adjunto_temporal', null, "«{$orig}» (" . tamano_txt($f['size']) . ', ainda não salvo)');
    json_out(['token' => $tok, 'nombre' => $orig, 'tamano' => tamano_txt($f['size'])]);
}
// Al guardar el formulario: el adjunto temporal pasa a su carpeta definitiva, con las reglas del campo (extensiones y tamaño).
function adjunto_temp_tomar($tok, $sub, array $allowed, $maxMb, $seccion = null) {
    $t = row('SELECT * FROM adjuntos_temp WHERE token = ? AND usuario_id = ?', [(string) $tok, (int) ($_SESSION['uid'] ?? 0)]);
    if (!$t) throw new RuntimeException('O arquivo que você havia escolhido não está mais disponível (os arquivos não salvos duram 24 horas). Escolha-o de novo.');
    $src = privado_path('tmp', $t['nombre']);
    if (!$src || !is_file($src)) { delete_row('adjuntos_temp', $t['id']); throw new RuntimeException('O arquivo que você havia escolhido não está mais disponível. Escolha-o de novo.'); }
    [$ext, $mime] = archivo_validar($t['original'], $src, (int) filesize($src), $allowed, $maxMb);
    $name = archivo_nombre_nuevo($seccion ?? (ARCHIVO_SECCIONES[$sub] ?? $sub), $ext);
    if (!@rename($src, privado_dir($sub) . '/' . $name)) throw new RuntimeException('Não foi possível salvar o arquivo.');
    delete_row('adjuntos_temp', $t['id']);
    $size = (int) filesize(privado_dir($sub) . '/' . $name);
    archivo_registrar($name, $sub, $t['original'], $mime ?: 'application/octet-stream', $size);
    return [$name, $t['original'], $size, $mime ?: 'application/octet-stream'];
}
// El formulario volvió con errores: el archivo recién guardado vuelve a ser temporal (el formulario lo trae marcado «Listo para guardar»).
function adjunto_temp_desde_privado($sub, $nom, $orig) {
    $src = privado_path($sub, $nom);
    if (!$src || !is_file($src) || empty($_SESSION['uid'])) return null;
    if (!@rename($src, privado_dir('tmp') . '/' . $nom)) return null;
    q('DELETE FROM archivos WHERE nombre = ?', [$nom]);
    $tok = bin2hex(random_bytes(24));
    insert('adjuntos_temp', ['token' => $tok, 'usuario_id' => (int) $_SESSION['uid'], 'nombre' => $nom, 'original' => $orig, 'mime' => archivo_tipo_real(privado_dir('tmp') . '/' . $nom) ?: 'application/octet-stream',
        'tamano' => (int) filesize(privado_dir('tmp') . '/' . $nom), 'fecha' => now()]);
    return $tok;
}
// Tarea diaria: borra los adjuntos temporales de más de 24 horas (y archivos sueltos en la carpeta).
function adjuntos_temp_limpiar() {
    $lim = date('Y-m-d H:i:s', time() - 86400); $n = 0;
    foreach (rows('SELECT * FROM adjuntos_temp WHERE fecha < ?', [$lim]) as $t) { privado_borrar('tmp', $t['nombre']); delete_row('adjuntos_temp', $t['id']); $n++; }
    foreach (glob(privado_dir('tmp') . '/*') ?: [] as $f)
        if (is_file($f) && filemtime($f) < time() - 86400 && !val('SELECT COUNT(*) FROM adjuntos_temp WHERE nombre = ?', [basename($f)])) { @unlink($f); $n++; }
    return $n;
}

/* ================= RESERVAS DE EDICIÓN ================= */
// Quien abre un registro para editarlo lo «reserva»: el formulario renueva la reserva cada 60 segundos y vence a los 2 minutos sin renovar.
// Si otro lo abre mientras tanto, ve «X está editando esto» y puede seguir igual (queda en la Auditoría).
const RESERVA_VENCE = 120;
const RESERVA_RENUEVA = 60;
function reserva_vigente_desde() { return date('Y-m-d H:i:s', time() - RESERVA_VENCE); }
function reserva_tomar($modulo, $id) {
    $uid = (int) ($_SESSION['uid'] ?? 0); if (!$uid || !$id) return;
    $ex = val('SELECT id FROM reservas WHERE modulo = ? AND registro_id = ? AND usuario_id = ?', [$modulo, (int) $id, $uid]);
    if ($ex) q('UPDATE reservas SET renovada = ? WHERE id = ?', [now(), $ex]);
    else try { insert('reservas', ['modulo' => $modulo, 'registro_id' => (int) $id, 'usuario_id' => $uid, 'desde' => now(), 'renovada' => now()]); } catch (Throwable $e) {}
}
function reserva_liberar($modulo, $id) { q('DELETE FROM reservas WHERE modulo = ? AND registro_id = ? AND usuario_id = ?', [$modulo, (int) $id, (int) ($_SESSION['uid'] ?? 0)]); }
// Otras personas con el registro abierto ahora.
function reserva_otros($modulo, $id) {
    return array_map(fn($r) => ['nombre' => $r['apellido'] ? nombre_h($r) : $r['email'], 'desde' => hace($r['desde']) ?: 'agora mesmo'],
        rows('SELECT r.desde, u.email, h.apellido, h.nombres FROM reservas r JOIN usuarios u ON u.id = r.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id
              WHERE r.modulo = ? AND r.registro_id = ? AND r.usuario_id <> ? AND r.renovada >= ? ORDER BY r.desde', [$modulo, (int) $id, (int) ($_SESSION['uid'] ?? 0), reserva_vigente_desde()]));
}
// Al abrir el formulario de edición: se toma la reserva y se informa quién más lo tiene abierto.
function reserva_info($modulo, $id) {
    if (!$id) return null;
    reserva_tomar($modulo, $id);
    return ['url' => url("ui/colecciones/$modulo/$id/reserva"), 'otros' => reserva_otros($modulo, $id)];
}
function reserva_attrs($r) {
    return ' data-reserva="' . e($r['url']) . '" data-reserva-otros="' . e(json_encode($r['otros'], JSON_UNESCAPED_UNICODE)) . '" data-reserva-cada="' . RESERVA_RENUEVA . '"';
}
// Recurso del motor CRUD para las rutas de reservas (404 si no existe).
function reserva_def($modulo) {
    $def = crud_defs()[$modulo] ?? null;
    if (!$def || empty($def['table'])) json_out(['error' => 'Essa seção não existe.'], 404);
    return $def;
}
// POST /ui/colecciones/{modulo}/{id}/reserva — accion: renovar (por defecto), liberar o forzar («editar igual»).
function p_reserva($modulo, $id) {
    if (!is_post()) json_out(['error' => 'Use POST.'], 405);
    csrf_check_json();
    $def = reserva_def($modulo);
    if (!crud_puede($def, $modulo, 'editar')) json_out(['error' => 'Você não tem permissão para editar nesta seção.'], 403);
    [$w, $p] = crud_base_where($def);
    if (!val("SELECT COUNT(*) FROM {$def['table']} WHERE id = ?" . ($w ? ' AND ' . implode(' AND ', $w) : ''), [(int) $id, ...$p])) json_out(['error' => 'Registro não encontrado.'], 404);
    $acc = (string) post('accion', 'renovar');
    if ($acc === 'liberar') { reserva_liberar($modulo, $id); json_out(['ok' => true]); }
    reserva_tomar($modulo, $id);
    $otros = reserva_otros($modulo, $id);
    if ($acc === 'forzar' && $otros)
        audit('editar_igual', $def['table'], (int) $id, 'continuou editando embora ' . implode(', ', array_column($otros, 'nombre')) . (count($otros) === 1 ? ' estivesse' : ' estivessem') . ' editando o mesmo registro (' . ($def['title'] ?? $modulo) . ')');
    json_out(['ok' => true, 'otros' => $otros, 'vence' => RESERVA_VENCE, 'renovar' => RESERVA_RENUEVA]);
}
// GET /ui/colecciones/{modulo}/reservas — registros del listado que alguien (otro) está editando: {reservas: {id: [nombres]}}.
function p_reservas($modulo) {
    $def = reserva_def($modulo);
    if (!crud_puede($def, $modulo, 'ver')) json_out(['error' => 'Você não tem permissão para ver esta seção.'], 403);
    $o = [];
    foreach (rows('SELECT r.registro_id, u.email, h.apellido, h.nombres FROM reservas r JOIN usuarios u ON u.id = r.usuario_id LEFT JOIN hermanos h ON h.id = u.hermano_id
                   WHERE r.modulo = ? AND r.usuario_id <> ? AND r.renovada >= ?', [$modulo, (int) user()['id'], reserva_vigente_desde()]) as $r)
        $o[(int) $r['registro_id']][] = $r['apellido'] ? nombre_h($r) : $r['email'];
    json_out(['reservas' => (object) $o]);
}
// Tarea diaria: borra las reservas vencidas hace más de una hora.
function reservas_limpiar() { return q('DELETE FROM reservas WHERE renovada < ?', [date('Y-m-d H:i:s', time() - 3600)])->rowCount(); }

/* ================= ARCHIVOS PROTEGIDOS ================= */
// Todo archivo se guarda fuera de public/ y se entrega por /archivo/ver/{tipo}/{id} (en el navegador) o /archivo/descargar/{tipo}/{id},
// que controlan el permiso de la sección, el grado mínimo y el alcance del registro. {tipo} es la sección y el campo (archivo_tipo_clave()).
function archivo_ver_url($tipo, $id, $descargar = false) { return url('archivo/' . ($descargar ? 'descargar' : 'ver') . '/' . $tipo . '/' . (int) $id); }
// Tipos de archivo del motor CRUD: tipo => sección, campo, tabla y carpeta.
function archivo_tipos() {
    static $t = null;
    if ($t !== null) return $t;
    $t = [];
    foreach (crud_defs() as $p => $d) {
        if (empty($d['table'])) continue;
        foreach ($d['fields'] as $k => $fd) if (!empty($fd['tipo_archivo'])) $t[$fd['tipo_archivo']] = ['path' => $p, 'campo' => $k, 'def' => $d, 'fd' => $fd, 'table' => $d['table'], 'sub' => $fd['privado'] ?? 'archivos'];
    }
    return $t;
}
function archivo_404() { http_response_code(404); header('Cache-Control: no-store'); render('error', ['title' => 'Não encontrado', 'msg' => 'Esse arquivo não existe ou não está mais disponível.']); exit; }
// Entrega el archivo de un registro: el privado (p:nombre) o, si la migración no lo pudo mover, el anterior que siga en public/uploads.
function archivo_entregar($v, $sub, $inline, $descarga = '') {
    if (!$v) archivo_404();
    while (ob_get_level() > 0) ob_end_clean(); // el archivo sale directo, sin pasar por el búfer
    if (archivo_privado($v)) privado_enviar($sub, archivo_nombre($v), $descarga, '', $inline);
    $n = basename((string) $v); $p = rtrim((string) cfg('upload_dir'), '/') . '/' . $n;
    if ($n !== $v || !is_file($p)) archivo_404();
    archivo_enviar_ruta($p, $descarga ?: $n, '', $inline);
}
// GET /archivo/ver/{tipo}/{id} y /archivo/descargar/{tipo}/{id}
function p_archivo($modo, $tipo, $id) {
    $inline = $modo === 'ver'; $id = (int) $id;
    if ($tipo === 'logo') {
        // Logo del Taller: lo ve cualquiera con sesión (va en el menú y en los PDF).
        archivo_entregar((string) val('SELECT logo FROM logia WHERE id = 1'), 'archivos', $inline);
    }
    if ($tipo === 'galeria-foto') {
        require_perm('logia/galeria');
        $fo = row('SELECT archivo FROM galeria_fotos WHERE id = ?', [$id]);
        if (!$fo) archivo_404();
        if (!$inline) audit('descargar', 'galeria_fotos', $id, archivo_original_txt($fo['archivo']));
        archivo_entregar($fo['archivo'], 'archivos', $inline);
    }
    $t = archivo_tipos()[$tipo] ?? null;
    if (!$t) archivo_404();
    // El Tesoro y la foto de perfil tienen su propia ruta, con sus propias reglas (detalle propio/todo; sesión).
    $vu = (string) ($t['fd']['ver_url'] ?? '');
    if ($vu !== '' && !str_starts_with($vu, 'archivo/')) {
        $dest = str_replace('{id}', (string) $id, $vu);
        redirect($inline ? $dest : str_replace('?ver=1', '?descargar=1', $dest));
    }
    if (!crud_puede($t['def'], $t['path'], 'ver')) require_perm('__sin_permiso__');
    [$w, $p] = crud_base_where($t['def']);
    $r = row("SELECT {$t['campo']} AS v FROM {$t['table']} WHERE id = ?" . ($w ? ' AND ' . implode(' AND ', $w) : ''), [$id, ...$p]);
    if (!$r || !$r['v']) archivo_404();
    if (!$inline) audit('descargar', $t['table'], $id, ($t['def']['title'] ?? $t['path']) . ': ' . archivo_original_txt($r['v']));
    archivo_entregar($r['v'], $t['sub'], $inline);
}
// Enlaces anteriores a /uploads/{archivo}: con sesión, a la ruta nueva (que controla el permiso); sin sesión, 404 (no se revela si existe).
function p_uploads_legado($nombre) {
    $n = basename(rawurldecode((string) $nombre));
    if (!user() || $n === '' || $n[0] === '.') { http_response_code(404); header('Cache-Control: no-store'); header('Content-Type: text/plain; charset=utf-8'); echo 'Não encontrado.'; exit; }
    $a = row('SELECT tipo, ref_id FROM archivos WHERE antiguo = ? AND tipo IS NOT NULL ORDER BY id LIMIT 1', [$n]);
    if ($a && $a['ref_id']) redirect('archivo/ver/' . $a['tipo'] . '/' . (int) $a['ref_id']);
    if ($a && $a['tipo'] === 'logo') redirect('archivo/ver/logo/1');
    // Todavía sin migrar: se busca qué registro lo usa.
    foreach (archivo_fuentes() as $f) {
        [$wf, $pf] = archivo_fuente_where($f);
        $id = val("SELECT id FROM {$f['table']} WHERE {$f['campo']} = ?$wf ORDER BY id LIMIT 1", [$n, ...$pf]);
        if ($id) redirect('archivo/ver/' . $f['tipo'] . '/' . ($f['tipo'] === 'logo' ? 1 : (int) $id));
    }
    archivo_404();
}
// Tablas y campos con archivos (para migrarlos y para redirigir los enlaces viejos). Si dos secciones comparten tabla y campo
// (el Tesoro y Beneficencia, en «movimientos»), se distinguen por sus valores fijos; si no, se toman todas las filas.
function archivo_fuentes() {
    $f = [];
    foreach (archivo_tipos() as $tipo => $t) $f[] = ['table' => $t['table'], 'campo' => $t['campo'], 'sub' => $t['sub'], 'tipo' => $tipo, 'seccion' => $t['fd']['seccion'] ?? 'Archivo', 'fixed' => $t['def']['fixed'] ?? []];
    $f[] = ['table' => 'galeria_fotos', 'campo' => 'archivo', 'sub' => 'archivos', 'tipo' => 'galeria-foto', 'seccion' => 'Logia', 'fixed' => []];
    $f[] = ['table' => 'logia', 'campo' => 'logo', 'sub' => 'archivos', 'tipo' => 'logo', 'seccion' => 'Logia', 'fixed' => []];
    $cnt = []; foreach ($f as $x) $cnt[$x['table'] . '.' . $x['campo']] = ($cnt[$x['table'] . '.' . $x['campo']] ?? 0) + 1;
    foreach ($f as &$x) if ($cnt[$x['table'] . '.' . $x['campo']] === 1) $x['fixed'] = [];
    unset($x);
    return $f;
}
function archivo_fuente_where(array $f) {
    $w = ''; $p = [];
    foreach ($f['fixed'] as $k => $v) { $w .= " AND $k = ?"; $p[] = $v; }
    return [$w, $p];
}
// Migración (idempotente): cada archivo anterior de public/uploads se copia a la carpeta privada con nombre nuevo, se verifica la copia
// (tamaño y huella SHA-1), se actualiza la base («p:nombre») y recién al final se borra el original, si ningún registro lo sigue usando.
// Si se corta a mitad de camino, la próxima corrida reutiliza la copia ya hecha. Los archivos que no están se informan en Registros.
function archivos_migrar($forzar = false) {
    if (!$forzar && setting('archivos_migrados')) return null;
    if (!function_exists('crud_defs')) return null;
    [$ok, $res] = con_bloqueo('migrar-archivos', function () {
        $dirViejo = rtrim((string) cfg('upload_dir'), '/');
        $res = ['copiados' => 0, 'reutilizados' => 0, 'registros' => 0, 'faltantes' => 0, 'errores' => 0, 'borrados' => 0];
        $fuentes = archivo_fuentes(); $hechos = [];
        foreach ($fuentes as $f) {
            [$wf, $pf] = archivo_fuente_where($f);
            $vals = array_column(rows("SELECT DISTINCT {$f['campo']} AS v FROM {$f['table']} WHERE {$f['campo']} IS NOT NULL AND {$f['campo']} <> '' AND {$f['campo']} NOT LIKE 'p:%'$wf", $pf), 'v');
            foreach ($vals as $v) {
                $n = basename(str_replace('\\', '/', (string) $v));
                if ($n !== $v || $n[0] === '.') continue;
                $src = "$dirViejo/$n";
                $prev = row('SELECT nombre FROM archivos WHERE antiguo = ? AND carpeta = ? ORDER BY id DESC LIMIT 1', [$n, $f['sub']]);
                $nuevo = $prev && is_file(privado_dir($f['sub']) . '/' . $prev['nombre']) ? $prev['nombre'] : null;
                if ($nuevo) $res['reutilizados']++;
                else {
                    if (!is_file($src)) { $res['faltantes']++; registro('aviso', 'archivos', "Migração de arquivos: «{$n}» não foi encontrado em public/uploads (usado por {$f['table']}.{$f['campo']}).", ['archivo' => $n]); continue; }
                    $ext = strtolower(pathinfo($n, PATHINFO_EXTENSION)) ?: 'bin';
                    $nuevo = archivo_nombre_nuevo($f['seccion'], $ext);
                    $dest = privado_dir($f['sub']) . '/' . $nuevo;
                    if (!@copy($src, $dest) || filesize($dest) !== filesize($src) || sha1_file($dest) !== sha1_file($src)) {
                        @unlink($dest); $res['errores']++; registro('error', 'archivos', "Migração de arquivos: não foi possível copiar «{$n}» para a pasta privada.", ['archivo' => $n]); continue;
                    }
                    $ref = (int) val("SELECT id FROM {$f['table']} WHERE {$f['campo']} = ?$wf ORDER BY id LIMIT 1", [$v, ...$pf]);
                    insert('archivos', ['nombre' => $nuevo, 'carpeta' => $f['sub'], 'original' => $n, 'mime' => archivo_tipo_real($dest) ?: 'application/octet-stream', 'tamano' => (int) filesize($dest),
                        'fecha' => now(), 'usuario_id' => null, 'legado' => 1, 'antiguo' => $n, 'tipo' => $f['tipo'], 'ref_id' => $ref ?: null]);
                    $res['copiados']++;
                }
                $res['registros'] += q("UPDATE {$f['table']} SET {$f['campo']} = ? WHERE {$f['campo']} = ?$wf", ['p:' . $nuevo, $v, ...$pf])->rowCount();
                $hechos[$n] = $src;
            }
        }
        foreach ($hechos as $n => $src) {
            $usado = false;
            foreach ($fuentes as $f) if (val("SELECT COUNT(*) FROM {$f['table']} WHERE {$f['campo']} = ?", [$n])) { $usado = true; break; }
            if (!$usado && is_file($src) && @unlink($src)) $res['borrados']++;
        }
        setting_set('archivos_migrados', now());
        if (array_sum($res)) registro('info', 'archivos', 'Migração de arquivos para a pasta privada: ' . $res['copiados'] . ' copiados, ' . $res['registros'] . ' registros atualizados, ' . $res['borrados'] . ' originais apagados, '
            . $res['faltantes'] . ' não encontrados, ' . $res['errores'] . ' com erro.', $res);
        return $res;
    });
    return $ok ? $res : null;
}
// URL de la portada de un álbum (la elegida o la primera foto).
function album_portada_url($album) {
    if (!empty($album['archivo'])) return archivo_ver_url('logia-galeria', $album['id']);
    $f = val('SELECT id FROM galeria_fotos WHERE album_id = ? ORDER BY orden, id LIMIT 1', [(int) $album['id']]);
    return $f ? archivo_ver_url('galeria-foto', $f) : '';
}
// Logo del Taller: URL (con ?v= para que el navegador lo guarde) y ruta en disco (para los PDF).
// El logo es la única excepción pública: se ve en la pantalla de ingreso (sin sesión). En los correos va adjunto en línea y en los PDF se lee del disco.
function logo_url($logo) { return $logo ? url('logo') . '?v=' . substr(md5((string) $logo), 0, 10) . (logia_es_principal() ? '' : '&logia=' . rawurlencode(logia_actual())) : ''; }
// GET /logo: sólo imágenes (JPG, PNG, GIF, WEBP). Cualquier otro tipo, o sin logo, es 404.
function p_logo_publico() {
    $v = (string) val('SELECT logo FROM logia WHERE id = 1');
    $p = logo_ruta($v);
    $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'][strtolower(pathinfo($p, PATHINFO_EXTENSION))] ?? null;
    if (!$p || !$mime) { http_response_code(404); header('Cache-Control: no-store'); header('Content-Type: text/plain; charset=utf-8'); echo 'Não encontrado.'; exit; }
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . $mime); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=86400'); header("Content-Security-Policy: default-src 'none'");
    readfile($p); exit;
}
function logo_ruta($logo) {
    if (!$logo) return '';
    $p = archivo_privado($logo) ? privado_path('archivos', archivo_nombre($logo)) : rtrim((string) cfg('upload_dir'), '/') . '/' . basename((string) $logo);
    return $p && is_file($p) ? $p : '';
}

/* ================= VARIAS LOGIAS ================= */
// Cada Logia de la instalación (config.php → 'logias') tiene su base y su carpeta de archivos. Un usuario puede pasar a otra Logia
// si allí hay una cuenta activa con su mismo correo; si esa cuenta usa verificación en dos pasos, esta sesión tiene que haberla usado.
function logias_disponibles($refrescar = false) {
    if (count(logias_conf()) < 2 || !user()) return [];
    $c = $_SESSION['logias_disp'] ?? null;
    if (!$refrescar && $c && $c['t'] > time() - 300 && ($c['l'][logia_actual()] ?? null)) return $c['l'];
    $mail = (string) user()['email']; $l = [];
    // Con el correo sin verificar en esta cuenta no se ofrece ninguna otra Logia.
    if (empty(user()['email_verificado'])) { $_SESSION['logias_disp'] = ['t' => time(), 'l' => [logia_actual() => logia_nombre()]]; return $_SESSION['logias_disp']['l']; }
    foreach (array_keys(logias_conf()) as $s) {
        if ($s === logia_actual()) { $l[$s] = logia_nombre($s); continue; }
        if (logia_cuenta($s, $mail)) $l[$s] = logia_nombre($s);
    }
    $_SESSION['logias_disp'] = ['t' => time(), 'l' => $l];
    return $l;
}
// Cuenta activa con ese correo en otra Logia (o null). Por defecto sólo si allí el correo también está verificado.
// No crea bases: si la de la Logia no existe todavía, no hay cuenta. Si esa base aún no tiene la columna (sin migrar), tampoco.
function logia_cuenta($slug, $mail, $verificada = true) {
    try {
        $c = logia_db_cfg($slug);
        if ($c['driver'] !== 'mysql' && !is_file($c['sqlite_path'])) return null;
        $st = db_conectar($c)->prepare('SELECT * FROM usuarios WHERE LOWER(email) = LOWER(?) AND activo = 1' . ($verificada ? ' AND email_verificado IS NOT NULL' : ''));
        $st->execute([$mail]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { error_log($e); return null; }
}
// GET /ui/contexto-logia: Logia actual y a cuáles puede pasar el usuario.
function p_contexto_logia() {
    $d = logias_disponibles(true);
    json_out(['actual' => ['clave' => logia_actual(), 'nombre' => logia_nombre()], 'disponibles' => array_map(fn($k, $v) => ['clave' => $k, 'nombre' => $v], array_keys($d), $d),
        'cambiar' => url('cambiar-logia')]);
}
// POST /cambiar-logia: pasa la sesión a la cuenta del mismo correo en otra Logia. Queda en la Auditoría de las dos.
function p_cambiar_logia() {
    if (!is_post()) redirect('dashboard');
    csrf_check();
    $dest = (string) post('logia');
    if ($dest === logia_actual()) redirect('dashboard');
    $disp = logias_disponibles(true);
    // Correo sin verificar (en esta cuenta o en la de destino): no se pasa. Es lo que impide que un administrador de una Logia
    // le ponga a una cuenta suya el correo de alguien de otra Logia y entre a esa Logia con la sesión de aquí.
    if (logia_slug_valido($dest) && $dest !== logia_actual()) {
        if (empty(user()['email_verificado'])) {
            audit('cambiar_logia', 'usuarios', (int) user()['id'], 'não passou para «' . logia_nombre($dest) . '»: o e-mail desta conta não está verificado');
            flash('Para passar para outra Loja, primeiro você precisa verificar seu e-mail de acesso: Meu perfil → E-mail de segurança.', 'err'); redirect('dashboard');
        }
        if (!isset($disp[$dest]) && logia_cuenta($dest, (string) user()['email'], false)) {
            audit('cambiar_logia', 'usuarios', (int) user()['id'], 'não passou para «' . logia_nombre($dest) . '»: lá o e-mail não está verificado');
            flash('Em ' . logia_nombre($dest) . ' seu e-mail ainda não está verificado. Entre nessa Loja com a senha dela e confirme-o em Meu perfil → E-mail de segurança.', 'err'); redirect('dashboard');
        }
    }
    if (!logia_slug_valido($dest) || !isset($disp[$dest])) {
        audit('cambiar_logia', 'usuarios', (int) user()['id'], 'tentou passar para uma Loja sem conta: «' . mb_substr($dest, 0, 40) . '»');
        flash('Você não tem uma conta ativa nessa Loja.', 'err'); redirect('dashboard');
    }
    $u2 = logia_cuenta($dest, (string) user()['email']);
    if (!$u2) { flash('Você não tem uma conta ativa nessa Loja.', 'err'); redirect('dashboard'); }
    if (!empty($u2['totp_activo']) && $u2['totp_secret'] && empty($_SESSION['mfa'])) {
        audit('cambiar_logia', 'usuarios', (int) user()['id'], 'não passou para «' . logia_nombre($dest) . '»: essa conta exige verificação em dois fatores');
        flash('Sua conta em ' . logia_nombre($dest) . ' usa verificação em dois fatores e nesta sessão você não a usou. Saia e entre escolhendo essa Loja.', 'err'); redirect('dashboard');
    }
    audit('cambiar_logia', 'usuarios', (int) user()['id'], 'passou para a Loja «' . logia_nombre($dest) . '»');
    $pdo = db_conectar(logia_db_cfg($dest));
    $pdo->prepare('INSERT INTO auditoria (usuario_id, fecha, accion, entidad, entidad_id, detalle, ip, user_agent, afectado_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$u2['id'], now(), 'cambiar_logia', 'usuarios', $u2['id'], 'chegou da Loja «' . logia_nombre() . '»', $_SERVER['REMOTE_ADDR'] ?? '', mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $u2['hermano_id'] ?: null]);
    $pdo->prepare('UPDATE usuarios SET ultimo_login = ? WHERE id = ?')->execute([now(), $u2['id']]);
    $mfa = !empty($_SESSION['mfa']);
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int) $u2['id'], 'logia' => $dest, 'mfa' => $mfa];
    logia_recordar($dest);
    flash('Você passou para ' . logia_nombre($dest) . '.');
    redirect('dashboard');
}
// La Logia elegida queda recordada en el navegador (sólo para preseleccionarla en el ingreso).
function logia_recordar($slug) {
    if (count(logias_conf()) > 1 && !headers_sent()) setcookie('acacia_logia', $slug, ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
}
// Logia de este pedido: la de la sesión; en el ingreso, la elegida en el formulario (o la recordada).
function logia_del_pedido($path) {
    if (count(logias_conf()) < 2) return logia_principal();
    // El webhook de Telegram llega sin sesión: la Logia va en la dirección registrada (?logia=).
    // Una clave de Logia que no existe es 403 (no se cae a la principal: cada Logia valida su propio secret_token).
    if ($path === 'telegram/webhook') {
        if (!isset($_GET['logia'])) return logia_principal();
        if (!logia_slug_valido($_GET['logia'])) { http_response_code(403); exit; }
        return $_GET['logia'];
    }
    // El logo es público (pantalla de ingreso): sin sesión, la Logia puede venir en la dirección.
    if ($path === 'logo' && empty($_SESSION['uid']) && logia_slug_valido($_GET['logia'] ?? null)) return $_GET['logia'];
    $s = $_SESSION['logia'] ?? null;
    if ($path === 'login' && empty($_SESSION['uid'])) {
        if (is_post() && logia_slug_valido($_POST['logia'] ?? null) && empty($_SESSION['totp_uid'])) $_SESSION['logia_ingreso'] = $_POST['logia'];
        $s = $_SESSION['logia_ingreso'] ?? null;
    }
    if (!logia_slug_valido($s)) $s = logia_slug_valido($_COOKIE['acacia_logia'] ?? null) ? $_COOKIE['acacia_logia'] : logia_principal();
    return $s;
}
// Selector de Logia de la barra superior (sólo si el usuario tiene cuenta en más de una).
function logia_selector_html() {
    $d = logias_disponibles();
    if (count($d) < 2) return '';
    $op = ''; foreach ($d as $k => $v) $op .= '<option value="' . e($k) . '"' . ($k === logia_actual() ? ' selected' : '') . '>' . e($v) . '</option>';
    return '<form method="post" action="' . e(url('cambiar-logia')) . '" class="logia-sel" data-logia-sel>' . csrf_field()
        . '<label class="vh" for="sel-logia">Loja</label><select id="sel-logia" name="logia" title="Trocar de Loja">' . $op . '</select><noscript><button class="btn ghost sm">Trocar</button></noscript></form>';
}
