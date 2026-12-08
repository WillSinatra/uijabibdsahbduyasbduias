<?php
// Configuración de Sistema Triangular. Copiá este archivo y ajustalo a tu servidor.
// Los datos sensibles (clave de la base, clave SMTP) conviene pasarlos por variables de entorno.
return [
    'app_name' => 'Sistema Triangular',
    // URL base sin barra final. Vacío si corre en la raíz del dominio.
    'base_url' => '',
    'timezone' => 'America/Argentina/Buenos_Aires',

    // Base de datos: 'sqlite' (por defecto, sin instalar nada) o 'mysql'
    'db' => [
        'driver' => getenv('DB_DRIVER') ?: 'sqlite',
        'sqlite_path' => __DIR__ . '/data/acacia.sqlite',
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'acacia',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
    ],

    // Varias Logias en la misma instalación: cada una tiene su propia base y su propia carpeta de archivos.
    // La primera es la predeterminada. Para el resto, sin 'db' se usa data/logias/<clave>.sqlite; con 'db' se reemplazan
    // los valores de arriba (por ejemplo, otra base MySQL). Instalá cada una con: php bin/install.php --logia=<clave>
    'logias' => [
        // 'principal' => [],
        // 'aurora-12' => ['nombre' => 'Aurora N.º 12'],
    ],

    // Águila Bicéfala: proveedor de la conversación con IA. Vacío = ninguno (no se llama a ningún servicio). Pendiente de aprobación.
    'aguila' => ['proveedor' => getenv('AGUILA_PROVEEDOR') ?: ''],

    // Correo saliente. Sin SMTP_HOST se usa mail() de PHP. La clave nunca se guarda en la base ni se muestra en pantalla.
    'smtp' => [
        'host' => getenv('SMTP_HOST') ?: '',
        'port' => (int) (getenv('SMTP_PORT') ?: 587),
        'cifrado' => getenv('SMTP_CIFRADO') ?: 'tls',     // 'tls' (STARTTLS, puerto 587), 'ssl' (puerto 465) o 'ninguno'
        'usuario' => getenv('SMTP_USUARIO') ?: '',
        'clave' => getenv('SMTP_CLAVE') ?: '',
        'remitente' => getenv('SMTP_REMITENTE') ?: '',     // vacío: el remitente de Configuración o no-responder@<dominio>
        'verificar_certificado' => getenv('SMTP_VERIFICAR') !== '0',
        'timeout' => 15,
    ],

    'upload_dir' => __DIR__ . '/public/uploads',
    'upload_url' => '/uploads',
    'max_upload_mb' => 20,
];
