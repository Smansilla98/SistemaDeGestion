<?php

/**
 * Plantilla de ejemplo: local de lencería. Muestra campos de variante (talle, color) que no existen en un restaurante.
 */
return [
    'descripcion' => 'Local de venta de lencería: stock por talle y color, clientas y promociones.',

    'kind' => 'OTRO',

    'brand' => [
        'name' => 'Lencería',
        'tagline' => 'Ventas y stock de tu local.',
        'modules' => 'Catálogo · Stock · Caja · Reportes',
        'logo' => '',
        'palette' => [
            'primary' => '#7c3aed',
            'secondary' => '#4c1d95',
            'accent' => '#f472b6',
        ],
    ],

    'landing' => false,
    'demo_entry' => false,

    'modules' => [
        'enabled' => ['catalog', 'stock', 'cash', 'reports'],
    ],

    'campos' => [
        'producto' => [
            ['clave' => 'talle', 'etiqueta' => 'Talle', 'tipo' => 'lista', 'opciones' => ['XS', 'S', 'M', 'L', 'XL', 'Único'], 'reglas' => ['requerido' => true], 'visible_en' => ['formulario', 'listado', 'ticket']],
            ['clave' => 'color', 'etiqueta' => 'Color', 'tipo' => 'texto', 'visible_en' => ['formulario', 'listado']],
        ],
        'cliente' => [
            ['clave' => 'cuit', 'etiqueta' => 'CUIT / DNI', 'tipo' => 'texto', 'reglas' => ['max' => 20], 'visible_en' => ['formulario']],
        ],
    ],

    'legal' => [
        'developer' => 'Responsable del desarrollo',
        'contact_email' => 'contacto@ejemplo.com',
        'package_name' => 'com.ejemplo.lenceria',
    ],

    'quote' => [
        'from' => 'Responsable comercial',
    ],
];
