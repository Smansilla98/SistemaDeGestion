<?php

/**
 * Perfil de instalación: Al Toque (demo pública y producto base).
 * Ver profiles/_plantilla.php para armar uno nuevo.
 */
return [
    // Tipo de organización (ver Restaurant::KINDS).
    'kind' => 'RESTAURANTE',

    'brand' => [
        'name' => 'Al Toque',
        'tagline' => 'Gestión gastronómica simple.',
        'modules' => 'Comandas · Mesas · Cocina · Caja · Stock',
        // Ruta relativa a public/. Vacío: logo genérico con el nombre.
        'logo' => '',
        'palette' => [
            'primary' => '#4e8d99',
            'secondary' => '#2a5c68',
            'accent' => '#c94a2d',
        ],
    ],

    // Portada pública en "/" y entrada demo para admin/superadmin.
    'landing' => true,
    'demo_entry' => true,

    // Módulos habilitados al crear la organización con app:install. Las claves salen de config/sellable_modules.php.
    'modules' => [
        'enabled' => ['tables', 'orders', 'kitchen', 'cash', 'catalog', 'stock', 'reports'],
    ],

    // Datos que aparecen en la política de privacidad.
    'legal' => [
        'developer' => 'Santi Mansilla',
        'contact_email' => 'samansilla.998@gmail.com',
        'package_name' => 'com.conurbania.app',
    ],

    // Presupuesto comercial (CommercialQuote).
    'quote' => [
        'from' => 'Santiago Mansilla — Desarrollador Fullstack',
    ],
];
