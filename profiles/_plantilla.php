<?php

/**
 * PLANTILLA de perfil de instalación.
 *
 * Para un cliente nuevo: copiar este archivo a profiles/<nombre>.php (sin guion bajo al inicio),
 * completar los valores y arrancar con INSTALL_PROFILE=<nombre>. Después correr:
 *
 *     php artisan app:install --admin-usuario=... --admin-email=...
 *
 * Los valores de .env (APP_BRAND_NAME, APP_LOGO, DEMO_ENTRY_ENABLED, ...) siguen pudiendo
 * sobrescribir lo que está acá.
 */
return [
    // RESTAURANTE, ESPACIO_CULTURAL, ESCUELA, MERCADO, NODO_AGROECOLOGICO, EVENTOS u OTRO.
    'kind' => 'RESTAURANTE',

    'brand' => [
        'name' => 'Nombre del local',
        'tagline' => 'Frase corta que aparece en el login y en la landing.',
        'modules' => 'Módulo A · Módulo B · Módulo C',
        'logo' => '',
        'palette' => [
            'primary' => '#2563eb',
            'secondary' => '#1e3a8a',
            'accent' => '#f59e0b',
        ],
    ],

    'landing' => false,
    'demo_entry' => false,

    // Claves de config/sellable_modules.php que quedan encendidas al crear la organización.
    'modules' => [
        'enabled' => ['tables', 'orders', 'kitchen', 'cash', 'catalog'],
    ],

    'legal' => [
        'developer' => 'Responsable del desarrollo',
        'contact_email' => 'contacto@ejemplo.com',
        'package_name' => 'com.ejemplo.app',
    ],

    'quote' => [
        'from' => 'Responsable comercial',
    ],
];
