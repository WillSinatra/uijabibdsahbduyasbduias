<?php
// Esquema portable SQLite / MySQL. {PK} se reemplaza según el motor.
return [
"CREATE TABLE logia (
  id {PK}, nombre VARCHAR(150), numero VARCHAR(20), oriente VARCHAR(100), jurisdiccion VARCHAR(150),
  rito VARCHAR(100), fundacion VARCHAR(10), direccion VARCHAR(200), dias_tenida VARCHAR(150),
  email VARCHAR(150), telefono VARCHAR(50), descripcion TEXT, tratamiento VARCHAR(60), tipo VARCHAR(60), logo VARCHAR(255),
  email_secretaria VARCHAR(150), email_tesoreria VARCHAR(150), email_hospitalia VARCHAR(150),
  pais VARCHAR(60), provincia VARCHAR(80), partido VARCHAR(100), localidad VARCHAR(100), calle VARCHAR(200), piso VARCHAR(10), depto VARCHAR(10), cp VARCHAR(12))",

"CREATE TABLE hermanos (
  id {PK}, apellido VARCHAR(100) NOT NULL, nombres VARCHAR(100) NOT NULL, matricula VARCHAR(20), dni VARCHAR(20),
  nacimiento VARCHAR(10), email VARCHAR(150), telefono VARCHAR(50), direccion VARCHAR(200),
  profesion VARCHAR(100), grado INTEGER DEFAULT 1, estado VARCHAR(20) DEFAULT 'activo',
  fecha_iniciacion VARCHAR(10), fecha_aumento VARCHAR(10), fecha_exaltacion VARCHAR(10),
  foto VARCHAR(255), notas TEXT, created_at VARCHAR(19), otro_telefono VARCHAR(50), otro_email VARCHAR(150),
  pais VARCHAR(60), provincia VARCHAR(80), partido VARCHAR(100), localidad VARCHAR(100), calle VARCHAR(200), piso VARCHAR(10), depto VARCHAR(10), cp VARCHAR(12),
  firma VARCHAR(255), firma_fecha VARCHAR(19))",

"CREATE TABLE usuarios (
  id {PK}, hermano_id INTEGER, email VARCHAR(150) NOT NULL, pass_hash VARCHAR(255) NOT NULL,
  rol VARCHAR(20) DEFAULT 'usuario', activo INTEGER DEFAULT 1, ultimo_login VARCHAR(19), clave_temporal INTEGER DEFAULT 0,
  totp_secret VARCHAR(64), totp_activo INTEGER DEFAULT 0, telegram_codigo VARCHAR(20), telegram_chat VARCHAR(40), logia_pred VARCHAR(20) DEFAULT 'local',
  email_nuevo VARCHAR(150), email_token VARCHAR(64), email_token_vence VARCHAR(19), email_enviado VARCHAR(19), totp_recuperacion TEXT, avatar VARCHAR(255), email_verificado VARCHAR(19))",

"CREATE TABLE cargos (id {PK}, nombre VARCHAR(100) NOT NULL, orden INTEGER DEFAULT 0)",

"CREATE TABLE aguila_conversaciones (id {PK}, usuario_id INTEGER NOT NULL, inicio VARCHAR(19), ultima VARCHAR(19), titulo VARCHAR(200))",

"CREATE TABLE aguila_mensajes (
  id {PK}, conversacion_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, fecha VARCHAR(19), rol VARCHAR(10), tipo VARCHAR(20), texto TEXT, datos TEXT,
  pantalla VARCHAR(255), valoracion INTEGER, reporte TEXT, reporte_fecha VARCHAR(19), reporte_estado VARCHAR(20), revisado_por INTEGER)",

"CREATE TABLE aguila_uso (
  id {PK}, usuario_id INTEGER, fecha VARCHAR(19), tipo VARCHAR(20), clave VARCHAR(60), resultado VARCHAR(20), tokens_entrada INTEGER, tokens_salida INTEGER, ms INTEGER)",

"CREATE TABLE cargo_asignaciones (
  id {PK}, cargo_id INTEGER NOT NULL, hermano_id INTEGER NOT NULL, desde VARCHAR(10), hasta VARCHAR(10), notas TEXT)",

"CREATE TABLE permisos (
  id {PK}, modulo VARCHAR(100) NOT NULL, tipo VARCHAR(10) NOT NULL, ref_id INTEGER NOT NULL,
  ver INTEGER DEFAULT 0, editar INTEGER DEFAULT 0)",

"CREATE TABLE incorporaciones (
  id {PK}, hermano_id INTEGER NOT NULL, tipo VARCHAR(30), fecha VARCHAR(10), acta VARCHAR(50), notas TEXT, origen VARCHAR(20), origen_id INTEGER)",

"CREATE TABLE actividad (
  id {PK}, hermano_id INTEGER NOT NULL, estado VARCHAR(20), fecha VARCHAR(10), motivo TEXT)",

"CREATE TABLE miembros_especiales (
  id {PK}, hermano_id INTEGER NOT NULL, categoria VARCHAR(50), desde VARCHAR(10), notas TEXT)",

"CREATE TABLE delegados (
  id {PK}, hermano_id INTEGER NOT NULL, ante VARCHAR(150), desde VARCHAR(10), hasta VARCHAR(10), notas TEXT, tipo VARCHAR(100))",

"CREATE TABLE elecciones (
  id {PK}, titulo VARCHAR(150), fecha VARCHAR(10), estado VARCHAR(20) DEFAULT 'abierta', descripcion TEXT, tipo VARCHAR(30), acta_archivo VARCHAR(255))",

"CREATE TABLE eleccion_presentes (id {PK}, eleccion_id INTEGER NOT NULL, hermano_id INTEGER NOT NULL)",

"CREATE TABLE eleccion_resultados (id {PK}, eleccion_id INTEGER NOT NULL, cargo_id INTEGER NOT NULL, hermano_id INTEGER NOT NULL, resultado VARCHAR(150))",

"CREATE TABLE eleccion_candidatos (
  id {PK}, eleccion_id INTEGER NOT NULL, cargo_id INTEGER NOT NULL, hermano_id INTEGER NOT NULL)",

"CREATE TABLE eleccion_votos (
  id {PK}, eleccion_id INTEGER NOT NULL, cargo_id INTEGER NOT NULL, votante_id INTEGER NOT NULL, candidato_id INTEGER NOT NULL)",

"CREATE TABLE hechos (id {PK}, fecha VARCHAR(10), titulo VARCHAR(200), descripcion TEXT, recordatorio INTEGER DEFAULT 0, archivo VARCHAR(255))",

"CREATE TABLE eventos (
  id {PK}, fecha VARCHAR(10), hora VARCHAR(5), titulo VARCHAR(200), lugar VARCHAR(200), descripcion TEXT, grado_min INTEGER DEFAULT 1,
  inicio VARCHAR(16), fin VARCHAR(16), categoria VARCHAR(50))",

"CREATE TABLE galeria (id {PK}, titulo VARCHAR(200), fecha VARCHAR(10), archivo VARCHAR(255), descripcion TEXT)",

"CREATE TABLE resoluciones (id {PK}, numero VARCHAR(30), fecha VARCHAR(10), titulo VARCHAR(200), texto TEXT, grado INTEGER DEFAULT 1, archivo VARCHAR(255))",

"CREATE TABLE tenidas (
  id {PK}, fecha VARCHAR(10), hora VARCHAR(5), tipo VARCHAR(30), grado INTEGER DEFAULT 1,
  orden_dia TEXT, estado VARCHAR(20) DEFAULT 'convocada', acta TEXT, archivo VARCHAR(255), acta_archivo VARCHAR(255), visitantes INTEGER DEFAULT 0,
  libro_archivo VARCHAR(255), email_respuesta VARCHAR(150))",

"CREATE TABLE asistencias (
  id {PK}, tenida_id INTEGER NOT NULL, hermano_id INTEGER NOT NULL, presente INTEGER DEFAULT 0, justificada INTEGER DEFAULT 0)",

"CREATE TABLE documentos (
  id {PK}, categoria VARCHAR(20), titulo VARCHAR(200), autor_id INTEGER, fecha VARCHAR(10),
  archivo VARCHAR(255), url VARCHAR(255), grado_min INTEGER DEFAULT 1, descripcion TEXT, clasificacion VARCHAR(100), autor VARCHAR(150))",

"CREATE TABLE movimientos (
  id {PK}, cuenta VARCHAR(20) NOT NULL, fecha VARCHAR(10), tipo VARCHAR(10), concepto VARCHAR(200),
  monto DECIMAL(14,2) DEFAULT 0, hermano_id INTEGER, comprobante VARCHAR(100), caja VARCHAR(100), categoria VARCHAR(100),
  archivo VARCHAR(255), tenida INTEGER DEFAULT 0)",

"CREATE TABLE cuotas (
  id {PK}, hermano_id INTEGER NOT NULL, periodo VARCHAR(7), concepto VARCHAR(100), monto DECIMAL(14,2), vencimiento VARCHAR(10))",

"CREATE TABLE pagos (
  id {PK}, hermano_id INTEGER NOT NULL, fecha VARCHAR(10), monto DECIMAL(14,2), concepto VARCHAR(200), movimiento_id INTEGER)",

"CREATE TABLE inventario (
  id {PK}, item VARCHAR(200), cantidad INTEGER DEFAULT 1, ubicacion VARCHAR(100), estado VARCHAR(30), valor DECIMAL(14,2), notas TEXT, propietario VARCHAR(100))",

"CREATE TABLE acciones_filantropicas (
  id {PK}, fecha VARCHAR(10), titulo VARCHAR(200), beneficiario VARCHAR(200), monto DECIMAL(14,2), descripcion TEXT, hermano_id INTEGER, archivo VARCHAR(255))",

"CREATE TABLE admisiones (
  id {PK}, apellido VARCHAR(100), nombres VARCHAR(100), dni VARCHAR(20), nacimiento VARCHAR(10),
  profesion VARCHAR(100), email VARCHAR(150), telefono VARCHAR(50), padrino_id INTEGER,
  estado VARCHAR(60) DEFAULT 'Em andamento', fecha_solicitud VARCHAR(10), notas TEXT,
  tipo_doc VARCHAR(20), nacionalidad VARCHAR(60), estado_civil VARCHAR(30), otro_telefono VARCHAR(50), otro_email VARCHAR(150),
  pais VARCHAR(60), provincia VARCHAR(80), partido VARCHAR(100), localidad VARCHAR(100), calle VARCHAR(200), piso VARCHAR(10), depto VARCHAR(10), cp VARCHAR(12),
  origen VARCHAR(150), resultado VARCHAR(150), boletin VARCHAR(150), detalle_estado VARCHAR(250), archivo VARCHAR(255))",

"CREATE TABLE afiliaciones (
  id {PK}, apellido VARCHAR(100), nombres VARCHAR(100), logia_origen VARCHAR(150), grado INTEGER,
  estado VARCHAR(60) DEFAULT 'Em andamento', fecha VARCHAR(10), notas TEXT,
  matricula VARCHAR(20), nombre_simbolico VARCHAR(100), fecha_iniciacion VARCHAR(10), fecha_aumento VARCHAR(10), fecha_exaltacion VARCHAR(10),
  tipo_doc VARCHAR(20), dni VARCHAR(20), nacimiento VARCHAR(10), nacionalidad VARCHAR(60), telefono VARCHAR(50), otro_telefono VARCHAR(50), email VARCHAR(150), otro_email VARCHAR(150),
  pais VARCHAR(60), provincia VARCHAR(80), partido VARCHAR(100), localidad VARCHAR(100), calle VARCHAR(200), piso VARCHAR(10), depto VARCHAR(10), cp VARCHAR(12), detalle_estado VARCHAR(250))",

"CREATE TABLE correspondencia (
  id {PK}, fecha VARCHAR(10), sentido VARCHAR(10), tipo VARCHAR(50), asunto VARCHAR(200),
  remitente_destino VARCHAR(200), estado VARCHAR(20), notas TEXT)",

"CREATE TABLE auditoria (
  id {PK}, usuario_id INTEGER, fecha VARCHAR(19), accion VARCHAR(30), entidad VARCHAR(60),
  entidad_id INTEGER, detalle TEXT, ip VARCHAR(45), antes TEXT, user_agent VARCHAR(255), afectado_id INTEGER)",

"CREATE TABLE notificaciones (
  id {PK}, usuario_id INTEGER, fecha VARCHAR(19), titulo VARCHAR(200), texto TEXT, leida INTEGER DEFAULT 0,
  seccion VARCHAR(60), accion VARCHAR(60), enlace VARCHAR(200), canal VARCHAR(30) DEFAULT 'Sistema', oculta INTEGER DEFAULT 0, vista INTEGER DEFAULT 0)",

"CREATE TABLE mensajes (
  id {PK}, de_id INTEGER, para_id INTEGER, fecha VARCHAR(19), asunto VARCHAR(200), texto TEXT,
  leido INTEGER DEFAULT 0, borrado_de INTEGER DEFAULT 0, borrado_para INTEGER DEFAULT 0, conversacion_id INTEGER)",

"CREATE TABLE tickets (
  id {PK}, usuario_id INTEGER, fecha VARCHAR(19), asunto VARCHAR(200), texto TEXT,
  estado VARCHAR(20) DEFAULT 'Aberto', respuesta TEXT, referencia VARCHAR(40), categoria VARCHAR(60), actualizado VARCHAR(19), origen VARCHAR(40), pantalla VARCHAR(255))",

"CREATE TABLE config (clave VARCHAR(100) PRIMARY KEY, valor TEXT)",

"CREATE TABLE catalogos (
  id {PK}, tipo VARCHAR(40) NOT NULL, nombre VARCHAR(150) NOT NULL, descripcion TEXT, color_fila VARCHAR(9), color_texto VARCHAR(9),
  desde VARCHAR(10), hasta VARCHAR(10), orden INTEGER DEFAULT 0)",

"CREATE TABLE usuario_logias (
  id {PK}, usuario_id INTEGER NOT NULL, nombre VARCHAR(150) NOT NULL, numero VARCHAR(20), estado VARCHAR(20) DEFAULT 'pendiente',
  url VARCHAR(255), clave_hash VARCHAR(255), totp_secret VARCHAR(64), recuperacion TEXT)",

"CREATE TABLE ticket_mensajes (id {PK}, ticket_id INTEGER NOT NULL, usuario_id INTEGER, fecha VARCHAR(19), texto TEXT)",

"CREATE TABLE admision_aplomos (
  id {PK}, admision_id INTEGER NOT NULL, numero INTEGER, hermano_id INTEGER, fecha VARCHAR(10), estado VARCHAR(20) DEFAULT 'Não atribuída', opinion VARCHAR(30))",

"CREATE TABLE admision_votaciones (id {PK}, admision_id INTEGER NOT NULL, numero INTEGER, fecha VARCHAR(10), resultado VARCHAR(20))",

"CREATE TABLE tenida_convocados (id {PK}, tenida_id INTEGER NOT NULL, hermano_id INTEGER NOT NULL)",

"CREATE TABLE tenida_respuestas (id {PK}, tenida_id INTEGER NOT NULL, hermano_id INTEGER NOT NULL, respuesta VARCHAR(20), fecha VARCHAR(19), comentario TEXT)",

"CREATE TABLE borradores (id {PK}, usuario_id INTEGER NOT NULL, clave VARCHAR(200) NOT NULL, datos TEXT, fecha VARCHAR(19))",

"CREATE TABLE notif_config (id {PK}, modulo VARCHAR(100) NOT NULL, al_crear INTEGER DEFAULT 0, al_editar INTEGER DEFAULT 0, al_borrar INTEGER DEFAULT 0, grado_min INTEGER DEFAULT 1,
  canal_telegram INTEGER DEFAULT 1, canal_correo INTEGER DEFAULT 0, eventos TEXT,
  al_afectado INTEGER DEFAULT 0, cargos TEXT, correos_extra TEXT)",

"CREATE TABLE conversaciones (id {PK}, tipo VARCHAR(20) NOT NULL, nombre VARCHAR(150), creador_id INTEGER, fecha VARCHAR(19), destino VARCHAR(60))",

"CREATE TABLE conversacion_miembros (
  id {PK}, conversacion_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, rol VARCHAR(20) DEFAULT 'miembro', ultimo_leido INTEGER DEFAULT 0, oculta INTEGER DEFAULT 0, fecha VARCHAR(19))",

"CREATE TABLE correos (
  id {PK}, fecha VARCHAR(19), usuario_id INTEGER, destinatario VARCHAR(150), asunto VARCHAR(200), tipo VARCHAR(40), estado VARCHAR(20), error VARCHAR(255), notas VARCHAR(255),
  canal VARCHAR(20) DEFAULT 'correo', seccion VARCHAR(60), accion VARCHAR(80), intentos INTEGER DEFAULT 0, proximo VARCHAR(19), cuerpo TEXT, destino VARCHAR(150), usuario_dest INTEGER, enviado VARCHAR(19))",

// v2.3 (Fase 2): datos complementarios, documentación privada de cada Hermano y fotos de los álbumes de la galería.
"CREATE TABLE hermano_complementarios (
  id {PK}, hermano_id INTEGER NOT NULL, estado_civil VARCHAR(30), conyuge VARCHAR(150), hijos TEXT, padre VARCHAR(150), madre VARCHAR(150),
  estudios VARCHAR(60), titulo VARCHAR(150), lugar_trabajo VARCHAR(150), puesto VARCHAR(100), telefono_laboral VARCHAR(50),
  grupo_sanguineo VARCHAR(5), cobertura_medica VARCHAR(100), salud TEXT,
  emergencia_nombre VARCHAR(150), emergencia_relacion VARCHAR(60), emergencia_telefono VARCHAR(50), idiomas VARCHAR(150), notas TEXT,
  actualizado VARCHAR(19), actualizado_por INTEGER)",

"CREATE TABLE hermano_documentos (
  id {PK}, hermano_id INTEGER NOT NULL, tipo VARCHAR(40), titulo VARCHAR(200), archivo VARCHAR(255) NOT NULL, nombre_original VARCHAR(255),
  mime VARCHAR(100), tamano INTEGER, fecha VARCHAR(19), usuario_id INTEGER, notas TEXT)",

"CREATE TABLE galeria_fotos (
  id {PK}, album_id INTEGER NOT NULL, archivo VARCHAR(255) NOT NULL, titulo VARCHAR(200), orden INTEGER DEFAULT 0, fecha VARCHAR(19), legado_id INTEGER)",

// v2.5 (Fase 3): plantillas de los correos automáticos, lecturas de la mesa de ayuda, registro técnico y geografía (Georef, datos.gob.ar).
"CREATE TABLE plantillas_correo (
  id {PK}, clave VARCHAR(40) NOT NULL, asunto VARCHAR(200), cuerpo TEXT, activo INTEGER DEFAULT 1, actualizado VARCHAR(19), usuario_id INTEGER)",

"CREATE TABLE ticket_lecturas (id {PK}, ticket_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, visto VARCHAR(19))",

"CREATE TABLE registros (
  id {PK}, fecha VARCHAR(19), nivel VARCHAR(10), origen VARCHAR(40), mensaje VARCHAR(500), contexto TEXT, url VARCHAR(255), usuario_id INTEGER, ip VARCHAR(45))",

"CREATE TABLE geo_provincias (id VARCHAR(2) PRIMARY KEY, nombre VARCHAR(100) NOT NULL)",
"CREATE TABLE geo_departamentos (id VARCHAR(5) PRIMARY KEY, provincia_id VARCHAR(2) NOT NULL, nombre VARCHAR(120) NOT NULL)",
"CREATE TABLE geo_localidades (id VARCHAR(12) PRIMARY KEY, provincia_id VARCHAR(2) NOT NULL, departamento_id VARCHAR(5), nombre VARCHAR(150) NOT NULL)",
// v2.6 / v2.7 (Fase 4): nombre original de cada archivo guardado, adjuntos temporales y reservas de edición.
"CREATE TABLE archivos (
  id {PK}, nombre VARCHAR(255) NOT NULL, carpeta VARCHAR(40), original VARCHAR(255), mime VARCHAR(100), tamano INTEGER, fecha VARCHAR(19), usuario_id INTEGER, legado INTEGER DEFAULT 0, antiguo VARCHAR(255), tipo VARCHAR(80), ref_id INTEGER)",

"CREATE TABLE adjuntos_temp (
  id {PK}, token VARCHAR(64) NOT NULL, usuario_id INTEGER NOT NULL, nombre VARCHAR(255) NOT NULL, original VARCHAR(255), mime VARCHAR(100), tamano INTEGER, fecha VARCHAR(19))",

"CREATE TABLE reservas (
  id {PK}, modulo VARCHAR(100) NOT NULL, registro_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, desde VARCHAR(19), renovada VARCHAR(19))",
];
