<?php

/*
| Novedades: se muestran una vez por versión en un cartel al entrar (y quedan en el menú
| del usuario → «Novedades»). La primera entrada es la más nueva.
| Cada ítem puede limitarse a ciertos roles con 'roles' (SUPERADMIN siempre lo ve).
*/
return [
    [
        'id' => '2026-12-29-d',
        'fecha' => '29 de diciembre de 2026',
        'titulo' => 'Novedades en Conurbania',
        'items' => [
            [
                'icono' => 'bi-hand-index-thumb', 'titulo' => 'Nuevo Pedido: tocá y se agrega',
                'texto' => 'Igual que en Pedido rápido: tocás el producto y ya queda en el pedido. Si lo tocás de nuevo, suma otra unidad.',
                'ruta' => 'orders.create', 'accion' => 'Crear un pedido', 'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'],
            ],
            [
                'icono' => 'bi-calendar-range', 'titulo' => 'Talleres con la duración y la cuota que quieras',
                'texto' => 'Elegí si dura 1 mes, 2 meses, todo el año o no tiene fin, y si se cobra por mes o en un solo pago. En cada inscripción ves cuánto debe y cuántas cuotas son.',
                'ruta' => 'workshops.index', 'accion' => 'Ir a Talleres', 'roles' => ['ADMIN', 'GERENTE', 'COORDINADOR'],
            ],
            [
                'icono' => 'bi-tag', 'titulo' => 'Aumentos que no tocan lo anterior',
                'texto' => 'Si cambiás la cuota de un taller, el importe nuevo vale desde la próxima cuota. Si el anterior estaba mal cargado, marcá la casilla para corregir también las pasadas.',
                'roles' => ['ADMIN', 'GERENTE', 'COORDINADOR'],
            ],
            [
                'icono' => 'bi-cash-coin', 'titulo' => 'Primero se cobra, después se cierra',
                'texto' => 'Los mozos ya no pueden cerrar un pedido con saldo pendiente: en su lugar aparece «Cobrar y cerrar», que lleva directo al cobro.',
                'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'],
            ],
            [
                'icono' => 'bi-shield-lock', 'titulo' => 'Borrar datos, sólo administración',
                'texto' => 'La opción de borrar todos los datos desde Configuración ahora la ve y la usa únicamente el administrador.',
                'roles' => ['ADMIN', 'GERENTE'],
            ],
            [
                'icono' => 'bi-bell', 'titulo' => 'Avisos automáticos',
                'texto' => 'Vuelven los avisos en la campana y en la app: pedidos, stock bajo, recordatorios de clases y de Conur TV, y saldos pendientes de talleres.',
            ],
            [
                'icono' => 'bi-database-check', 'titulo' => 'Copia de seguridad todos los días',
                'texto' => 'Cada madrugada a las 3 se guarda una copia completa de los datos. Quedan las últimas 14 en Configuración.',
                'ruta' => 'configuration.index', 'accion' => 'Ir a Configuración', 'roles' => ['ADMIN'],
            ],
            [
                'icono' => 'bi-funnel', 'titulo' => 'Pedidos por número de mesa',
                'texto' => 'En Pedidos, el filtro ahora es una lista con las mesas. Y todos los importes se leen igual: $1.234,50.',
                'ruta' => 'orders.index', 'accion' => 'Ir a Pedidos', 'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'],
            ],
            [
                'icono' => 'bi-wifi', 'titulo' => 'Pedidos a prueba de cortes de internet',
                'texto' => 'Si se corta la conexión al confirmar, el sistema reintenta solo y no pierde lo cargado. Si igual avisa que no hay conexión, tocá Confirmar de nuevo sin cambiar el pedido: no se duplica.',
                'ruta' => 'tables.index', 'accion' => 'Ir a Mesas', 'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'],
            ],
            [
                'icono' => 'bi-diagram-3', 'titulo' => 'Plano del salón más claro',
                'texto' => 'Las mesas ya no se enciman. Filtrá por estado con un toque, buscá por número (3 bis ahora se lee 3B) y mové una cuenta a otra mesa desde su ficha.',
                'ruta' => 'tables.layout', 'accion' => 'Ver el plano', 'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'],
            ],
            [
                'icono' => 'bi-map', 'titulo' => 'Tres formas de ver el salón',
                'texto' => 'En el plano elegí «Plano», «Por tamaño» (las mesas grandes primero) o «Por estado» (cuentas pedidas y ocupadas con mozo, tiempo y total). Se abre siempre el sector con más lugares.',
                'ruta' => 'tables.layout', 'accion' => 'Ver el plano', 'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'],
            ],
            [
                'icono' => 'bi-pencil-square', 'titulo' => 'Editar varios productos juntos',
                'texto' => 'En Productos, tildá los que quieras o buscá «mila» y cambiá precio, categoría, nombre o estado de todos a la vez. Ves el antes y el después antes de guardar.',
                'ruta' => 'products.index', 'accion' => 'Ir a Productos', 'roles' => ['ADMIN', 'GERENTE'],
            ],
            [
                'icono' => 'bi-grid', 'titulo' => 'Página Principal renovada',
                'texto' => 'Cuatro tarjetas claras (mesas, pedidos, ventas de la caja y stock bajo) y menú con botones redondeados, más fáciles de tocar.',
                'ruta' => 'dashboard', 'accion' => 'Ver la Página Principal',
            ],
            [
                'icono' => 'bi-hand-index', 'titulo' => 'Detalle de pedidos en un toque',
                'texto' => 'En «Pedidos recientes» tocá cualquier fila para ver mozo, estado, hora y total sin salir de la pantalla.',
            ],
            [
                'icono' => 'bi-slash-circle', 'titulo' => 'Sabores no disponibles',
                'texto' => 'Si desactivás un sabor, sigue apareciendo al elegir pero como «No disponible», así nadie lo vende por error.',
                'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'],
            ],
            [
                'icono' => 'bi-diagram-3', 'titulo' => 'Sabores agrupados',
                'texto' => 'Una sola tarjeta «Pizza» o «Empanadas» con su rango de precios. Al tocarla elegís el sabor y la cantidad.',
                'ruta' => 'products.agrupar-variantes', 'accion' => 'Agrupar productos', 'roles' => ['ADMIN', 'GERENTE'],
            ],
            [
                'icono' => 'bi-tablet-landscape', 'titulo' => 'Pedido rápido para tablet',
                'texto' => 'Tarjetas grandes con foto, filtro por categoría y aviso al sumar cada producto. Cargá fotos desde Productos.',
                'ruta' => 'orders.quick.index', 'accion' => 'Abrir pedido rápido',
            ],
            [
                'icono' => 'bi-cash-coin', 'titulo' => 'Cierre de caja en 3 pasos',
                'texto' => 'Contar, revisar diferencias y cerrar. Al final podés imprimir el cierre.',
                'ruta' => 'cash-register.index', 'accion' => 'Ir a la caja', 'roles' => ['ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO'],
            ],
            [
                'icono' => 'bi-graph-up-arrow', 'titulo' => 'Ticket promedio en el inicio',
                'texto' => 'Lo vendido hoy, el ticket promedio y los pedidos cobrados comparados con el mismo día de la semana pasada.',
                'ruta' => 'dashboard', 'accion' => 'Ver el inicio', 'roles' => ['ADMIN', 'GERENTE', 'CAJERO'],
            ],
            [
                'icono' => 'bi-flag', 'titulo' => 'Guía de configuración',
                'texto' => 'Si recién empezás, el inicio te guía en 5 pasos: sectores, mesas, carta, caja y equipo.',
                'roles' => ['ADMIN'],
            ],
            [
                'icono' => 'bi-moon-stars', 'titulo' => 'Modo oscuro',
                'texto' => 'Para el salón de noche: tocá la luna arriba a la derecha. La cocina ahora también tiene modo claro.',
            ],
            [
                'icono' => 'bi-fonts', 'titulo' => 'Todo más claro',
                'texto' => 'Letra Lato en todo el sistema, textos más cortos y estados de pedido simples: En curso, Entregado y Cerrado.',
            ],
            [
                'icono' => 'bi-image', 'titulo' => 'Un solo ícono para la web y la app',
                'texto' => 'La pestaña del navegador ahora muestra la C blanca sobre verde, igual que la app del celular.',
            ],
        ],
    ],
];
