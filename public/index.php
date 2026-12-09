<?php
// Front controller. Con el servidor embebido: php -S localhost:8000 -t public public/index.php
if (PHP_SAPI === 'cli-server') {
    $f = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    // Los archivos anteriores de /uploads nunca se entregan directo: pasan por la ruta que controla la sesión.
    if (is_file($f) && !str_starts_with((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/uploads/')) return false;
}
ob_start(); // la respuesta se junta en un búfer, para poder entregarla y cerrar la conexión antes de procesar la cola de envíos
require __DIR__ . '/../src/core.php';
require __DIR__ . '/../src/auth.php';
require __DIR__ . '/../src/render.php';
require __DIR__ . '/../src/crud.php';
require __DIR__ . '/../src/pages.php';
require __DIR__ . '/../src/sistema.php';
require __DIR__ . '/../src/secretaria.php';
require __DIR__ . '/../src/guia.php';
require __DIR__ . '/../src/modulos.php';
require __DIR__ . '/../src/pdf.php';
require __DIR__ . '/../src/xlsx.php';
require __DIR__ . '/../src/exportar.php';
require __DIR__ . '/../src/mensajeria.php';
require __DIR__ . '/../src/hermanos.php';
require __DIR__ . '/../src/tesoreria.php';
require __DIR__ . '/../src/logia.php';
require __DIR__ . '/../src/avisos.php';
require __DIR__ . '/../src/fase3.php';
require __DIR__ . '/../src/fase4.php';
require __DIR__ . '/../src/aguila.php';

$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
if (BASE_URL && str_starts_with('/' . $path, BASE_URL)) $path = trim(substr('/' . $path, strlen(BASE_URL)), '/');
$path = preg_replace('#^index\.php/?#', '', $path);

// Cabeceras de seguridad (CSP, anti-clickjacking, HSTS...) en todas las respuestas.
cabeceras_seguridad();
// Sólo los métodos que usa la aplicación.
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) { http_response_code(405); header('Allow: GET, HEAD, POST'); exit; }

// La Logia del pedido sale de la sesión (o, en el ingreso, de la elegida): se fija antes de abrir la base.
start_session();
// Todo envío POST lleva el token CSRF de la sesión (salvo el webhook de Telegram, que se autentica con su propio secreto).
// Cada pantalla ya lo verifica; esto es una segunda barrera por si alguna lo omitiera.
if (is_post() && $path !== 'telegram/webhook') csrf_check();
logia_actual(logia_del_pedido($path));
// El webhook y el logo no instalan una Logia que todavía no tiene base.
if (in_array($path, ['telegram/webhook', 'logo'], true) && !installed()) { http_response_code($path === 'logo' ? 404 : 403); exit; }
if (!installed()) { require __DIR__ . '/../src/seed.php'; seed_demo(); }
migrate();
registro_instalar();
archivos_migrar();
// Al terminar (ya entregada la respuesta): tareas diarias, una vez por día, y la cola de envíos, hasta 10 segundos.
// Con cron (php bin/tareas.php cada 5 minutos) esto casi nunca encuentra trabajo.
register_shutdown_function('fin_de_pedido');

if ($path === 'login') { p_login(); exit; }
if ($path === 'telegram/webhook') { p_telegram_webhook(); exit; }
if ($path === 'logo') { p_logo_publico(); exit; } // única excepción pública
// Enlaces anteriores a /uploads/...: con sesión, a la ruta protegida; sin sesión, 404.
if (str_starts_with($path, 'uploads/')) { p_uploads_legado(substr($path, 8)); exit; }
require_login();
if ($path === '' ) redirect('dashboard');
// Con clave temporal, sólo se puede elegir una clave nueva (o salir).
if (!empty(user()['clave_temporal']) && !in_array($path, ['perfil', 'perfil/correo/verificar', 'logout', 'notificaciones/contador'], true) && !str_starts_with($path, 'perfil/avatar/')) {
    flash('Você está usando uma senha temporária: escolha uma senha própria para continuar.', 'err'); redirect('perfil?tab=clave');
}

$routes = [
    'dashboard' => 'p_dashboard', 'borrador' => 'p_borrador', 'logout' => 'p_logout',
    'logia/informacion' => 'p_logia_informacion', 'logia/calendario' => 'p_logia_calendario', 'logia/balance-anual' => 'p_logia_balance',
    'hermanos/cuadro-logico' => 'p_cuadro_logico', 'hermanos/cuadro-logico/importar' => 'p_cuadro_importar','hermanos/hoja-de-vida' => 'p_hoja_de_vida', 'hermanos/eleccion' => 'p_eleccion',
    'tenidas/asistencia' => 'p_asistencia', 'tenidas/resumen' => 'p_resumen_tenidas',
    'tesoreria/administracion' => 'p_tesoreria_admin', 'secretaria/iniciar' => 'p_iniciar',
    'mis-aplomos' => 'p_mis_aplomos', 'perfil' => 'p_perfil', 'cambiar-clave' => 'p_cambiar_clave', 'mensajeria' => 'p_mensajeria',
    'sistema/auditoria' => 'p_auditoria', 'sistema/notificaciones' => 'p_notificaciones', 'sistema/configuracion' => 'p_configuracion',
    'sistema/configuracion/notificaciones' => 'p_config_notif',
    'sistema/usuarios' => 'p_usuarios', 'sistema/usuarios/nuevo' => 'p_usuario_form', 'sistema/usuarios/editar' => 'p_usuario_form',
    'sistema/permisos-grado' => fn() => p_permisos('grado'), 'sistema/permisos-cargo' => fn() => p_permisos('cargo'),
    'mesa-de-ayuda' => 'p_mesa_ayuda', 'mesa-de-ayuda/nuevo' => 'p_ticket_nuevo', 'mesa-de-ayuda/ver' => 'p_ticket_ver',
    'guia-de-uso' => fn() => p_guia(),
    'sistema/changelog' => 'p_novedades', 'sistema/acerca-de' => 'p_acerca',
    'secretaria/administracion' => 'p_secretaria_admin', 'secretaria/admisiones' => 'p_admisiones', 'secretaria/admisiones/proceso' => 'p_admision_proceso',
    'secretaria/afiliar' => 'p_afiliar',
    'tenidas/convocatorias' => 'p_convocatorias', 'tenidas/realizadas' => 'p_realizadas', 'tenidas/libro' => 'p_tenida_libro',
    'tesoreria/catalogos' => 'p_tesoreria_catalogos', 'tesoreria/tesoro/transferir' => 'p_tesoro_transferir',
    // v2.2 (Fase 1)
    'mensajeria/nuevo' => 'p_mensaje_nuevo', 'mensajeria/recientes' => 'p_mensajeria_recientes',
    'logia/balance-anual/pdf' => 'p_balance_pdf', 'perfil/correo/verificar' => 'p_correo_verificar',
    // v2.3 (Fase 2)
    'hermanos/selector-historico' => 'p_hermanos_selector_historico', 'hermanos/tramite-origen' => 'p_hermanos_tramite_origen',
    'hermanos/importar/gran-logia' => 'p_gran_logia_importar',
    'logia/calendario/nuevo' => 'p_calendario_evento_nuevo', 'logia/informacion/editar' => 'p_logia_informacion_editar', 'logia/galeria/agrupar' => 'p_galeria_agrupar',
    'secretaria/administracion/tipos-situacion' => fn() => p_catalogo_ro('tipos-situacion'), 'secretaria/administracion/miembros-especiales' => fn() => p_catalogo_ro('miembros-especiales'),
    // v2.5 (Fase 3)
    'notificaciones/contador' => 'p_notif_contador', 'notificaciones/visto' => 'p_notif_visto',
    'sistema/correos' => 'p_correos', 'sistema/avisos-correo' => 'p_avisos_correo', 'sistema/registros' => 'p_registros',
    'sistema/auditoria/datos' => 'p_auditoria_datos', 'sistema/auditoria/detalle' => 'p_auditoria_detalle', 'sistema/auditoria/export' => 'p_auditoria_export',
    'mesa-de-ayuda/actividad/navbar' => 'p_ayuda_actividad_navbar',
    // v2.7 (Fase 4)
    'ui/adjuntos-temporales' => 'p_adjuntos_temporales', 'cambiar-logia' => 'p_cambiar_logia', 'ui/contexto-logia' => 'p_contexto_logia',
    // Águila Bicéfala (src/aguila.php)
    'ui/aguila/consultas' => 'p_aguila_consultas', 'ui/aguila/consulta' => 'p_aguila_consulta', 'ui/aguila/ayuda' => 'p_aguila_ayuda', 'ui/aguila/buscar' => 'p_aguila_buscar',
    'ui/aguila/mensaje' => 'p_aguila_mensaje', 'ui/aguila/conversaciones' => 'p_aguila_conversaciones', 'ui/aguila/conversacion' => 'p_aguila_conversacion',
    'ui/aguila/conversacion/borrar' => 'p_aguila_conversacion_borrar', 'ui/aguila/valorar' => 'p_aguila_valorar', 'ui/aguila/reportar' => 'p_aguila_reportar', 'sistema/aguila-reportes' => 'p_aguila_admin',
];

try {
    if (isset($routes[$path])) { ($routes[$path])(); exit; }
    if (preg_match('#^guia-de-uso/([a-z0-9-]+)(?:/([a-z0-9-]+))?$#', $path, $m)) { p_guia($m[1], $m[2] ?? null); exit; }
    // Tenidas: detalle de la convocatoria, respuesta del Hermano, recálculo de convocados y resumen en PDF
    if (preg_match('#^tenidas/convocatorias/(\d+)$#', $path, $m)) { p_convocatoria_ver((int) $m[1]); exit; }
    if (preg_match('#^tenidas/convocatorias/(\d+)/mi-respuesta$#', $path, $m)) { p_convocatoria_responder((int) $m[1]); exit; }
    if (preg_match('#^tenidas/convocatorias/(\d+)/actualizar-todas$#', $path, $m)) { p_convocatoria_actualizar((int) $m[1]); exit; }
    if (preg_match('#^tenidas/resumen/(\d+)/pdf$#', $path, $m)) { p_tenida_resumen_pdf((int) $m[1]); exit; }
    // Hermanos: ficha, datos complementarios, documentación y firma
    if (preg_match('#^hermanos/(\d+)/(detalle|complementarios|documentacion|firma)$#', $path, $m)) { ['detalle' => 'p_hermano_detalle', 'complementarios' => 'p_hermano_complementarios', 'documentacion' => 'p_hermano_documentacion', 'firma' => 'p_hermano_firma'][$m[2]]((int) $m[1]); exit; }
    // Tesorería: cuenta corriente de un Hermano y comprobante de un movimiento
    if (preg_match('#^tesoreria/tesoro/hermano/(\d+)$#', $path, $m)) { p_tesoro_cuenta_hermano((int) $m[1]); exit; }
    if (preg_match('#^tesoreria/tesoro/(\d+)/archivo$#', $path, $m)) { p_tesoro_archivo((int) $m[1]); exit; }
    // Logia: eventos del calendario y álbumes de la galería
    if (preg_match('#^logia/calendario/(\d+)$#', $path, $m)) { p_calendario_evento((int) $m[1]); exit; }
    if (preg_match('#^logia/calendario/(\d+)/editar$#', $path, $m)) { p_calendario_evento_editar((int) $m[1]); exit; }
    if (preg_match('#^logia/galeria/(\d+)$#', $path, $m)) { p_galeria_album((int) $m[1]); exit; }
    // v2.5 (Fase 3)
    if (preg_match('#^notificaciones/descartar/(\d+)$#', $path, $m)) { p_notif_descartar((int) $m[1]); exit; }
    if (preg_match('#^sistema/configuracion/notificaciones/([a-z0-9/-]+)$#', $path, $m)) { p_config_notif_modulo($m[1]); exit; }
    if (preg_match('#^sistema/permisos-(grado|cargo)/([a-z0-9/-]+)$#', $path, $m)) { p_permisos_modulo($m[1], $m[2]); exit; }
    if (preg_match('#^sistema/usuarios/(\d+)/reset-password$#', $path, $m)) { p_usuario_reset_password((int) $m[1]); exit; }
    if (preg_match('#^perfil/avatar/(\d+)$#', $path, $m)) { p_avatar((int) $m[1]); exit; }
    if (preg_match('#^catalogos/geografia/provincias/(\d+)/(departamentos|localidades)$#', $path, $m)) { p_geo((int) $m[1], $m[2]); exit; }
    // v2.7 (Fase 4): archivos protegidos y reservas de edición
    if (preg_match('#^archivo/(ver|descargar)/([a-z0-9-]+)/(\d+)$#', $path, $m)) { p_archivo($m[1], $m[2], (int) $m[3]); exit; }
    if (preg_match('#^ui/colecciones/([a-z0-9/-]+)/(\d+)/reserva$#', $path, $m)) { p_reserva($m[1], (int) $m[2]); exit; }
    if (preg_match('#^ui/colecciones/([a-z0-9/-]+)/reservas$#', $path, $m)) { p_reservas($m[1]); exit; }
    // Exportación a PDF de cualquier listado del motor CRUD
    if (preg_match('#^export/(.+)/pdf$#', $path, $m)) { p_export_pdf($m[1]); exit; }
    // CRUD: base, base/nuevo, base/{id}/editar, base/{id}/borrar, base/importar (+ plantilla y vista previa)
    $defs = crud_defs();
    if (preg_match('#^(.+)/importar/plantilla/(csv|xlsx)$#', $path, $m) && isset($defs[$m[1]])) { p_import_plantilla($m[1], $defs[$m[1]], $m[2]); exit; }
    if (preg_match('#^(.+)/importar/cargar$#', $path, $m) && isset($defs[$m[1]])) { p_import_cargar($m[1], $defs[$m[1]]); exit; }
    if (isset($defs[$path])) { crud_dispatch($path, $defs[$path], 'list', null); exit; }
    // Detalle de sólo lectura: sólo en los recursos que lo declaran ('detalle' => 1), cuyo listado no tiene más filtros que los de crud_base_where().
    if (preg_match('#^(.+)/(\d+)/detalle$#', $path, $m) && !empty($defs[$m[1]]['detalle'])) { p_crud_detalle($m[1], $defs[$m[1]], (int) $m[2]); exit; }
    if (preg_match('#^(.+)/nuevo$#', $path, $m) && isset($defs[$m[1]])) { crud_dispatch($m[1], $defs[$m[1]], 'new', null); exit; }
    if (preg_match('#^(.+)/importar$#', $path, $m) && isset($defs[$m[1]])) { crud_dispatch($m[1], $defs[$m[1]], 'import', null); exit; }
    if (preg_match('#^(.+)/(\d+)/(editar|borrar)$#', $path, $m) && isset($defs[$m[1]])) { crud_dispatch($m[1], $defs[$m[1]], $m[3] === 'editar' ? 'edit' : 'delete', (int) $m[2]); exit; }
    http_response_code(404);
    render('error', ['title' => 'Não encontrado', 'msg' => 'A página que você procura não existe.']);
} catch (Throwable $e) {
    http_response_code(500);
    registro('error', 'php', get_class($e) . ': ' . $e->getMessage(), ['archivo' => basename($e->getFile()) . ':' . $e->getLine(), 'traza' => mb_substr($e->getTraceAsString(), 0, 2000)]);
    error_log($e);
    render('error', ['title' => 'Erro', 'msg' => 'Ocorreu um erro inesperado. ' . (app_debug() ? $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() : '')]);
}
