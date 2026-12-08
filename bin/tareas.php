<?php
// Tareas programadas: cola de envíos (correo y Telegram) y tareas diarias (saludos de cumpleaños, limpiezas).
// Programala cada 5 minutos con cron:
//   */5 * * * * php /ruta/a/acacia/bin/tareas.php
// Cada corrida procesa la cola (hasta 4 minutos) y, una vez por día, las tareas diarias. Corre bajo un bloqueo de archivo (flock):
// si la corrida anterior todavía no terminó, ésta sale sin hacer nada. Sin cron, la cola y las tareas corren al final de los pedidos web.
// Opciones:
//   --forzar            repite hoy las tareas diarias (los saludos ya enviados no se repiten)
//   --migrar-archivos   vuelve a intentar mover a la carpeta privada los archivos que quedaron en public/uploads
//   --logia=clave       sólo esa Logia (sin la opción: todas las de config.php, una por proceso)
//   --silencioso        no escribe nada si no hubo trabajo (para cron)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/core.php';
$args = array_slice($argv, 1);
$opt = fn($n) => in_array("--$n", $args, true);
$logia = null; foreach ($args as $a) if (str_starts_with($a, '--logia=')) $logia = substr($a, 8);

// Varias Logias: un proceso por Logia (cada una con su propia base).
if ($logia === null && count(logias_conf()) > 1) {
    $rc = 0;
    foreach (array_keys(logias_conf()) as $s) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . implode(' ', array_map('escapeshellarg', array_merge(["--logia=$s"], $args))), $r);
        $rc = max($rc, $r);
    }
    exit($rc);
}
if ($logia !== null) {
    if (!logia_slug_valido($logia)) { fwrite(STDERR, "Loja desconhecida: $logia\n"); exit(1); }
    logia_actual($logia);
}
// Los mismos archivos que public/index.php (la migración de archivos recorre todas las secciones).
foreach (['auth', 'render', 'crud', 'pages', 'sistema', 'secretaria', 'guia', 'modulos', 'pdf', 'xlsx', 'exportar', 'mensajeria', 'hermanos', 'tesoreria', 'logia', 'avisos', 'fase3', 'fase4', 'aguila'] as $f) require __DIR__ . "/../src/$f.php";
if (!installed()) { fwrite(STDERR, 'A Loja ' . logia_actual() . " não está instalada (php bin/install.php --logia=" . logia_actual() . ").\n"); exit(1); }
migrate();
registro_instalar();
$pre = count(logias_conf()) > 1 ? '[' . logia_actual() . '] ' : '';

[$ok, $out] = con_bloqueo('tareas-cron', function () use ($opt) {
    $out = [];
    setting_set('cron_ultimo', now());
    if ($opt('migrar-archivos')) {
        $m = archivos_migrar(true);
        $out[] = $m === null ? 'Migração de arquivos: outro processo a está executando.' : "Arquivos: {$m['copiados']} copiados, {$m['registros']} registros atualizados, {$m['borrados']} originais excluídos, {$m['faltantes']} não encontrados, {$m['errores']} com erro.";
    } else archivos_migrar();
    $hoy = $opt('forzar') || setting('tareas_dia') !== today();
    if ($hoy) {
        [$okT, $r] = con_bloqueo('tareas', fn() => tareas_diarias($opt('forzar')));
        if ($okT && $r) foreach ($r as $k => [$n, $txt]) $out[] = "Tarefa diária «{$k}»: $txt";
    }
    // La cola: hasta 4 minutos por corrida (el cron vuelve a los 5).
    $c = cola_procesar(240);
    if ($c === null) $out[] = 'Fila de envios: outro processo a está processando.';
    elseif (array_sum($c)) $out[] = "Fila de envios: {$c['aceptados']} aceitos, {$c['reintentos']} a tentar de novo, {$c['fallidos']} com falha.";
    $pend = (int) val("SELECT COUNT(*) FROM correos WHERE estado = 'pendiente'");
    if ($pend) $out[] = "Restam $pend envios pendentes (as novas tentativas saem quando vence a espera).";
    return $out;
});
if (!$ok) { if (!$opt('silencioso')) echo $pre . "Outra execução de bin/tareas.php ainda está em andamento: esta não faz nada.\n"; exit(0); }
if (!$out && !$opt('silencioso')) $out[] = 'Nenhum trabalho pendente.';
foreach ($out as $l) echo $pre . $l . "\n";
