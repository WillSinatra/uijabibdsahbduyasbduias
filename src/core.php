<?php
// Núcleo: configuración, base de datos, sesión, helpers, auditoría.

$GLOBALS['CFG'] = require __DIR__ . '/../config.php';
date_default_timezone_set($GLOBALS['CFG']['timezone']);
define('BASE_URL', rtrim($GLOBALS['CFG']['base_url'], '/'));

function cfg($k) { return $GLOBALS['CFG'][$k] ?? null; }

/* ---------- Logias de la instalación ---------- */
// Cada Logia tiene su propia base y su propia carpeta de archivos: ningún dato de una se puede leer desde otra.
// La Logia de cada pedido sale de la sesión (web) o de --logia= (consola); se fija antes de la primera consulta.
function logias_conf() {
    $l = cfg('logias') ?: [];
    return $l ?: ['principal' => []];
}
function logia_slug_valido($s) { return is_string($s) && isset(logias_conf()[$s]); }
function logia_principal() { return array_key_first(logias_conf()); }
function logia_actual($fijar = null) {
    static $cur = null;
    if ($fijar !== null) { if (!logia_slug_valido($fijar)) throw new RuntimeException("Loja desconhecida: $fijar"); if ($cur !== null && $cur !== $fijar) throw new LogicException('A Loja já está definida para esta requisição.'); $cur = $fijar; }
    return $cur ??= logia_principal();
}
function logia_es_principal($slug = null) { return ($slug ?? logia_actual()) === logia_principal(); }
function logia_nombre($slug = null) {
    $slug ??= logia_actual();
    if (!empty(logias_conf()[$slug]['nombre'])) return (string) logias_conf()[$slug]['nombre'];
    // Sin nombre en config.php: el de la propia base (sólo para la Logia actual) o la clave.
    if ($slug === logia_actual()) try { return (string) (val('SELECT nombre FROM logia WHERE id = 1') ?: $slug); } catch (Throwable $e) {}
    return (string) $slug;
}
// Carpeta de datos de la Logia actual (archivos privados, bloqueos).
function logia_data_dir() {
    $d = dirname(__DIR__) . '/data' . (logia_es_principal() ? '' : '/logias/' . logia_actual());
    if (!is_dir($d)) @mkdir($d, 0770, true);
    return $d;
}
function logia_db_cfg($slug = null) {
    $slug ??= logia_actual();
    $c = cfg('db'); $l = logias_conf()[$slug] ?? [];
    if (!logia_es_principal($slug)) $c['sqlite_path'] = dirname(__DIR__) . '/data/logias/' . $slug . '.sqlite';
    return array_merge($c, $l['db'] ?? []);
}
// Conexión a la base de una Logia (la actual u otra: sólo la usa el cambio de Logia, para buscar la cuenta del mismo correo).
function db_conectar(array $c): PDO {
    if ($c['driver'] === 'mysql') {
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass']);
    } else {
        if (!is_dir(dirname($c['sqlite_path']))) mkdir(dirname($c['sqlite_path']), 0775, true);
        $pdo = new PDO('sqlite:' . $c['sqlite_path']);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}

/* ---------- Base de datos ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    return $pdo = db_conectar(logia_db_cfg());
}
function db_driver() { return logia_db_cfg()['driver']; }
function q($sql, $p = []) { $st = db()->prepare($sql); $st->execute($p); return $st; }
function rows($sql, $p = []) { return q($sql, $p)->fetchAll(); }
function row($sql, $p = []) { $r = q($sql, $p)->fetch(); return $r ?: null; }
function val($sql, $p = []) { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }

function insert($table, array $data) {
    $cols = array_keys($data);
    $sql = "INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}
function update($table, array $data, $id) {
    if (!$data) return;
    $set = implode(',', array_map(fn($c) => "$c = ?", array_keys($data)));
    q("UPDATE $table SET $set WHERE id = ?", [...array_values($data), $id]);
}
function delete_row($table, $id) { q("DELETE FROM $table WHERE id = ?", [$id]); }

function installed() {
    try { db()->query('SELECT 1 FROM config LIMIT 1'); return true; } catch (Throwable $e) { return false; }
}
function install_schema() {
    $pk = db_driver() === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    foreach (require __DIR__ . '/schema.php' as $sql) db()->exec(str_replace('{PK}', $pk, $sql));
}

// Migraciones livianas para bases ya instaladas (idempotentes).
function migrate() {
    $add = function ($table, $col, $type) {
        try { db()->query("SELECT $col FROM $table LIMIT 1"); return false; }
        catch (Throwable $e) { db()->exec("ALTER TABLE $table ADD COLUMN $col $type"); return true; }
    };
    $cat = fn(...$p) => db_driver() === 'mysql' ? 'CONCAT(' . implode(', ', $p) . ')' : implode(' || ', $p);
    $add('hermanos', 'matricula', 'VARCHAR(20)');
    $add('hechos', 'archivo', 'VARCHAR(255)');
    if ($add('hechos', 'recordatorio', 'INTEGER DEFAULT 0')) {
        // El hecho pasa a describirse en un solo campo: se conserva el título como descripción.
        q("UPDATE hechos SET descripcion = titulo WHERE titulo IS NOT NULL AND titulo <> '' AND (descripcion IS NULL OR descripcion = '' OR descripcion = 'Registro de ejemplo.')");
        q("UPDATE hechos SET descripcion = " . $cat('titulo', "' — '", 'descripcion') . " WHERE titulo IS NOT NULL AND titulo <> '' AND descripcion <> titulo");
    }
    $add('eventos', 'fin', 'VARCHAR(16)');
    $add('eventos', 'categoria', 'VARCHAR(50)');
    if ($add('eventos', 'inicio', 'VARCHAR(16)'))
        q("UPDATE eventos SET inicio = " . $cat('fecha', "'T'", "COALESCE(NULLIF(hora, ''), '00:00')") . " WHERE fecha IS NOT NULL AND fecha <> ''");

    // Versiones del esquema: cada bloque corre una sola vez por base.
    $v = (int) setting('schema_v', 0);
    if ($v >= 31) return;
    if ($v === 30) { migrate_v31(); setting_set('schema_v', '31'); return; }
    $pk = db_driver() === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $nuevas = [];
    foreach (require __DIR__ . '/schema.php' as $sql) {
        if (!preg_match('/CREATE TABLE (\w+)/', $sql, $m)) continue;
        try { db()->query("SELECT 1 FROM {$m[1]} LIMIT 1"); } catch (Throwable $e) { db()->exec(str_replace('{PK}', $pk, $sql)); $nuevas[] = $m[1]; }
    }
    // v3.0: los valores guardados en español pasan a portugués antes que el resto (las migraciones de abajo ya usan los nombres nuevos).
    if ($v < 30) migrate_v30_pt();
    if ($v < 14) migrate_v14($add, $nuevas);
    if ($v < 15) migrate_v15($add, $nuevas);
    if ($v < 16) migrate_v16($add);
    if ($v < 17) migrate_v17($add);
    if ($v < 18) migrate_v18($add);
    if ($v < 19) migrate_v19($add);
    if ($v < 20) migrate_v20($add);
    if ($v < 21) migrate_v21($add);
    if ($v < 22) migrate_v22($add);
    if ($v < 23) migrate_v23($add);
    if ($v < 24) migrate_v24($add);
    if ($v < 25) migrate_v25($add);
    if ($v < 26) migrate_v26($add);
    setting_set('schema_v', '26');
    if ($v < 27) migrate_v27($add);
    setting_set('schema_v', '27');
    if ($v < 28) migrate_v28($add);
    setting_set('schema_v', '28');
    if ($v < 29) migrate_v29($add);
    setting_set('schema_v', '29');
    setting_set('schema_v', '30');
    migrate_v31();
    setting_set('schema_v', '31');
}
// v3.1: acesso por grau e por cargo mais estrito. O Tesouro completo deixa de ser visível por grau (cada Irmão vê o seu; o resto, os cargos
// da tesouraria), o Tesoureiro passa a ver e manejar o Tronco de Beneficência e a Administração da tesouraria, e os Vigilantes, Expertos e o
// Guarda do Templo ganham seus permissões. Só acrescenta o que falta e só tira o «ver tudo» por grau: o resto do que cada Loja configurou fica.
function migrate_v31() {
    q("DELETE FROM permisos WHERE tipo = 'grado' AND modulo IN ('tesoreria/ver_todo', 'tesoreria/detalle_todo')");
    $cid = []; foreach (rows('SELECT id, nombre FROM cargos') as $c) $cid[$c['nombre']] = (int) $c['id'];
    $dar = [
        'Tesoureiro' => [['hospitalia/beneficencia', 1], ['tesoreria/catalogos', 1]],
        'Primeiro Vigilante' => [['biblioteca/planchas', 1], ['tenidas/resumen', 0], ['hermanos/actividad', 0]],
        'Segundo Vigilante' => [['biblioteca/planchas', 1], ['tenidas/resumen', 0], ['hermanos/actividad', 0]],
        'Primeiro Experto' => [['tenidas/convocatorias', 0], ['tenidas/realizadas', 0]],
        'Segundo Experto' => [['tenidas/convocatorias', 0], ['tenidas/realizadas', 0]],
        'Guarda do Templo' => [['tenidas/realizadas', 0]],
    ];
    foreach ($dar as $c => $mods) {
        if (!isset($cid[$c])) continue;
        foreach ($mods as [$m, $ed]) if (!val("SELECT COUNT(*) FROM permisos WHERE modulo = ? AND tipo = 'cargo' AND ref_id = ?", [$m, $cid[$c]]))
            insert('permisos', ['modulo' => $m, 'tipo' => 'cargo', 'ref_id' => $cid[$c], 'ver' => 1, 'editar' => $ed]);
    }
}

// v3.0: el sistema pasa a portugués de Brasil. Los valores guardados que el código compara (cargos, catálogos, estados,
// opciones de los formularios) y los datos de demostración se traducen. Cada UPDATE tolera tablas o columnas que falten
// y puede repetirse sin efecto (sólo cambia los valores que siguen en español).
function migrate_v30_pt() {
    $tr = function ($tabla, $col, array $mapa, $where = '') {
        foreach ($mapa as $es => $pt)
            try { q("UPDATE $tabla SET $col = ? WHERE $col = ?" . ($where !== '' ? " AND $where" : ''), [$pt, $es]); } catch (Throwable $e) {}
    };
    $pre = function ($tabla, $col, $es, $pt) {
        try { q("UPDATE $tabla SET $col = REPLACE($col, ?, ?) WHERE $col LIKE ?", [$es, $pt, $es . '%']); } catch (Throwable $e) {}
    };
    // Cargos (los permisos van por id: sólo cambia el nombre).
    $tr('cargos', 'nombre', ['Venerable Maestro' => 'Venerável Mestre', 'Primer Vigilante' => 'Primeiro Vigilante', 'Segundo Vigilante' => 'Segundo Vigilante',
        'Secretario' => 'Secretário', 'Tesorero' => 'Tesoureiro', 'Hospitalario' => 'Hospitaleiro', 'Maestro de Ceremonias' => 'Mestre de Cerimônias',
        'Primer Experto' => 'Primeiro Experto', 'Guarda Templo' => 'Guarda do Templo', 'Bibliotecario' => 'Bibliotecário', 'Porta Estandarte' => 'Porta-Estandarte',
        'Tesorero Adjunto' => 'Tesoureiro Adjunto', 'Subtesorero' => 'Subtesoureiro', 'Arquitecto Revisor' => 'Arquiteto Revisor']);
    // Catálogos y los registros que guardan su nombre.
    $cuentas = ['Efectivo' => 'Dinheiro'];
    $catTes = ['Afiliación' => 'Filiação', 'Alquiler de Templo' => 'Aluguel do Templo', 'Cápitas' => 'Capitações', 'Ceremonias' => 'Cerimônias', 'Cuotas' => 'Mensalidades',
        'Diploma de Maestro Masón' => 'Diploma de Mestre Maçom', 'Donaciones' => 'Doações', 'Gastos' => 'Despesas', 'Gran Logia' => 'Grande Loja', 'Pasaporte Masónico' => 'Passaporte Maçônico',
        'Regalía' => 'Regalia', 'Rituales o Libros' => 'Rituais ou Livros', 'Sin categoría' => 'Sem categoria', 'Transferencia entre cuentas' => 'Transferência entre contas'];
    $tipoTenida = ['Ordinaria' => 'Ordinária', 'Extraordinaria' => 'Extraordinária', 'Blanca' => 'Branca', 'De instrucción' => 'De instrução', 'De iniciación' => 'De iniciação',
        'De aumento de salario' => 'De elevação', 'De exaltación' => 'De exaltação', 'Tenida de Maestros' => 'Sessão de Mestres', 'Económica' => 'Econômica'];
    $catDoc = ['Reglamentos' => 'Regulamentos', 'Actas' => 'Atas', 'Balances' => 'Balanços', 'Rituales' => 'Rituais', 'Formularios' => 'Formulários', 'Trabajos' => 'Trabalhos', 'Otros' => 'Outros'];
    $catEvento = ['Sin categoría' => 'Sem categoria', 'Tenida' => 'Sessão', 'Reunión' => 'Reunião', 'Capacitación' => 'Capacitação', 'Aniversario' => 'Aniversário'];
    $delegado = ['Ante la Gran Logia' => 'Perante a Grande Loja', 'Ante el Consejo Regional' => 'Perante o Conselho Regional', 'Ante la Comisión de Beneficencia' => 'Perante a Comissão de Beneficência',
        'Ante otra Logia' => 'Perante outra Loja', 'Representante en Congreso' => 'Representante em Congresso'];
    $sitAdm = ['En proceso' => 'Em andamento', 'Inducción' => 'Indução', 'No responde' => 'Não responde', 'Arrepentido' => 'Desistente', 'Rechazado' => 'Rejeitado',
        'Transferido a otra Logia' => 'Transferido para outra Loja'];
    $sitAfi = ['En proceso' => 'Em andamento', 'Aprobada' => 'Aprovada', 'Afiliado' => 'Filiado', 'Desistió' => 'Desistiu', 'Rechazada' => 'Rejeitada'];
    foreach (['cuenta_tes' => $cuentas, 'cat_tes' => $catTes, 'tipo_tenida' => $tipoTenida, 'cat_doc' => $catDoc, 'cat_evento' => $catEvento, 'tipo_delegado' => $delegado,
        'sit_admision' => $sitAdm, 'sit_afiliacion' => $sitAfi] as $tipo => $m) $tr('catalogos', 'nombre', $m, "tipo = '$tipo'");
    $pre('catalogos', 'nombre', 'Año masónico ', 'Ano maçônico ');
    $tr('movimientos', 'caja', $cuentas);
    $tr('movimientos', 'categoria', $catTes);
    $tr('tenidas', 'tipo', $tipoTenida);
    $tr('eventos', 'categoria', $catEvento);
    $tr('documentos', 'clasificacion', $catDoc);
    $tr('delegados', 'tipo', $delegado);
    $tr('admisiones', 'estado', $sitAdm);
    $tr('afiliaciones', 'estado', $sitAfi);
    // Mesa de ayuda.
    $tr('tickets', 'estado', ['Abierto' => 'Aberto', 'Cerrado' => 'Fechado']);
    $tr('tickets', 'categoria', ['Consulta general' => 'Consulta geral', 'Acceso y contraseña' => 'Acesso e senha', 'Permisos' => 'Permissões', 'Tesorería' => 'Tesouraria', 'Sugerencia' => 'Sugestão']);
    // Datos de la Logia.
    $tr('logia', 'tratamiento', ['Resp.·. Logia' => 'Resp.·. Loja', 'Aug.·. y Resp.·. Logia' => 'Aug.·. e Resp.·. Loja', 'Logia' => 'Loja']);
    $tr('logia', 'tipo', ['De Perfección' => 'De Perfeição']);
    // Campana: canales por los que salió cada aviso.
    $tr('notificaciones', 'canal', ['Sistema y Telegram' => 'Sistema e Telegram', 'Sistema y Correo' => 'Sistema e E-mail', 'Sistema, Telegram y Correo' => 'Sistema, Telegram e E-mail']);
    // Secretaría: candidatos, sindicâncias y votaciones.
    $tr('admisiones', 'origen', ['Presentado por un Hermano' => 'Apresentado por um Irmão']);
    $tr('admision_aplomos', 'estado', ['Sin asignar' => 'Não atribuída', 'Asignado' => 'Atribuída', 'Realizado' => 'Realizada']);
    $tr('admision_aplomos', 'opinion', ['Favorable' => 'Favorável', 'Desfavorable' => 'Desfavorável', 'Con reservas' => 'Com ressalvas']);
    $tr('admision_votaciones', 'resultado', ['Aprobada' => 'Aprovada', 'Rechazada' => 'Rejeitada', 'Postergada' => 'Adiada']);
    $pre('incorporaciones', 'notas', 'Desde afiliación #', 'Desde filiação #');
    $pre('incorporaciones', 'notas', 'Desde admisión #', 'Desde admissão #');
    // Opciones de los formularios guardadas tal cual.
    $tr('inventario', 'estado', ['Bueno' => 'Bom', 'Malo' => 'Ruim', 'De baja' => 'Baixado']);
    $tr('correspondencia', 'tipo', ['Invitación' => 'Convite', 'Otro' => 'Outro']);
    $tr('miembros_especiales', 'categoria', ['Honorario' => 'Honorário', 'Garante de amistad' => 'Garante de amizade']);
    $civil = ['Soltero' => 'Solteiro', 'En unión convivencial' => 'União estável', 'Unión convivencial' => 'União estável', 'Viudo' => 'Viúvo'];
    $tr('admisiones', 'estado_civil', $civil);
    $tr('hermano_complementarios', 'estado_civil', $civil);
    $tr('hermano_complementarios', 'estudios', ['Primario' => 'Fundamental', 'Secundario' => 'Médio', 'Terciario' => 'Técnico', 'Universitario' => 'Superior', 'Posgrado' => 'Pós-graduação']);
    $paises = ['Bolivia' => 'Bolívia', 'Colombia' => 'Colômbia', 'Ecuador' => 'Equador', 'España' => 'Espanha', 'Italia' => 'Itália', 'Paraguay' => 'Paraguai', 'Perú' => 'Peru',
        'Uruguay' => 'Uruguai', 'Otro' => 'Outro'];
    $nacs = ['Brasileña' => 'Brasileira', 'Española' => 'Espanhola', 'Paraguaya' => 'Paraguaia', 'Uruguaya' => 'Uruguaia', 'Venezolana' => 'Venezuelana', 'Otra' => 'Outra'];
    foreach (['hermanos', 'admisiones', 'afiliaciones', 'logia'] as $t) {
        $tr($t, 'pais', $paises);
        $tr($t, 'provincia', ['Fuera de Argentina' => 'Fora da Argentina']);
    }
    foreach (['hermanos', 'admisiones', 'afiliaciones'] as $t) $tr($t, 'nacionalidad', $nacs);
    // Tesorería: conceptos que arma el sistema.
    $pre('cuotas', 'concepto', 'Cuota mensual', 'Mensalidade');
    $pre('pagos', 'concepto', 'Cuota mensual', 'Mensalidade');
    $pre('pagos', 'concepto', 'Pago de cuotas', 'Pagamento de mensalidades');
    $pre('movimientos', 'concepto', 'Pago de cuota', 'Pagamento de mensalidade');
    $tr('cuotas', 'concepto', ['Cargo extraordinario' => 'Cobrança extraordinária']);
    // Datos de demostración (sólo si siguen como los dejó el instalador).
    $tr('logia', 'nombre', ['Logia Acacia' => 'Loja Acácia']);
    $tr('logia', 'jurisdiccion', ['Gran Logia (completar)' => 'Grande Loja (completar)']);
    $tr('logia', 'rito', ['Escocés Antiguo y Aceptado' => 'Escocês Antigo e Aceito']);
    $tr('logia', 'dias_tenida', ['Martes 20:00 h' => 'Terças-feiras 20:00 h']);
    $tr('hermanos', 'profesion', ['Abogado' => 'Advogado', 'Ingeniero' => 'Engenheiro', 'Docente' => 'Professor', 'Arquitecto' => 'Arquiteto', 'Electricista' => 'Eletricista',
        'Empleado bancario' => 'Bancário', 'Escribano' => 'Tabelião']);
    $tr('admisiones', 'profesion', ['Diseñador' => 'Designer']);
    $tr('actividad', 'motivo', ['Dato de demostración' => 'Dado de demonstração']);
    $tr('delegados', 'ante', ['Gran Asamblea' => 'Grande Assembleia']);
    $tr('tenidas', 'acta', ['Tenida realizada con normalidad.' => 'Sessão realizada normalmente.']);
    $tr('tenidas', 'orden_dia', ["Lectura del acta anterior\nCorrespondencia\nTrabajos del grado\nSaco de beneficencia" => "Leitura da ata anterior\nExpediente\nTrabalhos do grau\nTronco de Beneficência",
        "Lectura del acta anterior\nPlancha del Orador\nSaco de beneficencia" => "Leitura da ata anterior\nPrancha do Orador\nTronco de Beneficência"]);
    $tr('movimientos', 'concepto', ['Alquiler del templo' => 'Aluguel do templo', 'Capitación a Gran Logia' => 'Capitação à Grande Loja', 'Colecta del Saco' => 'Coleta do Tronco',
        'Donación a comedor comunitario' => 'Doação a refeitório comunitário']);
    $tr('hechos', 'descripcion', ['Fundación de la Logia' => 'Fundação da Loja', 'Instalación de Autoridades' => 'Instalação de Autoridades',
        'Tenida blanca abierta a familias' => 'Sessão branca aberta às famílias', 'Iniciación de dos nuevos aprendices' => 'Iniciação de dois novos aprendizes']);
    $tr('eventos', 'titulo', ['Ágape de fin de año' => 'Ágape de fim de ano', 'Reunión de Maestros' => 'Reunião de Mestres', 'Visita a Logia hermana' => 'Visita a Loja irmã']);
    $tr('resoluciones', 'titulo', ['Actualización del valor de la cuota' => 'Atualização do valor da mensalidade']);
    $tr('resoluciones', 'texto', ['Se fija la cuota mensual en $12.500.' => 'Fica fixada a mensalidade em $12.500.']);
    $tr('documentos', 'titulo', ['Reglamento interno' => 'Regimento interno', 'Liturgia del grado de Compañero' => 'Liturgia do grau de Companheiro',
        'El simbolismo de la piedra bruta' => 'O simbolismo da pedra bruta', 'La cadena de unión' => 'A cadeia de união', 'Charla: historia de la masonería' => 'Palestra: história da maçonaria']);
    $tr('inventario', 'item', ['Columnas del templo' => 'Colunas do templo', 'Mallete' => 'Malhete', 'Espadas ceremoniales' => 'Espadas cerimoniais', 'Proyector' => 'Projetor']);
    $tr('acciones_filantropicas', 'titulo', ['Colecta de útiles escolares' => 'Coleta de material escolar']);
    $tr('acciones_filantropicas', 'beneficiario', ['Escuela rural' => 'Escola rural']);
    $tr('correspondencia', 'asunto', ['Calendario de Asambleas' => 'Calendário de Assembleias']);
    $tr('correspondencia', 'remitente_destino', ['Gran Secretaría' => 'Grande Secretaria']);
    $pre('elecciones', 'titulo', 'Renovación de oficialidad ', 'Renovação da oficialidade ');
    $tr('elecciones', 'descripcion', ['Elección anual de dignidades.' => 'Eleição anual das dignidades.']);
}

// v2.6 (ajustes previos a la Fase 4): permisos finos del Tesoro, Balance oficial, registro de envíos con cola y canal,
// destinatarios de los avisos por cargo, afectado y correos extra, Auditoría con navegador y Hermano afectado.
function migrate_v26($add) {
    $add('auditoria', 'user_agent', 'VARCHAR(255)');
    $add('auditoria', 'afectado_id', 'INTEGER');
    foreach (['canal' => "VARCHAR(20) DEFAULT 'correo'", 'seccion' => 'VARCHAR(60)', 'accion' => 'VARCHAR(80)', 'intentos' => 'INTEGER DEFAULT 0', 'proximo' => 'VARCHAR(19)',
        'cuerpo' => 'TEXT', 'destino' => 'VARCHAR(150)', 'usuario_dest' => 'INTEGER', 'enviado' => 'VARCHAR(19)'] as $c => $t) $add('correos', $c, $t);
    // Estados honestos: el servidor «aceptó» el correo (no sabemos si llegó). Todo lo anterior se intentó una vez.
    q("UPDATE correos SET estado = 'aceptado' WHERE estado = 'enviado'");
    q("UPDATE correos SET estado = 'fallido' WHERE estado = 'falló'");
    q("UPDATE correos SET canal = 'correo' WHERE canal IS NULL OR canal = ''");
    q("UPDATE correos SET intentos = 1, enviado = fecha, destino = destinatario WHERE intentos IS NULL OR intentos = 0");
    foreach (['al_afectado' => 'INTEGER DEFAULT 0', 'cargos' => 'TEXT', 'correos_extra' => 'TEXT'] as $c => $t) $add('notif_config', $c, $t);
    foreach (['CREATE INDEX idx_correos_cola ON correos (estado, proximo)', 'CREATE INDEX idx_auditoria_afectado ON auditoria (afectado_id)', 'CREATE INDEX idx_archivos_nombre ON archivos (nombre)'] as $sql)
        try { db()->exec($sql); } catch (Throwable $e) {}
    // Cargos de Tesorería que faltan en el catálogo (al final, sin tocar el orden de los existentes).
    $ord = (int) val('SELECT COALESCE(MAX(orden), 0) FROM cargos');
    foreach (['Tesoureiro Adjunto', 'Subtesoureiro', 'Arquiteto Revisor'] as $c)
        if (!val('SELECT COUNT(*) FROM cargos WHERE LOWER(nombre) = LOWER(?)', [$c])) insert('cargos', ['nombre' => $c, 'orden' => ++$ord]);
    // Tesoro: «ver» pasa a ver y detalle de todo; «editar», a agregar, editar y borrar; los grados sin acceso reciben lo propio.
    if (!val("SELECT COUNT(*) FROM permisos WHERE modulo LIKE 'tesoreria/%' AND modulo IN ('" . implode("','", array_keys(TES_PERMISOS)) . "')")) {
        $dar = function ($tipo, $ref, array $mods) { foreach ($mods as $m) if (!val('SELECT COUNT(*) FROM permisos WHERE modulo = ? AND tipo = ? AND ref_id = ?', [$m, $tipo, $ref]))
            insert('permisos', ['modulo' => $m, 'tipo' => $tipo, 'ref_id' => $ref, 'ver' => 1, 'editar' => 0]); };
        $ver = ['tesoreria/ver_todo', 'tesoreria/ver_propio', 'tesoreria/detalle_todo', 'tesoreria/detalle_propio'];
        $con = [];
        foreach (rows("SELECT * FROM permisos WHERE modulo = 'tesoreria/tesoro'") as $p) {
            $dar($p['tipo'], $p['ref_id'], $ver);
            if ($p['editar']) $dar($p['tipo'], $p['ref_id'], ['tesoreria/agregar', 'tesoreria/editar', 'tesoreria/borrar']);
            if ($p['tipo'] === 'grado') $con[] = (int) $p['ref_id'];
        }
        foreach (array_keys(GRADOS) as $g) if (!in_array($g, $con, true)) $dar('grado', $g, ['tesoreria/ver_propio', 'tesoreria/detalle_propio']);
        $cid = []; foreach (rows('SELECT id, nombre FROM cargos') as $c) $cid[$c['nombre']] = (int) $c['id'];
        foreach (TES_PERMISOS_CARGO as $c => $mods) if (isset($cid[$c]) && !val("SELECT COUNT(*) FROM permisos WHERE modulo = 'tesoreria/tesoro' AND tipo = 'cargo' AND ref_id = ?", [$cid[$c]])) $dar('cargo', $cid[$c], $mods);
        q("DELETE FROM permisos WHERE modulo = 'tesoreria/tesoro'");
    }
    // Balance oficial con firmas: Venerable Maestro y Secretario.
    if (!val("SELECT COUNT(*) FROM permisos WHERE modulo = 'logia/balance-oficial'"))
        foreach (rows("SELECT id FROM cargos WHERE nombre IN ('Venerável Mestre', 'Secretário')") as $c)
            insert('permisos', ['modulo' => 'logia/balance-oficial', 'tipo' => 'cargo', 'ref_id' => $c['id'], 'ver' => 1, 'editar' => 0]);
}
// v2.7 (Fase 4): los archivos que quedaban en public/uploads pasan a la carpeta privada (copia, verifica y recién después borra).
function migrate_v27($add) {
    // Archivos anteriores: el nombre que tenían en /uploads y a qué registro pertenecen (para redirigir los enlaces viejos).
    foreach (['antiguo' => 'VARCHAR(255)', 'tipo' => 'VARCHAR(80)', 'ref_id' => 'INTEGER'] as $c => $t) $add('archivos', $c, $t);
    foreach (['CREATE UNIQUE INDEX idx_reservas ON reservas (modulo, registro_id, usuario_id)', 'CREATE INDEX idx_adj_tmp ON adjuntos_temp (token)', 'CREATE INDEX idx_archivos_antiguo ON archivos (antiguo)'] as $sql)
        try { db()->exec($sql); } catch (Throwable $e) {}
    // La copia de los archivos la hace archivos_migrar() (src/fase4.php) en el primer pedido web o con php bin/tareas.php --migrar-archivos.
}
// v2.8: correo de ingreso verificado. Pasar de una Logia a otra exige que el correo esté verificado en las dos cuentas.
// Las cuentas que ya existían quedan como verificadas (vienen funcionando con ese correo); desde ahora, si un administrador
// cambia el correo de un usuario, o crea uno nuevo, queda sin verificar hasta que el titular abra el enlace.
function migrate_v28($add) {
    $add('usuarios', 'email_verificado', 'VARCHAR(19)');
    q('UPDATE usuarios SET email_verificado = ? WHERE email_verificado IS NULL', [now()]);
}
// v2.9: Águila Bicéfala. Las tablas (aguila_conversaciones, aguila_mensajes, aguila_uso) las crea schema.php; acá van índices,
// el permiso para usarlo (todos los grados; los cargos no lo necesitan) y los valores iniciales de la conversación con IA (apagada).
function migrate_v29($add) {
    foreach (['CREATE INDEX idx_agb_conv ON aguila_conversaciones (usuario_id, ultima)', 'CREATE INDEX idx_agb_msg ON aguila_mensajes (conversacion_id)',
        'CREATE INDEX idx_agb_rep ON aguila_mensajes (reporte_fecha)', 'CREATE INDEX idx_agb_uso ON aguila_uso (tipo, fecha)'] as $sql) try { db()->exec($sql); } catch (Throwable $e) {}
    if (!val("SELECT COUNT(*) FROM permisos WHERE modulo = 'sistema/aguila'"))
        foreach ([1, 2, 3] as $g) insert('permisos', ['modulo' => 'sistema/aguila', 'tipo' => 'grado', 'ref_id' => $g, 'ver' => 1, 'editar' => 0]);
    foreach (['aguila_ia' => '', 'aguila_ia_cupo' => '500', 'aguila_ia_minuto' => '5', 'aguila_ia_minuto_logia' => '20'] as $k => $v) if (setting($k) === null) setting_set($k, $v);
}
// Permisos del Tesoro (matrices por grado y por cargo). Se guardan como módulos propios con «ver» = 1.
const TES_PERMISOS = ['tesoreria/ver_todo' => ['Ver tudo', 'Lista de todos os lançamentos, saldos e visões por conta e por mês.'],
    'tesoreria/ver_propio' => ['Ver próprio', 'Lista apenas dos lançamentos próprios. Inclui «Detalhe próprio».'],
    'tesoreria/detalle_todo' => ['Detalhe de tudo', 'Abrir qualquer lançamento e seu comprovante, e a conta corrente de qualquer Irmão.'],
    'tesoreria/detalle_propio' => ['Detalhe próprio', 'Abrir os lançamentos próprios, seu comprovante e a conta corrente própria.'],
    'tesoreria/agregar' => ['Adicionar', 'Registrar lançamentos e transferências.'], 'tesoreria/editar' => ['Editar', 'Modificar lançamentos e seus comprovantes.'],
    'tesoreria/borrar' => ['Excluir', 'Excluir lançamentos.']];
// Por grau, cada Irmão vê só o que é seu: o Tesouro inteiro fica com os cargos (TES_PERMISOS_CARGO).
const TES_PERMISOS_GRADO = [1 => ['tesoreria/ver_propio', 'tesoreria/detalle_propio'], 2 => ['tesoreria/ver_propio', 'tesoreria/detalle_propio'],
    3 => ['tesoreria/ver_propio', 'tesoreria/detalle_propio']];
const TES_PERMISOS_CARGO = [
    'Venerável Mestre' => ['tesoreria/ver_todo', 'tesoreria/ver_propio', 'tesoreria/detalle_todo', 'tesoreria/detalle_propio', 'tesoreria/agregar', 'tesoreria/editar', 'tesoreria/borrar'],
    'Tesoureiro' => ['tesoreria/ver_todo', 'tesoreria/ver_propio', 'tesoreria/detalle_todo', 'tesoreria/detalle_propio', 'tesoreria/agregar', 'tesoreria/editar', 'tesoreria/borrar'],
    'Tesoureiro Adjunto' => ['tesoreria/ver_todo', 'tesoreria/ver_propio', 'tesoreria/detalle_todo', 'tesoreria/detalle_propio', 'tesoreria/agregar', 'tesoreria/editar', 'tesoreria/borrar'],
    'Subtesoureiro' => ['tesoreria/ver_todo', 'tesoreria/ver_propio', 'tesoreria/detalle_todo', 'tesoreria/detalle_propio', 'tesoreria/agregar'],
    'Arquiteto Revisor' => ['tesoreria/ver_todo', 'tesoreria/ver_propio', 'tesoreria/detalle_todo', 'tesoreria/detalle_propio'],
];

// v2.2 (Fase 1): respuestas con comentario y «tal vez», mensajería con grupos y difusiones,
// cambio de correo verificado por enlace y registro de correos enviados.
// Las tablas nuevas (conversaciones, conversacion_miembros, correos) las crea el bucle de schema.php de arriba.
// v2.3 (Fase 2): firma de cada Hermano, origen de cada incorporación, documentación privada y álbumes de la galería.
// v2.5 (Fase 3): campana con «vista», canales y eventos por módulo, valores anteriores en Auditoría, códigos de recuperación del 2FA,
// avatar protegido, pantalla de origen y lecturas de la mesa de ayuda, registro técnico, correo rebotado con nota y geografía.
function migrate_v25($add) {
    if ($add('notificaciones', 'vista', 'INTEGER DEFAULT 0')) q('UPDATE notificaciones SET vista = 1 WHERE leida = 1');
    $add('notif_config', 'canal_telegram', 'INTEGER DEFAULT 1');
    $add('notif_config', 'canal_correo', 'INTEGER DEFAULT 0');
    $add('notif_config', 'eventos', 'TEXT');
    $add('auditoria', 'antes', 'TEXT');
    $add('usuarios', 'totp_recuperacion', 'TEXT');
    $add('usuarios', 'avatar', 'VARCHAR(255)');
    $add('tickets', 'origen', 'VARCHAR(40)');
    $add('tickets', 'pantalla', 'VARCHAR(255)');
    $add('correos', 'notas', 'VARCHAR(255)');
    foreach (['CREATE INDEX idx_notif_usuario ON notificaciones (usuario_id, vista)', 'CREATE INDEX idx_auditoria_fecha ON auditoria (fecha)', 'CREATE INDEX idx_correos_fecha ON correos (fecha)',
        'CREATE UNIQUE INDEX idx_tlect ON ticket_lecturas (ticket_id, usuario_id)', 'CREATE INDEX idx_registros_fecha ON registros (fecha)',
        'CREATE INDEX idx_geo_dep ON geo_departamentos (provincia_id)', 'CREATE INDEX idx_geo_loc ON geo_localidades (provincia_id, departamento_id)'] as $sql)
        try { db()->exec($sql); } catch (Throwable $e) {}
    // Los tickets que ya existían quedan como leídos por todos (si no, la barra mostraría todo como nuevo).
    foreach (rows('SELECT t.id, u.id uid FROM tickets t CROSS JOIN usuarios u WHERE u.rol = \'admin\' OR u.id = t.usuario_id') as $r)
        if (!val('SELECT COUNT(*) FROM ticket_lecturas WHERE ticket_id = ? AND usuario_id = ?', [$r['id'], $r['uid']])) insert('ticket_lecturas', ['ticket_id' => $r['id'], 'usuario_id' => $r['uid'], 'visto' => now()]);
    geo_cargar();
    // Permisos nuevos: el registro de correos lo reciben quienes hoy ven Auditoría y las plantillas quienes editan Correspondencia,
    // como pasó con Difusiones en la v22. El Registro técnico queda sólo para administradores (se habilita desde Permisos).
    $copiar = ['sistema/correos' => ['sistema/auditoria', 0], 'sistema/avisos-correo' => ['secretaria/correspondencia', 1]];
    foreach ($copiar as $nuevo => [$de, $soloEditar])
        if (!val('SELECT COUNT(*) FROM permisos WHERE modulo = ?', [$nuevo]))
            foreach (rows('SELECT * FROM permisos WHERE modulo = ?' . ($soloEditar ? ' AND editar = 1' : ''), [$de]) as $p)
                insert('permisos', ['modulo' => $nuevo, 'tipo' => $p['tipo'], 'ref_id' => $p['ref_id'], 'ver' => 1, 'editar' => (int) $p['editar']]);
}
// Provincias, departamentos (partidos) y localidades de la Argentina, del archivo incluido en src/datos (Georef, datos.gob.ar, CC-BY 4.0).
function geo_cargar() {
    if (val('SELECT COUNT(*) FROM geo_provincias')) return;
    $g = json_decode((string) @file_get_contents(__DIR__ . '/datos/geo_ar.json'), true);
    if (!$g) return;
    db()->beginTransaction();
    foreach ($g['p'] as [$id, $n]) insert('geo_provincias', ['id' => $id, 'nombre' => $n]);
    foreach ($g['d'] as [$id, $p, $n]) insert('geo_departamentos', ['id' => $id, 'provincia_id' => $p, 'nombre' => $n]);
    foreach ($g['l'] as [$id, $p, $d, $n]) insert('geo_localidades', ['id' => $id, 'provincia_id' => $p, 'departamento_id' => $d, 'nombre' => $n]);
    db()->commit();
}
// v2.4: firmas con permiso propio; respaldo de la Galería anterior a los álbumes y marca de las fotos que vienen de ella (para agruparlas o deshacerlo).
function migrate_v24($add) {
    $add('galeria_fotos', 'legado_id', 'INTEGER');
    // Copia exacta de la tabla galeria tal como estaba antes de los álbumes (la v23 no modificó sus filas, sólo agregó galeria_fotos).
    if (!setting('galeria_respaldo')) {
        try { db()->exec('DROP TABLE IF EXISTS galeria_respaldo'); db()->exec('CREATE TABLE galeria_respaldo AS SELECT * FROM galeria'); setting_set('galeria_respaldo', now()); } catch (Throwable $e) {}
    }
    // Fotos creadas por la v23: única foto del álbum, igual a su portada, con su título y su fecha.
    foreach (rows("SELECT f.id, f.album_id FROM galeria_fotos f JOIN galeria g ON g.id = f.album_id
            WHERE f.legado_id IS NULL AND f.archivo = g.archivo AND COALESCE(f.titulo, '') = COALESCE(g.titulo, '') AND f.orden = 0
              AND (SELECT COUNT(*) FROM galeria_fotos x WHERE x.album_id = f.album_id) = 1") as $f)
        update('galeria_fotos', ['legado_id' => $f['album_id']], $f['id']);
    // Firmas de Hermanos: Secretario y Venerable Maestro (además del propio Hermano).
    if (!val("SELECT COUNT(*) FROM permisos WHERE modulo = 'hermanos/firma'"))
        foreach (rows("SELECT id FROM cargos WHERE nombre IN ('Secretário', 'Venerável Mestre')") as $c)
            insert('permisos', ['modulo' => 'hermanos/firma', 'tipo' => 'cargo', 'ref_id' => $c['id'], 'ver' => 1, 'editar' => 1]);
}
function migrate_v23($add) {
    $add('hermanos', 'firma', 'VARCHAR(255)');
    $add('hermanos', 'firma_fecha', 'VARCHAR(19)');
    $add('incorporaciones', 'origen', 'VARCHAR(20)');
    $add('incorporaciones', 'origen_id', 'INTEGER');
    // Las altas hechas desde Admisiones o Afiliaciones guardaban el expediente en las notas («Desde admisión #12»).
    foreach (rows("SELECT id, notas FROM incorporaciones WHERE origen IS NULL AND notas LIKE 'Desde %#%'") as $r)
        if (preg_match('/^Desde (admisión|afiliación|admissão|filiação) #(\d+)/u', (string) $r['notas'], $m))
            update('incorporaciones', ['origen' => in_array($m[1], ['admisión', 'admissão'], true) ? 'admision' : 'afiliacion', 'origen_id' => (int) $m[2]], $r['id']);
    try { db()->exec('CREATE UNIQUE INDEX idx_hcomp_hermano ON hermano_complementarios (hermano_id)'); } catch (Throwable $e) {}
    try { db()->exec('CREATE INDEX idx_hdoc_hermano ON hermano_documentos (hermano_id)'); } catch (Throwable $e) {}
    try { db()->exec('CREATE INDEX idx_gfotos_album ON galeria_fotos (album_id, orden)'); } catch (Throwable $e) {}
    // Galería: cada imagen existente pasa a ser un álbum con esa foto (la imagen queda también como portada).
    foreach (rows("SELECT g.id, g.archivo, g.titulo, g.fecha FROM galeria g WHERE g.archivo IS NOT NULL AND g.archivo <> '' AND NOT EXISTS (SELECT 1 FROM galeria_fotos f WHERE f.album_id = g.id)") as $g)
        insert('galeria_fotos', ['album_id' => $g['id'], 'archivo' => $g['archivo'], 'titulo' => $g['titulo'], 'orden' => 0, 'fecha' => ($g['fecha'] ?: date('Y-m-d')) . ' 00:00:00']);
    // Documentación de Hermanos: la reciben quienes editan el padrón.
    if (!val("SELECT COUNT(*) FROM permisos WHERE modulo = 'hermanos/documentacion'"))
        foreach (rows("SELECT * FROM permisos WHERE modulo = 'hermanos/padron' AND editar = 1") as $p)
            insert('permisos', ['modulo' => 'hermanos/documentacion', 'tipo' => $p['tipo'], 'ref_id' => $p['ref_id'], 'ver' => 1, 'editar' => 1]);
}
function migrate_v22($add) {
    $add('tenida_respuestas', 'comentario', 'TEXT');
    $add('mensajes', 'conversacion_id', 'INTEGER');
    foreach (['email_nuevo' => 'VARCHAR(150)', 'email_token' => 'VARCHAR(64)', 'email_token_vence' => 'VARCHAR(19)', 'email_enviado' => 'VARCHAR(19)'] as $c => $t) $add('usuarios', $c, $t);
    try { db()->exec('CREATE INDEX idx_mensajes_conv ON mensajes (conversacion_id)'); } catch (Throwable $e) {}
    try { db()->exec('CREATE INDEX idx_conv_miembros ON conversacion_miembros (usuario_id, conversacion_id)'); } catch (Throwable $e) {}
    // Difusiones: las heredan quienes podían escribir «a todos» (editar Correspondencia).
    if (!val("SELECT COUNT(*) FROM permisos WHERE modulo = 'mensajeria/difusion'"))
        foreach (rows("SELECT * FROM permisos WHERE modulo = 'secretaria/correspondencia' AND editar = 1") as $p)
            insert('permisos', ['modulo' => 'mensajeria/difusion', 'tipo' => $p['tipo'], 'ref_id' => $p['ref_id'], 'ver' => 1, 'editar' => 1]);
}
// v2.1: Logia predeterminada de cada usuario (ya aplicada en bases con schema_v = 21; idempotente).
function migrate_v21($add) { $add('usuarios', 'logia_pred', "VARCHAR(20) DEFAULT 'local'"); }

// v2.0: las notificaciones se pueden quitar del panel de la campana.
function migrate_v20($add) { $add('notificaciones', 'oculta', 'INTEGER DEFAULT 0'); }

// v1.9: tesoro con archivo adjunto y marca de Tenida (Saco de Beneficencia); borradores de formularios en la tabla borradores.
function migrate_v19($add) {
    $add('movimientos', 'archivo', 'VARCHAR(255)');
    $add('movimientos', 'tenida', 'INTEGER DEFAULT 0');
}

// Borradores de formularios: se guardan en el servidor mientras se escribe, por usuario y por pantalla.
function draft_key() {
    $p = trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    if (BASE_URL && str_starts_with('/' . $p, BASE_URL)) $p = trim(substr('/' . $p, strlen(BASE_URL)), '/');
    $p = preg_replace('#^index\.php/?#', '', $p);
    $qs = $_GET; ksort($qs);
    return mb_substr($p . ($qs ? '?' . http_build_query($qs) : ''), 0, 200);
}
function draft_get($key) {
    if (empty($_SESSION['uid'])) return null;
    return row('SELECT datos, fecha FROM borradores WHERE usuario_id = ? AND clave = ?', [$_SESSION['uid'], $key]) ?: null;
}
function draft_clear($key) {
    if (!empty($_SESSION['uid'])) q('DELETE FROM borradores WHERE usuario_id = ? AND clave = ?', [$_SESSION['uid'], $key]);
}
function draft_save($key, $datos) {
    if (empty($_SESSION['uid'])) return;
    draft_clear($key);
    insert('borradores', ['usuario_id' => $_SESSION['uid'], 'clave' => $key, 'datos' => $datos, 'fecha' => now()]);
}
// Atributos del <form> para que app.js guarde el borrador y avise antes de salir con cambios.
function draft_attrs($draft = null) {
    $a = 'data-guard data-draft-url="' . e(url('borrador')) . '" data-draft-key="' . e(draft_key()) . '"';
    if ($draft) $a .= ' data-draft="' . e($draft['datos']) . '" data-draft-fecha="' . e(date('d/m/Y H:i', strtotime($draft['fecha']))) . '"';
    return $a;
}
// POST /borrador: accion=guardar (clave, datos JSON) o accion=descartar (clave).
function p_borrador() {
    if (!is_post()) { http_response_code(405); exit; }
    csrf_check();
    header('Content-Type: application/json');
    $key = mb_substr(trim((string) ($_POST['clave'] ?? '')), 0, 200);
    if ($key === '') { echo '{"ok":false}'; exit; }
    if (($_POST['accion'] ?? '') === 'guardar') {
        $d = (string) ($_POST['datos'] ?? '');
        if (strlen($d) > 200000 || !is_array(json_decode($d, true))) { echo '{"ok":false}'; exit; }
        draft_save($key, $d);
    } else draft_clear($key);
    echo '{"ok":true}'; exit;
}

// v1.8: elecciones cargadas como borrador (presentes, resultados por cargo y acta) y confirmadas después.
function migrate_v18($add) {
    $add('elecciones', 'tipo', 'VARCHAR(30)');
    $add('elecciones', 'acta_archivo', 'VARCHAR(255)');
}
// v1.7: Información de la Logia ordenada en secciones (logo, contacto por área, ubicación) y resoluciones por grado.
function migrate_v17($add) {
    foreach (['tratamiento' => 'VARCHAR(60)', 'tipo' => 'VARCHAR(60)', 'logo' => 'VARCHAR(255)', 'email_tesoreria' => 'VARCHAR(150)', 'email_hospitalia' => 'VARCHAR(150)',
        'pais' => 'VARCHAR(60)', 'provincia' => 'VARCHAR(80)', 'partido' => 'VARCHAR(100)', 'localidad' => 'VARCHAR(100)', 'piso' => 'VARCHAR(10)', 'depto' => 'VARCHAR(10)', 'cp' => 'VARCHAR(12)'] as $c => $t)
        $add('logia', $c, $t);
    // El e-mail general pasa a ser el de Secretaría y la dirección del templo, la calle.
    if ($add('logia', 'email_secretaria', 'VARCHAR(150)')) q('UPDATE logia SET email_secretaria = email');
    if ($add('logia', 'calle', 'VARCHAR(200)')) q('UPDATE logia SET calle = direccion');
    q("UPDATE logia SET pais = 'Argentina' WHERE pais IS NULL OR pais = ''");
    q("UPDATE logia SET tratamiento = 'Resp.·. Loja' WHERE tratamiento IS NULL OR tratamiento = ''");
    q("UPDATE logia SET tipo = 'Simbólica' WHERE tipo IS NULL OR tipo = ''");
    $add('resoluciones', 'grado', 'INTEGER DEFAULT 1');
    $add('resoluciones', 'archivo', 'VARCHAR(255)');
    q('UPDATE resoluciones SET grado = 1 WHERE grado IS NULL');
}
// v1.6: formularios de tenidas con asistentes, convocados y libro de asistencia.
function migrate_v16($add) {
    $add('tenidas', 'libro_archivo', 'VARCHAR(255)');
    $add('tenidas', 'email_respuesta', 'VARCHAR(150)');
}
// v1.5: Tenidas, Biblioteca, Tesorería e Hospitalía con más datos.
function migrate_v15($add, $nuevas) {
    $add('acciones_filantropicas', 'hermano_id', 'INTEGER');
    $add('acciones_filantropicas', 'archivo', 'VARCHAR(255)');
    // La acción se describe en un solo texto: el título pasa a la descripción.
    q("UPDATE acciones_filantropicas SET descripcion = titulo WHERE (descripcion IS NULL OR descripcion = '') AND titulo IS NOT NULL");
    if ($add('inventario', 'propietario', 'VARCHAR(100)')) q('UPDATE inventario SET propietario = ? WHERE propietario IS NULL', [logia_sigla()]);
    $add('documentos', 'autor', 'VARCHAR(150)');
    $add('movimientos', 'caja', 'VARCHAR(100)');
    $add('movimientos', 'categoria', 'VARCHAR(100)');
    $add('tenidas', 'archivo', 'VARCHAR(255)');
    $add('tenidas', 'acta_archivo', 'VARCHAR(255)');
    $add('tenidas', 'visitantes', 'INTEGER DEFAULT 0');
    if (!val("SELECT COUNT(*) FROM catalogos WHERE tipo = 'cuenta_tes'")) seed_catalogos_tesoreria();
    q("UPDATE movimientos SET caja = 'Dinheiro' WHERE caja IS NULL");
    q("UPDATE movimientos SET categoria = 'Sem categoria' WHERE categoria IS NULL");
    // La nueva sección Tesorería → Administración hereda los permisos de Cuotas y pagos.
    if (!val("SELECT COUNT(*) FROM permisos WHERE modulo = 'tesoreria/catalogos'"))
        foreach (rows("SELECT * FROM permisos WHERE modulo = 'tesoreria/administracion'") as $p)
            insert('permisos', ['modulo' => 'tesoreria/catalogos', 'tipo' => $p['tipo'], 'ref_id' => $p['ref_id'], 'ver' => $p['ver'], 'editar' => $p['editar']]);
}
// Sigla corta de la Logia para el inventario (por ejemplo «AC000»).
function logia_sigla() {
    $l = row('SELECT nombre, numero FROM logia WHERE id = 1') ?: ['nombre' => 'Loja', 'numero' => ''];
    $ini = ''; foreach (preg_split('/\s+/', preg_replace('/^(Respeit[aá]vel\s+|Respetable\s+)?(Loja|Logia)\s+/iu', '', (string) $l['nombre'])) as $w) if ($w !== '') $ini .= mb_strtoupper(mb_substr($w, 0, 1));
    return $ini . preg_replace('/\D/', '', (string) $l['numero']);
}
// Cuentas y categorías de Tesorería. Las marcadas como fijas no se pueden editar ni borrar.
const TES_FIJAS = ['Dinheiro', 'Sem categoria', 'Transferência entre contas', 'Mensalidades', 'Capitações', 'Cerimônias', 'Grande Loja'];
function seed_catalogos_tesoreria() {
    foreach (['Dinheiro', 'Banco'] as $i => $n) insert('catalogos', ['tipo' => 'cuenta_tes', 'nombre' => $n, 'orden' => $i + 1]);
    foreach (['Filiação', 'Aluguel do Templo', 'Capitações', 'Cerimônias', 'Mensalidades', 'Diploma de Mestre Maçom', 'Doações', 'Despesas', 'Grande Loja', 'Passaporte Maçônico', 'Regalia',
        'Rituais ou Livros', 'Sem categoria', 'Transferência entre contas'] as $i => $n) insert('catalogos', ['tipo' => 'cat_tes', 'nombre' => $n, 'orden' => $i + 1]);
}

function migrate_v14($add, $nuevas) {
    $dom = ['pais' => 'VARCHAR(60)', 'provincia' => 'VARCHAR(80)', 'partido' => 'VARCHAR(100)', 'localidad' => 'VARCHAR(100)', 'calle' => 'VARCHAR(200)', 'piso' => 'VARCHAR(10)', 'depto' => 'VARCHAR(10)', 'cp' => 'VARCHAR(12)',
        'otro_telefono' => 'VARCHAR(50)', 'otro_email' => 'VARCHAR(150)'];
    foreach (['hermanos', 'admisiones', 'afiliaciones'] as $t) foreach ($dom as $c => $ty) $add($t, $c, $ty);
    foreach (['clave_temporal' => 'INTEGER DEFAULT 0', 'totp_secret' => 'VARCHAR(64)', 'totp_activo' => 'INTEGER DEFAULT 0', 'telegram_codigo' => 'VARCHAR(20)', 'telegram_chat' => 'VARCHAR(40)'] as $c => $ty) $add('usuarios', $c, $ty);
    foreach (['seccion' => 'VARCHAR(60)', 'accion' => 'VARCHAR(60)', 'enlace' => 'VARCHAR(200)', 'canal' => "VARCHAR(30) DEFAULT 'Sistema'"] as $c => $ty) $add('notificaciones', $c, $ty);
    $add('documentos', 'clasificacion', 'VARCHAR(100)');
    $add('delegados', 'tipo', 'VARCHAR(100)');
    foreach (['tipo_doc' => 'VARCHAR(20)', 'nacionalidad' => 'VARCHAR(60)', 'estado_civil' => 'VARCHAR(30)', 'origen' => 'VARCHAR(150)', 'resultado' => 'VARCHAR(150)',
        'boletin' => 'VARCHAR(150)', 'detalle_estado' => 'VARCHAR(250)', 'archivo' => 'VARCHAR(255)'] as $c => $ty) $add('admisiones', $c, $ty);
    foreach (['matricula' => 'VARCHAR(20)', 'nombre_simbolico' => 'VARCHAR(100)', 'fecha_iniciacion' => 'VARCHAR(10)', 'fecha_aumento' => 'VARCHAR(10)', 'fecha_exaltacion' => 'VARCHAR(10)',
        'tipo_doc' => 'VARCHAR(20)', 'dni' => 'VARCHAR(20)', 'nacimiento' => 'VARCHAR(10)', 'nacionalidad' => 'VARCHAR(60)', 'telefono' => 'VARCHAR(50)', 'email' => 'VARCHAR(150)',
        'detalle_estado' => 'VARCHAR(250)'] as $c => $ty) $add('afiliaciones', $c, $ty);
    if ($add('tickets', 'referencia', 'VARCHAR(40)')) {
        $add('tickets', 'categoria', 'VARCHAR(60)'); $add('tickets', 'actualizado', 'VARCHAR(19)');
        $admin = val("SELECT id FROM usuarios WHERE rol = 'admin' ORDER BY id LIMIT 1");
        foreach (rows('SELECT * FROM tickets') as $t) {
            if ($t['respuesta']) insert('ticket_mensajes', ['ticket_id' => $t['id'], 'usuario_id' => $admin, 'fecha' => $t['fecha'], 'texto' => $t['respuesta']]);
            update('tickets', ['referencia' => ticket_ref($t['id'], $t['usuario_id']), 'categoria' => 'Consulta geral', 'actualizado' => $t['fecha'],
                'estado' => $t['estado'] === 'resuelto' ? 'Fechado' : ($t['respuesta'] ? 'Respondido' : 'Aberto')], $t['id']);
        }
    }
    if (in_array('catalogos', $nuevas, true) || !val('SELECT COUNT(*) FROM catalogos')) {
        seed_catalogos();
        $mapA = ['solicitud' => 'Em andamento', 'entrevistas' => 'Em andamento', 'votacion' => 'Em andamento', 'aprobado' => 'Próximo a iniciar', 'rechazado' => 'Rejeitado', 'iniciado' => 'Iniciado'];
        foreach ($mapA as $o => $n) q('UPDATE admisiones SET estado = ? WHERE estado = ?', [$n, $o]);
        foreach (['en trámite' => 'Em andamento', 'aprobada' => 'Aprovada', 'rechazada' => 'Rejeitada'] as $o => $n) q('UPDATE afiliaciones SET estado = ? WHERE estado = ?', [$n, $o]);
        q("UPDATE admisiones SET tipo_doc = 'DNI', pais = 'Argentina', origen = 'Apresentado por um Irmão' WHERE tipo_doc IS NULL");
        q("UPDATE afiliaciones SET tipo_doc = 'DNI', pais = 'Argentina' WHERE tipo_doc IS NULL");
        q("UPDATE hermanos SET pais = 'Argentina', calle = direccion WHERE pais IS NULL");
        // Correspondencia pasa a su propia sección: hereda los permisos de la anterior.
        foreach (rows("SELECT * FROM permisos WHERE modulo = 'secretaria/administracion'") as $p)
            insert('permisos', ['modulo' => 'secretaria/correspondencia', 'tipo' => $p['tipo'], 'ref_id' => $p['ref_id'], 'ver' => $p['ver'], 'editar' => $p['editar']]);
    }
    setting_set('schema_v', '14');
}

// Catálogos de Secretaría → Administración (valores iniciales editables).
function seed_catalogos() {
    $ins = function ($tipo, array $items) { foreach ($items as $i => $it) insert('catalogos', ['tipo' => $tipo, 'orden' => $i + 1] + (is_array($it) ? $it : ['nombre' => $it])); };
    $mes = (int) setting('anio_masonico_mes', 3) ?: 3; $y = (int) date('Y') - ((int) date('n') < $mes ? 1 : 0);
    $anios = [];
    for ($a = $y - 2; $a <= $y + 1; $a++) $anios[] = ['nombre' => "Ano maçônico $a-" . ($a + 1), 'desde' => sprintf('%04d-%02d-01', $a, $mes), 'hasta' => date('Y-m-d', strtotime(sprintf('%04d-%02d-01', $a + 1, $mes) . ' -1 day'))];
    $ins('anio', $anios);
    $ins('tipo_tenida', ['Ordinária', 'Extraordinária', 'Magna', 'Branca', 'Fúnebre', 'De instrução', 'De iniciação', 'De elevação', 'De exaltação', 'Sessão de Mestres', 'Conjunta', 'Econômica']);
    $ins('cat_doc', ['Regulamentos', 'Atas', 'Balanços', 'Circulares', 'Decretos', 'Rituais', 'Formulários', 'Trabalhos', 'Outros']);
    $ins('cat_evento', ['Sem categoria', 'Sessão', 'Ágape', 'Reunião', 'Capacitação', 'Social', 'Visita', 'Aniversário']);
    $ins('tipo_delegado', ['Perante a Grande Loja', 'Perante o Conselho Regional', 'Perante a Comissão de Beneficência', 'Perante outra Loja', 'Representante em Congresso']);
    $ins('sit_admision', [['nombre' => 'Em andamento', 'color_fila' => '#2563eb', 'color_texto' => '#ffffff'], ['nombre' => 'Indução', 'color_fila' => '#eab308', 'color_texto' => '#1c1917'],
        ['nombre' => 'Próximo a iniciar', 'color_fila' => '#9333ea', 'color_texto' => '#ffffff'], ['nombre' => 'Iniciado', 'color_fila' => '#16a34a', 'color_texto' => '#ffffff'],
        ['nombre' => 'Pausado', 'color_fila' => '', 'color_texto' => ''], ['nombre' => 'Não responde', 'color_fila' => '#f59e0b', 'color_texto' => '#ffffff'],
        ['nombre' => 'Desistente', 'color_fila' => '#d6d3a0', 'color_texto' => '#3f3f46'], ['nombre' => 'Rejeitado', 'color_fila' => '#dc2626', 'color_texto' => '#ffffff'],
        ['nombre' => 'Transferido para outra Loja', 'color_fila' => '', 'color_texto' => '']]);
    $ins('sit_afiliacion', [['nombre' => 'Em andamento', 'color_fila' => '#2563eb', 'color_texto' => '#ffffff'], ['nombre' => 'Aprovada', 'color_fila' => '#9333ea', 'color_texto' => '#ffffff'],
        ['nombre' => 'Filiado', 'color_fila' => '#16a34a', 'color_texto' => '#ffffff'], ['nombre' => 'Pausada', 'color_fila' => '', 'color_texto' => ''],
        ['nombre' => 'Desistiu', 'color_fila' => '#d6d3a0', 'color_texto' => '#3f3f46'], ['nombre' => 'Rejeitada', 'color_fila' => '#dc2626', 'color_texto' => '#ffffff']]);
}
function catalogo($tipo) {
    static $c = [];
    return $c[$tipo] ??= rows('SELECT * FROM catalogos WHERE tipo = ? ORDER BY orden, nombre', [$tipo]);
}
function catalogo_options($tipo) { $o = []; foreach (catalogo($tipo) as $r) $o[$r['nombre']] = $r['nombre']; return $o; }
// Etiqueta de estado con los colores del catálogo
function estado_badge($tipo, $nombre) {
    if ($nombre === null || $nombre === '') return '';
    foreach (catalogo($tipo) as $r) if ($r['nombre'] === $nombre && $r['color_fila'])
        return '<span class="st-badge" style="background:' . e($r['color_fila']) . ';color:' . e($r['color_texto'] ?: '#fff') . '">' . e($nombre) . '</span>';
    return '<span class="st-badge plain">' . e($nombre) . '</span>';
}
function ticket_ref($id, $uid) {
    $num = preg_replace('/\D/', '', (string) val('SELECT numero FROM logia WHERE id = 1')) ?: '0';
    $mat = val('SELECT h.matricula FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ?', [$uid]) ?: str_pad((string) $uid, 6, '0', STR_PAD_LEFT);
    return $num . '-' . $mat . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
}

/* ---------- Config persistente ---------- */
// Valores de configuración: se leen una vez por pedido; setting_set() también actualiza lo leído.
function setting($k, $def = null) {
    if (!isset($GLOBALS['SETTINGS'])) { $GLOBALS['SETTINGS'] = []; foreach (rows('SELECT clave, valor FROM config') as $r) $GLOBALS['SETTINGS'][$r['clave']] = $r['valor']; }
    return $GLOBALS['SETTINGS'][$k] ?? $def;
}
function setting_set($k, $v) {
    q('DELETE FROM config WHERE clave = ?', [$k]); q('INSERT INTO config (clave, valor) VALUES (?, ?)', [$k, $v]);
    if (isset($GLOBALS['SETTINGS'])) $GLOBALS['SETTINGS'][$k] = $v;
}

/* ---------- Helpers de vista ---------- */
function e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function url($p = '') { return BASE_URL . '/' . ltrim($p, '/'); }
function asset($p) { $f = __DIR__ . '/../public/assets/' . $p; return url('assets/' . $p) . (is_file($f) ? '?v=' . filemtime($f) : ''); }
function upload_url($f) { return $f ? BASE_URL . cfg('upload_url') . '/' . rawurlencode($f) : ''; }
// Archivos de un campo 'file' con 'privado' => subcarpeta: se guardan como «p:nombre» fuera de public/ y se sirven por la ruta 'ver_url' del registro
// (que controla el permiso). Los que no tienen el prefijo son los anteriores, todavía en /uploads.
function archivo_privado($v) { return is_string($v) && str_starts_with($v, 'p:'); }
function archivo_nombre($v) { return archivo_privado($v) ? substr($v, 2) : (string) $v; }
function archivo_url($v, array $fd = [], $id = null) {
    if (!$v) return '';
    if (!archivo_privado($v) && !($id && !empty($fd['ver_url']))) return upload_url($v); // anterior sin registro: el enlace viejo (redirige con sesión)
    return $id && !empty($fd['ver_url']) ? url(str_replace('{id}', (string) (int) $id, $fd['ver_url'])) : '';
}
function money($n) { $n = (float) $n; return ($n < 0 ? '-' : '') . '$ ' . number_format(abs($n), 2, ',', '.'); }
function fdate($d) { if (!$d) return ''; $t = strtotime($d); return $t ? date('d/m/Y', $t) : $d; }
function fdatetime($d) { if (!$d) return ''; $t = strtotime($d); return $t ? date('d/m/Y H:i', $t) : $d; }
function today() { return date('Y-m-d'); }
function now() { return date('Y-m-d H:i:s'); }
// Sólo redirige dentro del propio sitio: una URL absoluta de otro dominio (o «//dominio», «/\dominio») va al inicio.
function redirect($p) {
    $p = (string) $p;
    if (preg_match('#^https?://#i', $p)) {
        if (strcasecmp((string) parse_url($p, PHP_URL_HOST), (string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) !== 0) $p = 'dashboard';
        else { header('Location: ' . $p); exit; }
    }
    header('Location: ' . url(ltrim($p, "/\\ \t"))); exit;
}
function is_post() { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function post($k, $def = '') { return isset($_POST[$k]) ? (is_string($_POST[$k]) ? trim($_POST[$k]) : $_POST[$k]) : $def; }
function get($k, $def = '') { return isset($_GET[$k]) ? trim((string) $_GET[$k]) : $def; }

const GRADOS = [1 => 'Aprendiz', 2 => 'Companheiro', 3 => 'Mestre'];
const MESES = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
function grado($g) { return GRADOS[(int) $g] ?? '—'; }
function edad($nac, $ref = null) { if (!$nac) return null; return (int) date_diff(date_create($nac), date_create($ref ?: today()))->y; }
function nombre_h($h) { return $h ? mb_strtoupper($h['apellido']) . ', ' . $h['nombres'] : '—'; }
function hermano_nombre($id) {
    static $c = [];
    if (!$id) return '—';
    if (!isset($c[$id])) $c[$id] = nombre_h(row('SELECT apellido, nombres FROM hermanos WHERE id = ?', [$id]));
    return $c[$id];
}
function hermanos_options($soloActivos = false) {
    $w = $soloActivos ? "WHERE estado = 'activo'" : '';
    $o = [];
    foreach (rows("SELECT id, apellido, nombres FROM hermanos $w ORDER BY apellido, nombres") as $h) $o[$h['id']] = nombre_h($h);
    return $o;
}
function cargos_options() {
    $o = []; foreach (rows('SELECT id, nombre FROM cargos ORDER BY orden, nombre') as $c) $o[$c['id']] = $c['nombre']; return $o;
}

/* ---------- Sesión, CSRF, flash ---------- */
// Minutos sin actividad tras los que la sesión se cierra sola (SESION_INACTIVIDAD_MIN en el entorno; 120 por defecto).
function sesion_inactividad() { return max(5, (int) (getenv('SESION_INACTIVIDAD_MIN') ?: 120)) * 60; }
function start_session() {
    if (session_status() === PHP_SESSION_NONE) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        ini_set('session.use_strict_mode', '1');   // no acepta identificadores de sesión inventados (fijación de sesión)
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
        // Con HTTPS, el prefijo __Host- impide que un subdominio o una conexión sin cifrar fije o lea la cookie.
        session_name($https ? '__Host-acacia' : 'acacia');
        session_start();
        // Inactividad: pasado el plazo, la sesión se descarta y hay que volver a entrar.
        $t = time();
        if (!empty($_SESSION['uid']) && isset($_SESSION['ult_act']) && $t - (int) $_SESSION['ult_act'] > sesion_inactividad()) {
            $_SESSION = []; session_regenerate_id(true);
            $_SESSION['flash'][] = ['err', 'Sua sessão expirou por inatividade. Entre novamente.'];
        }
        $_SESSION['ult_act'] = $t;
    }
}
function csrf_token() { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field() { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check() {
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) { http_response_code(419); exit('Sessão expirada. Volte e recarregue a página.'); }
}

// Nonce de la política CSP: los <script> en línea sólo corren si lo llevan.
function csp_nonce() { static $n = null; return $n ??= base64_encode(random_bytes(18)); }
// Cabeceras de seguridad de cada respuesta. Las que envía después una ruta en particular (archivos, PDF) las reemplazan.
function cabeceras_seguridad() {
    if (headers_sent()) return;
    header_remove('X-Powered-By');
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob: https://img.youtube.com; font-src 'self' data:; connect-src 'self'; media-src 'self' blob:; "
        . "frame-src 'self' blob:; worker-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'"
        . ($https ? '; upgrade-insecure-requests' : ''));
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    // Las páginas tienen datos personales: no quedan en la caché del navegador ni de intermediarios (botón «atrás» tras salir).
    header('Cache-Control: no-store, max-age=0');
    if ($https) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
function flash($msg, $type = 'ok') { if (!in_array([$type, $msg], $_SESSION['flash'] ?? [], true)) $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes() { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

/* ---------- Auditoría y notificaciones ---------- */
// Campos que nunca se guardan en Auditoría (ni antes ni después): si cambian, queda sólo «(alterado)».
const AUDIT_SECRETOS = ['pass_hash', 'password', 'clave', 'clave_hash', 'clave_ant', 'actual', 'nueva', 'repetir', 'totp_secret', 'totp_recuperacion', 'recuperacion', 'codigo',
    'email_token', 'token', 'telegram_token', 'telegram_codigo', 'smtp_clave', '_csrf', 'csrf', 'session', 'sesion'];
function audit_limpiar($v) {
    if (!is_array($v)) return $v;
    foreach ($v as $k => $x) {
        if (is_string($k) && in_array(strtolower($k), AUDIT_SECRETOS, true)) $v[$k] = '(alterado)';
        elseif (is_array($x)) $v[$k] = audit_limpiar($x);
    }
    return $v;
}
// Un detalle en JSON pasa por la lista negra; un texto libre se guarda como viene (nunca se arma con secretos).
function audit_texto($d) {
    if (is_array($d)) return json_encode(audit_limpiar($d), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $d = (string) $d;
    if ($d !== '' && ($d[0] === '{' || $d[0] === '[') && is_array($j = json_decode($d, true))) return json_encode(audit_limpiar($j), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    return $d;
}
// Hermano afectado por un evento: el propio Hermano, el Hermano del registro (columna hermano_id) o el del usuario.
function audit_afectado($entidad, $id, $antes = null, $detalle = null) {
    foreach ([$antes, is_string($detalle) ? json_decode($detalle, true) : $detalle] as $a) if (is_array($a) && !empty($a['hermano_id']) && is_numeric($a['hermano_id'])) return (int) $a['hermano_id'];
    if (!$id || !preg_match('/^[a-z_]+$/', (string) $entidad)) return null;
    if (in_array($entidad, ['hermanos', 'perfil'], true)) return (int) $id;
    if ($entidad === 'usuarios') return ($h = val('SELECT hermano_id FROM usuarios WHERE id = ?', [$id])) ? (int) $h : null;
    static $sinCol = [];
    if (isset($sinCol[$entidad])) return null;
    try { $h = val("SELECT hermano_id FROM $entidad WHERE id = ?", [$id]); return $h ? (int) $h : null; } catch (Throwable $e) { $sinCol[$entidad] = 1; return null; }
}
// $antes: valores anteriores de lo que cambió (editar) o el registro completo (borrar), para ver «antes → después» en el detalle.
// $afectado: Hermano al que se refiere el evento; si no se indica, se deduce del registro.
function audit($accion, $entidad, $id = null, $detalle = '', $antes = null, $afectado = null) {
    $antesArr = is_array($antes) ? $antes : (is_string($antes) ? json_decode($antes, true) : null);
    $antes = is_array($antes) ? ($antes ? audit_texto($antes) : null) : ($antes !== null ? audit_texto($antes) : null);
    $det = audit_texto($detalle);
    try { $afectado ??= audit_afectado($entidad, $id, $antesArr, $detalle); } catch (Throwable $e) { $afectado = null; }
    insert('auditoria', [
        'usuario_id' => $_SESSION['uid'] ?? null, 'fecha' => now(), 'accion' => $accion,
        'entidad' => $entidad, 'entidad_id' => $id, 'detalle' => mb_substr($det, 0, 2000),
        'antes' => $antes !== null ? mb_substr((string) $antes, 0, 8000) : null,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'cli', 'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? (PHP_SAPI === 'cli' ? 'console' : '')), 0, 255),
        'afectado_id' => $afectado ?: null,
    ]);
}
// De $antes, sólo los campos que cambian en $nuevo.
function audit_cambios(array $antes, array $nuevo) {
    $o = [];
    foreach ($nuevo as $k => $v) if (array_key_exists($k, $antes) && (string) $antes[$k] !== (string) (is_scalar($v) || $v === null ? $v : json_encode($v))) $o[$k] = $antes[$k];
    return $o;
}
// Aviso a un usuario. La campana se guarda al instante; Telegram y correo quedan en la cola de envíos (salen al terminar el pedido o por cron).
// $canales: ['telegram' => bool, 'correo' => bool, 'plantilla' => [clave, vars]] (lo arma avisar() según la configuración del módulo).
function notify($usuario_id, $titulo, $texto = '', $seccion = '', $accion = '', $enlace = '', array $canales = ['telegram' => true]) {
    $c = ['Sistema']; $meta = ['seccion' => $seccion, 'accion' => $accion, 'usuario_dest' => $usuario_id];
    if ($usuario_id && !empty($canales['telegram']) && setting('telegram_token') && ($chat = val('SELECT telegram_chat FROM usuarios WHERE id = ?', [$usuario_id]))) {
        telegram_encolar($chat, "<b>" . e($titulo) . "</b>" . ($texto !== '' ? "\n" . e($texto) : ''), $meta); $c[] = 'Telegram';
    }
    if ($usuario_id && !empty($canales['correo']) && function_exists('notif_correo') && notif_correo($usuario_id, $titulo, $texto, $enlace, $canales['plantilla'] ?? ['aviso', []], $meta)) $c[] = 'E-mail';
    insert('notificaciones', ['usuario_id' => $usuario_id, 'fecha' => now(), 'titulo' => $titulo, 'texto' => $texto, 'leida' => 0, 'vista' => 0,
        'seccion' => $seccion, 'accion' => $accion, 'enlace' => $enlace, 'canal' => count($c) > 2 ? implode(', ', array_slice($c, 0, -1)) . ' e ' . end($c) : implode(' e ', $c)]);
}
// Registro técnico (errores y eventos del sistema). Nunca corta la página si falla.
function registro($nivel, $origen, $mensaje, array $ctx = []) {
    static $dentro = false;
    if ($dentro) return; $dentro = true;
    try {
        insert('registros', ['fecha' => now(), 'nivel' => $nivel, 'origen' => mb_substr((string) $origen, 0, 40), 'mensaje' => mb_substr((string) $mensaje, 0, 1000),
            'contexto' => $ctx ? mb_substr(json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 4000) : null,
            'url' => mb_substr((string) ($_SERVER['REQUEST_METHOD'] ?? 'CLI') . ' ' . ($_SERVER['REQUEST_URI'] ?? implode(' ', $_SERVER['argv'] ?? [])), 0, 250),
            'usuario_id' => $_SESSION['uid'] ?? null, 'ip' => $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Throwable $e) { error_log('registro: ' . $e->getMessage()); }
    $dentro = false;
}
// Errores de PHP y excepciones no atrapadas van al Registro técnico (además del log del servidor).
function registro_instalar() {
    set_error_handler(function ($n, $s, $file, $line) {
        if (!(error_reporting() & $n)) return false;
        $niv = in_array($n, [E_WARNING, E_USER_WARNING, E_CORE_WARNING, E_COMPILE_WARNING], true) ? 'aviso' : (in_array($n, [E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED], true) ? 'info' : 'error');
        registro($niv, 'php', $s, ['archivo' => basename($file) . ':' . $line]);
        return false; // sigue el manejo normal de PHP
    });
    set_exception_handler(function (Throwable $e) {
        registro('error', 'php', get_class($e) . ': ' . $e->getMessage(), ['archivo' => basename($e->getFile()) . ':' . $e->getLine(), 'traza' => mb_substr($e->getTraceAsString(), 0, 2000)]);
        error_log((string) $e);
        if (!headers_sent()) http_response_code(500);
        echo app_debug() ? '<pre>' . htmlspecialchars((string) $e) . '</pre>' : 'Ocorreu um erro inesperado. Ele foi registrado para que um administrador o revise.';
    });
    register_shutdown_function(function () {
        $x = error_get_last();
        if ($x && in_array($x['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) registro('error', 'php', $x['message'], ['archivo' => basename($x['file']) . ':' . $x['line']]);
    });
}
/* ---------- Envíos (correo y Telegram) ---------- */
// Todos los envíos quedan en la tabla «correos» (Sistema → Envíos) con canal, sección, acción, estado e intentos.
// Estados: pendiente (en la cola), aceptado (el servidor de correo o Telegram lo aceptó: no sabemos si llegó), fallido, rebotó (marcado a mano).
// Del cuerpo sólo se guarda lo pendiente; al salir se borra (puede llevar enlaces de un solo uso).

// Telegram: envío directo (corta a los 4 s). Devuelve [aceptado, motivo del fallo].
function telegram_transportar($chat, $html) {
    $tok = setting('telegram_token');
    if (!$tok) return [false, 'Não há um bot do Telegram cadastrado em Configuração.'];
    if (!$chat) return [false, 'O usuário não vinculou o Telegram.'];
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 4, 'ignore_errors' => true, 'header' => "Content-Type: application/json\r\n",
        'content' => json_encode(['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML'])]]);
    $r = @file_get_contents('https://api.telegram.org/bot' . $tok . '/sendMessage', false, $ctx);
    if ($r === false) return [false, 'O Telegram não respondeu (sem conexão ou demora de mais de 4 s).'];
    $j = json_decode($r, true);
    return !empty($j['ok']) ? [true, ''] : [false, 'O Telegram o recusou: ' . mb_substr((string) ($j['description'] ?? 'resposta inválida'), 0, 200)];
}
// Envío directo por Telegram, registrado. Devuelve true si Telegram lo aceptó.
function telegram_send($chat, $html, array $meta = []) { return envio_directo('telegram', (string) $chat, '', $html, $meta + ['tipo' => 'telegram']); }
function telegram_encolar($chat, $html, array $meta = []) { return envio_encolar('telegram', (string) $chat, '', $html, $meta + ['tipo' => 'telegram']); }

// URL absoluta (para enlaces que salen por correo).
function abs_url($p) {
    $host = preg_replace('/[^A-Za-z0-9.:\[\]-]/', '', $_SERVER['HTTP_HOST'] ?? (setting('url_publica_host') ?: 'localhost'));
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $host . url($p);
}
// Modo prueba: sólo con APP_DEBUG=1/true/on/yes en el entorno. Vacío, 0, false u off lo dejan apagado.
function app_debug(): bool { return in_array(strtolower(trim((string) getenv('APP_DEBUG'))), ['1', 'true', 'on', 'yes'], true); }

// Transporte de correo: SMTP si config.php lo define (host), si no mail() de PHP.
function smtp_conf() { $s = cfg('smtp') ?: []; return !empty($s['host']) ? $s + ['port' => 587, 'cifrado' => 'tls', 'usuario' => '', 'clave' => '', 'remitente' => '', 'verificar_certificado' => true, 'timeout' => 15] : null; }
function correo_transporte_txt() { $s = smtp_conf(); return $s ? 'SMTP (' . $s['host'] . ':' . (int) $s['port'] . ', ' . (['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS'][strtolower((string) $s['cifrado'])] ?? 'sem criptografia') . ')' : 'mail() do PHP'; }
function correo_remitente() {
    $s = smtp_conf();
    $f = ($s['remitente'] ?? '') ?: (setting('mail_from') ?: 'nao-responder@' . (preg_replace('/:\d+$/', '', preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? '')) ?: 'localhost'));
    return filter_var($f, FILTER_VALIDATE_EMAIL) ? $f : 'nao-responder@localhost';
}
// Envía ya mismo un correo de texto. Devuelve [aceptado, motivo del fallo]. No registra nada.
function correo_transportar($to, $asunto, $texto) {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, 'Destinatário inválido.'];
    $from = correo_remitente(); $nom = '=?UTF-8?B?' . base64_encode((string) cfg('app_name')) . '?=';
    $subj = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
    $texto = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $texto));
    [$ct, $cuerpo] = correo_mime($texto);
    if ($s = smtp_conf()) {
        $dom = substr(strrchr($from, '@'), 1) ?: 'localhost';
        $msg = "Date: " . date('r') . "\r\nFrom: $nom <$from>\r\nTo: <$to>\r\nSubject: $subj\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@$dom>\r\n"
            . "MIME-Version: 1.0\r\n$ct\r\n\r\n" . $cuerpo;
        return smtp_enviar($s, $from, $to, $msg);
    }
    $ok = false; $err = '';
    $hdr = "From: $nom <$from>\r\nMIME-Version: 1.0\r\n$ct";
    set_error_handler(function ($n, $s) use (&$err) { $err = html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8'); return true; });
    try { $ok = mail($to, $subj, $cuerpo, $hdr); } catch (Throwable $e) { $err = $e->getMessage(); }
    restore_error_handler();
    if (!$ok && $err === '') $err = 'O servidor não aceitou o e-mail (verifique a configuração de mail no PHP).';
    return [$ok, $err];
}
// Cuerpo MIME del correo. Sin logo: texto solo (como siempre). Con logo: texto + versión HTML con el logo adjunto en línea
// (cid:), así se ve sin publicar nada ni depender de que el lector de correo cargue imágenes remotas.
function correo_mime($texto) {
    $b64 = fn($s) => rtrim(chunk_split(base64_encode($s), 76, "\r\n"));
    $logo = correo_logo();
    if (!$logo) return ["Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64", $b64($texto)];
    [$bytes, $mime, $ext] = $logo;
    $alt = 'alt-' . bin2hex(random_bytes(8)); $rel = 'rel-' . bin2hex(random_bytes(8));
    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body style="margin:0;padding:16px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#222">'
        . '<div style="max-width:600px;margin:0 auto"><div style="text-align:center;padding-bottom:12px;border-bottom:1px solid #ddd">'
        . '<img src="cid:logo@acacia" alt="" style="max-height:80px;max-width:200px"><div style="font-weight:bold;margin-top:6px">' . e(logia_nombre()) . '</div></div>'
        . '<div style="padding-top:12px">' . nl2br(preg_replace('~https?://[^\s<]+~', '<a href="$0">$0</a>', e(str_replace("\r\n", "\n", $texto))), false) . '</div></div></body></html>';
    $cuerpo = "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($texto) . "\r\n"
        . "--$alt\r\nContent-Type: multipart/related; boundary=\"$rel\"\r\n\r\n"
        . "--$rel\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html) . "\r\n"
        . "--$rel\r\nContent-Type: $mime\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <logo@acacia>\r\nContent-Disposition: inline; filename=\"logo.$ext\"\r\n\r\n" . $b64($bytes) . "\r\n"
        . "--$rel--\r\n--$alt--";
    return ["Content-Type: multipart/alternative; boundary=\"$alt\"", $cuerpo];
}
// Logo del Taller para los correos: sólo imágenes JPG, PNG o GIF de hasta 300 KB (si no, el correo sale sin logo).
function correo_logo() {
    try {
        $p = logo_ruta((string) val('SELECT logo FROM logia WHERE id = 1'));
        if (!$p || filesize($p) > 300 * 1024) return null;
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'][strtolower(pathinfo($p, PATHINFO_EXTENSION))] ?? null;
        return $mime ? [file_get_contents($p), $mime, $mime === 'image/jpeg' ? 'jpg' : substr($mime, 6)] : null;
    } catch (Throwable $e) { return null; }
}
// Cliente SMTP mínimo en PHP puro: EHLO, STARTTLS o SSL, AUTH LOGIN, MAIL FROM, RCPT TO, DATA. Devuelve [aceptado, motivo].
function smtp_enviar(array $c, $from, $to, $msg) {
    $host = (string) $c['host']; $port = (int) $c['port'] ?: 587; $cif = strtolower((string) $c['cifrado']); $to_s = (int) ($c['timeout'] ?? 15) ?: 15;
    $v = !empty($c['verificar_certificado']);
    $ctx = stream_context_create(['ssl' => ['verify_peer' => $v, 'verify_peer_name' => $v, 'allow_self_signed' => !$v, 'peer_name' => $host, 'SNI_enabled' => true]]);
    $fp = @stream_socket_client(($cif === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $en, $es, $to_s, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return [false, "SMTP: não foi possível conectar a $host:$port" . ($es ? " ($es)" : '') . '.'];
    stream_set_timeout($fp, $to_s);
    $read = function () use ($fp) { $r = ''; while (($l = fgets($fp, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
    $cmd = function ($line, $ok, $etapa) use ($fp, $read) {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $r = $read(); $code = (int) substr($r, 0, 3);
        if (!in_array($code, (array) $ok, true)) throw new RuntimeException($etapa . ': ' . (trim(preg_replace('/\s+/', ' ', $r)) ?: 'o servidor não respondeu'));
        return $r;
    };
    $ehlo = 'EHLO ' . (preg_replace('/[^A-Za-z0-9.-]/', '', (string) gethostname()) ?: 'localhost');
    try {
        $cmd(null, 220, 'saudação');
        $r = $cmd($ehlo, 250, 'EHLO');
        if ($cif === 'tls') {
            if (stripos($r, 'STARTTLS') === false) throw new RuntimeException('o servidor não oferece STARTTLS (tente com criptografia «ssl» ou «ninguno»)');
            $cmd('STARTTLS', 220, 'STARTTLS');
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('não foi possível iniciar o TLS (certificado inválido ou versão não suportada)');
            $cmd($ehlo, 250, 'EHLO');
        }
        if ((string) $c['usuario'] !== '') {
            $cmd('AUTH LOGIN', 334, 'AUTH');
            $cmd(base64_encode((string) $c['usuario']), 334, 'AUTH (usuário)');
            $cmd(base64_encode((string) $c['clave']), 235, 'AUTH (senha)');
        }
        $cmd("MAIL FROM:<$from>", 250, 'MAIL FROM');
        $cmd("RCPT TO:<$to>", [250, 251], 'RCPT TO');
        $cmd('DATA', 354, 'DATA');
        $cmd(preg_replace('/^\./m', '..', $msg) . "\r\n.", 250, 'envio da mensagem');
        try { $cmd('QUIT', 221, 'QUIT'); } catch (RuntimeException $e) {}
        fclose($fp);
        return [true, ''];
    } catch (RuntimeException $e) {
        @fwrite($fp, "QUIT\r\n"); @fclose($fp);
        return [false, 'SMTP: ' . mb_substr($e->getMessage(), 0, 230)];
    }
}
// Transporte según el canal.
function envio_transportar($canal, $destino, $asunto, $cuerpo) { return $canal === 'telegram' ? telegram_transportar($destino, $cuerpo) : correo_transportar($destino, $asunto, $cuerpo); }
// Nombre visible del destinatario (en Telegram, el Hermano del chat; nunca el número de chat).
function envio_dest_txt($canal, $destino, array $meta) {
    if ($canal !== 'telegram') return mb_substr((string) $destino, 0, 150);
    $u = !empty($meta['usuario_dest']) ? row('SELECT u.email, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.id = ?', [(int) $meta['usuario_dest']]) : null;
    if (!$u) $u = row('SELECT u.id, u.email, h.apellido, h.nombres FROM usuarios u LEFT JOIN hermanos h ON h.id = u.hermano_id WHERE u.telegram_chat = ?', [(string) $destino]);
    return $u ? mb_substr(($u['apellido'] ? nombre_h($u) : $u['email']), 0, 150) : 'Chat do Telegram';
}
function envio_fila($canal, $destino, $asunto, $cuerpo, array $meta) {
    return ['fecha' => now(), 'usuario_id' => $_SESSION['uid'] ?? null, 'canal' => $canal, 'destino' => mb_substr((string) $destino, 0, 150), 'destinatario' => envio_dest_txt($canal, $destino, $meta),
        'asunto' => mb_substr((string) ($asunto !== '' ? $asunto : strip_tags(strtok((string) $cuerpo, "\n"))), 0, 200), 'tipo' => mb_substr((string) ($meta['tipo'] ?? ''), 0, 40),
        'seccion' => mb_substr((string) ($meta['seccion'] ?? ''), 0, 60), 'accion' => mb_substr((string) ($meta['accion'] ?? ''), 0, 80),
        'usuario_dest' => !empty($meta['usuario_dest']) ? (int) $meta['usuario_dest'] : null];
}
// A la cola: sale al terminar el pedido (o con el cron), con reintentos.
function envio_encolar($canal, $destino, $asunto, $cuerpo, array $meta = []) {
    if ($canal === 'correo' && !filter_var($destino, FILTER_VALIDATE_EMAIL)) return false;
    try { insert('correos', envio_fila($canal, $destino, $asunto, $cuerpo, $meta) + ['estado' => 'pendiente', 'intentos' => 0, 'proximo' => now(), 'cuerpo' => (string) $cuerpo]); }
    catch (Throwable $e) { error_log($e); return false; }
    $GLOBALS['ENVIOS_ENCOLADOS'] = ($GLOBALS['ENVIOS_ENCOLADOS'] ?? 0) + 1;
    return true;
}
function correo_encolar($to, $asunto, $texto, $tipo = '', array $meta = []) { return envio_encolar('correo', $to, $asunto, $texto, ['tipo' => $tipo] + $meta); }
// Envío inmediato (avisos de seguridad, pruebas): queda registrado con un intento. Devuelve true si se aceptó.
function envio_directo($canal, $destino, $asunto, $cuerpo, array $meta = []) {
    [$ok, $err] = envio_transportar($canal, $destino, $asunto, $cuerpo);
    try { insert('correos', envio_fila($canal, $destino, $asunto, $cuerpo, $meta) + ['estado' => $ok ? 'aceptado' : 'fallido', 'intentos' => 1, 'enviado' => now(), 'error' => mb_substr($err, 0, 250)]); }
    catch (Throwable $e) { error_log($e); }
    if (!$ok) registro('aviso', $canal, 'Não foi possível enviar ' . ($canal === 'telegram' ? 'uma mensagem do Telegram' : 'um e-mail') . ': ' . $err, ['destinatario' => $canal === 'telegram' ? envio_dest_txt($canal, $destino, $meta) : (string) $destino, 'tipo' => $meta['tipo'] ?? '']);
    $GLOBALS['ENVIO_ULTIMO_ERROR'] = $err;
    return $ok;
}
// Correo inmediato (lo usan los avisos de seguridad y las pruebas). Los envíos masivos van por correo_encolar().
function mail_send($to, $asunto, $texto, $tipo = '', array $meta = []) { return envio_directo('correo', (string) $to, $asunto, $texto, ['tipo' => $tipo] + $meta); }

/* ---------- Subida de archivos ---------- */
// Forma anterior (public/uploads). Ya no la usa ningún formulario: todo archivo nuevo va a la carpeta privada.
function handle_upload($field, $allowed = null, $maxMb = null) {
    if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
    $f = privado_guardar($field, 'archivos', $allowed ?? ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'mp3', 'zip'], $maxMb ?? cfg('max_upload_mb'));
    return $f ? 'p:' . $f[0] : null;
}

/* ---------- Archivos privados (fuera de public/: sólo se entregan por una ruta que controla el permiso) ---------- */
function privado_dir($sub) {
    $base = logia_es_principal() && cfg('private_dir') ? cfg('private_dir') : logia_data_dir() . '/privado';
    $d = $base . '/' . preg_replace('/[^a-z0-9_-]/', '', $sub);
    if (!is_dir($d)) @mkdir($d, 0770, true);
    return $d;
}
// Tipo real del archivo según sus primeros bytes (no alcanza con la extensión).
function archivo_tipo_real($path) {
    $b = (string) @file_get_contents($path, false, null, 0, 12);
    if (str_starts_with($b, '%PDF')) return 'application/pdf';
    if (str_starts_with($b, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($b, "\x89PNG")) return 'image/png';
    if (str_starts_with($b, 'GIF8')) return 'image/gif';
    if (str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP') return 'image/webp';
    if (str_starts_with($b, "PK\x03\x04")) return 'application/zip';
    if (str_starts_with($b, "\xD0\xCF\x11\xE0")) return 'application/msword';
    return '';
}
// Nombre interno de un archivo nuevo: <Sección>_<AAAAMMDD>_<uuid>.<ext>. Nunca el nombre original (queda en la tabla «archivos»).
const ARCHIVO_SECCIONES = ['tesoro' => 'Tesouraria', 'avatares' => 'Perfil', 'hermanos' => 'Irmaos', 'firmas' => 'Assinaturas', 'tmp' => 'Temporario', 'archivos' => 'Arquivo'];
function uuid4() { $b = random_bytes(16); $b[6] = chr((ord($b[6]) & 0x0f) | 0x40); $b[8] = chr((ord($b[8]) & 0x3f) | 0x80); return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4)); }
function archivo_nombre_nuevo($seccion, $ext) {
    $s = preg_replace('/[^A-Za-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $seccion) ?: '') ?: 'Arquivo';
    return ucfirst(strtolower($s)) . '_' . date('Ymd') . '_' . uuid4() . '.' . preg_replace('/[^a-z0-9]/', '', strtolower((string) $ext));
}
function archivo_registrar($nombre, $sub, $original, $mime, $tamano, $legado = 0) {
    try { insert('archivos', ['nombre' => $nombre, 'carpeta' => $sub, 'original' => mb_substr((string) $original, 0, 255), 'mime' => $mime, 'tamano' => (int) $tamano, 'fecha' => now(),
        'usuario_id' => $_SESSION['uid'] ?? null, 'legado' => $legado ? 1 : 0]); } catch (Throwable $e) { error_log($e); }
}
// Nombre original de un archivo guardado (para mostrarlo y como nombre de la descarga).
function archivo_original($v) {
    $n = archivo_nombre($v);
    if ($n === '') return '';
    static $c = [];
    return $c[$n] ??= ((string) val('SELECT original FROM archivos WHERE nombre = ? ORDER BY id DESC LIMIT 1', [$n]) ?: $n);
}
// Valida un archivo subido (o un adjunto temporal ya subido) y lo deja en la carpeta privada indicada.
// Devuelve [nombre interno, nombre original, tamaño, tipo] o null si no se eligió ninguno.
function privado_guardar($field, $sub, array $allowed, $maxMb = 10, ?int $idx = null, $seccion = null) {
    $f = $_FILES[$field] ?? null;
    if ($f && $idx !== null) $f = ['name' => $f['name'][$idx] ?? '', 'tmp_name' => $f['tmp_name'][$idx] ?? '', 'size' => $f['size'][$idx] ?? 0, 'error' => $f['error'][$idx] ?? UPLOAD_ERR_NO_FILE];
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || ($f['name'] ?? '') === '') {
        // Adjunto temporal: el archivo ya se subió por POST /ui/adjuntos-temporales y el formulario trae su token.
        $tok = $idx === null && function_exists('adjunto_temp_tomar') ? (string) ($_POST['_tmp_' . $field] ?? '') : '';
        return $tok !== '' ? adjunto_temp_tomar($tok, $sub, $allowed, $maxMb, $seccion) : null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Não foi possível enviar o arquivo (código ' . (int) $f['error'] . ').');
    [$ext, $mime] = archivo_validar($f['name'], $f['tmp_name'], (int) $f['size'], $allowed, $maxMb);
    $name = archivo_nombre_nuevo($seccion ?? (ARCHIVO_SECCIONES[$sub] ?? $sub), $ext);
    $dest = privado_dir($sub) . '/' . $name;
    if (!(is_uploaded_file($f['tmp_name']) ? move_uploaded_file($f['tmp_name'], $dest) : rename($f['tmp_name'], $dest))) throw new RuntimeException('Não foi possível salvar o arquivo.');
    $orig = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 255);
    archivo_registrar($name, $sub, $orig, $mime ?: 'application/octet-stream', (int) $f['size']);
    return [$name, $orig, (int) $f['size'], $mime ?: 'application/octet-stream'];
}
// Tamaño, extensión permitida y contenido acorde a la extensión. Devuelve [extensión, tipo real].
function archivo_validar($nombre, $tmp, $size, array $allowed, $maxMb) {
    if ($size > $maxMb * 1048576) throw new RuntimeException("O arquivo excede o tamanho máximo ($maxMb MB).");
    $ext = strtolower(pathinfo((string) $nombre, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) throw new RuntimeException('Tipo de arquivo não permitido (.' . $ext . '). São aceitos: ' . implode(', ', $allowed) . '.');
    $mime = archivo_tipo_real($tmp);
    $esperado = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'], 'gif' => ['image/gif'],
        'docx' => ['application/zip'], 'xlsx' => ['application/zip'], 'pptx' => ['application/zip'], 'doc' => ['application/msword'], 'xls' => ['application/msword'], 'ppt' => ['application/msword']][$ext] ?? null;
    if ($esperado && !in_array($mime, $esperado, true)) throw new RuntimeException('O conteúdo do arquivo não corresponde a um .' . $ext . '.');
    return [$ext, $mime];
}
// Guarda bytes ya leídos (por ejemplo, una firma dibujada) en la carpeta privada.
function privado_guardar_bytes($bin, $sub, $ext, $original = '') {
    $name = archivo_nombre_nuevo(ARCHIVO_SECCIONES[$sub] ?? $sub, $ext);
    if (file_put_contents(privado_dir($sub) . '/' . $name, $bin) === false) throw new RuntimeException('Não foi possível salvar o arquivo.');
    archivo_registrar($name, $sub, $original ?: $name, archivo_tipo_real(privado_dir($sub) . '/' . $name), strlen($bin));
    return $name;
}
function privado_path($sub, $name) { $n = basename((string) $name); return $n !== '' && $n === $name ? privado_dir($sub) . '/' . $n : ''; }
function privado_borrar($sub, $name) { $p = privado_path($sub, $name); if ($p && is_file($p)) @unlink($p); }
// Entrega un archivo privado (inline para ver, o como descarga) y termina.
function privado_enviar($sub, $name, $descarga = '', $mime = '', $inline = false) {
    $p = privado_path($sub, $name);
    if (!$p || !is_file($p)) { http_response_code(404); render('error', ['title' => 'Não encontrado', 'msg' => 'O arquivo não está mais disponível.']); exit; }
    archivo_enviar_ruta($p, $descarga ?: archivo_original($name), $mime, $inline);
}
// Entrega un archivo del disco con las cabeceras de seguridad y termina.
function archivo_enviar_ruta($p, $descarga, $mime = '', $inline = false) {
    while (ob_get_level() > 0) ob_end_clean();
    $mime = $mime ?: (archivo_tipo_real($p) ?: 'application/octet-stream');
    $descarga = preg_replace('/[\r\n"]/', '', (string) $descarga) ?: basename($p);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($p));
    header('X-Content-Type-Options: nosniff');
    // Un PDF con «sandbox» o «default-src 'none'» no se muestra en el visor de Chrome: a los PDF sólo se les limita quién los enmarca.
    header('Content-Security-Policy: ' . ($mime === 'application/pdf' ? "frame-ancestors 'self'" : "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'; sandbox"));
    // Las imágenes que se ven en la página (galería, miniaturas) se guardan un rato en el navegador de quien tiene sesión; el resto, nunca.
    header_remove('Expires'); header_remove('Pragma');
    header('Cache-Control: ' . ($inline && str_starts_with($mime, 'image/') ? 'private, max-age=3600' : 'private, no-store'));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\x20-\x7E]/', '_', $descarga) . '"; filename*=UTF-8\'\'' . rawurlencode($descarga));
    readfile($p); exit;
}
function tamano_txt($b) { $b = (int) $b; return $b >= 1048576 ? number_format($b / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($b / 1024)) . ' KB'; }

/* ---------- Finanzas ---------- */
function saldo_cuenta($cuenta) {
    return (float) val("SELECT COALESCE(SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE -monto END), 0) FROM movimientos WHERE cuenta = ?", [$cuenta]);
}
function saldo_hermano($hid) {
    $cuotas = (float) val('SELECT COALESCE(SUM(monto), 0) FROM cuotas WHERE hermano_id = ?', [$hid]);
    $pagos = (float) val('SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE hermano_id = ?', [$hid]);
    return $pagos - $cuotas; // negativo = deuda
}

/* ---------- Asistencia ---------- */
function asistencia_pct($hid, $desde = null) {
    $p = [$hid]; $w = '';
    if ($desde) { $w = 'AND t.fecha >= ?'; $p[] = $desde; }
    $r = row("SELECT COUNT(*) total, COALESCE(SUM(a.presente), 0) pres FROM asistencias a JOIN tenidas t ON t.id = a.tenida_id
              WHERE a.hermano_id = ? AND t.estado = 'realizada' $w", $p);
    return $r['total'] ? (int) round($r['pres'] * 100 / $r['total']) : null;
}
// Año masónico: configurable (mes de inicio), por defecto marzo.
function inicio_anio_masonico() {
    $m = (int) setting('anio_masonico_mes', 3);
    $y = (int) date('Y'); if ((int) date('n') < $m) $y--;
    return sprintf('%04d-%02d-01', $y, $m);
}
