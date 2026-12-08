<?php
// Uso: php bin/install.php                  -> instala con datos de demostración
//      php bin/install.php --sin-demo       -> instala vacío (sólo estructura y admin)
//      php bin/install.php --reset          -> borra la base SQLite y reinstala
//      php bin/install.php --logia=centro   -> instala la base de otra Logia declarada en config.php ('logias')
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/core.php';
require __DIR__ . '/../src/auth.php';
require __DIR__ . '/../src/seed.php';

$args = array_slice($argv, 1);
foreach ($args as $a) if (str_starts_with($a, '--logia=')) {
    $s = substr($a, 8);
    if (!logia_slug_valido($s)) { fwrite(STDERR, "Loja desconhecida: $s. As de config.php são: " . implode(', ', array_keys(logias_conf())) . "\n"); exit(1); }
    logia_actual($s);
}
echo 'Loja: ' . logia_nombre() . ' (' . logia_actual() . ")\n";
$sqlite = logia_db_cfg()['sqlite_path'] ?? '';
if (in_array('--reset', $args, true) && db_driver() === 'sqlite' && $sqlite && file_exists($sqlite)) {
    unlink($sqlite);
    echo "Base anterior excluída.\n";
}
if (installed()) { echo "Já está instalado. Use --reset para reinstalar (somente SQLite).\n"; exit(1); }
seed_demo(!in_array('--sin-demo', $args, true));
echo "Instalação concluída.\nAdmin: admin@acacia.local / admin1234 (altere-a ao entrar)\n";
if (!in_array('--sin-demo', $args, true)) echo "Usuários demo (senha demo1234): venerable@, tesorero@, secretario@, companero@, aprendiz@ejemplo.com\n";
