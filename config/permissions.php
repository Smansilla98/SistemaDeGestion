<?php

return [
    /*
    | Módulos y permisos (Ver, Crear, Actualizar, Eliminar).
    | permission_key = módulo.acción (ej: users.view, users.create).
    */
    'modules' => [
        ['key' => 'dashboard', 'label' => 'Dashboard (Página Principal)', 'actions' => ['view']],
        ['key' => 'tables', 'label' => 'Mesas', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'orders', 'label' => 'Pedidos', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'kitchen', 'label' => 'Cocina', 'actions' => ['view', 'update']],
        ['key' => 'cash-register', 'label' => 'Caja', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'discount-types', 'label' => 'Descuentos', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'sectors', 'label' => 'Sectores', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'categories', 'label' => 'Categorías', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'products', 'label' => 'Productos', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'stock', 'label' => 'Stock', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'stock_mozo', 'label' => 'Ingreso de insumos (mozos)', 'actions' => ['create']],
        ['key' => 'users', 'label' => 'Usuarios', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'printers', 'label' => 'Impresoras', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'events', 'label' => 'Eventos', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'recurring-activities', 'label' => 'Actividades Recurrentes', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'fixed-expenses', 'label' => 'Gastos Fijos', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'reports', 'label' => 'Reportes', 'actions' => ['view', 'export']],
        ['key' => 'configuration', 'label' => 'Configuración', 'actions' => ['view', 'update']],
        ['key' => 'payment-methods', 'label' => 'Medios de cobro', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'tutorials', 'label' => 'Tutoriales', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'workshops', 'label' => 'Talleres y clases', 'actions' => ['view', 'create', 'update', 'delete', 'attendance']],
        ['key' => 'agenda', 'label' => 'Agenda', 'actions' => ['view', 'create']],
        ['key' => 'radio', 'label' => 'Conur TV (radio)', 'actions' => ['view', 'create', 'update', 'delete', 'panel', 'horas', 'pagos', 'cuentas']],
        ['key' => 'contacts', 'label' => 'Contactos y difusión', 'actions' => ['view', 'create', 'update', 'delete', 'export', 'campaign']],
        ['key' => 'market', 'label' => 'Emprendedores y mercado', 'actions' => ['view', 'create', 'update', 'delete', 'settle']],
        ['key' => 'documents', 'label' => 'Documentos', 'actions' => ['view', 'create', 'update', 'delete']],
        ['key' => 'finance', 'label' => 'Finanzas de actividades', 'actions' => ['view', 'create', 'settle']],
        ['key' => 'messages', 'label' => 'Mensajes', 'actions' => ['send']],
    ],

    'action_labels' => [
        'view' => 'Ver',
        'create' => 'Crear',
        'update' => 'Actualizar',
        'delete' => 'Eliminar',
        'export' => 'Exportar',
        'attendance' => 'Tomar asistencia',
        'campaign' => 'Enviar comunicaciones',
        'settle' => 'Liquidar',
        'send' => 'Enviar',
        'panel' => 'Panel propio (operador)',
        'horas' => 'Banco de horas',
        'pagos' => 'Pagos y comprobantes',
        'cuentas' => 'Crear cuentas de operadores',
    ],

    /*
    | Valores por defecto por rol (cuando no hay fila en role_permissions).
    | true = permitido, false = no permitido.
    */
    'role_defaults' => [
        'SUPERADMIN' => true,
        'ADMIN' => true, // todos los permisos (se resuelve por módulo)
        'GERENTE' => [
            'stock_mozo.create' => false,
            'dashboard.view' => true,
            'tables.view' => true, 'tables.create' => true, 'tables.update' => true, 'tables.delete' => true,
            'orders.view' => true, 'orders.create' => true, 'orders.update' => true, 'orders.delete' => true,
            'kitchen.view' => false, 'kitchen.update' => false,
            'cash-register.view' => true, 'cash-register.create' => false, 'cash-register.update' => true, 'cash-register.delete' => false,
            'discount-types.view' => false, 'discount-types.create' => false, 'discount-types.update' => false, 'discount-types.delete' => false,
            'sectors.view' => false, 'sectors.create' => false, 'sectors.update' => false, 'sectors.delete' => false,
            'categories.view' => false, 'categories.create' => false, 'categories.update' => false, 'categories.delete' => false,
            'products.view' => true, 'products.create' => true, 'products.update' => true, 'products.delete' => true,
            'stock.view' => true, 'stock.create' => true, 'stock.update' => true, 'stock.delete' => true,
            'users.view' => true, 'users.create' => true, 'users.update' => true, 'users.delete' => true,
            'printers.view' => false, 'printers.create' => false, 'printers.update' => false, 'printers.delete' => false,
            'events.view' => true, 'events.create' => true, 'events.update' => true, 'events.delete' => true,
            'recurring-activities.view' => true, 'recurring-activities.create' => true, 'recurring-activities.update' => true, 'recurring-activities.delete' => true,
            'fixed-expenses.view' => false, 'fixed-expenses.create' => false, 'fixed-expenses.update' => false, 'fixed-expenses.delete' => false,
            'reports.view' => false, 'reports.export' => false,
            'configuration.view' => true, 'configuration.update' => true,
            'payment-methods.view' => true, 'payment-methods.create' => true, 'payment-methods.update' => true, 'payment-methods.delete' => true,
            'tutorials.view' => true, 'tutorials.create' => true, 'tutorials.update' => true, 'tutorials.delete' => true,
        ],
        'CAJERO' => [
            'stock_mozo.create' => false,
            'dashboard.view' => true,
            'tables.view' => true, 'tables.create' => false, 'tables.update' => true, 'tables.delete' => false,
            'orders.view' => true, 'orders.create' => true, 'orders.update' => true, 'orders.delete' => false,
            'kitchen.view' => false, 'cash-register.view' => true, 'cash-register.create' => false, 'cash-register.update' => true, 'cash-register.delete' => false,
            'discount-types.view' => false, 'sectors.view' => false, 'categories.view' => false,
            'products.view' => true, 'stock.view' => true, 'stock.create' => true, 'stock.update' => true, 'stock.delete' => false,
            'users.view' => false, 'printers.view' => false,
            'events.view' => false, 'recurring-activities.view' => true,
            'fixed-expenses.view' => true, 'reports.view' => true, 'reports.export' => true,
            'configuration.view' => false, 'payment-methods.view' => false, 'tutorials.view' => true,
        ],
        'MOZO' => [
            'dashboard.view' => true,
            'tables.view' => true, 'tables.create' => false, 'tables.update' => true, 'tables.delete' => false,
            'orders.view' => true, 'orders.create' => true, 'orders.update' => true, 'orders.delete' => false,
            'kitchen.view' => false,
            'cash-register.view' => true, 'cash-register.create' => false, 'cash-register.update' => false, 'cash-register.delete' => false,
            'discount-types.view' => false,
            'sectors.view' => false, 'categories.view' => false,
            'products.view' => true,
            'stock.view' => true, 'stock.create' => true, 'stock.update' => false, 'stock.delete' => false,
            'stock_mozo.create' => false,
            'users.view' => false, 'printers.view' => false,
            'events.view' => false, 'recurring-activities.view' => true,
            'fixed-expenses.view' => false, 'reports.view' => false, 'configuration.view' => false, 'payment-methods.view' => false, 'tutorials.view' => true,
        ],
        'COCINA' => [
            'dashboard.view' => true,
            'tables.view' => false, 'orders.view' => true, 'kitchen.view' => true, 'kitchen.update' => true,
            'cash-register.view' => false, 'discount-types.view' => false, 'sectors.view' => false, 'categories.view' => false,
            'products.view' => true, 'stock.view' => false, 'users.view' => false, 'printers.view' => false,
            'events.view' => false, 'recurring-activities.view' => false,
            'fixed-expenses.view' => false, 'reports.view' => false, 'configuration.view' => false, 'payment-methods.view' => false, 'tutorials.view' => true,
        ],
        'SUPERVISOR' => [
            'dashboard.view' => true,
            'tables.view' => true, 'tables.create' => false, 'tables.update' => true, 'tables.delete' => false,
            'orders.view' => true, 'kitchen.view' => false, 'cash-register.view' => true,
            'discount-types.view' => false, 'sectors.view' => false, 'categories.view' => false,
            'products.view' => true, 'stock.view' => true, 'users.view' => false, 'printers.view' => false,
            'events.view' => true, 'recurring-activities.view' => true,
            'fixed-expenses.view' => false, 'reports.view' => true, 'configuration.view' => false, 'payment-methods.view' => false, 'tutorials.view' => true,
        ],
        'ENCARGADO' => [
            'dashboard.view' => true,
            'tables.view' => true, 'tables.create' => true, 'tables.update' => true, 'tables.delete' => true,
            'orders.view' => true, 'kitchen.view' => false, 'cash-register.view' => true,
            'discount-types.view' => false, 'sectors.view' => false, 'categories.view' => false,
            'products.view' => true,
            'stock.view' => true, 'stock.create' => true,
            'users.view' => false, 'printers.view' => false,
            'events.view' => false, 'recurring-activities.view' => true,
            'fixed-expenses.view' => false, 'reports.view' => true, 'configuration.view' => false, 'payment-methods.view' => false, 'tutorials.view' => true,
        ],

        // Roles de organizaciones culturales/educativas/comerciales (sólo por membresía).
        'COORDINADOR' => [
            'dashboard.view' => true, 'events.view' => true, 'events.create' => true, 'events.update' => true,
            'workshops.view' => true, 'workshops.create' => true, 'workshops.update' => true, 'workshops.delete' => true, 'workshops.attendance' => true,
            'agenda.view' => true, 'agenda.create' => true,
            'contacts.view' => true, 'contacts.create' => true, 'contacts.update' => true, 'contacts.export' => true, 'contacts.campaign' => true,
            'market.view' => true, 'documents.view' => true, 'documents.create' => true, 'documents.update' => true,
            'finance.view' => true, 'finance.create' => true, 'messages.send' => true,
        ],
        'PROFESOR' => [
            'dashboard.view' => true, 'workshops.view' => true, 'workshops.attendance' => true,
            'agenda.view' => true, 'documents.view' => true, 'messages.send' => true,
        ],
        'ALUMNO' => [
            'dashboard.view' => true, 'agenda.view' => true, 'documents.view' => true, 'messages.send' => true,
        ],
        'EMPRENDEDOR' => [
            'dashboard.view' => true, 'market.view' => true, 'agenda.view' => true,
            'documents.view' => true, 'messages.send' => true,
        ],
        // Admin de Conur TV: todo el módulo radio (programas, operadores, grilla, avisos) y ver el calendario.
        // Ningún permiso de otros módulos: no puede accionar nada fuera de radio.
        'OPERADOR_RADIO' => [
            'radio.view' => true, 'radio.create' => true, 'radio.update' => true, 'radio.delete' => true,
            'radio.panel' => true, 'agenda.view' => true,
        ],
        // Jefe de operadores: todo lo del operador más el banco de horas, los pagos con comprobante
        // y crear las cuentas de operadores. También puede operar (vincularse a un operador).
        'JEFE_OPERADORES' => [
            'radio.view' => true, 'radio.create' => true, 'radio.update' => true, 'radio.delete' => true,
            'radio.panel' => true, 'radio.horas' => true, 'radio.pagos' => true, 'radio.cuentas' => true,
            'agenda.view' => true,
        ],
        'ARTISTA' => [
            'dashboard.view' => true, 'agenda.view' => true, 'events.view' => true, 'documents.view' => true, 'messages.send' => true,
        ],
        'MARKETING' => [
            'dashboard.view' => true, 'agenda.view' => true, 'agenda.create' => true, 'events.view' => true,
            'contacts.view' => true, 'contacts.create' => true, 'contacts.update' => true, 'contacts.delete' => true,
            'contacts.export' => true, 'contacts.campaign' => true,
            'documents.view' => true, 'documents.create' => true, 'documents.update' => true, 'messages.send' => true,
        ],
        'INVENTARIO' => [
            'dashboard.view' => true, 'market.view' => true, 'market.create' => true, 'market.update' => true,
            'agenda.view' => true, 'messages.send' => true,
        ],
    ],
];
