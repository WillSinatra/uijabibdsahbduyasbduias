<?php
// Águila Bicéfala: el asistente de Sistema Triangular.
// Sin IA (siempre disponible): ayuda de la pantalla actual (Guía de uso), búsqueda en la guía y una lista cerrada de consultas
// que leen la base con los permisos del usuario. Con IA (opcional, por Logia): detrás de la interfaz AguilaProveedor. Mientras no
// se apruebe un proveedor no se llama a ningún servicio: aguila_proveedor() devuelve null.

const AGUILA_HISTORIAL = 10;   // mensajes recientes de la conversación que recibiría el modelo
const AGUILA_FILAS = 50;       // filas máximas por consulta
const AGUILA_TEXTO_MAX = 1000; // caracteres máximos por pregunta
const AGUILA_RETENCION = 180;  // días que se guardan las conversaciones (las reportadas sin revisar, hasta que se revisan)

function aguila_puede() { return (bool) user() && can('sistema/aguila'); }
function aguila_presentacion() {
    $c = trim((string) setting('aguila_presentacion', ''));
    return 'Sou a Águia Bicéfala, a companheira do ' . cfg('app_name') . ($c !== '' ? ' e ' . $c : '') . '. Em que posso ajudar?';
}
function aguila_sin_permiso() { json_out(['error' => 'Você não tem permissão para usar a Águia Bicéfala.'], 403); }
function aguila_requiere() { if (!aguila_puede()) aguila_sin_permiso(); }

/* ---------- Texto: normalizar y buscar ---------- */
function aguila_norm($s) {
    $s = mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) $s, ENT_QUOTES, 'UTF-8')))));
    return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ã' => 'a', 'õ' => 'o', 'â' => 'a', 'ê' => 'e', 'ô' => 'o', 'à' => 'a', 'ç' => 'c']);
}
// Raíces de las palabras con contenido (sin «de», «la», «como»…): «cuotas» y «cuota» dan lo mismo.
function aguila_raices($q) {
    static $stop = ['que', 'como', 'cual', 'cuales', 'cuanto', 'cuantos', 'donde', 'cuando', 'para', 'por', 'con', 'sin', 'los', 'las', 'del', 'una', 'uno', 'unos',
        'mis', 'tus', 'sus', 'este', 'esta', 'esto', 'ese', 'esa', 'hay', 'tengo', 'tiene', 'puedo', 'quiero', 'necesito', 'hago', 'hacer', 'saber', 'ver', 'mi', 'me', 'le', 'el', 'la', 'de', 'en', 'y', 'o', 'a', 'es', 'se', 'un',
        'qual', 'quais', 'quanto', 'quantos', 'onde', 'quando', 'sem', 'com', 'os', 'as', 'do', 'da', 'dos', 'das', 'um', 'uma', 'meu', 'minha', 'meus', 'minhas', 'seu', 'sua', 'isso', 'isto', 'esse', 'essa', 'tenho', 'tem', 'posso', 'quero', 'preciso', 'faco', 'fazer', 'no', 'na', 'nos', 'nas', 'e', 'eu'];
    $r = [];
    foreach (preg_split('/[^a-z0-9]+/', aguila_norm($q)) as $w) {
        if (strlen($w) < 3 || in_array($w, $stop, true)) continue;
        $w = preg_replace('/(es|s)$/', '', $w);
        $r[] = strlen($w) > 6 ? substr($w, 0, 6) : $w;
    }
    return array_values(array_unique($r));
}
function aguila_puntaje(array $raices, $texto, $peso) {
    $t = ' ' . aguila_norm($texto); $p = 0;
    foreach ($raices as $r) if (str_contains($t, ' ' . $r) || ($r !== '' && strlen($r) >= 5 && str_contains($t, $r))) $p += $peso;
    return $p;
}

/* ---------- Guía de uso: tema de la pantalla actual y búsqueda ---------- */
// Pantalla actual (ruta relativa, como la del navegador) → [sección, tema] de la Guía de uso.
function aguila_tema_de($ruta) {
    $ruta = trim((string) preg_replace('/[?#].*$/', '', (string) $ruta), '/');
    if ($ruta === '') $ruta = 'dashboard';
    $mejor = null; $largo = -1;
    foreach (guia_secciones() as $sk => $s) foreach ($s[3] as $tk => $t) {
        $r = trim((string) preg_replace('/[?#].*$/', '', (string) $t[1]), '/');
        if ($r === '' || ($ruta !== $r && !str_starts_with($ruta, $r . '/'))) continue;
        if (strlen($r) > $largo) { $largo = strlen($r); $mejor = [$sk, $tk]; }
    }
    if ($mejor) return $mejor;
    // Sin tema exacto: el primero de la misma sección del sistema (por ejemplo, la ficha de un Hermano → Hermanos).
    $p1 = explode('/', $ruta)[0];
    foreach (guia_secciones() as $sk => $s) foreach ($s[3] as $tk => $t) if (explode('/', trim((string) $t[1], '/'))[0] === $p1) return [$sk, $tk];
    return null;
}
function aguila_bloque_guia($sk, $tk) {
    $s = guia_secciones()[$sk] ?? null; $t = $s[3][$tk] ?? null;
    if (!$t) return null;
    return ['tipo' => 'guia', 'titulo' => $s[0] . ' · ' . $t[0], 'resumen' => $t[2], 'url' => url("guia-de-uso/$sk/$tk"),
        'secciones' => array_map(fn($x) => ['titulo' => $x[0], 'html' => $x[1]], $t[3])];
}
function aguila_buscar_guia($q, $lim = 5) {
    $raices = aguila_raices($q); if (!$raices) return [];
    $res = [];
    foreach (guia_secciones() as $sk => $s) foreach ($s[3] as $tk => $t) {
        $p = aguila_puntaje($raices, $t[0], 5) + aguila_puntaje($raices, $t[2], 3);
        $mejor = null; $mp = 0;
        foreach ($t[3] as [$st, $sh]) { $x = aguila_puntaje($raices, $st, 2) + aguila_puntaje($raices, $sh, 1); $p += $x; if ($x > $mp) { $mp = $x; $mejor = [$st, $sh]; } }
        if ($p <= 0) continue;
        $frag = $mejor ? $mejor[0] . ': ' . mb_strimwidth(trim(html_entity_decode(strip_tags($mejor[1]), ENT_QUOTES, 'UTF-8')), 0, 160, '…') : $t[2];
        $res[] = ['p' => $p, 'titulo' => $s[0] . ' · ' . $t[0], 'fragmento' => $frag, 'tema' => "$sk/$tk", 'url' => url("guia-de-uso/$sk/$tk")];
    }
    usort($res, fn($a, $b) => $b['p'] <=> $a['p']);
    return array_map(fn($r) => array_diff_key($r, ['p' => 1]), array_slice($res, 0, $lim));
}

/* ---------- Consultas disponibles (lista cerrada, sin IA) ---------- */
// Cada consulta: título, grupo, descripción, palabras para reconocerla en una pregunta, permiso y función.
// 'hermano' => 'tesoreria' | 'asistencia': con permiso sobre todos se elige el Hermano; con acceso propio, se usa la cuenta del usuario.
function aguila_consultas() {
    return [
        'saldo' => ['titulo' => 'Saldo com a Tesouraria', 'grupo' => 'Tesouraria', 'desc' => 'Saldo de mensalidades e pagamentos: dívida pendente ou em dia.', 'palabras' => 'saldo devo divida conta corrente tesouraria debo deuda cuenta tesoreria', 'hermano' => 'tesoreria', 'fn' => 'aguila_q_saldo'],
        'deuda' => ['titulo' => 'Mensalidades em aberto', 'grupo' => 'Tesouraria', 'desc' => 'Quais mensalidades ficam sem cobrir com os pagamentos registrados.', 'palabras' => 'divida devo mensalidades atrasadas vencidas impagas abertas deuda cuotas', 'hermano' => 'tesoreria', 'fn' => 'aguila_q_deuda'],
        'ultimo_pago' => ['titulo' => 'Último pagamento', 'grupo' => 'Tesouraria', 'desc' => 'Data, valor e descrição do último pagamento registrado.', 'palabras' => 'ultimo pagamento paguei quando pago', 'hermano' => 'tesoreria', 'fn' => 'aguila_q_ultimo_pago'],
        'asistencia' => ['titulo' => 'Presença nas sessões', 'grupo' => 'Sessões', 'desc' => 'Porcentagem de presença total e do ano maçônico, e as últimas sessões.', 'palabras' => 'presenca frequencia fui faltei presente ausente sessoes asistencia tenidas', 'hermano' => 'asistencia', 'fn' => 'aguila_q_asistencia'],
        'proximas_tenidas' => ['titulo' => 'Próximas sessões', 'grupo' => 'Sessões', 'desc' => 'Sessões convocadas a partir de hoje.', 'palabras' => 'proxima sessao convocacao reuniao quando tenida', 'permiso' => fn() => can('tenidas/convocatorias'), 'fn' => 'aguila_q_proximas_tenidas'],
        'proximos_eventos' => ['titulo' => 'Próximos eventos', 'grupo' => 'Loja', 'desc' => 'Eventos do calendário a partir de hoje.', 'palabras' => 'evento calendario agenda proximo agape atividade', 'permiso' => fn() => can('logia/calendario'), 'fn' => 'aguila_q_proximos_eventos'],
        'cumpleanos' => ['titulo' => 'Aniversariantes do mês', 'grupo' => 'Loja', 'desc' => 'Irmãos ativos que fazem aniversário este mês.', 'palabras' => 'aniversario aniversariantes nascimento cumpleanos', 'fn' => 'aguila_q_cumpleanos'],
        'hermanos_activos' => ['titulo' => 'Irmãos ativos por grau', 'grupo' => 'Loja', 'desc' => 'Quantidade de Irmãos ativos de cada grau.', 'palabras' => 'irmaos ativos quantos quantidade grau mestres companheiros aprendizes', 'fn' => 'aguila_q_hermanos_activos'],
        'deudores' => ['titulo' => 'Irmãos com dívida', 'grupo' => 'Tesouraria', 'desc' => 'Irmãos ativos com saldo negativo, da maior para a menor dívida.', 'palabras' => 'devedores divida inadimplentes quem devem atrasados', 'permiso' => fn() => can('tesoreria/administracion'), 'fn' => 'aguila_q_deudores'],
        'saldo_tesoro' => ['titulo' => 'Saldo do Tesouro', 'grupo' => 'Tesouraria', 'desc' => 'Saldo atual do Tesouro da Loja.', 'palabras' => 'saldo tesouro caixa fundos loja dinheiro', 'permiso' => fn() => can('tesoreria/ver_todo'), 'fn' => 'aguila_q_saldo_tesoro'],
        'saldo_beneficencia' => ['titulo' => 'Saldo do Tronco de Beneficência', 'grupo' => 'Hospitalaria', 'desc' => 'Saldo atual do Tronco de Beneficência.', 'palabras' => 'tronco beneficencia hospitalaria solidariedade saldo', 'permiso' => fn() => can('hospitalia/beneficencia'), 'fn' => 'aguila_q_saldo_beneficencia'],
        'mis_tickets' => ['titulo' => is_admin() ? 'Chamados não fechados' : 'Meus chamados não fechados', 'grupo' => 'Central de ajuda', 'desc' => 'Chamados abertos ou respondidos da Central de ajuda.', 'palabras' => 'chamados tickets central ajuda consultas pedidos abertos', 'fn' => 'aguila_q_mis_tickets'],
        'estado_ticket' => ['titulo' => 'Status de um chamado', 'grupo' => 'Central de ajuda', 'desc' => 'Status, datas e resposta de um chamado da Central de ajuda.', 'palabras' => 'status estado chamado ticket responderam resposta', 'ticket' => true, 'fn' => 'aguila_q_estado_ticket'],
    ];
}
// Alcance del usuario para las consultas por Hermano: ['todo' => bool, 'propio' => hermano_id o 0].
function aguila_alcance($modo) {
    $hid = (int) (user()['hermano_id'] ?? 0);
    if ($modo === 'tesoreria') return ['todo' => can('tesoreria/detalle_todo'), 'propio' => $hid && can('tesoreria/detalle_propio') ? $hid : 0];
    if ($modo === 'asistencia') return ['todo' => can('tenidas/resumen'), 'propio' => $hid]; // la propia se ve en Inicio
    return ['todo' => false, 'propio' => 0];
}
function aguila_consulta_disponible(array $c) {
    if (!empty($c['hermano'])) { $a = aguila_alcance($c['hermano']); return $a['todo'] || $a['propio']; }
    return !isset($c['permiso']) || ($c['permiso'])();
}
function aguila_tickets_visibles($lim = 50) {
    return rows('SELECT id, referencia, asunto, estado, fecha, actualizado, respuesta, usuario_id FROM tickets' . (is_admin() ? '' : ' WHERE usuario_id = ?') . ' ORDER BY COALESCE(actualizado, fecha) DESC LIMIT ' . (int) $lim, is_admin() ? [] : [(int) user()['id']]);
}
// Lista para el panel: sólo las que el usuario puede usar, con sus parámetros.
function aguila_consultas_para_usuario() {
    $out = [];
    foreach (aguila_consultas() as $k => $c) {
        if (!aguila_consulta_disponible($c)) continue;
        $param = null;
        if (!empty($c['hermano'])) {
            $a = aguila_alcance($c['hermano']);
            if ($a['todo']) {
                $ops = array_map(fn($h) => [(int) $h['id'], nombre_h($h) . ($h['estado'] !== 'activo' ? ' (' . $h['estado'] . ')' : '')],
                    rows("SELECT id, apellido, nombres, estado FROM hermanos ORDER BY CASE WHEN estado = 'activo' THEN 0 ELSE 1 END, apellido, nombres"));
                $param = ['nombre' => 'hermano', 'etiqueta' => 'Irmão', 'opciones' => $ops, 'defecto' => $a['propio'] ?: null];
            }
        } elseif (!empty($c['ticket'])) {
            $ops = array_map(fn($t) => [(int) $t['id'], ($t['referencia'] ? $t['referencia'] . ' · ' : '') . $t['asunto'] . ' (' . $t['estado'] . ')'], aguila_tickets_visibles());
            if (!$ops) continue;
            $param = ['nombre' => 'ticket', 'etiqueta' => 'Ticket', 'opciones' => $ops, 'defecto' => $ops[0][0]];
        }
        $out[] = ['clave' => $k, 'titulo' => $c['titulo'], 'grupo' => $c['grupo'], 'desc' => $c['desc'], 'param' => $param, 'propia' => !empty($c['hermano']) && !$param];
    }
    return $out;
}
// Ejecuta una consulta con los permisos del usuario. Devuelve [resultado, hermano afectado] o lanza AguilaError.
class AguilaError extends RuntimeException {}
function aguila_ejecutar($clave, array $p) {
    $c = aguila_consultas()[$clave] ?? null;
    if (!$c) throw new AguilaError('Essa consulta não existe.');
    if (!aguila_consulta_disponible($c)) throw new AguilaError('Você não tem permissão para essa consulta.');
    $hid = null;
    if (!empty($c['hermano'])) {
        $a = aguila_alcance($c['hermano']);
        $pedido = (int) ($p['hermano'] ?? 0);
        if ($pedido && $pedido !== $a['propio'] && !$a['todo']) throw new AguilaError('Você só pode consultar sua própria conta.');
        $hid = $pedido ?: $a['propio'];
        if (!$hid) throw new AguilaError('Escolha um Irmão.');
        if (!row('SELECT id FROM hermanos WHERE id = ?', [$hid])) throw new AguilaError('Esse Irmão não existe no cadastro.');
        return [($c['fn'])($hid), $hid];
    }
    if (!empty($c['ticket'])) {
        $t = row('SELECT * FROM tickets WHERE id = ?', [(int) ($p['ticket'] ?? 0)]);
        if (!$t || (!is_admin() && (int) $t['usuario_id'] !== (int) user()['id'])) throw new AguilaError('Esse chamado não existe ou não é seu.');
        return [($c['fn'])($t), null];
    }
    return [($c['fn'])(), null];
}
function aguila_hermano_txt($hid) { $h = row('SELECT apellido, nombres FROM hermanos WHERE id = ?', [$hid]); return es_yo($hid) ? 'Sua conta' : nombre_h($h); }
function aguila_enlace($ruta, $texto) { return ['tipo' => 'enlaces', 'items' => [['texto' => $texto, 'url' => url($ruta)]]]; }

function aguila_q_saldo($hid) {
    $s = saldo_hermano($hid); $quien = aguila_hermano_txt($hid);
    $estado = $s < 0 ? 'dívida pendente' : ($s > 0 ? 'saldo a favor' : 'em dia');
    return ['texto' => "$quien: " . money($s) . " ($estado).", 'bloques' => [
        ['tipo' => 'kv', 'filas' => [['Saldo', money($s)], ['Estado', ucfirst($estado)], ['Débitos', money((float) val('SELECT COALESCE(SUM(monto), 0) FROM cuotas WHERE hermano_id = ?', [$hid]))],
            ['Pagamentos', money((float) val('SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE hermano_id = ?', [$hid]))]]],
        aguila_enlace(es_yo($hid) ? 'mis-aplomos' : "tesoreria/tesoro/hermano/$hid", 'Ver a conta corrente')]];
}
// Cuotas sin cubrir: los pagos se aplican a las cuotas más viejas primero.
function aguila_cuotas_impagas($hid) {
    $pagado = (float) val('SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE hermano_id = ?', [$hid]); $imp = [];
    foreach (rows("SELECT * FROM cuotas WHERE hermano_id = ? ORDER BY COALESCE(NULLIF(vencimiento, ''), periodo), id", [$hid]) as $c) {
        $m = (float) $c['monto'];
        if ($pagado >= $m) { $pagado -= $m; continue; }
        $imp[] = $c + ['falta' => $m - $pagado]; $pagado = 0;
    }
    return $imp;
}
function aguila_q_deuda($hid) {
    $imp = aguila_cuotas_impagas($hid); $quien = aguila_hermano_txt($hid);
    if (!$imp) return ['texto' => "$quien: não há mensalidades em aberto.", 'bloques' => [aguila_enlace(es_yo($hid) ? 'mis-aplomos' : "tesoreria/tesoro/hermano/$hid", 'Ver a conta corrente')]];
    $tot = array_sum(array_column($imp, 'falta'));
    return ['texto' => "$quien: " . count($imp) . ' mensalidade' . (count($imp) === 1 ? '' : 's') . ' sem cobrir, ' . money($tot) . ' no total.', 'bloques' => [
        ['tipo' => 'tabla', 'cols' => ['Período', 'Descrição', 'Vencimento', 'Falta'], 'filas' => array_map(fn($c) => [(string) $c['periodo'], (string) $c['concepto'], fdate($c['vencimiento']), money($c['falta'])], array_slice($imp, 0, AGUILA_FILAS))],
        aguila_enlace(es_yo($hid) ? 'mis-aplomos' : "tesoreria/tesoro/hermano/$hid", 'Ver a conta corrente')]];
}
function aguila_q_ultimo_pago($hid) {
    $p = row('SELECT * FROM pagos WHERE hermano_id = ? ORDER BY fecha DESC, id DESC LIMIT 1', [$hid]); $quien = aguila_hermano_txt($hid);
    if (!$p) return ['texto' => "$quien: não há pagamentos registrados.", 'bloques' => []];
    return ['texto' => "$quien: o último pagamento foi em " . fdate($p['fecha']) . ' de ' . money($p['monto']) . '.', 'bloques' => [
        ['tipo' => 'kv', 'filas' => [['Data', fdate($p['fecha'])], ['Valor', money($p['monto'])], ['Descrição', (string) $p['concepto']],
            ['Pagamentos no ano', (string) val('SELECT COUNT(*) FROM pagos WHERE hermano_id = ? AND fecha >= ?', [$hid, date('Y') . '-01-01'])]]],
        aguila_enlace(es_yo($hid) ? 'mis-aplomos' : "tesoreria/tesoro/hermano/$hid", 'Ver a conta corrente')]];
}
function aguila_q_asistencia($hid) {
    $a = asistencia_pct($hid); $ini = inicio_anio_masonico(); $a2 = asistencia_pct($hid, $ini); $quien = aguila_hermano_txt($hid);
    $ult = rows("SELECT t.fecha, t.tipo, a.presente, a.justificada FROM asistencias a JOIN tenidas t ON t.id = a.tenida_id WHERE a.hermano_id = ? AND t.estado = 'realizada' ORDER BY t.fecha DESC LIMIT 5", [$hid]);
    return ['texto' => "$quien: " . ($a === null ? 'sem sessões registradas.' : "$a% de presença" . ($a2 !== null ? " ($a2% no ano maçônico que começou em " . fdate($ini) . ')' : '') . '.'), 'bloques' => array_values(array_filter([
        ['tipo' => 'kv', 'filas' => [['Total', $a === null ? 's/d' : "$a%"], ['Ano maçônico', $a2 === null ? 's/d' : "$a2%"], ['Mínimo exigido', setting('asistencia_minima') ? setting('asistencia_minima') . '%' : '—']]],
        $ult ? ['tipo' => 'tabla', 'cols' => ['Data', 'Sessão', 'Presença'], 'filas' => array_map(fn($r) => [fdate($r['fecha']), (string) $r['tipo'], $r['presente'] ? 'Presente' : ($r['justificada'] ? 'Ausente justificado' : 'Ausente')], $ult)] : null,
        can('tenidas/resumen') ? aguila_enlace('tenidas/resumen?vista=hermano', 'Ver o resumo por Irmão') : null]))];
}
function aguila_q_proximas_tenidas() {
    $r = rows("SELECT * FROM tenidas WHERE estado = 'convocada' AND fecha >= ?" . (is_admin() ? '' : ' AND grado <= ' . user_grado()) . ' ORDER BY fecha, hora LIMIT 5', [today()]);
    if (!$r) return ['texto' => 'Não há sessões convocadas a partir de hoje.', 'bloques' => []];
    return ['texto' => 'A próxima é em ' . fdate($r[0]['fecha']) . ($r[0]['hora'] ? ' às ' . $r[0]['hora'] . ' h' : '') . '.', 'bloques' => [
        ['tipo' => 'tabla', 'cols' => ['Data', 'Hora', 'Tipo', 'Grau'], 'filas' => array_map(fn($t) => [fdate($t['fecha']), (string) $t['hora'], (string) $t['tipo'], grado($t['grado'])], $r)],
        aguila_enlace('tenidas/convocatorias', 'Ver as convocações')]];
}
function aguila_q_proximos_eventos() {
    $r = rows('SELECT fecha, hora, titulo, lugar FROM eventos WHERE fecha >= ? AND grado_min <= ? ORDER BY fecha, hora LIMIT 8', [today(), user_grado()]);
    if (!$r) return ['texto' => 'Não há eventos próximos no calendário.', 'bloques' => []];
    return ['texto' => count($r) . ' evento' . (count($r) === 1 ? '' : 's') . ' próximo' . (count($r) === 1 ? '' : 's') . '.', 'bloques' => [
        ['tipo' => 'tabla', 'cols' => ['Data', 'Hora', 'Evento', 'Local'], 'filas' => array_map(fn($e) => [fdate($e['fecha']), (string) $e['hora'], (string) $e['titulo'], (string) $e['lugar']], $r)],
        aguila_enlace('logia/calendario', 'Ver o calendário')]];
}
function aguila_q_cumpleanos() {
    $mes = date('m');
    $c = array_values(array_filter(rows("SELECT apellido, nombres, nacimiento FROM hermanos WHERE estado = 'activo' AND nacimiento IS NOT NULL AND nacimiento <> ''"), fn($x) => substr($x['nacimiento'], 5, 2) === $mes));
    usort($c, fn($a, $b) => strcmp(substr($a['nacimiento'], 8, 2), substr($b['nacimiento'], 8, 2)));
    if (!$c) return ['texto' => 'Ninguém faz aniversário em ' . MESES[(int) $mes] . '.', 'bloques' => []];
    return ['texto' => count($c) . ' Irmão' . (count($c) === 1 ? '' : 's') . ' faz' . (count($c) === 1 ? '' : 'em') . ' aniversário em ' . MESES[(int) $mes] . '.', 'bloques' => [
        ['tipo' => 'tabla', 'cols' => ['Dia', 'Irmão'], 'filas' => array_map(fn($x) => [substr($x['nacimiento'], 8, 2) . '/' . $mes, nombre_h($x)], $c)]]];
}
function aguila_q_hermanos_activos() {
    $by = array_column(rows("SELECT grado, COUNT(*) n FROM hermanos WHERE estado = 'activo' GROUP BY grado"), 'n', 'grado');
    return ['texto' => array_sum($by) . ' Irmãos ativos.', 'bloques' => [['tipo' => 'kv', 'filas' => [['Mestres', (string) ($by[3] ?? 0)], ['Companheiros', (string) ($by[2] ?? 0)], ['Aprendizes', (string) ($by[1] ?? 0)]]]]];
}
function aguila_q_deudores() {
    $d = [];
    foreach (rows("SELECT id, apellido, nombres FROM hermanos WHERE estado = 'activo'") as $x) { $s = saldo_hermano($x['id']); if ($s < 0) $d[] = [$x, -$s]; }
    usort($d, fn($a, $b) => $b[1] <=> $a[1]);
    if (!$d) return ['texto' => 'Nenhum Irmão ativo tem dívida.', 'bloques' => []];
    return ['texto' => count($d) . ' Irmãos ativos com dívida, ' . money(array_sum(array_column($d, 1))) . ' no total.', 'bloques' => [
        ['tipo' => 'tabla', 'cols' => ['Irmão', 'Dívida'], 'filas' => array_map(fn($x) => [nombre_h($x[0]), money($x[1])], array_slice($d, 0, AGUILA_FILAS))],
        aguila_enlace('tesoreria/administracion', 'Ir para Mensalidades e pagamentos')]];
}
function aguila_q_saldo_tesoro() { $s = saldo_cuenta('tesoro'); return ['texto' => 'Saldo do Tesouro: ' . money($s) . '.', 'bloques' => [aguila_enlace('tesoreria/tesoro', 'Ver o Tesouro')]]; }
function aguila_q_saldo_beneficencia() { $s = saldo_cuenta('beneficencia'); return ['texto' => 'Saldo do Tronco de Beneficência: ' . money($s) . '.', 'bloques' => [aguila_enlace('hospitalia/beneficencia', 'Ver o Tronco de Beneficência')]]; }
function aguila_q_mis_tickets() {
    $t = array_values(array_filter(aguila_tickets_visibles(200), fn($t) => $t['estado'] !== 'Cerrado'));
    if (!$t) return ['texto' => is_admin() ? 'Não há chamados não fechados.' : 'Você não tem chamados não fechados.', 'bloques' => [aguila_enlace('mesa-de-ayuda', 'Ir para a Central de ajuda')]];
    return ['texto' => count($t) . ' chamado' . (count($t) === 1 ? '' : 's') . ' não fechado' . (count($t) === 1 ? '' : 's') . '.', 'bloques' => [
        ['tipo' => 'tabla', 'cols' => ['Chamado', 'Assunto', 'Status', 'Atualizado'], 'filas' => array_map(fn($x) => [(string) ($x['referencia'] ?: '#' . $x['id']), (string) $x['asunto'], (string) $x['estado'], fdatetime($x['actualizado'] ?: $x['fecha'])], array_slice($t, 0, AGUILA_FILAS))],
        aguila_enlace('mesa-de-ayuda', 'Ir para a Central de ajuda')]];
}
function aguila_q_estado_ticket(array $t) {
    return ['texto' => 'O chamado ' . ($t['referencia'] ?: '#' . $t['id']) . ' está ' . mb_strtolower((string) $t['estado']) . '.', 'bloques' => [
        ['tipo' => 'kv', 'filas' => array_values(array_filter([['Assunto', (string) $t['asunto']], ['Status', (string) $t['estado']], ['Aberto', fdatetime($t['fecha'])], ['Última novidade', fdatetime($t['actualizado'] ?: $t['fecha'])],
            $t['respuesta'] ? ['Resposta', mb_strimwidth((string) $t['respuesta'], 0, 400, '…')] : null]))],
        aguila_enlace('mesa-de-ayuda/ver?id=' . (int) $t['id'], 'Abrir o chamado')]];
}

/* ---------- Conversación con IA (opcional): interfaz del proveedor ---------- */
// Cualquier proveedor implementa esta interfaz. Recibe sólo lo necesario y nunca accede a la base: para leer datos llama a
// $herramienta(clave, parámetros), que ejecuta una de las consultas de arriba con los permisos del usuario.
interface AguilaProveedor {
    public function nombre(): string;
    // $pedido = ['pregunta' => string, 'historial' => [['rol' => 'usuario'|'aguila', 'texto' => string]…], 'pantalla' => ['ruta', 'titulo', 'guia'],
    //            'herramientas' => [['clave', 'titulo', 'desc', 'param']…]] → ['texto' => string, 'tokens_entrada' => int, 'tokens_salida' => int]
    // Si el servicio falla, lanza una excepción: el panel avisa y siguen las opciones sin IA.
    public function responder(array $pedido, callable $herramienta): array;
}
// Proveedor elegido en config.php ('aguila' => ['proveedor' => …]). Ninguno está aprobado todavía: sin proveedor, null.
// 'eco' es una prueba local (no sale del servidor) para probar cupo, límites y registro.
function aguila_proveedor(): ?AguilaProveedor {
    $p = (string) ((cfg('aguila') ?: [])['proveedor'] ?? '');
    return $p === 'eco' ? new AguilaProveedorEco() : null;
}
final class AguilaProveedorEco implements AguilaProveedor {
    public function nombre(): string { return 'Teste local (eco)'; }
    public function responder(array $pedido, callable $herramienta): array {
        if (str_contains(aguila_norm($pedido['pregunta']), 'fall')) throw new RuntimeException('falha simulada');
        $txt = 'Teste local: recebi «' . mb_strimwidth($pedido['pregunta'], 0, 80, '…') . '» de ' . ($pedido['pantalla']['titulo'] ?: 'o sistema') . ', com ' . count($pedido['historial']) . ' mensagens de histórico e ' . count($pedido['herramientas']) . ' consultas permitidas.';
        if (in_array('saldo', array_column($pedido['herramientas'], 'clave'), true) && str_contains(aguila_norm($pedido['pregunta']), 'saldo')) { $r = $herramienta('saldo', []); $txt .= ' ' . ($r['texto'] ?? $r['error'] ?? ''); }
        return ['texto' => $txt, 'tokens_entrada' => 100, 'tokens_salida' => 30];
    }
}
function aguila_ia_estado() {
    if (!setting('aguila_ia')) return 'apagada';
    return aguila_proveedor() ? 'activa' : 'sin_proveedor';
}
function aguila_ia_cupo() { return max(0, (int) setting('aguila_ia_cupo', 500)); }
function aguila_ia_usados($mes = null) { return (int) val("SELECT COUNT(*) FROM aguila_uso WHERE tipo = 'ia' AND fecha >= ?", [($mes ?: date('Y-m')) . '-01']); }
// Reserva un pedido a la IA respetando el cupo mensual y los límites por minuto (bajo bloqueo, para que dos pedidos a la vez no los pasen).
// Devuelve el id de uso reservado, o [motivo, texto] si no hay lugar.
function aguila_ia_reservar($uid) {
    [$ok, $r] = con_bloqueo('aguila-ia', function () use ($uid) {
        $hace = date('Y-m-d H:i:s', time() - 60);
        if (aguila_ia_usados() >= aguila_ia_cupo()) return ['cupo', 'Esgotou-se a cota mensal da conversa com IA desta Loja (' . aguila_ia_cupo() . ' pedidos). Volta a ficar disponível no mês que vem.'];
        if ((int) val("SELECT COUNT(*) FROM aguila_uso WHERE tipo = 'ia' AND usuario_id = ? AND fecha >= ?", [$uid, $hace]) >= max(1, (int) setting('aguila_ia_minuto', 5)))
            return ['minuto', 'Você está perguntando com muita frequência. Aguarde um minuto para a próxima pergunta à IA.'];
        if ((int) val("SELECT COUNT(*) FROM aguila_uso WHERE tipo = 'ia' AND fecha >= ?", [$hace]) >= max(1, (int) setting('aguila_ia_minuto_logia', 20)))
            return ['minuto', 'A Loja está fazendo muitas perguntas à IA neste momento. Tente de novo em um minuto.'];
        return insert('aguila_uso', ['usuario_id' => $uid, 'fecha' => now(), 'tipo' => 'ia', 'clave' => 'conversacion', 'resultado' => 'en_curso']);
    });
    return $ok ? $r : ['minuto', 'Há outra pergunta em andamento. Tente de novo em alguns segundos.'];
}

/* ---------- Historial ---------- */
function aguila_conv($id) { return $id ? row('SELECT * FROM aguila_conversaciones WHERE id = ? AND usuario_id = ?', [(int) $id, (int) user()['id']]) : null; }
function aguila_conv_asegurar($id, $titulo) {
    if ($c = aguila_conv($id)) { update('aguila_conversaciones', ['ultima' => now()], $c['id']); return (int) $c['id']; }
    return (int) insert('aguila_conversaciones', ['usuario_id' => (int) user()['id'], 'inicio' => now(), 'ultima' => now(), 'titulo' => mb_strimwidth($titulo, 0, 80, '…')]);
}
function aguila_msg($conv, $rol, $tipo, $texto, array $datos = [], $pantalla = '') {
    return (int) insert('aguila_mensajes', ['conversacion_id' => $conv, 'usuario_id' => (int) user()['id'], 'fecha' => now(), 'rol' => $rol, 'tipo' => $tipo,
        'texto' => mb_substr((string) $texto, 0, 4000), 'datos' => $datos ? json_encode($datos, JSON_UNESCAPED_UNICODE) : null, 'pantalla' => mb_substr((string) $pantalla, 0, 255)]);
}
function aguila_msg_json(array $m) {
    return ['id' => (int) $m['id'], 'rol' => $m['rol'], 'tipo' => $m['tipo'], 'texto' => $m['texto'], 'fecha' => fdatetime($m['fecha']),
        'bloques' => $m['datos'] ? (json_decode($m['datos'], true)['bloques'] ?? []) : [], 'valoracion' => $m['valoracion'] !== null ? (int) $m['valoracion'] : 0, 'reportado' => (bool) $m['reporte_fecha']];
}
// Respuesta del Águila: se guarda en la conversación y se devuelve al panel.
function aguila_responder($conv, $tipo, $texto, array $bloques, $pantalla, array $extra = []) {
    $id = aguila_msg($conv, 'aguila', $tipo, $texto, ['bloques' => $bloques], $pantalla);
    json_out(['conv' => $conv, 'mensaje' => aguila_msg_json(row('SELECT * FROM aguila_mensajes WHERE id = ?', [$id]))] + $extra);
}
function aguila_uso($tipo, $clave, $resultado) { insert('aguila_uso', ['usuario_id' => (int) user()['id'], 'fecha' => now(), 'tipo' => $tipo, 'clave' => $clave, 'resultado' => $resultado]); }
function aguila_pantalla_txt() { return mb_substr(trim((string) post('pantalla')), 0, 255); }
function aguila_limpiar() {
    $lim = date('Y-m-d H:i:s', strtotime('-' . AGUILA_RETENCION . ' days')); $n = 0;
    foreach (rows("SELECT id FROM aguila_conversaciones WHERE ultima < ? AND id NOT IN (SELECT conversacion_id FROM aguila_mensajes WHERE reporte_fecha IS NOT NULL AND COALESCE(reporte_estado, 'pendiente') = 'pendiente')", [$lim]) as $c) {
        q('DELETE FROM aguila_mensajes WHERE conversacion_id = ?', [$c['id']]); q('DELETE FROM aguila_conversaciones WHERE id = ?', [$c['id']]); $n++;
    }
    q('DELETE FROM aguila_uso WHERE fecha < ?', [date('Y-m-d', strtotime('-400 days'))]);
    return $n;
}

/* ---------- Rutas del panel (todas con sesión y permiso «sistema/aguila»; las que escriben, con CSRF) ---------- */
// GET /ui/aguila/consultas
function p_aguila_consultas() {
    aguila_requiere();
    json_out(['consultas' => aguila_consultas_para_usuario(), 'ia' => aguila_ia_estado()]);
}
// POST /ui/aguila/consulta  (clave, hermano|ticket, conv, pantalla)
function p_aguila_consulta() {
    aguila_requiere(); csrf_check_json();
    $clave = (string) post('clave'); $c = aguila_consultas()[$clave] ?? null;
    try {
        [$res, $hid] = aguila_ejecutar($clave, ['hermano' => post('hermano'), 'ticket' => post('ticket')]);
    } catch (AguilaError $e) {
        audit('consultar', 'aguila', null, 'rechazada: ' . ($c['titulo'] ?? $clave) . ' — ' . $e->getMessage(), null, (int) post('hermano') ?: null);
        json_out(['error' => $e->getMessage()], 403);
    }
    $titulo = $c['titulo'] . ($hid && !es_yo($hid) ? ' · ' . nombre_h(row('SELECT apellido, nombres FROM hermanos WHERE id = ?', [$hid])) : '');
    $conv = aguila_conv_asegurar(post('conv'), $titulo);
    $mid = aguila_msg($conv, 'usuario', 'consulta', $titulo, ['clave' => $clave], aguila_pantalla_txt());
    audit('consultar', 'aguila', $mid, $titulo, null, $hid);
    aguila_uso('consulta', $clave, 'ok');
    aguila_responder($conv, 'consulta', $res['texto'], $res['bloques'], aguila_pantalla_txt(), ['pregunta' => aguila_msg_json(row('SELECT * FROM aguila_mensajes WHERE id = ?', [$mid]))]);
}
// POST /ui/aguila/ayuda  (pantalla o tema «sección/tema», conv)
function p_aguila_ayuda() {
    aguila_requiere(); csrf_check_json();
    $tema = (string) post('tema');
    $st = preg_match('#^([a-z0-9-]+)/([a-z0-9-]+)$#', $tema, $m) ? [$m[1], $m[2]] : aguila_tema_de(post('ruta'));
    $b = $st ? aguila_bloque_guia($st[0], $st[1]) : null;
    $preg = $tema ? 'Guia: ' . ($b['titulo'] ?? $tema) : 'Ajuda desta tela' . (post('titulo') ? ' (' . mb_substr((string) post('titulo'), 0, 80) . ')' : '');
    $conv = aguila_conv_asegurar(post('conv'), $preg);
    $mid = aguila_msg($conv, 'usuario', 'ayuda', $preg, [], aguila_pantalla_txt());
    audit('ayuda', 'aguila', $mid, $preg);
    aguila_uso('ayuda', $st ? implode('/', $st) : 'sin_tema', $b ? 'ok' : 'sin_tema');
    $preguntaJ = ['pregunta' => aguila_msg_json(row('SELECT * FROM aguila_mensajes WHERE id = ?', [$mid]))];
    if (!$b) aguila_responder($conv, 'ayuda', 'Não encontrei instruções para esta tela no Guia de uso. Tente «Buscar no guia» ou abra um chamado na Central de ajuda.', [aguila_enlace('guia-de-uso', 'Abrir o Guia de uso')], aguila_pantalla_txt(), $preguntaJ);
    aguila_responder($conv, 'ayuda', $b['resumen'], [$b], aguila_pantalla_txt(), $preguntaJ);
}
// POST /ui/aguila/buscar  (q, conv)
function p_aguila_buscar() {
    aguila_requiere(); csrf_check_json();
    $q = mb_substr(trim((string) post('q')), 0, 200);
    if ($q === '') json_out(['error' => 'Escreva o que você quer buscar.'], 422);
    $conv = aguila_conv_asegurar(post('conv'), 'Buscar: ' . $q);
    $mid = aguila_msg($conv, 'usuario', 'busqueda', 'Buscar no guia: ' . $q, [], aguila_pantalla_txt());
    audit('buscar', 'aguila', $mid, $q);
    $r = aguila_buscar_guia($q);
    aguila_uso('busqueda', 'guia', $r ? 'ok' : 'sin_resultados');
    aguila_responder($conv, 'busqueda', $r ? 'Isto encontrei no Guia de uso:' : 'Não encontrei nada no Guia de uso com essas palavras. Tente outras ou abra um chamado na Central de ajuda.',
        $r ? [['tipo' => 'resultados_guia', 'items' => $r]] : [aguila_enlace('mesa-de-ayuda/nuevo', 'Abrir um chamado')], aguila_pantalla_txt(), ['pregunta' => aguila_msg_json(row('SELECT * FROM aguila_mensajes WHERE id = ?', [$mid]))]);
}
// Sin IA: sugiere las consultas que coinciden con la pregunta y lo que hay en la guía.
function aguila_sin_ia($texto) {
    $raices = aguila_raices($texto); $sug = [];
    foreach (aguila_consultas_para_usuario() as $c) {
        $def = aguila_consultas()[$c['clave']];
        $p = aguila_puntaje($raices, $def['palabras'], 2) + aguila_puntaje($raices, $c['titulo'], 2);
        if ($p > 0) $sug[] = [$p, ['clave' => $c['clave'], 'titulo' => $c['titulo']]];
    }
    usort($sug, fn($a, $b) => $b[0] <=> $a[0]);
    $b = [];
    if ($sug) $b[] = ['tipo' => 'sugerencias', 'items' => array_column(array_slice($sug, 0, 3), 1)];
    if ($g = aguila_buscar_guia($texto, 3)) $b[] = ['tipo' => 'resultados_guia', 'items' => $g];
    return $b;
}
// POST /ui/aguila/mensaje  (texto, conv, ruta, titulo)
function p_aguila_mensaje() {
    aguila_requiere(); csrf_check_json();
    $texto = trim((string) post('texto'));
    if ($texto === '') json_out(['error' => 'Escreva sua pergunta.'], 422);
    if (mb_strlen($texto) > AGUILA_TEXTO_MAX) json_out(['error' => 'A pergunta pode ter até ' . AGUILA_TEXTO_MAX . ' caracteres.'], 422);
    $conv = aguila_conv_asegurar(post('conv'), $texto);
    $mid = aguila_msg($conv, 'usuario', 'texto', $texto, [], aguila_pantalla_txt());
    audit('preguntar', 'aguila', $mid, mb_strimwidth($texto, 0, 200, '…'));
    $preguntaJ = ['pregunta' => aguila_msg_json(row('SELECT * FROM aguila_mensajes WHERE id = ?', [$mid]))];
    $estado = aguila_ia_estado(); $aviso = '';
    if ($estado === 'activa') {
        $res = aguila_ia_reservar((int) user()['id']);
        if (is_int($res)) {
            $prov = aguila_proveedor(); $t0 = microtime(true);
            try {
                $r = $prov->responder(aguila_ia_pedido($conv, $texto), 'aguila_ia_herramienta');
                update('aguila_uso', ['resultado' => 'ok', 'tokens_entrada' => (int) ($r['tokens_entrada'] ?? 0), 'tokens_salida' => (int) ($r['tokens_salida'] ?? 0), 'ms' => (int) round((microtime(true) - $t0) * 1000)], $res);
                aguila_responder($conv, 'ia', (string) $r['texto'], [], aguila_pantalla_txt(), $preguntaJ + ['ia' => $estado]);
            } catch (Throwable $e) {
                update('aguila_uso', ['resultado' => 'error', 'ms' => (int) round((microtime(true) - $t0) * 1000)], $res);
                registro('error', 'aguila', 'A conversa com IA falhou (' . $prov->nombre() . '): ' . $e->getMessage());
                $aviso = 'A conversa com IA não respondeu. Enquanto isso, isto posso fazer sem IA:';
            }
        } else { aguila_uso('ia_rechazo', $res[0], 'rechazado'); $aviso = $res[1] . ' Enquanto isso, isto posso fazer sem IA:'; }
    } elseif ($estado === 'sin_proveedor') $aviso = 'A conversa com IA está ativada nesta Loja, mas ainda não foi escolhido o serviço que a responde. Enquanto isso, isto posso fazer sem IA:';
    else $aviso = 'Nesta Loja a conversa livre com IA não está ativada. Isto é o que posso fazer sem IA:';
    $b = aguila_sin_ia($texto);
    aguila_uso('sin_ia', 'mensaje', $b ? 'ok' : 'sin_resultados');
    if (!$b) $b = [['tipo' => 'enlaces', 'items' => [['texto' => 'Abrir um chamado na Central de ajuda', 'url' => url('mesa-de-ayuda/nuevo')]]]];
    aguila_responder($conv, 'sin_ia', $aviso . ($b && $b[0]['tipo'] !== 'enlaces' ? '' : ' não encontrei consultas nem temas do guia com essas palavras.'), $b, aguila_pantalla_txt(), $preguntaJ + ['ia' => $estado]);
}
// Lo que recibiría el modelo: la pregunta, el historial reciente, la pantalla y la lista de consultas permitidas (no los datos).
function aguila_ia_pedido($conv, $texto) {
    $hist = array_reverse(rows('SELECT rol, texto FROM aguila_mensajes WHERE conversacion_id = ? ORDER BY id DESC LIMIT ' . (AGUILA_HISTORIAL + 1), [$conv]));
    array_pop($hist); // la pregunta actual va aparte
    $st = aguila_tema_de(post('ruta'));
    return ['pregunta' => $texto, 'historial' => array_map(fn($m) => ['rol' => $m['rol'], 'texto' => mb_substr((string) $m['texto'], 0, 1000)], $hist),
        'pantalla' => ['ruta' => (string) post('ruta'), 'titulo' => (string) post('titulo'), 'guia' => $st ? implode('/', $st) : null],
        'herramientas' => array_map(fn($c) => ['clave' => $c['clave'], 'titulo' => $c['titulo'], 'desc' => $c['desc'], 'param' => $c['param'] ? $c['param']['nombre'] : null], aguila_consultas_para_usuario())];
}
function aguila_ia_herramienta($clave, array $p) {
    try { [$r, $hid] = aguila_ejecutar((string) $clave, $p); audit('consultar', 'aguila', null, 'IA: ' . (aguila_consultas()[$clave]['titulo'] ?? $clave), null, $hid); aguila_uso('consulta', $clave, 'ok_ia'); return $r; }
    catch (AguilaError $e) { return ['error' => $e->getMessage()]; }
}
// GET /ui/aguila/conversaciones
function p_aguila_conversaciones() {
    aguila_requiere();
    json_out(['conversaciones' => array_map(fn($c) => ['id' => (int) $c['id'], 'titulo' => $c['titulo'], 'fecha' => fdatetime($c['ultima']), 'hace' => hace($c['ultima']), 'n' => (int) $c['n']],
        rows('SELECT c.*, (SELECT COUNT(*) FROM aguila_mensajes m WHERE m.conversacion_id = c.id) n FROM aguila_conversaciones c WHERE c.usuario_id = ? ORDER BY c.ultima DESC, c.id DESC LIMIT 30', [(int) user()['id']]))]);
}
// GET /ui/aguila/conversacion?id=  (sólo las propias)
function p_aguila_conversacion() {
    aguila_requiere();
    $c = aguila_conv((int) get('id'));
    if (!$c) json_out(['error' => 'Essa conversa não existe.'], 404);
    json_out(['conv' => (int) $c['id'], 'titulo' => $c['titulo'], 'mensajes' => array_map('aguila_msg_json', rows('SELECT * FROM aguila_mensajes WHERE conversacion_id = ? ORDER BY id', [$c['id']]))]);
}
// POST /ui/aguila/conversacion/borrar  (id)
function p_aguila_conversacion_borrar() {
    aguila_requiere(); csrf_check_json();
    $c = aguila_conv((int) post('id'));
    if (!$c) json_out(['error' => 'Essa conversa não existe.'], 404);
    q('DELETE FROM aguila_mensajes WHERE conversacion_id = ?', [$c['id']]); q('DELETE FROM aguila_conversaciones WHERE id = ?', [$c['id']]);
    audit('borrar', 'aguila_conversaciones', $c['id'], 'conversa do histórico: ' . $c['titulo']);
    json_out(['ok' => true]);
}
function aguila_msg_propio_aguila($id) {
    $m = row("SELECT * FROM aguila_mensajes WHERE id = ? AND usuario_id = ? AND rol = 'aguila'", [(int) $id, (int) user()['id']]);
    if (!$m) json_out(['error' => 'Essa resposta não existe.'], 404);
    return $m;
}
// POST /ui/aguila/valorar  (id, valor: 1, -1 o 0 para quitar)
function p_aguila_valorar() {
    aguila_requiere(); csrf_check_json();
    $m = aguila_msg_propio_aguila(post('id'));
    $v = (int) post('valor'); $v = $v > 0 ? 1 : ($v < 0 ? -1 : null);
    update('aguila_mensajes', ['valoracion' => $v], $m['id']);
    audit('valorar', 'aguila', $m['id'], $v === 1 ? 'útil' : ($v === -1 ? 'não útil' : 'avaliação removida'));
    json_out(['ok' => true, 'valoracion' => (int) $v]);
}
// POST /ui/aguila/reportar  (id, motivo)
function p_aguila_reportar() {
    aguila_requiere(); csrf_check_json();
    $m = aguila_msg_propio_aguila(post('id'));
    $motivo = mb_substr(trim((string) post('motivo')), 0, 500);
    if ($motivo === '') json_out(['error' => 'Conte-nos o que estava errado na resposta.'], 422);
    if ($m['reporte_fecha']) json_out(['error' => 'Você já reportou esta resposta.'], 409);
    update('aguila_mensajes', ['reporte' => $motivo, 'reporte_fecha' => now(), 'reporte_estado' => 'pendiente'], $m['id']);
    audit('reportar', 'aguila', $m['id'], $motivo);
    foreach (rows("SELECT id FROM usuarios WHERE rol = 'admin' AND activo = 1 AND id <> ?", [(int) user()['id']]) as $a)
        avisar('sistema/aguila', 'reporte', $a['id'], 'Resposta da Águia reportada', mb_strimwidth($motivo, 0, 120, '…'), 'Águia Bicéfala', 'Reporte', 'sistema/aguila-reportes?vista=reportes');
    json_out(['ok' => true]);
}

/* ---------- Sistema → Águila Bicéfala: consumo y reportes ---------- */
function p_aguila_admin() {
    require_perm('sistema/aguila-reportes');
    if (is_post()) {
        csrf_check();
        $m = row('SELECT * FROM aguila_mensajes WHERE id = ? AND reporte_fecha IS NOT NULL', [(int) post('id')]);
        if ($m && in_array(post('accion'), ['revisado', 'pendiente'], true)) {
            update('aguila_mensajes', ['reporte_estado' => post('accion'), 'revisado_por' => post('accion') === 'revisado' ? (int) user()['id'] : null], $m['id']);
            audit('editar', 'aguila', $m['id'], 'reporte marcado como ' . post('accion'));
            flash(post('accion') === 'revisado' ? 'Reporte marcado como revisado.' : 'Reporte marcado como pendente.');
        }
        redirect('sistema/aguila-reportes?vista=reportes');
    }
    $mes = preg_match('/^\d{4}-\d{2}$/', (string) get('mes')) ? get('mes') : date('Y-m');
    $d = "$mes-01"; $h = date('Y-m-d', strtotime("$d +1 month"));
    $cnt = fn($w, $p = []) => (int) val("SELECT COUNT(*) FROM aguila_uso WHERE fecha >= ? AND fecha < ? AND $w", array_merge([$d, $h], $p));
    $ia = aguila_ia_estado(); $prov = aguila_proveedor();
    $usIa = aguila_ia_usados($mes); $cupo = aguila_ia_cupo();
    $val = row("SELECT SUM(CASE WHEN valoracion = 1 THEN 1 ELSE 0 END) mas, SUM(CASE WHEN valoracion = -1 THEN 1 ELSE 0 END) menos FROM aguila_mensajes WHERE fecha >= ? AND fecha < ?", [$d, $h]);
    $pend = (int) val("SELECT COUNT(*) FROM aguila_mensajes WHERE reporte_fecha IS NOT NULL AND COALESCE(reporte_estado, 'pendiente') = 'pendiente'");
    $tabs = '<div class="tabs">' . implode('', array_map(fn($k, $l) => '<a class="tab' . ((get('vista') ?: 'consumo') === $k ? ' active' : '') . '" href="' . e(url('sistema/aguila-reportes?vista=' . $k . '&mes=' . $mes)) . '">' . $l . '</a>',
        ['consumo', 'reportes'], ['Consumo', 'Reportes' . ($pend ? ' <b class="pill">' . $pend . '</b>' : '')])) . '</div>';
    $meses = ''; for ($i = 0; $i < 12; $i++) { $mm = date('Y-m', strtotime("first day of -$i month")); $meses .= '<option value="' . $mm . '"' . ($mm === $mes ? ' selected' : '') . '>' . MESES[(int) substr($mm, 5)] . ' ' . substr($mm, 0, 4) . '</option>'; }
    $filtro = '<form method="get" class="toolbar"><input type="hidden" name="vista" value="' . e(get('vista') ?: 'consumo') . '"><label class="inline">Mês <select name="mes" onchange="this.form.submit()">' . $meses . '</select></label></form>';
    $out = '<div class="form-wrap">' . $tabs . $filtro;
    if (get('vista') === 'reportes') {
        $rs = rows("SELECT m.*, u.email, hh.apellido, hh.nombres, (SELECT p.texto FROM aguila_mensajes p WHERE p.conversacion_id = m.conversacion_id AND p.id < m.id AND p.rol = 'usuario' ORDER BY p.id DESC LIMIT 1) pregunta
            FROM aguila_mensajes m LEFT JOIN usuarios u ON u.id = m.usuario_id LEFT JOIN hermanos hh ON hh.id = u.hermano_id WHERE m.reporte_fecha IS NOT NULL ORDER BY CASE WHEN COALESCE(m.reporte_estado, 'pendiente') = 'pendiente' THEN 0 ELSE 1 END, m.reporte_fecha DESC LIMIT 200");
        $body = array_map(fn($r) => [e(fdatetime($r['reporte_fecha'])), e($r['apellido'] ? nombre_h($r) : $r['email']), e(mb_strimwidth((string) $r['pregunta'], 0, 140, '…')), e(mb_strimwidth((string) $r['texto'], 0, 200, '…')),
            '<b>' . e($r['reporte']) . '</b>', ($r['reporte_estado'] === 'revisado' ? badge('Revisado', 'green') : badge('Pendente', 'gold')),
            '<form method="post">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="accion" value="' . ($r['reporte_estado'] === 'revisado' ? 'pendiente' : 'revisado') . '"><button class="btn ghost sm">' . ($r['reporte_estado'] === 'revisado' ? 'Reabrir' : 'Marcar como revisado') . '</button></form>'], $rs);
        $out .= '<section class="card panel"><div class="panel-head"><h3>Respostas reportadas</h3><small class="muted">Só se vê a conversa do que o Irmão reportou</small></div>' . table_html(['Data', 'Irmão', 'Pergunta', 'Resposta', 'Motivo', 'Status', ''], $body, 'Não há respostas reportadas.') . '</section>';
    } else {
        $out .= '<div class="cards k4">' . card('Consultas', (string) $cnt("tipo = 'consulta'"), 'Consultas fixas, sem IA') . card('Ajuda e buscas', (string) $cnt("tipo IN ('ayuda', 'busqueda', 'sin_ia')"), 'Guia de uso e perguntas sem IA')
            . card('Conversa com IA', $usIa . ' / ' . $cupo, ['apagada' => 'Desativada', 'sin_proveedor' => 'Ativada, sem provedor escolhido', 'activa' => 'Ativa · ' . ($prov ? $prov->nombre() : '')][$ia] . ($cnt("tipo = 'ia_rechazo'") ? ' · ' . $cnt("tipo = 'ia_rechazo'") . ' rejeitadas por limite' : ''), $cupo && $usIa >= $cupo ? 'red' : '')
            . card('Avaliações', '👍 ' . (int) $val['mas'] . ' · 👎 ' . (int) $val['menos'], $pend . ' reporte' . ($pend === 1 ? '' : 's') . ' sem revisar', $pend ? 'red' : '', 'sistema/aguila-reportes?vista=reportes') . '</div>';
        $porClave = rows("SELECT clave, COUNT(*) n FROM aguila_uso WHERE tipo = 'consulta' AND fecha >= ? AND fecha < ? GROUP BY clave ORDER BY n DESC", [$d, $h]);
        $cs = aguila_consultas();
        $out .= '<div class="two-col"><section class="card panel"><div class="panel-head"><h3>Consultas mais usadas</h3></div>' . table_html(['Consulta', 'Vezes'], array_map(fn($r) => [e($cs[$r['clave']]['titulo'] ?? $r['clave']), (int) $r['n']], $porClave), 'Ainda não foram usadas consultas este mês.') . '</section>';
        $ias = rows("SELECT resultado, COUNT(*) n, COALESCE(SUM(tokens_entrada), 0) te, COALESCE(SUM(tokens_salida), 0) ts FROM aguila_uso WHERE tipo = 'ia' AND fecha >= ? AND fecha < ? GROUP BY resultado", [$d, $h]);
        $out .= '<section class="card panel"><div class="panel-head"><h3>Conversa com IA</h3></div><div class="sec-body"><ul class="info-list kv-list">'
            . '<li><span class="muted">Status</span><b>' . e(['apagada' => 'Desativada (Configuração → Águia Bicéfala)', 'sin_proveedor' => 'Ativada, mas falta escolher o provedor', 'activa' => 'Ativa'][$ia]) . '</b></li>'
            . '<li><span class="muted">Cota mensal</span><b>' . $usIa . ' de ' . $cupo . ' pedidos</b></li>'
            . '<li><span class="muted">Limite por minuto</span><b>' . (int) setting('aguila_ia_minuto', 5) . ' por Irmão · ' . (int) setting('aguila_ia_minuto_logia', 20) . ' por Loja</b></li>';
        foreach ($ias as $r) $out .= '<li><span class="muted">' . e(['ok' => 'Respondidas', 'error' => 'Falhas do serviço', 'en_curso' => 'Em andamento'][$r['resultado']] ?? $r['resultado']) . '</span><b>' . (int) $r['n'] . ($r['te'] ? ' · ' . number_format((int) $r['te'] + (int) $r['ts'], 0, ',', '.') . ' tokens' : '') . '</b></li>';
        $out .= '</ul></div></section></div>';
    }
    page('Águia Bicéfala', $out . '</div>');
}

/* ---------- Águila ilustrada (PNG en capas) ----------
   Imagen: escudo del Imperio de Austria (1815), lámina de Hugo Gerard Ströhl, «Wappenrolle Österreich-Ungarns»; dominio público
   (Wikimedia Commons, «Wappen Kaisertum Österreich 1815 (Klein).png»). Se guarda en el proyecto: no se carga de ningún servicio externo.
   public/assets/aguila-capas.png es una tira vertical de 6 capas del mismo tamaño (cuerpo, ala izquierda, ala derecha, cabeza izquierda,
   cabeza derecha, corona) que se apilan para animarlas por separado: alas (.plegada), cabezas (giran con --giro) y brillo de la corona. */
function aguila_ilustracion(string $clase = ''): string {
    $capas = '';
    foreach (['cuerpo', 'ala-i', 'ala-d', 'cab-i', 'cab-d', 'corona'] as $k) $capas .= '<i class="agbpng-' . $k . '"></i>';
    return '<span class="agbpng' . ($clase !== '' ? ' ' . e($clase) : '') . '" aria-hidden="true">' . $capas . '</span>';
}

/* ---------- Panel y botón (HTML que va en la barra superior) ---------- */
function aguila_boton_html() {
    if (!aguila_puede()) return '';
    return '<button type="button" class="icon-btn agb-btn" id="agb-btn" title="Águia Bicéfala" aria-label="Águia Bicéfala" aria-expanded="false" aria-controls="agb">' . icon('aguila') . '</button>';
}
function aguila_panel_html() {
    if (!aguila_puede()) return '';
    $ia = aguila_ia_estado();
    $d = ['consultas' => url('ui/aguila/consultas'), 'consulta' => url('ui/aguila/consulta'), 'ayuda' => url('ui/aguila/ayuda'), 'buscar' => url('ui/aguila/buscar'), 'mensaje' => url('ui/aguila/mensaje'),
        'conversaciones' => url('ui/aguila/conversaciones'), 'conversacion' => url('ui/aguila/conversacion'), 'borrar' => url('ui/aguila/conversacion/borrar'), 'valorar' => url('ui/aguila/valorar'), 'reportar' => url('ui/aguila/reportar'), 'base' => url('')];
    return '<section class="agb" id="agb" hidden role="dialog" aria-modal="false" aria-labelledby="agb-tit" data-urls="' . e(json_encode($d)) . '" data-csrf="' . e(csrf_token()) . '" data-ia="' . e($ia) . '" data-hola="' . e(aguila_presentacion()) . '" data-uid="' . (int) user()['id'] . '">'
        . '<header class="agb-head"><span class="agb-sello">' . aguila_ilustracion('plegada') . '</span><div class="agb-tit"><strong id="agb-tit">Águia Bicéfala</strong><small>A companheira do ' . e(cfg('app_name')) . '</small></div>'
        . '<button type="button" class="icon-btn sm" data-agb="nueva" title="Nova conversa" aria-label="Nova conversa">' . icon('chat-plus') . '</button>'
        . '<button type="button" class="icon-btn sm" data-agb="minimizar" title="Minimizar" aria-label="Minimizar">' . icon('minus') . '</button>'
        . '<button type="button" class="icon-btn sm" data-agb="cerrar" title="Fechar" aria-label="Fechar">' . icon('x') . '</button></header>'
        . '<div class="agb-ctx">' . icon('monitor') . '<span data-agb-pantalla></span>'
        . '<button type="button" class="icon-btn sm" data-agb="historial" title="Histórico de conversas" aria-label="Histórico de conversas">' . icon('history') . '</button></div>'
        . '<template data-agb-iconos><span data-i="chevron">' . icon('chevron') . '</span><span data-i="guia">' . icon('book-open') . '</span><span data-i="buscar">' . icon('search') . '</span></template>'
        . '<div class="agb-body" data-agb-body aria-live="polite"></div>'
        . '<div class="agb-hist" data-agb-hist hidden></div>'
        . '<form class="agb-form" data-agb-form><label class="sr-only" for="agb-txt">Sua pergunta</label><textarea id="agb-txt" rows="2" maxlength="' . AGUILA_TEXTO_MAX . '" placeholder="Pergunte à Águia…"></textarea>'
        . '<button class="agb-send" aria-label="Enviar" title="Enviar">' . icon('arrow-up') . '</button></form>'
        . '<div class="agb-foot"><span title="Shift+Enter: nova linha">' . icon('enter') . 'Enter para enviar</span><a href="' . e(url('mesa-de-ayuda')) . '">' . icon('help') . 'Central de ajuda</a></div></section>'
        . '<button type="button" class="agb-fab" id="agb-fab" hidden title="Voltar à Águia Bicéfala" aria-label="Voltar à Águia Bicéfala">' . aguila_ilustracion('plegada') . '</button>'
        // El águila que baja volando desde el ícono, se corona y se convierte en el panel (la mueve app.js)
        . '<div class="agb-vuelo" id="agb-vuelo" hidden aria-hidden="true">' . aguila_ilustracion() . '</div>';
}
