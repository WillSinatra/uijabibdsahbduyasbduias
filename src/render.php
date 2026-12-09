<?php
function render($view, array $vars = []) {
    extract($vars);
    ob_start();
    include __DIR__ . '/../views/' . $view . '.php';
    $content = ob_get_clean();
    $title = $vars['title'] ?? '';
    $bare = in_array($view, ['login'], true);
    include __DIR__ . '/../views/layout.php';
}
// Página armada desde HTML generado en el controlador
function page($title, $html, $actions = '') { render('page', ['title' => $title, 'html' => $html, 'actions' => $actions]); }

// Íconos SVG de trazo (estilo lineal). Uso: icon('home')
function icon($name, $cls = '') {
    static $p = [
        'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>',
        // Águila bicéfala (dibujo propio): dos cabezas hacia afuera, alas abiertas y una corona sobre ambas que se muestra con la clase «coronada».
        'aguila' => '<g class="agb-corona"><path d="M9.2 4.3h5.6M9.6 4.3c-.1-1.7.7-2.7 2.4-2.9 1.7.2 2.5 1.2 2.4 2.9M12 1.4v2.9M12 1.4V.3m-.7.5h1.4"/></g><path d="M10 11.3C7.4 10.4 5 8.6 4.4 2.9L3.8 5.3 2.3 4.6l.8 2.9-1.7.3 1.8 2.3-1.3 1 2.8 1.5-.6 1.5 3.2-.1.3 1.5 2.6-2.1"/><path d="M11 10.3C10.3 9.4 9.8 8.4 9.6 7.4"/><path d="M8.1 5.6 6.1 5.2l.6 1.6 1.4-.2"/><circle cx="9.3" cy="6.1" r="1.3"/><g transform="matrix(-1 0 0 1 24 0)"><path d="M10 11.3C7.4 10.4 5 8.6 4.4 2.9L3.8 5.3 2.3 4.6l.8 2.9-1.7.3 1.8 2.3-1.3 1 2.8 1.5-.6 1.5 3.2-.1.3 1.5 2.6-2.1"/><path d="M11 10.3C10.3 9.4 9.8 8.4 9.6 7.4"/><path d="M8.1 5.6 6.1 5.2l.6 1.6 1.4-.2"/><circle cx="9.3" cy="6.1" r="1.3"/></g><path d="M12 9.9c-1.3 0-2 1.8-2 3.8 0 1.9.7 3.2 2 3.9 1.3-.7 2-2 2-3.9 0-2-.7-3.8-2-3.8z"/><path d="m11 17.4-.8 3 1.8-.8 1.8.8-.8-3"/><path d="m10.6 16.4-1.8 1.7m5.6-1.7 1.8 1.7"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
        'chat-plus' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M12 7v6M9 10h6"/>',
        'enter' => '<path d="M20 4v7a4 4 0 0 1-4 4H4"/><path d="m9 10-5 5 5 5"/>',
        'minus' => '<path d="M5 12h14"/>',
        'logia' => '<path d="M3 21h18"/><path d="M4 21V10l8-6 8 6v11"/><path d="M9 21v-6h6v6"/><path d="M8 11h.01M16 11h.01"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="M16 4.5a4 4 0 0 1 0 7"/><path d="M22 21a7 7 0 0 0-4.5-6.5"/>',
        'calendar' => '<rect x="3" y="4.5" width="18" height="17" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/><path d="M7.5 13.5h.01M12 13.5h.01M16.5 13.5h.01M7.5 17.5h.01M12 17.5h.01"/>',
        'book' => '<path d="M2 4.5h6a4 4 0 0 1 4 4V21a3 3 0 0 0-3-3H2z"/><path d="M22 4.5h-6a4 4 0 0 0-4 4V21a3 3 0 0 1 3-3h7z"/>',
        'wallet' => '<path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5"/><path d="M17 14h.01"/>',
        'heart' => '<path d="M19.5 13.6 12 21l-7.5-7.4A5 5 0 0 1 12 6.5a5 5 0 0 1 7.5 7.1z"/>',
        'folder' => '<path d="M3 6.5A1.5 1.5 0 0 1 4.5 5H9l2 2.5h8.5A1.5 1.5 0 0 1 21 9v9.5a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18.5z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'receipt' => '<path d="M5 2.5v19l2.5-1.5 2.5 1.5 2-1.5 2 1.5 2.5-1.5 2.5 1.5v-19l-2.5 1.5L14 2.5l-2 1.5-2-1.5L7.5 4z"/><path d="M9 8.5h6M9 12.5h6M9 16.5h4"/>',
        'user' => '<circle cx="12" cy="8" r="4.5"/><path d="M3.5 21a8.5 8.5 0 0 1 17 0"/>',
        'mail' => '<rect x="2.5" y="4.5" width="19" height="15" rx="2"/><path d="m3 6.5 9 6.5 9-6.5"/>',
        'key' => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 9.8-9.8M17 6l3 3M14.5 8.5l2 2"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/>',
        'chat' => '<path d="M14 9a2 2 0 0 1-2 2H6l-4 4V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2z"/><path d="M18 9h2a2 2 0 0 1 2 2v11l-4-4h-6a2 2 0 0 1-2-2v-1"/>',
        'help' => '<circle cx="12" cy="12" r="9.5"/><circle cx="12" cy="12" r="4"/><path d="m4.9 4.9 4.3 4.3M14.8 14.8l4.3 4.3M14.8 9.2l4.3-4.3M4.9 19.1l4.3-4.3"/>',
        'sidebar' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="m16 15-3-3 3-3"/>',
        'chevron' => '<path d="m9 18 6-6-6-6"/>',
        'arrow' => '<path d="M7 17 17 7M8 7h9v9"/>',
        'cake' => '<path d="M20 21v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8"/><path d="M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1"/><path d="M2 21h20M7 8v3M12 8v3M17 8v3M7 4h.01M12 4h.01M17 4h.01"/>',
        'message' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22z"/>',
        'user-x' => '<circle cx="9" cy="8" r="4.5"/><path d="M2 21a7 7 0 0 1 13.5-2.6"/><path d="m17 15 5 5M22 15l-5 5"/>',
        'pin' => '<path d="M20 10c0 5-5.5 10.2-7.4 11.8a1 1 0 0 1-1.2 0C9.5 20.2 4 15 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'dots' => '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
        'dots-v' => '<circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.4 3.6a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'upload' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M12 18v-6M9 15l3-3 3 3"/>',
        'filter' => '<path d="M3 6h18M7 12h10M10 18h4"/>',
        'sheet' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h2M14 13h2M8 17h2M14 17h2"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>',
        'search' => '<circle cx="11" cy="11" r="7.5"/><path d="m21 21-4.3-4.3"/>',
        'info' => '<circle cx="12" cy="12" r="9.5"/><path d="M12 16v-4M12 8h.01"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'copy' => '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2"/>',
        'file-x' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9.5 12.5l5 5M14.5 12.5l-5 5"/>',
        'trash' => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/>',
        'rows' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18"/>',
        'chevron-l' => '<path d="m15 18-6-6 6-6"/>',
        'arrow-up' => '<path d="M12 19V5M5 12l7-7 7 7"/>',
        'download' => '<path d="M12 4v11M7 10.5l5 5 5-5"/><path d="M4 18v1.5A1.5 1.5 0 0 0 5.5 21h13a1.5 1.5 0 0 0 1.5-1.5V18"/>',
        'play' => '<path d="M8 5.5v13l11-6.5z"/>',
        'arrow-right' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'arrow-down' => '<path d="M12 5v14M19 12l-7 7-7-7"/>',
        'image' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        'sort' =>'<path d="m7 15 5 5 5-5M7 9l5-5 5 5"/>',
        'refresh' =>'<path d="M21 12a9 9 0 0 0-15-6.7L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 15 6.7l3-2.7"/><path d="M16 16h5v5"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M9.9 4.2A10 10 0 0 1 12 4c6.5 0 10 8 10 8a17 17 0 0 1-2.2 3.2M6.6 6.6A17 17 0 0 0 2 12s3.5 8 10 8a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2M2 2l20 20"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.7 9a1 1 0 0 1-.6 0C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.2-2.7a1.2 1.2 0 0 1 1.6 0C14.5 3.8 17 5 19 5a1 1 0 0 1 1 1z"/>',
        'tag' => '<path d="M12.6 2.6A2 2 0 0 0 11.2 2H4a2 2 0 0 0-2 2v7.2a2 2 0 0 0 .6 1.4l8.7 8.7a2.4 2.4 0 0 0 3.4 0l6.6-6.6a2.4 2.4 0 0 0 0-3.4z"/><circle cx="7.5" cy="7.5" r="1"/>',
        'camera' => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3.5"/>',
        'send' => '<path d="M14.5 21.7a.5.5 0 0 0 .9 0L22 2.6a.5.5 0 0 0-.6-.6L2.3 8.6a.5.5 0 0 0 0 .9l8 3.2a2 2 0 0 1 1.1 1.1z"/><path d="m21.9 2.1-10.9 11"/>',
        'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1"/>',
        'lock' => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'phone' => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
        'clipboard' => '<rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2M9 12h6M9 16h6"/>',
        'paperclip' => '<path d="m21.4 11-9.2 9.2a6 6 0 0 1-8.5-8.5l8.6-8.6a4 4 0 0 1 5.7 5.7l-8.6 8.6a2 2 0 0 1-2.8-2.8l8.5-8.5"/>',
        'award' => '<circle cx="12" cy="8" r="6"/><path d="M15.5 12.9 17 22l-5-3-5 3 1.5-9.1"/>',
        'gavel' => '<path d="m14.5 12.5-8 8a2.1 2.1 0 0 1-3-3l8-8M16 16l6-6M8 8l6-6M9 7l8 8M21 11l-8-8"/>',
        'user-check' => '<circle cx="9" cy="8" r="4.5"/><path d="M2 21a7 7 0 0 1 12.5-4.3M16 19l2 2 4-4"/>',
        'user-plus' => '<circle cx="9" cy="8" r="4.5"/><path d="M2 21a7 7 0 0 1 13-3.6M19 14v6M16 17h6"/>',
        'calendar-check' => '<rect x="3" y="4.5" width="18" height="17" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M9 15.5l2 2 4-4"/>',
        'folder-open' => '<path d="m6 14 1.5-2.9A2 2 0 0 1 9.2 10H20a2 2 0 0 1 1.9 2.5l-1.6 6A2 2 0 0 1 18.4 20H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3.9a2 2 0 0 1 1.7.9l.8 1.2a2 2 0 0 0 1.7.9H18a2 2 0 0 1 2 2v2"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9.5"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
        'circle' => '<circle cx="12" cy="12" r="8.5"/>',
        'star' => '<path d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5-4.8-4.6 6.6-.9z"/>',
        'save' => '<path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7M7 3v4a1 1 0 0 0 1 1h7"/>',
        'external' => '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'reply' => '<path d="M9 17 4 12l5-5"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/>',
        'power' => '<path d="M12 2v10M18.4 6.6a9 9 0 1 1-12.8 0"/>',
        'x' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon' => '<path d="M20.5 14.5A8.5 8.5 0 1 1 9.5 3.5a7 7 0 0 0 11 11z"/>',
        'monitor' => '<rect x="2.5" y="3.5" width="19" height="13" rx="2"/><path d="M8 21h8M12 16.5V21"/>',
        'book-open' => '<path d="M12 7v14M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
    ];
    return '<svg class="ico ' . e($cls) . '" viewBox="0 0 24 24" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

// Tarjeta de indicador. Con $href, toda la tarjeta es un enlace con flecha.
function card($label, $value, $sub = '', $tone = '', $href = '') {
    $tag = $href ? 'a href="' . e(url($href)) . '"' : 'div';
    return '<' . $tag . ' class="card stat ' . e($tone) . '">' . ($href ? icon('arrow', 'go') : '')
        . '<div class="stat-label">' . e($label) . '</div><div class="stat-value">' . $value . '</div>'
        . ($sub !== '' ? '<div class="stat-sub">' . e($sub) . '</div>' : '') . '</' . ($href ? 'a' : 'div') . '>';
}
function btn($label, $href, $cls = '') { return '<a class="btn ' . e($cls) . '" href="' . e(url($href)) . '">' . e($label) . '</a>'; }
function badge($text, $tone = '') { return '<span class="badge ' . e($tone) . '">' . e($text) . '</span>'; }
function table_html(array $head, array $body, $empty = 'Sem registros.') {
    $h = '<div class="table-wrap"><table><thead><tr>';
    foreach ($head as $c) $h .= '<th>' . e($c) . '</th>';
    $h .= '</tr></thead><tbody>';
    if (!$body) $h .= '<tr><td colspan="' . count($head) . '" class="empty">' . e($empty) . '</td></tr>';
    foreach ($body as $r) { $h .= '<tr>'; foreach ($r as $c) $h .= '<td>' . $c . '</td>'; $h .= '</tr>'; }
    return $h . '</tbody></table></div>';
}
// Query string actual con cambios: null o '' quita el parámetro.
function qsx(array $extra) {
    $q = array_filter(array_merge($_GET, $extra), fn($v) => $v !== null && $v !== '' && is_string($v));
    return $q ? '?' . http_build_query($q) : '?';
}
// Paginación común: [registros por página, página, páginas, offset, es automático]
function paginate($total) {
    [$per, $auto] = crud_list_per();
    $pages = max(1, (int) ceil($total / $per));
    $page = min($pages, max(1, (int) get('p', 1)));
    return [$per, $page, $pages, ($page - 1) * $per, $auto];
}
// Encabezado ordenable para list_panel: [etiqueta, clave de orden o null, clase]
function sort_th($label, $key, $sort, $dir, $cls = '') {
    if (!$key) return '<th class="' . e($cls) . '">' . e($label) . '</th>';
    $on = $sort === $key; $nd = $on && $dir === 'ASC' ? 'desc' : 'asc';
    return '<th class="' . e($cls) . '"><a class="th-sort ' . ($on ? 'on' : '') . '" href="' . e(qsx(['sort' => $key, 'dir' => $nd, 'p' => null])) . '">' . e($label)
        . ($on ? icon($dir === 'ASC' ? 'arrow-up' : 'arrow-down', 'sdir') : icon('sort', 'sdir idle')) . '</a></th>';
}
// Orden pedido por ?sort=&dir=, limitado a las claves permitidas: [clave, ASC|DESC]
function sort_state(array $allowed, $defKey, $defDir = 'DESC') {
    $s = get('sort');
    if (!isset($allowed[$s])) return [$defKey, $defDir];
    return [$s, get('dir') === 'asc' ? 'ASC' : 'DESC'];
}
// Pie de listado: «1–16 de 204 eventos» y paginador «‹ 1 / 13 ›»
function list_foot($shown, $total, $page, $pages, $per, $noun) {
    $from = $total ? ($page - 1) * $per + 1 : 0; $to = $total ? $from + $shown - 1 : 0;
    $h = '<div class="cl-foot"><span class="muted">' . ($total ? "{$from}–{$to} de $total " : '0 de 0 ') . e($noun) . '</span>';
    if ($pages > 1) $h .= '<div class="pager">' . ($page > 1 ? '<a class="icon-btn sm" href="' . e(qsx(['p' => (string) ($page - 1)])) . '" title="Anterior">' . icon('chevron-l') . '</a>' : '<span class="icon-btn sm off">' . icon('chevron-l') . '</span>')
        . '<span class="muted small">' . $page . ' / ' . $pages . '</span>'
        . ($page < $pages ? '<a class="icon-btn sm" href="' . e(qsx(['p' => (string) ($page + 1)])) . '" title="Próxima">' . icon('chevron') . '</a>' : '<span class="icon-btn sm off">' . icon('chevron') . '</span>') . '</div>';
    return $h . '</div>';
}
// Fila de filtros activos: «Filtros: [chip ×] Limpiar»
function filter_chips(array $chips, $clearQs) {
    if (!$chips) return '';
    $h = '<div class="chips-row"><span class="muted">Filtros:</span>';
    foreach ($chips as [$l, $rm]) $h .= '<a class="chip" href="' . e(qsx($rm)) . '" title="Remover filtro">' . e($l) . ' <span aria-hidden="true">×</span></a>';
    return $h . '<a class="clear" href="' . e(qsx($clearQs)) . '">Limpar</a></div>';
}
// Estado vacío con ícono
function empty_state($text, $icon = 'inbox') { return '<div class="empty-state"><span>' . icon($icon) . '</span><strong>' . e($text) . '</strong></div>'; }
// Buscador de listado (se envía solo al dejar de escribir)
function search_box($ph) {
    $h = '<form class="search-box" method="get" data-autosubmit>' . icon('search');
    foreach ($_GET as $k => $v) if (!in_array($k, ['q', 'p'], true) && is_string($v)) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<input type="search" name="q" value="' . e(get('q')) . '" placeholder="' . e($ph) . '" autocomplete="off"' . (get('q') !== '' ? ' autofocus' : '') . '></form>';
}
// Botón ⋮ con menú; $badge = cantidad de filtros activos
function kebab($menuHtml, $badge = 0) {
    return '<details class="dd right"><summary class="icon-btn bordered" title="Mais opções">' . icon('dots-v') . ($badge ? '<b class="pill">' . $badge . '</b>' : '') . '</summary><div class="dd-menu wide">' . $menuHtml . '</div></details>';
}
function row_menu($html) { return $html ? '<details class="dd"><summary class="icon-btn sm" title="Ações">' . icon('dots') . '</summary><div class="dd-menu">' . $html . '</div></details>' : ''; }
// Opción de filtro con varias alternativas dentro del menú ⋮
function dd_filter($label, $param, array $opts, $cur) {
    $items = '';
    foreach (['' => 'Todos'] + $opts as $v => $l) {
        $on = (string) $cur === (string) $v;
        $items .= '<a href="' . e(qsx([$param => (string) $v, 'p' => null])) . '"><span class="chk-box ' . ($on ? 'on' : '') . '">' . ($on ? icon('check') : '') . '</span>' . e($l) . '</a>';
    }
    return '<details class="dd-sub"><summary>' . icon('filter') . '<span>' . e($label) . '<small>' . e($cur !== '' ? ($opts[$cur] ?? $cur) : 'Todos') . '</small></span>' . icon('chevron', 'chev') . '</summary><div class="dd-subm">' . $items . '</div></details>';
}
function dd_range($label, $key, $cur) {
    $hidden = '';
    foreach ($_GET as $gk => $gv) if (!in_array($gk, ["{$key}_desde", "{$key}_hasta", 'p', 'f_all'], true) && is_string($gv)) $hidden .= '<input type="hidden" name="' . e($gk) . '" value="' . e($gv) . '">';
    $sub = $cur ? ($cur[0] ? fdate($cur[0]) : '…') . ' – ' . ($cur[1] ? fdate($cur[1]) : '…') : 'Todas';
    return '<details class="dd-sub"><summary>' . icon('filter') . '<span>' . e($label) . '<small>' . e($sub) . '</small></span>' . icon('chevron', 'chev') . '</summary>'
        . '<form method="get" class="dd-subm range">' . $hidden
        . '<label>De<input type="date" name="' . e($key) . '_desde" value="' . e($cur[0] ?? '') . '"></label><label>Até<input type="date" name="' . e($key) . '_hasta" value="' . e($cur[1] ?? '') . '"></label>'
        . '<div class="range-actions"><a href="' . e(qsx(["{$key}_desde" => null, "{$key}_hasta" => null, 'f_all' => '1', 'p' => null])) . '">Limpar</a><button class="btn">Aplicar</button></div></form></details>';
}
function dd_per($per, $auto) {
    $items = '';
    foreach ([0 => 'Auto (15)', 10 => '10', 25 => '25', 50 => '50', 100 => '100'] as $v => $l) {
        $on = $v ? (!$auto && $per === $v) : $auto;
        $items .= '<a href="' . e(qsx(['per' => $v ? (string) $v : 'auto', 'p' => null])) . '"><span class="chk-box ' . ($on ? 'on' : '') . '">' . ($on ? icon('check') : '') . '</span>' . e($l) . '</a>';
    }
    return '<div class="dd-label">Visualização</div><details class="dd-sub"><summary>' . icon('rows') . '<span>Registros por página</span><em class="muted">' . ($auto ? 'Auto (15)' : $per) . '</em>' . icon('chevron', 'chev') . '</summary><div class="dd-subm">' . $items . '</div></details>';
}
// Exporta filas a CSV (con BOM para Excel) y termina.
function csv_out($name, array $head, array $rows) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '-' . today() . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, $head, ';', '"', '');
    foreach ($rows as $r) fputcsv($o, $r, ';', '"', '');
    exit;
}
// Badge de grado con su color
function grado_badge($g) { return $g ? '<span class="grado g' . (int) $g . '">' . e(grado($g)) . '</span>' : '<span class="muted">—</span>'; }

function pct_bar($p) {
    if ($p === null) return '<span class="muted">s/d</span>';
    $tone = $p >= 75 ? 'green' : ($p >= 50 ? 'gold' : 'red');
    return '<div class="bar"><div class="bar-fill ' . $tone . '" style="width:' . (int) $p . '%"></div><span>' . (int) $p . '%</span></div>';
}

/* ---------- Barra superior: menús desplegables ---------- */
// Tiempo relativo: "hace 3 días"
function hace($d) {
    $t = strtotime((string) $d); if (!$t) return '';
    $s = max(0, time() - $t);
    foreach ([[31536000, 'ano', 'anos'], [2592000, 'mês', 'meses'], [604800, 'semana', 'semanas'], [86400, 'dia', 'dias'], [3600, 'hora', 'horas'], [60, 'minuto', 'minutos']] as [$n, $a, $b])
        if ($s >= $n) { $k = intdiv($s, $n); return 'há ' . $k . ' ' . ($k === 1 ? $a : $b); }
    return 'agora mesmo';
}
// Panel desplegable de la barra superior (cabecera con cerrar, cuerpo y pie)
function top_pop($id, $title, $trigger, $body, $foot) {
    return '<details class="dd right tpop" id="' . e($id) . '"><summary class="icon-btn" title="' . e($title) . '" aria-label="' . e($title) . '">' . $trigger . '</summary>'
        . '<div class="tpop-panel" role="dialog" aria-label="' . e($title) . '"><div class="tpop-head"><strong>' . e($title) . '</strong><button type="button" class="icon-btn sm tpop-x" aria-label="Fechar">' . icon('x') . '</button></div>'
        . '<div class="tpop-body">' . $body . '</div><div class="tpop-foot">' . $foot . '</div></div></details>';
}
// Novedades de la mesa de ayuda: alta de tickets, respuestas de otros y cierres.
function ayuda_novedades($uid, $staff, $lim = 8) {
    $tk = rows('SELECT * FROM tickets' . ($staff ? '' : ' WHERE usuario_id = ?') . ' ORDER BY COALESCE(actualizado, fecha) DESC LIMIT 15', $staff ? [] : [$uid]);
    $ev = [];
    foreach ($tk as $t) {
        $ev[] = [$t['fecha'], $t, 'Ticket criado'];
        foreach (rows('SELECT fecha, usuario_id FROM ticket_mensajes WHERE ticket_id = ? ORDER BY id', [$t['id']]) as $i => $m)
            if ((int) $m['usuario_id'] !== (int) $uid && !($i === 0 && $m['fecha'] === $t['fecha'])) $ev[] = [$m['fecha'], $t, 'Nova resposta'];
        if ($t['estado'] === 'Fechado' && $t['actualizado']) $ev[] = [$t['actualizado'], $t, 'Ticket fechado'];
    }
    usort($ev, fn($a, $b) => strcmp((string) $b[0], (string) $a[0]));
    return array_slice($ev, 0, $lim);
}
