<?php
// Motor CRUD genérico: listado con búsqueda, alta, edición, baja, exportación CSV.

function f($label, $type = 'text', array $opt = []) { return ['label' => $label, 'type' => $type] + $opt; }

function paises() { $p = ['Argentina', 'Bolívia', 'Brasil', 'Chile', 'Colômbia', 'Equador', 'Espanha', 'Estados Unidos', 'Itália', 'México', 'Paraguai', 'Peru', 'Uruguai', 'Venezuela', 'Outro']; return array_combine($p, $p); }
function provincias() {
    $p = ['Buenos Aires', 'Ciudad Autónoma de Buenos Aires', 'Catamarca', 'Chaco', 'Chubut', 'Córdoba', 'Corrientes', 'Entre Ríos', 'Formosa', 'Jujuy', 'La Pampa', 'La Rioja', 'Mendoza',
        'Misiones', 'Neuquén', 'Río Negro', 'Salta', 'San Juan', 'San Luis', 'Santa Cruz', 'Santa Fe', 'Santiago del Estero', 'Tierra del Fuego', 'Tucumán', 'Fora da Argentina'];
    return array_combine($p, $p);
}
function nacionalidades() { $p = ['Argentina', 'Boliviana', 'Brasileira', 'Chilena', 'Colombiana', 'Espanhola', 'Italiana', 'Paraguaia', 'Peruana', 'Uruguaia', 'Venezuelana', 'Outra']; return array_combine($p, $p); }
const TIPOS_DOC = ['DNI' => 'Documento Nacional de Identidade (DNI)', 'PAS' => 'Passaporte', 'CI' => 'Carteira de identidade (RG)', 'LE' => 'Caderneta de alistamento', 'LC' => 'Caderneta cívica'];
// Campos de domicilio comunes (hermanos, candidatos, afiliados). $req: obligatorios país, provincia, localidad y calle.
function domicilio_fields($req = false) {
    $r = $req ? ['req' => 1] : [];
    return ['pais' => f('País de residência', 'select', ['req' => 1, 'options' => paises(), 'default' => 'Argentina']),
        'provincia' => f('Província / estado', 'select', $r + ['options' => provincias()]),
        'partido' => f('Departamento / município / comuna', 'text'),
        'localidad' => f('Localidade / cidade / bairro', 'text', $r),
        'calle' => f('Rua e número', 'text', $r + ['full' => 1]),
        'depto' => f('Apartamento', 'text', ['w' => 2]), 'piso' => f('Andar', 'text', ['w' => 2]), 'cp' => f('CEP', 'text', ['w' => 2])];
}
function contacto_fields($req = false) {
    $r = $req ? ['req' => 1] : [];
    return ['telefono' => f('Celular', 'text', $r), 'otro_telefono' => f('Outro telefone', 'text'), 'email' => f('E-mail', 'email', $r), 'otro_email' => f('Outro e-mail', 'email')];
}
// Catálogos de Secretaría → Administración: slug => [tipo, título, descripción, ícono, singular, fem, con colores]
function catalogo_defs() {
    return [
        'anio-calendario' => ['anio', 'Ano Calendário', 'Períodos anuais de trabalho', 'calendar', 'período', 0],
        'tipos-tenida' => ['tipo_tenida', 'Tipos de Sessão', 'Classificação das sessões', 'gavel', 'tipo de sessão', 0],
        'tipos-situacion' => [null, 'Tipos de Situação (Atividade)', 'Situações de atividade dos Irmãos', 'user-check', '', 0],
        'categorias-documentos' => ['cat_doc', 'Categorias de Documentos', 'Classificação de documentos', 'folder-open', 'categoria', 1],
        'categorias-eventos' => ['cat_evento', 'Categorias de Eventos', 'Classificação dos eventos do calendário', 'calendar-check', 'categoria', 1],
        'tipos-delegado' => ['tipo_delegado', 'Tipos de Delegado', 'Tipos de representação', 'users', 'tipo de delegado', 0],
        'miembros-especiales' => [null, 'Membros Especiais', 'Catálogo de condições especiais', 'award', '', 0],
        'cargos' => ['@cargos', 'Cargos', 'Cargos da Loja', 'check-circle', 'cargo', 0],
        'situacion-admision' => ['sit_admision', 'Situação de Admissão', 'Situações do processo de admissão', 'user-plus', 'situação', 1, 1],
        'situacion-afiliacion' => ['sit_afiliacion', 'Situação de Filiação', 'Situações do processo de filiação', 'users', 'situação', 1, 1],
    ];
}
function categorias_miembro_especial() { return ['Honorário' => 'Honorário', 'Emérito' => 'Emérito', 'Benemérito' => 'Benemérito', 'Garante de amizade' => 'Garante de amizade']; }

// Nombres para botones y textos: "Agregar hecho relevante", "4 de 4 hechos relevantes"
function def_singular($def) { return $def['singular'] ?? 'registro'; }
function def_plural($def) { return $def['plural'] ?? mb_strtolower($def['title']); }

function crud_defs() {
    static $defs = null;
    if ($defs) return $defs;
    $si_no = [1 => 'Sim', 0 => 'Não'];
    $grados = GRADOS;
    $defs = [
        'logia/hechos-relevantes' => ['title' => 'Fatos relevantes', 'singular' => 'fato relevante', 'table' => 'hechos', 'order' => 'fecha DESC',
            'columns' => ['fecha', 'descripcion', 'recordatorio', 'archivo'],
            'filters' => [['recordatorio', 'bool', 'Filtrar por lembrete'], ['archivo', 'has', 'Filtrar por anexo'], ['fecha', 'range', 'Filtrar por data']],
            'sections' => [['Dados do fato relevante', ['fecha', 'recordatorio', 'descripcion']], ['Arquivo anexo', ['archivo']]], 'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1]),
            'recordatorio' => f('Lembrete anual', 'checkbox', ['list' => 1, 'help' => 'Ativar lembrete para esta data todos os anos.']),
            'descripcion' => f('Descrição', 'textarea', ['req' => 1, 'list' => 1, 'max' => 5000, 'placeholder' => 'Descrição do fato relevante', 'list_full' => 1]),
            'archivo' => f('Documento', 'file', ['list' => 1, 'accept' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG, PNG, DOC ou DOCX. Máximo 10 MB.'])]],
        'logia/eventos' => ['title' => 'Eventos do calendário', 'singular' => 'evento', 'perm' => 'logia/calendario', 'table' => 'eventos', 'order' => 'fecha DESC',
            'back' => 'logia/calendario', 'back_title' => 'Calendário', 'grado_filter' => 'grado_min', 'after_save' => 'evento_after_save',
            'sections' => [['Dados do evento', ['titulo', 'inicio', 'fin', 'descripcion', 'grado_min', 'categoria', 'lugar']]], 'fields' => [
            'titulo' => f('Título', 'text', ['req' => 1, 'list' => 1, 'full' => 1]),
            'inicio' => f('Data e hora de início', 'datetime', ['req' => 1, 'list' => 1]), 'fin' => f('Data e hora de término', 'datetime', ['req' => 1]),
            'descripcion' => f('Descrição', 'textarea', ['full' => 1]),
            'grado_min' => f('Grau', 'select', ['req' => 1, 'options' => $grados, 'list' => 1, 'default' => 1]),
            'categoria' => f('Categoria', 'select', ['req' => 1, 'list' => 1, 'default' => 'Sem categoria', 'options' => catalogo_options('cat_evento')]),
            'lugar' => f('Local', 'text', ['list' => 1])]],
        'logia/galeria' => ['title' => 'Galeria', 'singular' => 'álbum', 'plural' => 'álbuns', 'fem' => 0, 'table' => 'galeria', 'order' => 'fecha DESC', 'view' => 'grid',
            'title_new' => 'Novo álbum', 'add_label' => 'Novo álbum', 'row_link' => 'logia/galeria/{id}', 'list_actions' => [['Agrupar as fotos anteriores', 'logia/galeria/agrupar', 'image']], 'after_save' => 'galeria_after_save', 'after_delete' => 'galeria_after_delete',
            'filters' => [['fecha', 'range', 'Filtrar por data']],
            'sections' => [['Dados do álbum', ['fecha', 'titulo', 'descripcion']], ['Capa', ['archivo']]], 'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'default' => today(), 'w' => 2]),
            'titulo' => f('Título do álbum', 'text', ['req' => 1, 'list' => 1, 'placeholder' => 'Por exemplo: Sessão de aniversário 2026', 'w' => 4]),
            'descripcion' => f('Descrição', 'textarea', ['max' => 1000, 'full' => 1]),
            'archivo' => f('Imagem de capa', 'image', ['list' => 1, 'max_mb' => 10, 'help' => 'Opcional: se você não escolher uma, será usada a primeira foto do álbum. As fotos são adicionadas a partir do álbum.'])]],
        'logia/resoluciones' => ['title' => 'Resoluções', 'table' => 'resoluciones', 'order' => 'fecha DESC', 'grado_filter' => 'grado', 'lock' => 1, 'no_import' => 1,
            'columns' => ['fecha', 'grado', 'titulo', 'texto', 'archivo'],
            'sections' => [['Dados da resolução', ['fecha', 'grado', 'titulo', 'texto']], ['Arquivo anexo', ['archivo']]], 'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'default' => today()]),
            'grado' => f('Grau', 'select', ['req' => 1, 'list' => 1, 'options' => GRADOS, 'default' => 1, 'list_fn' => fn($r) => grado_badge($r['grado'])]),
            'titulo' => f('Título', 'text', ['req' => 1, 'list' => 1, 'full' => 1]),
            'texto' => f('Descrição', 'textarea', ['req' => 1, 'list' => 1, 'max' => 5000, 'placeholder' => 'Descrição da resolução']),
            'archivo' => f('Arquivo', 'file', ['list' => 1, 'accept' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG, PNG, DOC ou DOCX. Máximo 10 MB.'])]],

        'hermanos/padron' => ['title' => 'Cadastro de irmãos', 'table' => 'hermanos', 'order' => 'apellido, nombres', 'perm' => 'hermanos/padron',
            'list_actions' => [['Importar cadastro da Grande Loja', 'hermanos/importar/gran-logia', 'sheet']],
            'row_actions' => [['Ficha', 'hermanos/{id}/detalle'], ['Histórico maçônico', 'hermanos/hoja-de-vida?id={id}'], ['Conta corrente', 'tesoreria/tesoro/hermano/{id}', 'ver', 'tesoreria/detalle_todo']],
            'after_save' => 'hermano_after_save', 'search_ph' => 'Buscar Irmão, matrícula ou documento…',
            'sections' => [['Dados pessoais', ['apellido', 'nombres', 'dni', 'nacimiento', 'profesion', 'foto'], 'user'],
                ['Dados maçônicos', ['matricula', 'grado', 'estado', 'fecha_iniciacion', 'fecha_aumento', 'fecha_exaltacion'], 'award'],
                ['Contato', ['telefono', 'otro_telefono', 'email', 'otro_email'], 'phone'],
                ['Endereço', ['pais', 'provincia', 'partido', 'localidad', 'calle', 'depto', 'piso', 'cp'], 'pin'], ['Observações', ['notas'], 'message']],
            'fields' => [
            'apellido' => f('Sobrenome', 'text', ['req' => 1, 'list' => 1]), 'nombres' => f('Nomes', 'text', ['req' => 1, 'list' => 1]),
            'matricula' => f('Matrícula', 'text', ['list' => 1]),
            'dni' => f('Documento', 'text', ['list' => 1]), 'nacimiento' => f('Data de nascimento', 'date'),
            'profesion' => f('Profissão', 'text'),
            'grado' => f('Grau', 'select', ['options' => $grados, 'list' => 1, 'default' => 1, 'list_fn' => fn($r) => grado_badge($r['grado'])]),
            'estado' => f('Situação', 'select', ['options' => estados_hermano(), 'list' => 1, 'default' => 'activo']),
            'fecha_iniciacion' => f('Iniciação', 'date'), 'fecha_aumento' => f('Elevação', 'date'), 'fecha_exaltacion' => f('Exaltação', 'date'),
            ] + contacto_fields() + domicilio_fields() + ['foto' => f('Foto', 'image', ['privado' => 'avatares', 'ver_url' => 'perfil/avatar/{id}', 'max_mb' => 5]), 'notas' => f('Notas', 'textarea')]],
        'hermanos/incorporaciones' => ['title' => 'Incorporações', 'table' => 'incorporaciones', 'order' => 'fecha DESC', 'after_save' => 'incorporacion_after_save', 'fields' => [
            'hermano_id' => f('Irmão', 'hermano', ['req' => 1, 'list' => 1]),
            'tipo' => f('Tipo', 'select', ['req' => 1, 'list' => 1, 'options' => ['iniciacion' => 'Iniciação', 'aumento' => 'Elevação', 'exaltacion' => 'Exaltação', 'afiliacion' => 'Filiação', 'regularizacion' => 'Regularização']]),
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1]), 'acta' => f('Ata nº', 'text', ['list' => 1]), 'notas' => f('Notas', 'textarea')]],
        'hermanos/actividad' => ['title' => 'Atividade', 'detalle' => 1, 'row_actions' => [['Ver detalhe', 'hermanos/actividad/{id}/detalle']], 'table' => 'actividad', 'order' => 'fecha DESC', 'after_save' => 'actividad_after_save', 'list_page' => 'hermanos_list_page', 'hl' => hl_def_actividad(),
            'lock' => 1, 'no_import' => 1, 'sections' => [['Registro de atividade', ['hermano_id', 'fecha', 'estado', 'motivo']]], 'fields' => [
            'hermano_id' => f('Irmão', 'hermano', ['req' => 1, 'list' => 1, 'combo' => 1]),
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1]),
            'estado' => f('Situação', 'select', ['req' => 1, 'blank' => 1, 'list' => 1, 'options' => estados_hermano()]),
            'motivo' => f('Observações', 'textarea', ['list' => 1, 'max' => 500])]],
        'hermanos/cargos' => ['title' => 'Cargos', 'detalle' => 1, 'row_actions' => [['Ver detalhe', 'hermanos/cargos/{id}/detalle']], 'table' => 'cargo_asignaciones', 'order' => 'desde DESC', 'list_page' => 'hermanos_list_page', 'hl' => hl_def_cargos(), 'lock' => 1, 'no_import' => 1,
            'sections' => [['Dados do cargo', ['hermano_id', 'cargo_id', 'desde', 'hasta', 'notas']]], 'fields' => [
            'cargo_id' => f('Cargo', 'cargo', ['req' => 1, 'list' => 1]), 'hermano_id' => f('Irmão', 'hermano', ['req' => 1, 'list' => 1, 'combo' => 1]),
            'desde' => f('Desde', 'date', ['list' => 1]), 'hasta' => f('Até', 'date', ['list' => 1]), 'notas' => f('Notas', 'textarea')]],
        'hermanos/miembros-especiales' => ['title' => 'Membros Especiais', 'detalle' => 1, 'row_actions' => [['Ver detalhe', 'hermanos/miembros-especiales/{id}/detalle']], 'table' => 'miembros_especiales', 'order' => 'desde DESC', 'list_page' => 'hermanos_list_page', 'hl' => hl_def_especiales(), 'lock' => 1, 'no_import' => 1,
            'sections' => [['Dados do membro especial', ['hermano_id', 'categoria', 'desde', 'notas']]], 'fields' => [
            'hermano_id' => f('Irmão', 'hermano', ['req' => 1, 'list' => 1, 'combo' => 1]),
            'categoria' => f('Categoria', 'select', ['req' => 1, 'list' => 1, 'options' => categorias_miembro_especial()]),
            'desde' => f('Desde', 'date', ['list' => 1]), 'notas' => f('Notas', 'textarea', ['list' => 1])]],
        'hermanos/delegados' => ['title' => 'Delegados', 'table' => 'delegados', 'order' => 'desde DESC', 'list_page' => 'hermanos_list_page', 'hl' => hl_def_delegados(), 'lock' => 1, 'no_import' => 1,
            'sections' => [['Dados da delegação', ['hermano_id', 'tipo', 'ante', 'desde', 'hasta', 'notas']]], 'fields' => [
            'hermano_id' => f('Irmão', 'hermano', ['req' => 1, 'list' => 1, 'combo' => 1]), 'tipo' => f('Tipo de delegado', 'select', ['list' => 1, 'options' => catalogo_options('tipo_delegado')]),
            'ante' => f('Delegado perante', 'text', ['req' => 1, 'list' => 1]),
            'desde' => f('Desde', 'date', ['list' => 1]), 'hasta' => f('Até', 'date', ['list' => 1]), 'notas' => f('Notas', 'textarea')]],
        'hermanos/elecciones' => ['title' => 'Eleições', 'table' => 'elecciones', 'order' => 'fecha DESC', 'after_save' => 'eleccion_after_save',
            'lock' => 1, 'no_import' => 1, 'btn_sing' => 'rascunho', 'btn_fem' => 0, 'columns' => ['fecha', 'tipo', 'estado', 'acta_archivo'],
            'locked' => fn($r) => $r['estado'] === 'confirmada',
            'row_actions' => [['Ver / confirmar', 'hermanos/eleccion?id={id}']],
            'sections' => [['Dados da eleição', ['tipo', 'fecha', 'presentes']], ['Resultados', ['resultados']], ['Arquivos anexos', ['acta_archivo']]], 'fields' => [
            'tipo' => f('Tipo de eleição', 'select', ['req' => 1, 'list' => 1, 'options' => ['Total' => 'Total', 'Parcial' => 'Parcial'], 'default' => 'Total']),
            'fecha' => f('Data da eleição', 'date', ['req' => 1, 'list' => 1]),
            'estado' => f('Situação', 'select', ['noform' => 1, 'list' => 1, 'options' => ELECCION_ESTADOS, 'list_fn' => fn($r) => badge(ELECCION_ESTADOS[$r['estado']] ?? $r['estado'], $r['estado'] === 'confirmada' ? 'green' : 'gray')]),
            'presentes' => f('Mestres presentes', 'hermanos_multi', ['req' => 1, 'virtual' => 1, 'groups' => ['m'], 'min' => 7,
                'help' => 'Mínimo: 7 Mestres presentes, também para salvar um rascunho.',
                'after' => '<p class="muted">Você pode continuar o rascunho depois. Cada linha deve ter cargo e Irmão eleito; remova as linhas que ainda não vai preencher. Não altera os cargos vigentes.</p>',
                'load' => fn($id) => array_map('intval', array_column(rows('SELECT hermano_id FROM eleccion_presentes WHERE eleccion_id = ?', [$id]), 'hermano_id'))]),
            'resultados' => f('Resultados', 'eleccion_resultados', ['virtual' => 1, 'nolabel' => 1, 'parse' => 'eleccion_resultados_parse', 'new' => [[array_key_first(cargos_options()), '', '']],
                'load' => fn($id) => array_map(fn($r) => [(int) $r['cargo_id'], (int) $r['hermano_id'], (string) $r['resultado']], rows('SELECT r.* FROM eleccion_resultados r LEFT JOIN cargos c ON c.id = r.cargo_id WHERE r.eleccion_id = ? ORDER BY c.orden, r.id', [$id]))]),
            'acta_archivo' => f('Ata da eleição', 'file', ['list' => 1, 'accept' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG ou PNG. Máximo 10 MB.'])]],

        'tenidas/convocatorias' => ['title' => 'Convocações', 'table' => 'tenidas', 'grado_filter' => 'grado', 'order' => 'fecha DESC', 'after_save' => 'tenida_after_save', 'lock' => 1, 'no_import' => 1,
            'sections' => [['Dados da convocação', ['fecha', 'grado', 'convocados', 'orden_dia', 'email_respuesta']], ['Arquivo anexo', ['archivo']]],
            'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1]),
            'grado' => f('Grau', 'select', ['req' => 1, 'list' => 1, 'options' => GRADOS, 'default' => 1]),
            'convocados' => f('Irmãos a convocar', 'hermanos_multi', ['req' => 1, 'virtual' => 1,
                'load' => fn($id) => array_map('intval', array_column(rows('SELECT hermano_id FROM tenida_convocados WHERE tenida_id = ?', [$id]), 'hermano_id'))]),
            'orden_dia' => f('Mensagem', 'textarea', ['req' => 1, 'list' => 1]),
            'email_respuesta' => f('E-mail alternativo de resposta', 'email', ['full' => 1, 'help' => 'Se ficar em branco, será usado o e-mail da Secretaria configurado.']),
            'archivo' => f('Documento da convocação', 'file', ['accept' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG ou PNG. Máximo 10 MB.'])]],
        'tenidas/realizadas' => ['title' => 'Sessões realizadas', 'table' => 'tenidas', 'grado_filter' => 'grado', 'order' => 'fecha DESC', 'fixed' => ['estado' => 'realizada'], 'after_save' => 'realizada_after_save',
            'lock' => 1, 'no_import' => 1, 'no_toc' => 1,
            'sections' => [['Dados da sessão', ['fecha', 'grado', 'tipo']], ['Presença', ['asistentes', 'visitantes']], ['Observações', ['acta']], ['Arquivos anexos', ['acta_archivo', 'libro_archivo']]],
            'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'w' => 2]),
            'grado' => f('Grau', 'select', ['req' => 1, 'blank' => 1, 'list' => 1, 'options' => GRADOS, 'w' => 2]),
            'tipo' => f('Tipo de sessão', 'select', ['req' => 1, 'blank' => 1, 'list' => 1, 'options' => catalogo_options('tipo_tenida'), 'w' => 2]),
            'asistentes' => f('Presentes', 'hermanos_multi', ['req' => 1, 'virtual' => 1,
                'load' => fn($id) => array_map('intval', array_column(rows('SELECT hermano_id FROM asistencias WHERE tenida_id = ? AND presente = 1', [$id]), 'hermano_id'))]),
            'visitantes' => f('Quantidade de visitantes', 'number', ['default' => 0, 'min' => 0, 'w' => 2]),
            'acta' => f('Observações', 'textarea', ['max' => 500]),
            'acta_archivo' => f('Ata da sessão', 'file', ['accept' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_mb' => 10, 'w' => 3, 'help' => 'PDF, JPG/JPEG ou PNG. Máximo 10 MB.']),
            'libro_archivo' => f('Livro de presença', 'file', ['accept' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_mb' => 10, 'w' => 3, 'help' => 'PDF, JPG/JPEG ou PNG. Máximo 10 MB.'])]],

        'biblioteca/documentos' => doc_def('Documentos', 'documento'),
        'biblioteca/planchas' => doc_def('Pranchas', 'plancha'),
        'biblioteca/videos' => ['list_title' => 'Videoteca'] + doc_def('Vídeos', 'video'),

        'tesoreria/tesoro' => mov_def('tesoro'),
        'tesoreria/inventario' => ['title' => 'Inventário', 'table' => 'inventario', 'order' => 'propietario ASC, item ASC', 'plural' => 'itens de inventário',
            'title_new' => 'Adicionar inventário', 'lock' => 1, 'no_import' => 1,
            'columns' => ['propietario', 'item', 'cantidad', 'notas'],
            'sections' => [['Dados do bem', ['item', 'propietario', 'cantidad', 'notas'], 'clipboard']], 'fields' => [
            'propietario' => f('Proprietário', 'text', ['req' => 1, 'list' => 1, 'w' => 3, 'placeholder' => 'Nome do proprietário']),
            'item' => f('Descrição', 'text', ['req' => 1, 'list' => 1, 'full' => 1]), 'cantidad' => f('Quantidade', 'number', ['req' => 1, 'list' => 1, 'min' => 1, 'w' => 3]),
            'ubicacion' => f('Localização', 'text', ['noform' => 1]),
            'estado' => f('Estado', 'select', ['noform' => 1, 'options' => ['Bom' => 'Bom', 'Regular' => 'Regular', 'Ruim' => 'Ruim', 'Baixado' => 'Baixado']]),
            'valor' => f('Valor estimado', 'money', ['noform' => 1]), 'notas' => f('Observações', 'textarea', ['list' => 1, 'list_full' => 1, 'max' => 255, 'placeholder' => 'Observações adicionais (opcional)'])]],

        'hospitalia/beneficencia' => mov_def('beneficencia'),
        'hospitalia/acciones-filantropicas' => ['title' => 'Ações Filantrópicas', 'table' => 'acciones_filantropicas', 'order' => 'fecha DESC', 'lock' => 1, 'no_import' => 1, 'no_toc' => 1,
            'columns' => ['fecha', 'hermano_id', 'descripcion', 'archivo'], 'hermano_join' => 1,
            'tabs' => [['Por data', ''], ['Por Irmão', 'hermano']], 'views' => ['hermano' => 'acciones_por_hermano'],
            'sections' => [['Dados da ação filantrópica', ['fecha', 'hermano_id', 'descripcion'], 'heart'], ['Arquivo anexo', ['archivo'], 'paperclip']], 'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'w' => 3]),
            'hermano_id' => f('Irmão', 'hermano', ['list' => 1, 'w' => 3, 'combo' => 1, 'ph' => 'Nenhum']),
            'descripcion' => f('Descrição', 'textarea', ['req' => 1, 'list' => 1, 'list_full' => 1, 'max' => 15000]),
            'beneficiario' => f('Beneficiário', 'text', ['noform' => 1]), 'monto' => f('Valor doado', 'money', ['noform' => 1]),
            'archivo' => f('Comprovante', 'file', ['list' => 1, 'list_label' => 'Arquivo', 'accept' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG, PNG, DOC ou DOCX. Máximo 10 MB.'])]],

        'secretaria/admisiones' => ['title' => 'Admissões', 'singular' => 'candidato', 'plural' => 'candidatos', 'table' => 'admisiones', 'order' => 'fecha_solicitud DESC', 'lock' => 1, 'no_import' => 1,
            'sections' => [['Dados pessoais', ['nombres', 'apellido', 'tipo_doc', 'dni', 'nacimiento', 'nacionalidad', 'profesion', 'estado_civil'], 'user'],
                ['Contato', ['telefono', 'otro_telefono', 'email', 'otro_email'], 'phone'],
                ['Endereço', ['pais', 'provincia', 'partido', 'localidad', 'calle', 'piso', 'depto', 'cp'], 'pin'],
                ['Processo de admissão', ['origen', 'estado', 'fecha_solicitud', 'resultado', 'boletin', 'detalle_estado'], 'clipboard'],
                ['Arquivos anexos', ['archivo'], 'paperclip'], ['Observações', ['notas'], 'message']],
            'fields' => [
            'nombres' => f('Nome', 'text', ['req' => 1]), 'apellido' => f('Sobrenome', 'text', ['req' => 1]),
            'tipo_doc' => f('Tipo de documento', 'select', ['req' => 1, 'combo' => 1, 'options' => TIPOS_DOC, 'default' => 'DNI']), 'dni' => f('Documento de identidade', 'text', ['req' => 1]),
            'nacimiento' => f('Data de nascimento', 'date'), 'nacionalidad' => f('Nacionalidade', 'select', ['combo' => 1, 'options' => nacionalidades()]),
            'profesion' => f('Profissão', 'text'),
            'estado_civil' => f('Estado civil', 'select', ['combo' => 1, 'options' => array_combine($ec = ['Solteiro', 'Casado', 'União estável', 'Divorciado', 'Viúvo'], $ec)]),
            ] + array_map(fn($x) => in_array($x['type'], ['select'], true) ? $x + ['combo' => 1] : $x, contacto_fields() + domicilio_fields()) + [
            'origen' => f('Origem', 'text', ['req' => 1, 'placeholder' => 'Ex.: apresentado por um Irmão, site…']),
            'estado' => f('Situação', 'estado_cat', ['req' => 1, 'combo' => 1, 'cat' => 'sit_admision', 'default' => 'Em andamento']),
            'fecha_solicitud' => f('Data da solicitação', 'date'), 'resultado' => f('Resultado da solicitação', 'text'),
            'boletin' => f('Publicado no boletim', 'text'), 'padrino_id' => f('Padrinho', 'hermano', ['noform' => 1]),
            'detalle_estado' => f('Detalhe da situação', 'text', ['full' => 1]),
            'archivo' => f('Proposta de Admissão', 'file', ['accept' => ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG, PNG, DOC ou DOCX. Máximo 10 MB.']),
            'notas' => f('Observações', 'textarea')]],
        'secretaria/afiliaciones' => ['title' => 'Filiações', 'singular' => 'filiação', 'plural' => 'filiações', 'fem' => 1, 'table' => 'afiliaciones', 'order' => 'fecha DESC',
            'search_ph' => 'Buscar Irmão ou matrícula…', 'columns' => ['apellido', 'matricula', 'grado', 'logia_origen', 'fecha', 'estado'],
            'row_actions' => [['Incorporar ao cadastro', 'secretaria/afiliar?id={id}', 'editar']],
            'filters' => [['fecha', 'range', 'Filtrar por data']],
            'sections' => [['Dados maçônicos', ['matricula', 'nombre_simbolico', 'grado', 'logia_origen', 'fecha_iniciacion', 'fecha_aumento', 'fecha_exaltacion'], 'award'],
                ['Dados pessoais', ['nombres', 'apellido', 'tipo_doc', 'dni', 'nacimiento', 'nacionalidad'], 'user'],
                ['Contato', ['telefono', 'otro_telefono', 'email', 'otro_email'], 'phone'],
                ['Endereço', ['pais', 'provincia', 'partido', 'localidad', 'calle', 'depto', 'piso', 'cp'], 'pin'],
                ['Situação da candidatura', ['estado', 'fecha', 'detalle_estado'], 'clipboard'], ['Observações', ['notas'], 'message']],
            'fields' => [
            'matricula' => f('Matrícula', 'text', ['req' => 1, 'list' => 1]), 'nombre_simbolico' => f('Nome simbólico', 'text'),
            'grado' => f('Grau', 'select', ['req' => 1, 'options' => $grados, 'default' => 1, 'list' => 1, 'list_fn' => fn($r) => grado_badge($r['grado'])]),
            'logia_origen' => f('Loja de origem', 'text', ['list' => 1]),
            'fecha_iniciacion' => f('Data de iniciação', 'date'), 'fecha_aumento' => f('Data de elevação', 'date'), 'fecha_exaltacion' => f('Data de exaltação', 'date'),
            'nombres' => f('Nome', 'text', ['req' => 1, 'list' => 1]),
            'apellido' => f('Sobrenome', 'text', ['req' => 1, 'list' => 1, 'list_label' => 'Irmão', 'list_fn' => fn($r) => '<strong class="h-name">' . e(nombre_h($r)) . '</strong>']),
            'tipo_doc' => f('Tipo de documento', 'select', ['req' => 1, 'options' => TIPOS_DOC, 'default' => 'DNI']), 'dni' => f('Documento', 'text', ['req' => 1]),
            'nacimiento' => f('Data de nascimento', 'date'), 'nacionalidad' => f('Nacionalidade', 'select', ['options' => nacionalidades()]),
            ] + contacto_fields(true) + domicilio_fields(true) + [
            'estado' => f('Situação', 'estado_cat', ['req' => 1, 'cat' => 'sit_afiliacion', 'default' => 'Em andamento', 'list' => 1]),
            'fecha' => f('Data da solicitação', 'date', ['default' => today(), 'list' => 1]),
            'detalle_estado' => f('Detalhe da situação', 'text', ['full' => 1]), 'notas' => f('Observações', 'textarea')]],
        'secretaria/correspondencia' => ['title' => 'Correspondência', 'table' => 'correspondencia', 'order' => 'fecha DESC', 'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'default' => today()]),
            'sentido' => f('Sentido', 'select', ['list' => 1, 'options' => ['entrada' => 'Entrada', 'salida' => 'Saída']]),
            'tipo' => f('Tipo', 'select', ['list' => 1, 'options' => ['Nota' => 'Nota', 'Circular' => 'Circular', 'Decreto' => 'Decreto', 'Convite' => 'Convite', 'Outro' => 'Outro']]),
            'asunto' => f('Assunto', 'text', ['req' => 1, 'list' => 1]), 'remitente_destino' => f('Remetente / destinatário', 'text', ['list' => 1]),
            'estado' => f('Situação', 'select', ['list' => 1, 'options' => ['pendiente' => 'Pendente', 'respondida' => 'Respondida', 'archivada' => 'Arquivada']]),
            'notas' => f('Notas', 'textarea')]],

    ];
    // Catálogos editables de Secretaría → Administración
    $parent = ['secretaria/administracion', 'Administração'];
    foreach (catalogo_defs() as $slug => $c) {
        if ($c[0] === null) continue;
        $base = ['title' => $c[1], 'singular' => $c[4], 'fem' => $c[5], 'plural' => 'registros', 'perm' => 'secretaria/administracion', 'parent' => $parent,
            'search_ph' => 'Buscar em ' . $c[1] . '…'];
        if ($c[0] === '@cargos') {
            $defs["secretaria/administracion/$slug"] = $base + ['table' => 'cargos', 'order' => 'orden, nombre', 'plural' => 'cargos', 'fields' => [
                'nombre' => f('Nome', 'text', ['req' => 1, 'list' => 1]), 'orden' => f('Ordem de precedência', 'number', ['list' => 1, 'default' => 0])]];
            continue;
        }
        $fields = ['nombre' => f('Nome', 'text', ['req' => 1, 'list' => 1, 'full' => empty($c[6]) && $c[0] !== 'anio'])];
        if ($c[0] === 'anio') $fields += ['desde' => f('Desde', 'date', ['req' => 1, 'list' => 1]), 'hasta' => f('Até', 'date', ['req' => 1, 'list' => 1])];
        if (!empty($c[6])) $fields += ['color_fila' => f('Cor da Linha', 'color', ['list' => 1, 'help' => 'Cor de fundo da etiqueta.']),
            'color_texto' => f('Cor do Texto', 'color', ['list' => 1, 'help' => 'Cor da letra sobre esse fundo.'])];
        $fields['orden'] = f('Ordem', 'number', ['default' => 0, 'help' => 'Os números mais baixos aparecem primeiro.']);
        $defs["secretaria/administracion/$slug"] = $base + ['table' => 'catalogos', 'fixed' => ['tipo' => $c[0]], 'order' => $c[0] === 'anio' ? 'desde DESC' : 'nombre ASC',
            'sections' => [['Dados', array_keys($fields)]], 'fields' => $fields];
    }
    // Cuentas y categorías de Tesorería (las fijas no se editan)
    foreach (tes_catalogo_defs() as $slug => $c) {
        $defs["tesoreria/catalogos/$slug"] = ['title' => $c[1], 'singular' => $c[4], 'fem' => $c[5], 'plural' => 'registros', 'perm' => 'tesoreria/catalogos',
            'parent' => ['tesoreria/catalogos', 'Administração'], 'search_ph' => 'Buscar em ' . $c[1] . '…', 'table' => 'catalogos', 'fixed' => ['tipo' => $c[0]], 'order' => 'nombre ASC',
            'locked' => fn($r) => in_array($r['nombre'], TES_FIJAS, true), 'sections' => [['Dados', ['nombre']]],
            'fields' => ['nombre' => f('Nome', 'text', ['req' => 1, 'list' => 1, 'full' => 1])]];
    }
    $sing = ['logia/resoluciones' => ['resolução', 1], 'hermanos/padron' => ['irmão', 0, 'irmãos'], 'hermanos/incorporaciones' => ['incorporação', 1], 'hermanos/actividad' => ['registro de atividade', 0, 'registros de atividade'],
        'hermanos/cargos' => ['cargo', 0, 'cargos'], 'hermanos/miembros-especiales' => ['membro especial', 0], 'hermanos/delegados' => ['delegado', 0], 'hermanos/elecciones' => ['eleição', 1],
        'tenidas/convocatorias' => ['convocação', 1], 'tenidas/realizadas' => ['sessão', 1, 'sessões realizadas'], 'biblioteca/documentos' => ['documento', 0], 'biblioteca/planchas' => ['prancha', 1],
        'biblioteca/videos' => ['vídeo', 0], 'tesoreria/tesoro' => ['lançamento', 0, 'lançamentos'], 'tesoreria/inventario' => ['item', 0, 'itens'], 'hospitalia/beneficencia' => ['lançamento', 0, 'lançamentos'],
        'hospitalia/acciones-filantropicas' => ['ação filantrópica', 1], 'secretaria/correspondencia' => ['nota', 1, 'notas']];
    foreach ($sing as $p => $x) if (isset($defs[$p]) && !isset($defs[$p]['singular'])) $defs[$p] += ['singular' => $x[0], 'fem' => $x[1]] + (isset($x[2]) ? ['plural' => $x[2]] : []);
    // Archivos adjuntos: se guardan fuera de public/ con nombre <Sección>_<fecha>_<uuid> y se entregan por /archivo/ver/{tipo}/{id},
    // que controla el permiso de la sección (y el grado o el alcance del registro). El Tesoro y la foto de perfil tienen su propia página.
    foreach ($defs as $p => &$d) {
        if (empty($d['table'])) continue;
        foreach ($d['fields'] as $k => &$fd) if (in_array($fd['type'], ['file', 'image'], true)) {
            $fd['tipo_archivo'] = archivo_tipo_clave($p, $k);
            $fd['seccion'] ??= ucfirst(strtok($p, '/'));
            if (empty($fd['privado'])) $fd += ['privado' => 'archivos', 'ver_url' => 'archivo/ver/' . $fd['tipo_archivo'] . '/{id}'];
        }
        unset($fd);
    }
    unset($d);
    return $defs;
}
// Clave del tipo de archivo en /archivo/ver/{tipo}/{id}: la sección y, si no es «archivo», el campo (tenidas-realizadas-acta-archivo).
function archivo_tipo_clave($path, $campo) { return str_replace('/', '-', $path) . ($campo !== 'archivo' ? '-' . str_replace('_', '-', $campo) : ''); }

function estados_hermano() { return ['activo' => 'Ativo', 'licencia' => 'Em licença', 'inactivo' => 'Inativo', 'art201' => 'Art. 201 (Dívida)', 'renuncia' => 'Renúncia à Loja',
    'renuncia_honorario' => 'Renúncia como Membro Honorário/Fundador', 'quite' => 'Quite placet', 'irradiado' => 'Irradiado', 'fallecido' => 'Passou ao O∴ E∴']; }
function tes_catalogo_defs() {
    return ['cuentas' => ['cuenta_tes', 'Contas da Tesouraria', 'Administrar as contas da tesouraria', 'wallet', 'conta', 1],
        'categorias' => ['cat_tes', 'Categorias da Tesouraria', 'Administrar as categorias de lançamentos', 'tag', 'categoria', 1]];
}
function mov_fields() {
    return [
        'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'default' => today()]),
        'tipo' => f('Tipo', 'select', ['req' => 1, 'list' => 1, 'options' => ['ingreso' => 'Receita', 'egreso' => 'Despesa']]),
        'concepto' => f('Descrição', 'text', ['req' => 1, 'list' => 1]), 'monto' => f('Valor', 'money', ['req' => 1, 'list' => 1]),
        'categoria' => f('Categoria', 'select', ['req' => 1, 'list' => 1, 'options' => catalogo_options('cat_tes'), 'default' => 'Sem categoria']),
        'caja' => f('Conta', 'select', ['req' => 1, 'list' => 1, 'options' => catalogo_options('cuenta_tes'), 'default' => 'Dinheiro']),
        'hermano_id' => f('Irmão (opcional)', 'hermano', ['list' => 1]), 'comprobante' => f('Comprovante', 'text'),
    ];
}
// Movimientos de Tesoro y del Saco de Beneficencia: el importe lleva signo (negativo = egreso) y se guarda como tipo + monto.
function mov_def($cuenta) {
    $tes = $cuenta === 'tesoro';
    $imp = f('Valor', 'text', ['req' => 1, 'virtual' => 1, 'list' => 1, 'decimal' => 1, 'w' => 3, 'placeholder' => '0.00', 'pattern' => '-?[0-9]+([.][0-9]{1,2})?',
        'help' => $tes ? 'Até duas casas decimais, sem separador de milhar.' : 'Para uma despesa, use o sinal - antes do valor',
        'load' => fn($id) => mov_importe_val(row('SELECT tipo, monto FROM movimientos WHERE id = ?', [$id]) ?: []),
        'parse' => fn($k, $fd, &$errors) => mov_importe_parse($k, $fd, $errors, false), 'list_fn' => fn($r) => mov_importe_html($r)]
        + ($tes ? [] : ['prefix' => '$']));
    // Los comprobantes del Tesoro nuevos se guardan fuera de public/ y se ven por la página del comprobante (con permiso).
    $file = fn($l) => f($l, 'file', ['list' => 1, 'list_label' => 'Arquivo', 'accept' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG ou PNG. Máximo 10 MB.']
        + ($tes ? ['privado' => 'tesoro', 'ver_url' => 'tesoreria/tesoro/{id}/archivo?ver=1'] : []));
    $base = ['table' => 'movimientos', 'order' => 'fecha DESC, id DESC', 'fixed' => ['cuenta' => $cuenta], 'lock' => 1, 'no_import' => 1, 'no_toc' => 1,
        'prepare' => 'mov_prepare', 'toolbar' => fn($p, $ed) => mov_toolbar($cuenta, $ed)];
    if ($tes) return $base + ['title' => 'Tesouro', 'search_ph' => 'Buscar no Tesouro…', 'header' => fn() => can('tesoreria/ver_todo') ? saldo_header('tesoro', 'Saldo do Tesouro') : '',
        'title_new' => 'Adicionar lançamento da tesouraria', 'add_label' => 'Adicionar lançamento', 'expand' => 'mov_expand',
        // Siete permisos propios (ver todo / propio, detalle todo / propio, agregar, editar, borrar): ver TES_PERMISOS.
        'puede' => fn($acc) => match ($acc) { 'ver' => can('tesoreria/ver_todo') || can('tesoreria/ver_propio'), 'crear' => can('tesoreria/agregar'),
            'editar' => can('tesoreria/editar'), 'borrar' => can('tesoreria/borrar'), default => false },
        'scope' => fn() => can('tesoreria/ver_todo') ? [[], []] : [['hermano_id = ?'], [(int) (user()['hermano_id'] ?? 0) ?: -1]],
        'list_title' => can('tesoreria/ver_todo') ? 'Tesouro' : 'Meus lançamentos do Tesouro', 'enlace_afectado' => 'tesoreria/tesoro/{id}/archivo',
        'tabs' => [['Lista', ''], ['Por conta', 'cuenta', 'tesoreria/ver_todo'], ['Por mês', 'mes', 'tesoreria/ver_todo'], ['Por Irmão', 'hermano', 'tesoreria/detalle_todo']],
        'views' => ['hermano' => 'tesoro_por_hermano', 'cuenta' => 'tesoro_por_cuenta', 'mes' => 'tesoro_por_mes'],
        'row_actions' => [['Comprovante', 'tesoreria/tesoro/{id}/archivo']],
        'filters' => [['fecha', 'range', 'Filtrar por data', '-6 months'], ['caja', 'eq', 'Filtrar por conta', catalogo_options('cuenta_tes')], ['categoria', 'eq', 'Filtrar por categoria', catalogo_options('cat_tes')]],
        'columns' => ['fecha', 'importe', 'caja', 'categoria', 'concepto', 'hermano_id', 'archivo'],
        'sections' => [['Dados do lançamento', ['fecha', 'importe', 'caja', 'categoria', 'concepto', 'hermanos', 'hermano_id'], 'wallet'], ['Arquivo anexo', ['archivo'], 'paperclip']],
        'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'w' => 3]), 'importe' => $imp,
            'caja' => f('Conta', 'select', ['req' => 1, 'blank' => 1, 'combo' => 1, 'list' => 1, 'options' => catalogo_options('cuenta_tes'), 'w' => 3]),
            'categoria' => f('Categoria', 'select', ['req' => 1, 'blank' => 1, 'combo' => 1, 'list' => 1, 'options' => catalogo_options('cat_tes'), 'w' => 3]),
            'concepto' => f('Detalhe', 'textarea', ['req' => 1, 'list' => 1, 'list_full' => 1, 'max' => 200]),
            'hermanos' => f('Irmãos', 'hermanos_multi', ['virtual' => 1, 'new_only' => 1, 'empty_text' => 'Sem seleção: lançamento institucional.',
                'help' => 'Será criado um lançamento para cada Irmão selecionado, com o mesmo valor.']),
            'hermano_id' => f('Irmão', 'hermano', ['list' => 1, 'edit_only' => 1, 'combo' => 1, 'full' => 1, 'help' => 'Vazio: lançamento institucional.']),
            'archivo' => $file('Arquivo'),
        ]];
    return $base + ['title' => 'Tronco de Beneficência', 'search_ph' => 'Buscar no Tronco de Beneficência…', 'header' => fn() => saldo_header('beneficencia', 'Saldo do Tronco'),
        'title_new' => 'Adicionar registro', 'add_label' => 'Adicionar registro', 'btn_sing' => 'lançamento', 'btn_fem' => 0,
        'filters' => [['fecha', 'range', 'Filtrar por data', '-1 year'], ['tenida', 'bool', 'Filtrar por Sessão'], ['archivo', 'has', 'Filtrar por comprovante']],
        'columns' => ['fecha', 'importe', 'concepto', 'acumulado', 'tenida', 'archivo'],
        'sections' => [['Dados do lançamento', ['fecha', 'importe', 'tenida', 'concepto'], 'heart'], ['Arquivo anexo', ['archivo'], 'paperclip']],
        'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'list' => 1, 'w' => 2]), 'importe' => ['w' => 2] + $imp,
            'tenida' => f('Corresponde a Sessão', 'checkbox', ['list' => 1, 'list_label' => 'Sessão', 'w' => 2, 'list_fn' => fn($r) => !empty($r['tenida']) ? 'Sim' : '<span class="muted">Não</span>']),
            'concepto' => f('Detalhe', 'textarea', ['req' => 1, 'list' => 1, 'list_full' => 1, 'max' => 500, 'placeholder' => 'Detalhe do lançamento']),
            'acumulado' => f('Acumulado', 'text', ['virtual' => 1, 'noform' => 1, 'list' => 1, 'list_fn' => fn($r) => mov_acumulado_html($r)]),
            'archivo' => $file('Comprovante'),
        ]];
}
function mov_importe_val($r) { return $r ? number_format(($r['tipo'] === 'egreso' ? -1 : 1) * (float) $r['monto'], 2, '.', '') : ''; }
function mov_importe_html($r) {
    $v = ($r['tipo'] === 'egreso' ? -1 : 1) * (float) $r['monto'];
    return '<span class="nowrap ' . ($v < 0 ? 'imp-neg' : 'imp-pos') . '">' . ($v < 0 ? '-' : '') . e(money(abs($v))) . '</span>';
}
// Importe escrito por el usuario: «-1500.50». $positivo exige mayor a cero (transferencias).
function mov_importe_parse($k, $fd, &$errors, $positivo) {
    $v = trim(str_replace(',', '.', (string) post($k)));
    if ($v === '') { $errors[] = "Preencha «{$fd['label']}»."; return ''; }
    if (!preg_match($positivo ? '/^\d+(\.\d{1,2})?$/' : '/^-?\d+(\.\d{1,2})?$/', $v)) { $errors[] = "«{$fd['label']}»: " . ($positivo ? 'maior que zero, ' : '') . 'com até duas casas decimais e sem separador de milhar.'; return $v; }
    if ((float) $v == 0) { $errors[] = "«{$fd['label']}» não pode ser zero."; return $v; }
    return $v;
}
function mov_prepare($data, $virt, $nuevo) {
    $imp = (float) ($virt['importe'] ?? 0);
    $data['tipo'] = $imp < 0 ? 'egreso' : 'ingreso'; $data['monto'] = abs($imp);
    if ($nuevo && array_key_exists('hermanos', $virt)) $data['hermano_id'] = $virt['hermanos'][0] ?? null;
    return $data;
}
// Un movimiento más por cada Hermano seleccionado (el primero ya lo lleva el registro principal).
function mov_expand($data, $virt) {
    $o = []; foreach (array_slice($virt['hermanos'] ?? [], 1) as $h) $o[] = ['hermano_id' => $h] + $data;
    return $o;
}
function mov_acumulado_html($r) {
    static $acc = [];
    $c = $r['cuenta'];
    if (!isset($acc[$c])) { $s = 0; $acc[$c] = [];
        foreach (rows('SELECT id, tipo, monto FROM movimientos WHERE cuenta = ? ORDER BY fecha ASC, id ASC', [$c]) as $m) { $s += ($m['tipo'] === 'egreso' ? -1 : 1) * (float) $m['monto']; $acc[$c][$m['id']] = $s; } }
    $v = $acc[$c][$r['id']] ?? 0;
    return '<span class="nowrap ' . ($v < 0 ? 'imp-neg' : '') . '">' . ($v < 0 ? '-' : '') . e(money(abs($v))) . '</span>';
}
// Botones extra del listado: «Ver saldo» (diálogo) y, en el Tesoro, «Transferir entre cuentas».
function mov_toolbar($cuenta, $edit) {
    $total = saldo_cuenta($cuenta);
    $li = fn($l, $v, $neg = false) => '<li><span class="lbl">' . e($l) . '</span><strong class="' . ($neg && $v > 0 ? 'imp-neg' : '') . '">' . e(money($v)) . '</strong></li>';
    $body = '<div class="muted small">Saldo total</div><div class="saldo-big ' . ($total < 0 ? 'imp-neg' : '') . '">' . e(money($total)) . '</div>';
    if ($cuenta === 'tesoro') {
        $da = 0; $di = 0;
        foreach (rows('SELECT id, estado FROM hermanos') as $hm) { $s = saldo_hermano($hm['id']); if ($s < 0) { if ($hm['estado'] === 'activo') $da += -$s; else $di += -$s; } }
        $body .= '<ul class="saldo-list">' . $li('Dívida de Irmãos ativos', $da, true) . $li('Dívida de Irmãos inativos', $di, true) . '</ul><div class="saldo-sub">Por conta</div><ul class="saldo-list">';
        $porCta = rows("SELECT COALESCE(NULLIF(caja, ''), 'Sem conta') c, SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE -monto END) s FROM movimientos WHERE cuenta = 'tesoro' GROUP BY COALESCE(NULLIF(caja, ''), 'Sem conta') ORDER BY 1");
        foreach ($porCta as $pc) $body .= $li($pc['c'], (float) $pc['s']);
        if (!$porCta) $body .= '<li class="muted">Sem lançamentos.</li>';
        $body .= '</ul>';
    } else {
        $y = date('Y');
        $ing = (float) val("SELECT COALESCE(SUM(monto),0) FROM movimientos WHERE cuenta = ? AND tipo = 'ingreso' AND substr(fecha,1,4) = ?", [$cuenta, $y]);
        $egr = (float) val("SELECT COALESCE(SUM(monto),0) FROM movimientos WHERE cuenta = ? AND tipo = 'egreso' AND substr(fecha,1,4) = ?", [$cuenta, $y]);
        $ten = (float) val("SELECT COALESCE(SUM(monto),0) FROM movimientos WHERE cuenta = ? AND tipo = 'ingreso' AND tenida = 1 AND substr(fecha,1,4) = ?", [$cuenta, $y]);
        $body .= '<ul class="saldo-list">' . $li("Receitas $y", $ing) . $li("Despesas $y", $egr) . $li("Arrecadado em Sessão $y", $ten) . '</ul>';
    }
    $dlg = '<dialog class="dlg dlg-sm" id="dlg-saldo"><h3>' . ($cuenta === 'tesoro' ? 'Situação do Tesouro' : 'Situação do Tronco de Beneficência') . '</h3>' . $body
        . '<form method="dialog" class="dlg-actions"><button class="btn ghost">Fechar</button></form></dialog>';
    // Los saldos totales y las deudas son del libro completo: sólo con «Ver todo».
    if ($cuenta === 'tesoro' && !can('tesoreria/ver_todo')) return '';
    return '<button type="button" class="btn ghost" data-open="dlg-saldo">' . icon('wallet') . 'Ver saldo</button>'
        . ($cuenta === 'tesoro' && can('tesoreria/agregar') ? '<a class="btn ghost" href="' . e(url('tesoreria/tesoro/transferir')) . '">' . icon('arrow-right') . 'Transferir entre contas</a>' : '') . $dlg;
}
// Vista «Por Hermano» del Tesoro: un Hermano por fila con sus movimientos y el total.
function tesoro_por_hermano($path, $def) {
    require_perm('tesoreria/detalle_todo'); // los saldos de cada Hermano: quien puede abrir la cuenta de cualquiera
    $def['hl'] = ['add' => 'Adicionar lançamento', 'empty' => 'Ainda não há lançamentos associados a um Irmão',
        'rows' => function () {
            $o = [];
            foreach (rows("SELECT hermano_id, COUNT(*) n, SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE -monto END) s, MAX(fecha) u FROM movimientos WHERE cuenta = 'tesoro' AND hermano_id IS NOT NULL GROUP BY hermano_id") as $m)
                $o[$m['hermano_id']] = ['movs' => (int) $m['n'], 'total' => (float) $m['s'], 'ultimo' => $m['u']];
            return $o;
        },
        'only' => fn($r) => !empty($r['movs']),
        'menu' => fn($r, $edit) => '<a href="' . e(url('tesoreria/tesoro/hermano/' . $r['id'])) . '">' . icon('wallet') . 'Conta corrente</a>'
            . '<a href="' . e(url($path . '?f_hermano=' . $r['id'] . '&f_all=1')) . '">' . icon('list') . 'Ver seus lançamentos</a>'
            . '<a href="' . e(url('hermanos/hoja-de-vida?id=' . $r['id'])) . '">' . icon('user') . 'Histórico Maçônico</a>',
        'link' => fn($r) => $path . '?f_hermano=' . $r['id'] . '&f_all=1',
        'cols' => [['Lançamentos', 'movs', 'num', fn($r) => (int) $r['movs']], ['Último', 'ultimo', 'nowrap', fn($r) => e(fdate($r['ultimo']))],
            ['Total', 'total', 'num nowrap', fn($r) => '<span class="' . ($r['total'] < 0 ? 'imp-neg' : '') . '">' . ($r['total'] < 0 ? '-' : '') . e(money(abs($r['total']))) . '</span>'],
            ['Situação', 'situacion', 'nowrap', fn($r) => situacion_badge($r['estado'])]]];
    hermanos_list_page($path, $def);
}
// Transferencia entre cuentas del Tesoro: un egreso en la cuenta de origen y un ingreso en la de destino.
function p_tesoro_transferir() {
    require_perm('tesoreria/agregar');
    $ctas = catalogo_options('cuenta_tes');
    $def = ['title' => 'Tesouro', 'singular' => 'transferência', 'fem' => 1, 'btn_sing' => 'transferência', 'lock' => 1, 'no_toc' => 1,
        'sections' => [['Transferência entre contas', ['fecha', 'importe', 'origen', 'destino'], 'arrow-right'], ['Arquivo anexo', ['archivo'], 'paperclip']],
        'fields' => [
            'fecha' => f('Data', 'date', ['req' => 1, 'w' => 3]),
            'importe' => f('Valor', 'text', ['req' => 1, 'decimal' => 1, 'w' => 3, 'placeholder' => '0.00', 'pattern' => '[0-9]+([.][0-9]{1,2})?', 'help' => 'Maior que zero, com até duas casas decimais e sem separador de milhar.']),
            'origen' => f('Conta de origem', 'select', ['req' => 1, 'blank' => 1, 'combo' => 1, 'options' => $ctas, 'w' => 3]),
            'destino' => f('Conta de destino', 'select', ['req' => 1, 'blank' => 1, 'combo' => 1, 'options' => $ctas, 'w' => 3]),
            'archivo' => f('Arquivo', 'file', ['accept' => ['pdf', 'jpg', 'jpeg', 'png'], 'max_mb' => 10, 'help' => 'PDF, JPG/JPEG ou PNG. Máximo 10 MB.']),
        ]];
    $rec = ['fecha' => '', 'importe' => '', 'origen' => '', 'destino' => '', 'archivo' => ''];
    $errors = [];
    if (is_post()) {
        csrf_check();
        foreach (['fecha', 'origen', 'destino'] as $k) { $rec[$k] = post($k); if ($rec[$k] === '') $errors[] = "Preencha «{$def['fields'][$k]['label']}»."; }
        $rec['importe'] = mov_importe_parse('importe', $def['fields']['importe'], $errors, true);
        foreach (['origen', 'destino'] as $k) if ($rec[$k] !== '' && !isset($ctas[$rec[$k]])) $errors[] = "«{$def['fields'][$k]['label']}» não é uma conta válida.";
        if ($rec['origen'] !== '' && $rec['origen'] === $rec['destino']) $errors[] = 'A conta de origem e a de destino precisam ser diferentes.';
        $arch = null;
        if (!$errors) { try { $pf = privado_guardar('archivo', 'tesoro', file_accept($def['fields']['archivo']), 10, null, 'Tesoreria'); $arch = $pf ? 'p:' . $pf[0] : null; } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); } }
        if (!$errors) {
            $m = (float) $rec['importe'];
            $base = ['cuenta' => 'tesoro', 'fecha' => $rec['fecha'], 'monto' => $m, 'categoria' => 'Transferência entre contas', 'archivo' => $arch];
            $a = insert('movimientos', $base + ['tipo' => 'egreso', 'caja' => $rec['origen'], 'concepto' => 'Transferência para ' . $rec['destino']]);
            $b = insert('movimientos', $base + ['tipo' => 'ingreso', 'caja' => $rec['destino'], 'concepto' => 'Transferência de ' . $rec['origen']]);
            audit('crear', 'movimientos', $a, "Transferência {$rec['origen']} → {$rec['destino']}: $m (ids $a, $b)");
            draft_clear(draft_key());
            if (post('_otro')) { flash('Transferência adicionada. Você pode cadastrar outra.'); redirect('tesoreria/tesoro/transferir'); }
            flash('Transferência adicionada com sucesso.'); redirect('tesoreria/tesoro?f_all=1');
        }
    }
    render('crud_form', ['title' => 'Adicionar transferência', 'def' => $def, 'rec' => $rec, 'errors' => $errors, 'path' => 'tesoreria/tesoro', 'back' => 'tesoreria/tesoro',
        'is_new' => true, 'crumb_trail' => [['tesoreria/tesoro', 'Tesouro']]]);
}
function doc_def($title, $cat) {
    $grado = f('Grau', 'select', ['req' => 1, 'options' => GRADOS, 'list' => 1, 'default' => 1, 'w' => 2, 'help' => 'Visível para os Irmãos deste grau ou superior.', 'list_fn' => fn($r) => grado_badge($r['grado_min'])]);
    $acc = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'txt'];
    $base = ['title' => $title, 'table' => 'documentos', 'fixed' => ['categoria' => $cat], 'grado_filter' => 'grado_min'];
    if ($cat === 'documento') return $base + ['order' => 'grado_min ASC, titulo ASC', 'columns' => ['grado_min', 'clasificacion', 'titulo', 'autor', 'archivo'],
        'filters' => [['grado_min', 'eq', 'Filtrar por grau', GRADOS], ['clasificacion', 'eq', 'Filtrar por categoria', catalogo_options('cat_doc')]],
        'sections' => [['Dados do documento', ['titulo', 'grado_min', 'clasificacion', 'autor', 'fecha', 'descripcion'], 'file'], ['Arquivo', ['archivo'], 'paperclip']], 'fields' => [
        'titulo' => f('Título', 'text', ['req' => 1, 'list' => 1, 'full' => 1]), 'grado_min' => $grado,
        'clasificacion' => f('Categoria', 'select', ['req' => 1, 'list' => 1, 'options' => catalogo_options('cat_doc'), 'w' => 2]),
        'autor' => f('Autor', 'text', ['list' => 1, 'w' => 2, 'placeholder' => 'Ex.: Grande Loja']), 'fecha' => f('Data', 'date', ['default' => today(), 'w' => 2]),
        'descripcion' => f('Descrição', 'textarea'), 'archivo' => f('Arquivo', 'file', ['list' => 1, 'accept' => $acc, 'max_mb' => 20])]];
    if ($cat === 'plancha') return $base + ['order' => 'fecha DESC', 'columns' => ['fecha', 'grado_min', 'autor_id', 'titulo', 'archivo'],
        'filters' => [['grado_min', 'eq', 'Filtrar por grau', GRADOS], ['fecha', 'range', 'Filtrar por data']],
        'sections' => [['Dados da prancha', ['titulo', 'autor_id', 'fecha', 'grado_min', 'descripcion'], 'file'], ['Arquivo', ['archivo'], 'paperclip']], 'fields' => [
        'titulo' => f('Título', 'text', ['req' => 1, 'list' => 1, 'full' => 1]), 'autor_id' => f('Autor', 'hermano', ['req' => 1, 'list' => 1, 'w' => 2]),
        'fecha' => f('Lida em', 'date', ['req' => 1, 'list' => 1, 'default' => today(), 'w' => 2, 'help' => 'Data em que foi lida em Sessão.']), 'grado_min' => $grado,
        'descripcion' => f('Resumo', 'textarea'), 'archivo' => f('Arquivo', 'file', ['list' => 1, 'accept' => $acc, 'max_mb' => 20])]];
    return $base + ['order' => 'fecha DESC', 'view' => 'videos', 'columns' => ['titulo', 'grado_min', 'url', 'descripcion'],
        'filters' => [['grado_min', 'eq', 'Filtrar por grau', GRADOS]],
        'sections' => [['Dados do vídeo', ['titulo', 'url', 'grado_min', 'fecha', 'descripcion'], 'image'], ['Miniatura', ['archivo'], 'image']], 'fields' => [
        'titulo' => f('Título', 'text', ['req' => 1, 'list' => 1, 'full' => 1]), 'url' => f('Link do vídeo', 'url', ['req' => 1, 'list' => 1, 'w' => 4, 'placeholder' => 'https://www.youtube.com/watch?v=…']),
        'grado_min' => $grado, 'fecha' => f('Data', 'date', ['default' => today(), 'w' => 2]), 'descripcion' => f('Descrição', 'textarea', ['list' => 1]),
        'archivo' => f('Miniatura (opcional)', 'image', ['max_mb' => 5, 'help' => 'Se você não enviar uma, será usada a do YouTube quando o link for do YouTube.'])]];
}
// Miniatura de un video: la cargada, o la de YouTube si el enlace es de YouTube.
function video_thumb($r) {
    if (!empty($r['archivo'])) return archivo_ver_url('biblioteca-videos', $r['id']);
    if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/))([\w-]{11})~', (string) $r['url'], $m)) return 'https://img.youtube.com/vi/' . $m[1] . '/hqdefault.jpg';
    return '';
}
function saldo_header($cuenta, $label) {
    $y = date('Y');
    $ing = (float) val("SELECT COALESCE(SUM(monto),0) FROM movimientos WHERE cuenta = ? AND tipo = 'ingreso' AND substr(fecha,1,4) = ?", [$cuenta, $y]);
    $egr = (float) val("SELECT COALESCE(SUM(monto),0) FROM movimientos WHERE cuenta = ? AND tipo = 'egreso' AND substr(fecha,1,4) = ?", [$cuenta, $y]);
    return '<div class="cards">' . card($label, money(saldo_cuenta($cuenta)), 'Saldo atual', 'gold')
        . card("Receitas $y", money($ing), 'Ano calendário', 'green') . card("Despesas $y", money($egr), 'Ano calendário', 'red') . '</div>';
}

/* ---------- Hooks ---------- */
function hermano_after_save($data, $id, $nuevo) {
    if (!empty($data['calle'])) update('hermanos', ['direccion' => direccion_txt($data)], $id);
    if ($nuevo && !empty($data['fecha_iniciacion'])) insert('incorporaciones', ['hermano_id' => $id, 'tipo' => 'iniciacion', 'fecha' => $data['fecha_iniciacion'], 'acta' => '', 'notas' => 'Inclusão no cadastro']);
}
function incorporacion_after_save($data, $id) {
    $map = ['iniciacion' => [1, 'fecha_iniciacion'], 'aumento' => [2, 'fecha_aumento'], 'exaltacion' => [3, 'fecha_exaltacion']];
    if (isset($map[$data['tipo']])) {
        [$g, $col] = $map[$data['tipo']];
        $h = row('SELECT grado FROM hermanos WHERE id = ?', [$data['hermano_id']]);
        $upd = [$col => $data['fecha']];
        if ($h && (int) $h['grado'] < $g) $upd['grado'] = $g;
        update('hermanos', $upd, $data['hermano_id']);
    }
}
// El evento guarda inicio/fin como fecha y hora; fecha y hora se mantienen para listados y tablero.
function evento_after_save($data, $id) {
    $ini = (string) ($data['inicio'] ?? '');
    if ($ini !== '') update('eventos', ['fecha' => substr($ini, 0, 10), 'hora' => substr($ini, 11, 5) ?: null], $id);
}
const ELECCION_ESTADOS = ['borrador' => 'Rascunho', 'confirmada' => 'Confirmada', 'abierta' => 'Votação aberta', 'cerrada' => 'Votação encerrada'];
function eleccion_after_save($data, $id, $nuevo) {
    $upd = ['titulo' => 'Eleição ' . mb_strtolower($data['tipo']) . ' de ' . fdate($data['fecha'])];
    if ($nuevo) $upd['estado'] = 'borrador';
    update('elecciones', $upd, $id);
    q('DELETE FROM eleccion_presentes WHERE eleccion_id = ?', [$id]);
    foreach ($data['presentes'] ?? [] as $h) insert('eleccion_presentes', ['eleccion_id' => $id, 'hermano_id' => $h]);
    q('DELETE FROM eleccion_resultados WHERE eleccion_id = ?', [$id]);
    foreach ($data['resultados'] ?? [] as [$c, $h, $r]) insert('eleccion_resultados', ['eleccion_id' => $id, 'cargo_id' => $c, 'hermano_id' => $h, 'resultado' => $r]);
}
// Filas de resultados enviadas por el formulario: [[cargo, hermano, resultado], ...]
function eleccion_resultados_parse($k, $fd, &$errors) {
    $cs = $_POST['res_cargo'] ?? []; $hs = $_POST['res_hermano'] ?? []; $rs = $_POST['res_resultado'] ?? [];
    $okC = cargos_options(); $okH = hermanos_options(); $out = []; $seen = [];
    foreach ((array) $cs as $i => $c) {
        $c = (int) $c; $h = (int) ($hs[$i] ?? 0); $r = trim((string) ($rs[$i] ?? ''));
        if (!$c && !$h && $r === '') continue;
        if (!isset($okC[$c]) || !isset($okH[$h])) { $errors[] = 'Cada linha de resultados deve ter cargo e Irmão eleito.'; continue; }
        if (isset($seen[$c])) { $errors[] = "O cargo «{$okC[$c]}» está repetido."; continue; }
        $seen[$c] = 1; $out[] = [$c, $h, mb_substr($r, 0, 150)];
    }
    return $out;
}
function eleccion_resultados_html(array $rows) {
    $cargos = cargos_options(); $hs = hermanos_options(true);
    $row = function ($c, $h, $r) use ($cargos, $hs) {
        $hsel = $hs; if ($h && !isset($hsel[$h])) $hsel[$h] = hermano_nombre($h);
        return '<div class="res-row"><div class="res-grid">'
            . '<div class="fld"><label class="lbl">Cargo<i class="req">*</i></label>' . select_html('res_cargo[]', $cargos, $c, 'required', false) . '</div>'
            . '<div class="fld"><label class="lbl">Irmão eleito<i class="req">*</i></label>' . preg_replace('/^<select /', '<select data-combo data-ph="Buscar Irmão…" data-none="Nenhum Irmão corresponde." ', select_html('res_hermano[]', $hsel, $h, 'required', true)) . '</div>'
            . '<div class="fld full"><label class="lbl">Resultado</label><input type="text" name="res_resultado[]" value="' . e($r) . '" maxlength="150"></div></div>'
            . '<button type="button" class="btn ghost" data-res-rm>' . icon('trash') . 'Remover cargo</button></div>';
    };
    $h = '<div class="res" data-res><div class="res-rows">';
    foreach ($rows as [$c, $hid, $r]) $h .= $row($c, $hid, $r);
    return $h . '</div><template>' . $row(array_key_first($cargos), '', '') . '</template>'
        . '<button type="button" class="btn ghost" data-res-add>' . icon('plus') . 'Adicionar cargo</button></div>';
}
function actividad_after_save($data) { update('hermanos', ['estado' => $data['estado']], $data['hermano_id']); }
function tenida_after_save($data, $id, $nuevo) {
    $ids = $data['convocados'] ?? null;
    if (is_array($ids)) {
        q('DELETE FROM tenida_convocados WHERE tenida_id = ?', [$id]);
        foreach ($ids as $h) insert('tenida_convocados', ['tenida_id' => $id, 'hermano_id' => $h]);
    }
    if (!$nuevo) return;
    // Se avisa a los usuarios de los Hermanos convocados.
    $us = is_array($ids) && $ids ? rows('SELECT id FROM usuarios WHERE activo = 1 AND hermano_id IN (' . implode(',', array_map('intval', $ids)) . ')') : rows('SELECT id FROM usuarios WHERE activo = 1');
    foreach ($us as $u) avisar('tenidas/convocatorias', 'convocado', $u['id'], 'Nova convocação: sessão de ' . fdate($data['fecha']), (string) ($data['orden_dia'] ?? ''), 'Convocações', 'Convocado', "tenidas/convocatorias/$id", convocatoria_vars($data, $id));
}
// Asistentes de una tenida realizada: los elegidos quedan presentes y el resto ausente (se conserva si estaba justificado).
function realizada_after_save($data, $id) {
    $sel = array_flip($data['asistentes'] ?? []);
    $cur = [];
    foreach (rows('SELECT id, hermano_id FROM asistencias WHERE tenida_id = ?', [$id]) as $a) $cur[(int) $a['hermano_id']] = $a['id'];
    foreach ($cur as $h => $aid) update('asistencias', isset($sel[$h]) ? ['presente' => 1, 'justificada' => 0] : ['presente' => 0], $aid);
    foreach ($sel as $h => $_) if (!isset($cur[$h])) insert('asistencias', ['tenida_id' => $id, 'hermano_id' => $h, 'presente' => 1, 'justificada' => 0]);
}

/* ---------- Render de campos ---------- */
function field_display($def, $v, $rowData = []) {
    if (isset($def['list_fn']) && $rowData) return ($def['list_fn'])($rowData);
    switch ($def['type']) {
        case 'color': return $v ? '<span class="swatch-cell"><i class="swatch" style="background:' . e($v) . '"></i>' . e($v) . '</span>' : '<i class="swatch empty"></i>';
        case 'estado_cat': return estado_badge($def['cat'], $v);
        case 'date': return e(fdate($v));
        case 'datetime': return e($v ? fdatetime(str_replace('T', ' ', $v)) : '');
        case 'money': return $v === null || $v === '' ? '' : e(money($v));
        case 'hermano': return e($v ? hermano_nombre($v) : '');
        case 'hermanos_multi': return is_array($v) ? (string) count($v) : '';
        case 'cargo': return e(cargos_options()[$v] ?? '');
        case 'select': return e($def['options'][$v] ?? $v);
        case 'checkbox': return $v ? 'Sim' : 'Não';
        case 'image': return $v && ($u = archivo_url($v, $def, $rowData['id'] ?? ($def['_id'] ?? null))) !== '' ? '<img class="thumb" src="' . e($u) . '" alt="" loading="lazy">' : '';
        case 'file': return $v && ($u = archivo_url($v, $def, $rowData['id'] ?? ($def['_id'] ?? null))) !== '' ? '<a class="icon-btn sm" href="' . e($u) . '" target="_blank" title="Ver arquivo">' . icon('download') . '</a>'
                                : ($v ? '<span class="icon-btn sm" title="Arquivo protegido">' . icon('paperclip') . '</span>' : '<span class="icon-btn sm off" title="Sem arquivo">' . icon('file-x') . '</span>');
        case 'url': return $v ? '<a href="' . e($v) . '" target="_blank" rel="noopener">Abrir ↗</a>' : '';
        case 'textarea': $t = (string) $v; $max = !empty($def['list_full']) ? 160 : 90; return e(mb_strlen($t) > $max ? mb_substr($t, 0, $max) . '…' : $t);
        default: return e($v);
    }
}
function file_accept($def) {
    if ($def['type'] === 'image') return ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    return $def['accept'] ?? null;
}
function field_input($name, $def, $v) {
    $req = !empty($def['req']) ? 'required' : '';
    $n = e($name); $val = is_array($v) ? '' : e($v);
    $ph = isset($def['placeholder']) ? ' placeholder="' . e($def['placeholder']) . '"' : '';
    switch ($def['type']) {
        case 'textarea':
            $max = (int) ($def['max'] ?? 0);
            return "<textarea name=\"$n\" rows=\"5\" $req$ph" . ($max ? " maxlength=\"$max\" data-count" : '') . ">$val</textarea>"
                . ($max ? '<small class="counter"><b>' . mb_strlen((string) $v) . "</b>/$max caracteres</small>" : '');
        case 'date': return "<input type=\"date\" name=\"$n\" value=\"$val\" $req>";
        case 'datetime': return "<input type=\"datetime-local\" name=\"$n\" value=\"" . e(substr(str_replace(' ', 'T', (string) $v), 0, 16)) . "\" $req>";
        case 'time': return "<input type=\"time\" name=\"$n\" value=\"$val\" $req>";
        case 'number': return "<input type=\"number\" name=\"$n\" value=\"$val\" $req$ph" . (isset($def['min']) ? ' min="' . (int) $def['min'] . '"' : '') . '>';
        case 'money': return "<input type=\"number\" step=\"0.01\" name=\"$n\" value=\"$val\" $req$ph>";
        case 'email': return "<input type=\"email\" name=\"$n\" value=\"$val\" $req$ph>";
        case 'url': return "<input type=\"url\" name=\"$n\" value=\"$val\" placeholder=\"https://\" $req>";
        case 'checkbox': return "<input type=\"hidden\" name=\"$n\" value=\"0\"><input type=\"checkbox\" name=\"$n\" value=\"1\" " . ($v ? 'checked' : '') . '>';
        case 'hermano':
            // Vigentes (más el valor actual). Con el buscador se pueden sumar bajas y O∴E∴ para registros históricos.
            $s = select_html($name, hermanos_options_vigentes($v), $v, $req, true);
            return !empty($def['combo']) ? preg_replace('/^<select /', '<select data-combo data-ph="' . e($def['ph'] ?? 'Buscar Irmão…') . '" data-none="Nenhum Irmão corresponde." data-historico="' . e(url('hermanos/selector-historico')) . '" ', $s) : $s;
        case 'hermanos_multi': return hermanos_multi_html($name, is_array($v) ? $v : [], $req, $def['groups'] ?? null, (int) ($def['min'] ?? 0), $def['empty_text'] ?? 'Nenhum Irmão selecionado.');
        case 'eleccion_resultados': return eleccion_resultados_html(is_array($v) ? $v : []);
        case 'cargo': return select_html($name, cargos_options(), $v, $req, true);
        case 'select':
            $s = select_html($name, $def['options'], $v, $req, !empty($def['blank']) || empty($def['req']));
            return !empty($def['combo']) ? preg_replace('/^<select /', '<select data-combo data-ph="Buscar…" ', $s) : $s;
        case 'estado_cat':
            $o = catalogo_options($def['cat']); if ($v !== '' && $v !== null && !isset($o[$v])) $o[$v] = $v;
            $s = select_html($name, $o, $v, $req, empty($def['req']));
            return !empty($def['combo']) ? preg_replace('/^<select /', '<select data-combo data-ph="Buscar…" ', $s) : $s;
        case 'color':
            return '<div class="color-pick"><input type="color" value="' . e($v ?: '#000000') . '" data-color-for="' . $n . '" aria-label="Escolher cor">'
                . "<input type=\"text\" name=\"$n\" value=\"$val\" pattern=\"#[0-9a-fA-F]{6}\" placeholder=\"#RRGGBB (vazio = sem cor)\" maxlength=\"7\" $req></div>";
        case 'password':
            return '<div class="pw-wrap"><input type="password" name="' . $n . '" ' . $req . ' autocomplete="' . e($def['ac'] ?? 'current-password') . '"' . (isset($def['minlength']) ? ' minlength="' . (int) $def['minlength'] . '"' : '') . '>'
                . '<button type="button" class="pw-eye" data-eye title="Mostrar ou ocultar">' . icon('eye') . '</button></div>';
        case 'image': case 'file':
            $acc = file_accept($def);
            $accAttr = $acc ? ' accept="' . e(implode(',', array_map(fn($x) => ".$x", $acc))) . '"' : '';
            $reqFile = !empty($def['req_new']) && !$v ? ' required' : '';
            $prev = $v && $def['type'] === 'image' && archivo_url($v, $def, $def['_id'] ?? null) !== '' ? '<img class="file-prev" src="' . e(archivo_url($v, $def, $def['_id'] ?? null)) . '" alt="">' : '';
            $cur = $v ? '<div class="file-cur">' . $prev . '<a href="' . e(archivo_url($v, $def, $def['_id'] ?? null)) . '" target="_blank">' . e(archivo_original_txt($v)) . '</a>'
                . (empty($def['req_new']) ? '<label class="chk"><input type="checkbox" name="_quitar_' . $n . '" value="1"> Remover</label>' : '') . '</div>' : '';
            // Adjunto temporal: app.js sube el archivo apenas se elige (POST /ui/adjuntos-temporales) y el formulario manda su token.
            $tmp = $GLOBALS['ADJ_TMP'][$name] ?? null;
            if ($tmp) $reqFile = '';
            return '<div class="file-pick"><label class="btn ghost">' . icon('upload') . '<span data-file-label>' . ($v || $tmp ? 'Substituir arquivo' : 'Selecionar arquivo') . '</span>'
                . "<input type=\"file\" class=\"vh\" name=\"$n\"$accAttr$reqFile data-tmp=\"" . e(url('ui/adjuntos-temporales')) . "\"></label>"
                . '<input type="hidden" name="_tmp_' . $n . '" value="' . e($tmp[0] ?? '') . '"><span class="file-name muted small">' . ($tmp ? 'Pronto para salvar: ' . e($tmp[1]) : '') . '</span></div>' . $cur;
        default:
            $in = "<input type=\"text\" name=\"$n\" value=\"$val\" $req$ph" . (isset($def['pattern']) ? ' pattern="' . e($def['pattern']) . '"' : '') . (isset($def['maxlen']) ? ' maxlength="' . (int) $def['maxlen'] . '"' : '') . (!empty($def['decimal']) ? ' inputmode="decimal" autocomplete="off"' : '') . '>';
            return isset($def['prefix']) ? '<div class="in-prefix"><span>' . e($def['prefix']) . '</span>' . $in . '</div>' : $in;
    }
}
// Si un campo va en el formulario: «noform» nunca; «new_only» sólo al agregar; «edit_only» sólo al editar.
function field_in_form($fd, $isNew) {
    return empty($fd['noform']) && !(!empty($fd['new_only']) && !$isNew) && !(!empty($fd['edit_only']) && $isNew);
}
// Campos de una sección de formulario (grilla de 6 columnas: 'w' => 2 tercio, 3 mitad, 4 dos tercios, 6 completo).
function form_fields_html(array $fields, array $keys, array $rec, $is_new = true) {
    $h = '';
    foreach ($keys as $k) {
        $fd = $fields[$k]; $req = !empty($fd['req']) || (!empty($fd['req_new']) && $is_new);
        $w = $fd['w'] ?? ($fd['type'] === 'textarea' || !empty($fd['full']) || in_array($fd['type'], ['file', 'image', 'hermanos_multi', 'eleccion_resultados'], true) ? 6 : 3);
        $help = !empty($fd['help']) ? '<small class="help">' . e($fd['help']) . '</small>' : '';
        if ($fd['type'] === 'checkbox') {
            $h .= '<div class="fld chk-fld w' . $w . '"><label class="chk-line">' . field_input($k, $fd + ['_id' => $rec['id'] ?? null], $rec[$k] ?? '') . '<span>' . e($fd['label']) . '</span></label>' . $help . '</div>';
            continue;
        }
        if (!empty($fd['nolabel'])) { $h .= '<div class="fld w' . $w . '">' . field_input($k, $fd + ['_id' => $rec['id'] ?? null], $rec[$k] ?? '') . $help . '</div>'; continue; }
        $in = preg_replace('/<(input|textarea|select)(?![^>]*type="(hidden|color)")/', '<$1 id="f-' . e($k) . '"', field_input($k, $fd + ['_id' => $rec['id'] ?? null], $rec[$k] ?? ''), 1);
        $h .= '<div class="fld w' . $w . '"><label class="lbl" for="f-' . e($k) . '">' . e($fd['label']) . ($req ? '<i class="req">*</i>' : '') . '</label>' . $in . $help . ($fd['after'] ?? '') . '</div>';
    }
    return $h;
}
// Sección con título (y opcionalmente ícono e id para el índice lateral)
function form_section($title, $body, $icon = '', $id = '', $grid = true) {
    return '<section class="card panel form-sec"' . ($id ? ' id="' . e($id) . '"' : '') . '><div class="panel-head"><h3>' . ($icon ? icon($icon) : '') . e($title) . '</h3></div>'
        . '<div class="sec-body' . ($grid ? ' form-grid' : '') . '">' . $body . '</div></section>';
}
function slugify($s) { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']))), '-'); }
function direccion_txt($r) {
    $p = array_filter([trim(($r['calle'] ?? '') . (!empty($r['piso']) ? ' andar ' . $r['piso'] : '') . (!empty($r['depto']) ? ' ap. ' . $r['depto'] : '')), $r['localidad'] ?? '', $r['provincia'] ?? '']);
    return implode(', ', array_unique($p));
}

function select_html($name, $opts, $v, $req = '', $blank = true) {
    $h = '<select name="' . e($name) . '" ' . $req . '>' . ($blank ? '<option value="">Selecionar…</option>' : '');
    foreach ($opts as $k => $l) $h .= '<option value="' . e($k) . '"' . ((string) $k === (string) $v ? ' selected' : '') . '>' . e($l) . '</option>';
    return $h . '</select>';
}

// Selector de varios Hermanos: atajos por grupo, buscador y lista con casillas (app.js la convierte en desplegable).
// $restrict: sólo estos ids de Hermano (ej. los que tienen usuario, para la mensajería).
function hermanos_multi_html($name, array $sel, $req = '', $only = null, $min = 0, $empty = 'Nenhum Irmão selecionado.', ?array $restrict = null) {
    $sel = array_flip(array_map('intval', $sel));
    if ($restrict !== null) $restrict = array_flip(array_map('intval', $restrict));
    $hon = array_flip(array_map('intval', array_column(rows("SELECT hermano_id FROM miembros_especiales WHERE categoria = 'Honorário'"), 'hermano_id')));
    $grp = ['m' => 'Mestres', 'c' => 'Companheiros', 'a' => 'Aprendizes', 'h' => 'Membro Honorário', 'i' => 'Inativos'];
    $tot = array_fill_keys(array_keys($grp), 0); $on = $tot; $opts = '';
    foreach (rows('SELECT id, apellido, nombres, grado, estado, matricula FROM hermanos ORDER BY apellido, nombres') as $h) {
        $id = (int) $h['id']; $g = [];
        if ($restrict !== null && !isset($restrict[$id])) continue;
        if ($h['estado'] === 'activo') $g[] = [3 => 'm', 2 => 'c', 1 => 'a'][(int) $h['grado']] ?? null; else $g[] = 'i';
        if (isset($hon[$id])) $g[] = 'h';
        $g = array_filter($g);
        if ($only !== null && !array_intersect($g, $only)) continue;
        foreach ($g as $x) { $tot[$x]++; if (isset($sel[$id])) $on[$x]++; }
        $nom = nombre_h($h);
        $opts .= '<label class="ms-opt" data-g="' . implode(' ', $g) . '" data-q="' . e($nom . ' ' . $h['matricula']) . '">'
            . '<input type="checkbox" name="' . e($name) . '[]" value="' . $id . '"' . (isset($sel[$id]) ? ' checked' : '') . '><span>' . e($nom) . '</span>'
            . '<small>' . e($h['estado'] === 'activo' ? grado($h['grado']) : (estados_hermano()[$h['estado']] ?? $h['estado'])) . '</small></label>';
    }
    $btns = '';
    if ($only !== null) $grp = array_intersect_key($grp, array_flip($only));
    foreach ($grp as $k => $l) $btns .= '<button type="button" class="btn ghost sm" data-ms-g="' . $k . '"' . ($tot[$k] ? '' : ' disabled') . '><span>' . e($l) . ' (<b>' . $on[$k] . '</b>/' . $tot[$k] . ')</span></button>';
    $n = count($sel);
    return '<div class="ms" data-ms data-empty="' . e($empty) . '"' . ($min ? ' data-min="' . $min . '"' : '') . '><div class="ms-groups">' . $btns . '<button type="button" class="btn ghost sm" data-ms-clear' . ($n ? '' : ' disabled') . '>Limpar</button></div>'
        . '<div class="ms-box"><input type="text" class="ms-q" placeholder="Buscar e selecionar Irmãos…" autocomplete="off" role="combobox" aria-expanded="false">'
        . icon('sort', 'ms-chev') . '<div class="ms-pop" hidden>' . $opts . '<div class="ms-none muted small" hidden>Nenhum Irmão corresponde.</div></div></div>'
        . '<small class="help ms-count">' . ($n ? $n . ($n === 1 ? ' Irmão selecionado' : ' Irmãos selecionados') . '.' : e($empty)) . '</small>'
        . '<div class="ms-chips"></div>'
        . '<input type="text" class="vh ms-req" tabindex="-1" aria-hidden="true" value="' . ($n && $n >= $min ? $n : '') . '" ' . $req . '></div>';
}

/* ---------- Controlador CRUD ---------- */
// Filtros declarados en $def['filters']: [campo, tipo, etiqueta]. Tipos: bool (Sí/No), has (con/sin valor), range (desde/hasta).
function crud_filter_state($def) {
    $st = [];
    foreach ($def['filters'] ?? [] as $fl) {
        [$k, $type] = $fl;
        if ($type === 'range') {
            $d = get("f_{$k}_desde"); $h = get("f_{$k}_hasta");
            // Rango por defecto (ej. '-6 months'): se aplica si no se eligió otro; «f_all» lo quita.
            if ($d === '' && $h === '' && !empty($fl[3]) && !get('f_all')) $d = date('Y-m-d', strtotime($fl[3]));
            if ($d !== '' || $h !== '') $st[$k] = [$d, $h];
        }
        elseif ($type === 'eq') { $v = get("f_$k"); if ($v !== '' && isset($fl[3][$v])) $st[$k] = $v; }
        else { $v = get("f_$k"); if ($v === '1' || $v === '0') $st[$k] = $v; }
    }
    return $st;
}
function crud_list_per() {
    $ok = [10, 15, 25, 50, 100];
    if (isset($_GET['per'])) {
        $p = (int) $_GET['per'];
        if (in_array($p, $ok, true)) { setcookie('per', (string) $p, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax']); return [$p, false]; }
        setcookie('per', '', ['expires' => 1, 'path' => '/']); return [15, true];
    }
    $c = (int) ($_COOKIE['per'] ?? 0);
    return in_array($c, $ok, true) ? [$c, false] : [15, true];
}

// WHERE, parámetros y orden de un listado CRUD según la búsqueda (?q=), los filtros (?f_…) y el orden (?sort=&dir=).
// Lo usan la pantalla, la exportación CSV y la exportación PDF, para que todas muestren lo mismo.
function crud_list_query($def, array $where, array $params) {
    // Búsqueda
    $qtxt = get('q');
    if ($qtxt !== '') {
        $or = [];
        foreach ($def['fields'] as $k => $fd) {
            if (empty($fd['virtual']) && in_array($fd['type'], ['text', 'textarea', 'email'], true)) { $or[] = "$k LIKE ?"; $params[] = "%$qtxt%"; }
            if ($fd['type'] === 'hermano') { $or[] = "$k IN (SELECT id FROM hermanos WHERE apellido LIKE ? OR nombres LIKE ? OR matricula LIKE ?)"; array_push($params, "%$qtxt%", "%$qtxt%", "%$qtxt%"); }
        }
        if ($or) $where[] = '(' . implode(' OR ', $or) . ')';
    }
    // Filtros
    $fst = crud_filter_state($def);
    foreach ($def['filters'] ?? [] as [$k, $type]) {
        if (!isset($fst[$k])) continue;
        if ($type === 'eq') { $where[] = "$k = ?"; $params[] = $fst[$k]; }
        elseif ($type === 'bool') $where[] = $fst[$k] === '1' ? "$k = 1" : "($k = 0 OR $k IS NULL)";
        elseif ($type === 'has') $where[] = $fst[$k] === '1' ? "($k IS NOT NULL AND $k <> '')" : "($k IS NULL OR $k = '')";
        elseif ($type === 'range') {
            if ($fst[$k][0] !== '') { $where[] = "$k >= ?"; $params[] = $fst[$k][0]; }
            if ($fst[$k][1] !== '') { $where[] = "$k <= ?"; $params[] = $fst[$k][1] . (strlen($fst[$k][1]) === 10 ? 'T99' : ''); }
        }
    }
    // ?f_hermano=ID: sólo los registros de un Hermano (desde la vista «Por Hermano»)
    $extraChips = [];
    if (($fh = (int) get('f_hermano')) && isset($def['fields']['hermano_id'])) {
        $where[] = 'hermano_id = ?'; $params[] = $fh;
        $extraChips[] = ['Irmão: ' . hermano_nombre($fh), ['f_hermano' => null, 'p' => null]];
    }
    $sqlw = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    // Orden: ?sort=campo&dir=asc|desc (sólo columnas listadas)
    $order = $def['order'] ?? 'id DESC';
    $sort = get('sort'); $dir = get('dir') === 'asc' ? 'ASC' : 'DESC';
    if ($sort !== '' && !empty($def['fields'][$sort]['list']) && empty($def['fields'][$sort]['nosort']) && empty($def['fields'][$sort]['virtual'])) $order = "$sort $dir, id DESC";
    else { $sort = ''; if (preg_match('/^(\w+)\s*(ASC|DESC)?/i', $order, $m)) { $sort = $m[1]; $dir = strtoupper($m[2] ?? 'ASC'); } }
    return [$sqlw, $params, $order, $sort, $dir, $fst, $extraChips];
}
// Condiciones base de un recurso: valores fijos y grado mínimo visible.
function crud_base_where($def) {
    $where = []; $params = [];
    foreach ($def['fixed'] ?? [] as $k => $v) { $where[] = "$k = ?"; $params[] = $v; }
    if (!empty($def['grado_filter']) && !is_admin()) { $where[] = $def['grado_filter'] . ' <= ?'; $params[] = user_grado(); }
    // Alcance propio del recurso (por ejemplo, el Tesoro con «Ver propio»: sólo los movimientos del Hermano).
    if (!empty($def['scope'])) { [$w2, $p2] = ($def['scope'])(); array_push($where, ...$w2); array_push($params, ...$p2); }
    return [$where, $params];
}
// Permiso para una acción del recurso: 'ver', 'crear', 'editar' o 'borrar'. Por defecto, ver o editar del módulo; 'puede' lo reemplaza.
function crud_puede($def, $path, $acc) {
    if (!empty($def['puede'])) return (bool) ($def['puede'])($acc);
    return can($def['perm'] ?? $path, $acc === 'ver' ? 'ver' : 'editar');
}

function crud_dispatch($path, $def, $action, $id) {
    $perm = $def['perm'] ?? $path;
    $need = ['list' => 'ver', 'new' => 'crear', 'import' => 'crear', 'edit' => 'editar', 'delete' => 'borrar'][$action] ?? 'editar';
    if (!crud_puede($def, $path, $need)) require_perm('__sin_permiso__');
    // Las pestañas con permiso propio (por ejemplo, «Por cuenta» del Tesoro) tampoco se abren por URL sin ese permiso.
    if ($action === 'list' && ($vw = get('vista')) !== '') foreach ($def['tabs'] ?? [] as $tab) if ($tab[1] === $vw && isset($tab[2]) && !can($tab[2])) require_perm($tab[2]);
    $t = $def['table'];
    $fixed = $def['fixed'] ?? [];
    [$where, $params] = crud_base_where($def);

    if ($action === 'delete' && !empty($def['locked']) && ($lr = row("SELECT * FROM $t WHERE id = ?", [$id])) && ($def['locked'])($lr)) {
        flash('Este registro é usado pelo sistema e não pode ser excluído.', 'err'); redirect($path);
    }
    if ($action === 'delete') {
        if (!is_post()) redirect($path);
        csrf_check();
        $r = row("SELECT * FROM $t WHERE id = ?" . ($where ? ' AND ' . implode(' AND ', $where) : ''), [$id, ...$params]);
        if ($r) { delete_row($t, $id); if (!empty($def['after_delete'])) ($def['after_delete'])($r); audit('borrar', $t, $id, json_encode($r, JSON_UNESCAPED_UNICODE), $r); crud_notify($path, $def, 'borrar', $r); flash('Registro excluído.'); }
        redirect(post('_back') ?: $path);
    }

    if ($action === 'import') { crud_import($path, $def); return; }
    if ($action === 'list' && ($vw = get('vista')) !== '' && isset($def['views'][$vw])) { ($def['views'][$vw])($path, $def); return; }
    // Vista principal a medida (ej. un Hermano por fila); ?vista=registros o ?f_hermano= muestran los registros sueltos.
    if ($action === 'list' && !empty($def['list_page']) && get('vista') !== 'registros' && !get('f_hermano')) { ($def['list_page'])($path, $def); return; }
    // Registros fijos del sistema: no se editan ni se borran.
    if (in_array($action, ['edit', 'delete'], true) && !empty($def['locked'])) {
        $lr = row("SELECT * FROM $t WHERE id = ?", [$id]);
        if ($lr && ($def['locked'])($lr)) { flash('Este registro é usado pelo sistema e não pode ser modificado.', 'err'); redirect($path); }
    }

    if ($action === 'new' || $action === 'edit') {
        $rec = [];
        if ($action === 'edit') {
            $rec = row("SELECT * FROM $t WHERE id = ?" . ($where ? ' AND ' . implode(' AND ', $where) : ''), [$id, ...$params]);
            if (!$rec) { flash('Registro não encontrado.', 'err'); redirect($path); }
            foreach ($def['fields'] as $k => $fd) if (!empty($fd['load'])) $rec[$k] = ($fd['load'])($id);
        } else {
            foreach ($def['fields'] as $k => $fd) $rec[$k] = !empty($fd['virtual']) ? ($fd['new'] ?? []) : ($_GET[$k] ?? ($fd['default'] ?? ''));
        }
        $errors = [];
        if (is_post()) {
            csrf_check();
            $data = []; $virt = [];
            try {
                foreach ($def['fields'] as $k => $fd) {
                    if (!field_in_form($fd, $action === 'new')) continue;
                    if (!empty($fd['parse'])) { $virt[$k] = ($fd['parse'])($k, $fd, $errors); continue; }
                    if ($fd['type'] === 'hermanos_multi') {
                        $ok = array_flip(array_map('intval', array_column(rows('SELECT id FROM hermanos'), 'id')));
                        $v = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST[$k] ?? [])), fn($x) => isset($ok[$x]))));
                        if (!empty($fd['req']) && !$v) $errors[] = "Escolha pelo menos um Irmão em «{$fd['label']}».";
                        elseif (!empty($fd['min']) && count($v) < $fd['min']) $errors[] = "«{$fd['label']}»: precisam ser pelo menos {$fd['min']}.";
                        $virt[$k] = $v;
                        continue;
                    }
                    if (in_array($fd['type'], ['image', 'file'], true)) {
                        $sub = $fd['privado'] ?? 'archivos';
                        $pf = privado_guardar($k, $sub, file_accept($fd) ?? ARCHIVO_EXT_GENERAL, $fd['max_mb'] ?? 10, null, $fd['seccion'] ?? null);
                        $up = $pf ? 'p:' . $pf[0] : null; if ($pf) $privNuevos[] = [$sub, $pf[0], $k, $pf[1]];
                        if ($up) $data[$k] = $up; elseif (post('_quitar_' . $k)) $data[$k] = null;
                        elseif ($action === 'new') $data[$k] = null;
                        if (!empty($fd['req_new']) && $action === 'new' && !$up) $errors[] = "Escolha um arquivo em «{$fd['label']}».";
                        continue;
                    }
                    $v = post($k);
                    if (in_array($fd['type'], ['hermano', 'cargo', 'number'], true) || ($fd['type'] === 'money')) $v = $v === '' ? null : $v;
                    if ($fd['type'] === 'checkbox') $v = $v ? 1 : 0;
                    if ($fd['type'] === 'color' && $v !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) $errors[] = "«{$fd['label']}» deve ter o formato #RRGGBB.";
                    if (!empty($fd['max']) && is_string($v) && mb_strlen($v) > $fd['max']) $errors[] = "«{$fd['label']}» excede {$fd['max']} caracteres.";
                    if (!empty($fd['req']) && ($v === null || $v === '')) $errors[] = "Preencha «{$fd['label']}».";
                    $data[$k] = $v;
                }
                if (isset($data['inicio'], $data['fin']) && $data['inicio'] && $data['fin'] && $data['fin'] < $data['inicio']) $errors[] = 'A data de término não pode ser anterior à de início.';
            } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); }
            if (!$errors) {
                if (!empty($def['prepare'])) $data = ($def['prepare'])($data, $virt, $action === 'new');
                $data = $fixed + $data;
                if ($action === 'new') { $id = insert($t, $data); audit('crear', $t, $id, json_encode($data, JSON_UNESCAPED_UNICODE)); }
                if ($action === 'new' && !empty($def['expand'])) foreach (($def['expand'])($data, $virt) as $extra) {
                    $nid = insert($t, $fixed + $extra); audit('crear', $t, $nid, json_encode($extra, JSON_UNESCAPED_UNICODE));
                }
                if ($action !== 'new') { $antesRec = audit_cambios(row("SELECT * FROM $t WHERE id = ?", [$id]) ?: [], $data); update($t, $data, $id); audit('editar', $t, $id, json_encode($data, JSON_UNESCAPED_UNICODE), $antesRec); }
                draft_clear(draft_key());
                if ($action !== 'new') reserva_liberar($path, (int) $id);
                if (!empty($def['after_save'])) ($def['after_save'])($fixed + array_merge($rec, $data, $virt), $id, $action === 'new');
                crud_notify($path, $def, $action === 'new' ? 'crear' : 'editar', $fixed + array_merge($rec, $data), $id);
                envios_flash();
                $nom = def_singular($def); $nom = mb_strtoupper(mb_substr($nom, 0, 1)) . mb_substr($nom, 1);
                if ($action === 'new' && post('_otro')) { flash("$nom adicionad" . (!empty($def['fem']) ? 'a' : 'o') . '. Você pode cadastrar outr' . (!empty($def['fem']) ? 'a' : 'o') . '.'); redirect("$path/nuevo"); }
                flash($action === 'new' ? "$nom adicionad" . (!empty($def['fem']) ? 'a' : 'o') . ' com sucesso.' : 'Alterações salvas.');
                // Si el registro tiene su propia página (p. ej. el álbum, para subirle fotos), se va directo ahí.
                redirect($action === 'new' && !empty($def['row_link']) ? str_replace('{id}', (string) $id, $def['row_link']) : ($def['back'] ?? $path));
            }
            // El formulario vuelve con errores: los archivos recién subidos pasan a adjuntos temporales, así no hay que volver a elegirlos.
            foreach ($privNuevos ?? [] as [$sub, $nom, $campo, $orig]) {
                $tok = function_exists('adjunto_temp_desde_privado') ? adjunto_temp_desde_privado($sub, $nom, $orig) : null;
                if ($tok) $GLOBALS['ADJ_TMP'][$campo] = [$tok, $orig]; else privado_borrar($sub, $nom);
                unset($data[$campo]);
            }
            $rec = array_merge($rec, $data, $virt);
        }
        $sing = def_singular($def);
        render('crud_form', ['title' => $action === 'new' ? ($def['title_new'] ?? 'Adicionar ' . $sing) : ($def['title_edit'] ?? 'Editar ' . $sing), 'def' => $def, 'rec' => $rec, 'errors' => $errors, 'path' => $path,
            'back' => $def['back'] ?? $path, 'is_new' => $action === 'new', 'reserva' => $action === 'edit' ? reserva_info($path, (int) $id) : null,
            'crumb_trail' => !empty($def['parent']) ? [$def['parent'], [$path, $def['title']]] : [[$def['back'] ?? $path, $def['back_title'] ?? $def['title']]]]);
        return;
    }

    [$sqlw, $params, $order, $sort, $dir, $fst, $extraChips] = crud_list_query($def, $where, $params);
    $total = (int) val("SELECT COUNT(*) FROM $t $sqlw", $params);

    if (get('export') === 'csv') {
        $data = rows("SELECT * FROM $t $sqlw ORDER BY $order", $params);
        audit('exportar', $t);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . str_replace('/', '-', $path) . '-' . today() . '.csv"');
        $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
        $cols = isset($def['columns']) ? array_intersect_key(array_replace(array_flip($def['columns']), $def['fields']), array_flip($def['columns'])) + $def['fields'] : $def['fields'];
        $cols = array_filter($cols, fn($fd) => !in_array($fd['type'], ['image', 'file'], true) && (empty($fd['virtual']) || isset($fd['list_fn'])));
        fputcsv($out, array_map(fn($fd) => $fd['label'], $cols), ';', '"', '');
        foreach ($data as $r) fputcsv($out, array_map(fn($k) => trim(html_entity_decode(strip_tags(field_display($cols[$k], $r[$k] ?? '', !empty($cols[$k]['virtual']) ? $r : [])))), array_keys($cols)), ';', '"', '');
        exit;
    }

    // El PDF ahora es un archivo real: /export/{recurso}/pdf con los mismos filtros.
    if (get('export') === 'pdf') { $q = $_GET; unset($q['export'], $q['p']); redirect("export/$path/pdf" . ($q ? '?' . http_build_query($q) : '')); }
    [$per, $perAuto] = crud_list_per();
    $pages = max(1, (int) ceil($total / $per));
    $page = min($pages, max(1, (int) get('p', 1)));
    $data = rows("SELECT * FROM $t $sqlw ORDER BY $order LIMIT $per OFFSET " . (($page - 1) * $per), $params);
    render('crud_list', ['title' => $def['list_title'] ?? $def['title'], 'def' => $def, 'rows' => $data, 'path' => $path, 'total' => $total, 'page' => $page, 'per' => $per, 'pages' => $pages,
        'per_auto' => $perAuto, 'sort' => $sort, 'dir' => $dir, 'fstate' => $fst, 'print' => false, 'extra_chips' => $extraChips,
        'can_edit' => crud_puede($def, $path, 'editar'), 'can_add' => crud_puede($def, $path, 'crear'), 'can_del' => crud_puede($def, $path, 'borrar'),
        'reservas_url' => crud_puede($def, $path, 'editar') ? url("ui/colecciones/$path/reservas") : '',
        'header' => isset($def['header']) ? ($def['header'])() : '', 'crumb_trail' => !empty($def['parent']) ? [$def['parent']] : []]);
}

// Avisos configurados en Sistema → Configuración → Notificaciones
function crud_notify($path, $def, $accion, $data, $id = null) {
    $perm = $def['perm'] ?? $path;
    $cfg = row('SELECT * FROM notif_config WHERE modulo = ?', [$path]);
    if (!$cfg || empty($cfg['al_' . $accion])) return;
    $mods = all_modules(); $sec = $mods[$path] ?? ($mods[$perm] ?? $def['title']);
    $acc = ['crear' => 'Registro adicionado', 'editar' => 'Registro modificado', 'borrar' => 'Registro excluído'][$accion];
    $quien = user() ? (user()['apellido'] ? nombre_h(user()) : user()['email']) : 'Sistema';
    $txt = audit_resumen($data);
    $enlace = $accion === 'borrar' ? $path : ($id ? "$path/$id/editar" : $path);
    $dest = notif_destinatarios($cfg, ($def['table'] ?? '') === 'hermanos' ? ($id ?: ($data['id'] ?? null)) : ($data['hermano_id'] ?? null));
    foreach ($dest['usuarios'] as $uid => $esAfectado)
        notify($uid, "$sec: " . mb_strtolower($acc), trim("$quien. $txt"), $sec, $acc, $esAfectado && $id && !empty($def['enlace_afectado']) ? str_replace('{id}', (string) $id, $def['enlace_afectado']) : $enlace, notif_canales($path));
    // Correos extra (personas sin usuario, como la casilla de Secretaría): sólo por correo, con la plantilla «aviso».
    foreach ($dest['correos'] as $to) notif_correo_extra($to, "$sec: " . mb_strtolower($acc), trim("$quien. $txt"), $enlace, ['seccion' => $sec, 'accion' => $acc]);
}

// La importación (plantilla, vista previa y confirmación) está en src/exportar.php.
