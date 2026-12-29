<!DOCTYPE html>
<html lang="es">
<head>
    @php
        // Definir $colors y $fonts PRIMERO para que estén disponibles en todo el layout (evitar "Undefined variable $colors")
        $restaurant = auth()->check() ? \App\Models\Restaurant::find(auth()->user()->restaurant_id) : null;
        $settings = $restaurant?->settings ?? [];
        $colors = \App\Support\Branding::palette(is_array($settings) ? $settings : null);
        $fonts = \App\Support\Branding::fonts();
        if (! function_exists('hexToRgba')) {
            function hexToRgba($hex, $alpha = 0.1) {
                $hex = str_replace('#', '', $hex);
                $r = hexdec(substr($hex, 0, 2));
                $g = hexdec(substr($hex, 2, 2));
                $b = hexdec(substr($hex, 4, 2));

                return "rgba($r, $g, $b, $alpha)";
            }
        }
        $primaryRgba10 = hexToRgba($colors['primary'], 0.1);
        $primaryRgba30 = hexToRgba($colors['primary'], 0.3);
        $secondaryRgba10 = hexToRgba($colors['secondary'], 0.1);
        $secondaryRgba30 = hexToRgba($colors['secondary'], 0.3);
        $accentRgba10 = hexToRgba($colors['accent'], 0.1);
        $primaryFont = str_replace(' ', '+', $fonts['primary']);
        $secondaryFont = str_replace(' ', '+', $fonts['secondary']);
    @endphp
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    {{-- Modo oscuro (salón de noche): se aplica antes de pintar para que no parpadee. --}}
    <script>
        (function () {
            try {
                if (localStorage.getItem('tema') === 'oscuro') {
                    document.documentElement.setAttribute('data-tema', 'oscuro');
                    document.documentElement.setAttribute('data-bs-theme', 'dark');
                }
            } catch (e) {}
        })();
    </script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="restaurant-id" content="{{ auth()->check() ? auth()->user()->restaurant_id : '' }}">
    <meta name="route-name" content="{{ \Illuminate\Support\Facades\Route::currentRouteName() }}">
    <meta name="user-role" content="{{ auth()->check() ? auth()->user()->role : '' }}">
    <title>@yield('title', 'Conurbania')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- React solo en las vistas que montan islas: ver @push('react-entry') --}}
    @stack('react-entry')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="{{ $colors['primary'] }}">
    @include('partials.favicon')
    @include('partials.brand-fonts')
    
    @include('partials.brand-bootstrap-vars')
    @stack('styles')
    {{-- Variables de tema dinámicas (colores/fuentes del restaurante). El resto del CSS vive en resources/css/components/*.css vía Vite. --}}
    <style>
        :root {
            --conurbania-primary: {{ $colors['primary'] }};
            --conurbania-secondary: {{ $colors['secondary'] }};
            --conurbania-accent: {{ $colors['accent'] }};
            --conurbania-dark: #262c3b;
            --conurbania-medium: #6c6e75;
            --conurbania-light: #cfcecd;
            --conurbania-success: {{ $colors['primary'] }};
            --conurbania-success-end: {{ $colors['secondary'] }};
            --conurbania-warning: #6c6e75;
            --conurbania-warning-end: {{ $colors['secondary'] }};
            --conurbania-info: {{ $colors['primary'] }};
            --conurbania-info-end: {{ $colors['secondary'] }};
            --conurbania-danger: {{ $colors['accent'] }};
            --conurbania-danger-end: #e67e51;
            --mosaic-bg: linear-gradient(135deg, {{ $colors['primary'] }} 0%, {{ $colors['secondary'] }} 50%, #262c3b 100%);
            --mosaic-sidebar-bg: linear-gradient(180deg, #262c3b 0%, {{ $colors['secondary'] }} 50%, {{ $colors['primary'] }} 100%);
            --mosaic-card-bg: #ffffff;
            --mosaic-text-primary: #1a2326;
            --mosaic-text-secondary: #6c6e75;
            --mosaic-border: #cfcecd;
            --conurbania-primary-10: {{ $primaryRgba10 }};
            --conurbania-primary-30: {{ $primaryRgba30 }};
            --conurbania-secondary-10: {{ $secondaryRgba10 }};
            --conurbania-secondary-30: {{ $secondaryRgba30 }};
            --conurbania-accent-10: {{ $accentRgba10 }};
            --font-primary: 'Lato', system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            --font-secondary: 'Lato', system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        }
    </style>
    <script>
        // Para meter texto cargado por personas (nombres, notas) dentro de HTML armado en JS.
        // Une cada etiqueta sin «for» con su campo: tocarla lo enfoca y el lector de pantalla la lee.
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('label:not([for])').forEach((label, i) => {
                if (label.control) return;
                const campo = label.nextElementSibling?.matches('input, select, textarea')
                    ? label.nextElementSibling
                    : label.parentElement?.querySelector('input:not([type=hidden]), select, textarea');
                if (!campo || campo.labels?.length) return;
                campo.id ||= `campo-${i}`;
                label.htmlFor = campo.id;
            });
        });
        // Pesos como los muestra el resto del sistema: $1.234,50
        window.pesos = (n) => '$' + (Number(n) || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        window.escHtml = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    </script>
</head>
<body class="conurbania-app">
    <div class="layout">
    <!-- Sidebar -->
    <aside class="sidebar" id="novaSidebar">
        <div class="sb-logo">
            <a href="{{ route('dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none">
                <x-brand-logo :settings="$settings ?? null" variant="sidebar" />
            </a>
        </div>

        <nav class="sb-nav">
            @php
                $perm = auth()->check() ? app(\App\Services\PermissionService::class) : null;
                $navUser = auth()->user();
                $canDashboard = $perm && $perm->allowed($navUser, 'dashboard.view');
                $canTables = ($perm && $perm->allowed($navUser, 'tables.view'))
                    || (($navUser->role ?? null) === \App\Models\User::ROLE_ENCARGADO);
                $canOrders = $perm && $perm->allowed($navUser, 'orders.view');
                $canKitchen = $perm && $perm->allowed($navUser, 'kitchen.view');
                $canCashRegister = $perm && $perm->allowed($navUser, 'cash-register.view');
                $canDiscountTypes = $perm && $perm->allowed($navUser, 'discount-types.view');
                $canSectors = $perm && $perm->allowed($navUser, 'sectors.view');
                $canCategories = $perm && $perm->allowed($navUser, 'categories.view');
                $canProducts = $perm && $perm->allowed($navUser, 'products.view');
                $canStock = $perm && $perm->allowed($navUser, 'stock.view');
                $canStockMozoIns = $perm && $perm->allowed($navUser, 'stock_mozo.create')
                    && (! $canStock || ($navUser->role ?? '') === \App\Models\User::ROLE_MOZO);
                $canUsers = $perm && $perm->allowed($navUser, 'users.view');
                $canPrinters = $perm && $perm->allowed($navUser, 'printers.view');
                $canEvents = $perm && $perm->allowed($navUser, 'events.view');
                $canRecurring = $perm && $perm->allowed($navUser, 'recurring-activities.view');
                $canFixedExpenses = $perm && $perm->allowed($navUser, 'fixed-expenses.view');
                $canReports = $perm && $perm->allowed($navUser, 'reports.view');
                $canConfiguration = $perm && $perm->allowed($navUser, 'configuration.view');
                $canTutorials = $perm && $perm->allowed($navUser, 'tutorials.view');
                $license = app(\App\Services\ModuleLicenseService::class);
                $modOn = fn (string $key) => $license->enabledForUser($navUser, $key);
                $canTables = $canTables && $modOn('tables');
                $canOrders = $canOrders && $modOn('orders');
                $canKitchen = $canKitchen && $modOn('kitchen');
                $canCashRegister = $canCashRegister && $modOn('cash');
                $canDiscountTypes = $canDiscountTypes && $modOn('catalog');
                $canSectors = $canSectors && $modOn('tables');
                $canCategories = $canCategories && $modOn('catalog');
                $canProducts = $canProducts && $modOn('catalog');
                $canStock = $canStock && $modOn('stock');
                $canStockMozoIns = $canStockMozoIns && $modOn('stock');
                $canEvents = $canEvents && $modOn('events');
                $canRecurring = $canRecurring && $modOn('events');
                $canFixedExpenses = $canFixedExpenses && $modOn('fixed-expenses');
                $canReports = $canReports && $modOn('reports');
                // Módulos de organizaciones (talleres, contactos, mercado, documentos, finanzas)
                $canWorkshops = $perm && $modOn('workshops') && $perm->allowed($navUser, 'workshops.view');
                $canAgenda = $perm && $modOn('workshops') && $perm->allowed($navUser, 'agenda.view');
                $canContacts = $perm && $modOn('contacts') && $perm->allowed($navUser, 'contacts.view');
                $canRadio = $perm && $modOn('radio') && $perm->allowed($navUser, 'radio.view');
                $canRadioPanel = $perm && $modOn('radio') && $perm->allowed($navUser, 'radio.panel');
                $canCampaigns = $perm && $modOn('contacts') && $perm->allowed($navUser, 'contacts.campaign');
                $canMarket = $perm && $modOn('market') && $perm->allowed($navUser, 'market.view');
                $canDocuments = $perm && $modOn('documents') && $perm->allowed($navUser, 'documents.view');
                $canActivityFinance = $perm && $modOn('finance') && $perm->allowed($navUser, 'finance.view');
                // El menú sólo muestra lo que la cuenta puede abrir (también mira el rol que exige cada ruta).
                $abre = fn (string $ruta) => $navUser && \App\Support\AccesoPantalla::permite($navUser, $ruta);
                [$canCashRegister, $canDiscountTypes, $canSectors, $canCategories, $canStock, $canStockMozoIns, $canUsers, $canFixedExpenses, $canReports, $canConfiguration] = [
                    $canCashRegister && $abre('cash-register.index'), $canDiscountTypes && $abre('discount-types.index'), $canSectors && $abre('sectors.index'),
                    $canCategories && $abre('categories.index'), $canStock && $abre('stock.index'), $canStockMozoIns && $abre('stock.mozo-insumos.create'),
                    $canUsers && $abre('users.index'), $canFixedExpenses && $abre('fixed-expenses.index'), $canReports && $abre('reports.index'),
                    $canConfiguration && $abre('configuration.index'),
                ];
                $navUnreadMessages = $navUser && $navUser->restaurant_id ? \App\Models\UserMessage::query()->where('restaurant_id', $navUser->restaurant_id)->where('recipient_id', $navUser->id)->whereNull('read_at')->count() : 0;
                $navTablesCount = $canTables && $navUser && $navUser->restaurant_id ? \App\Models\Table::where('restaurant_id', $navUser->restaurant_id)->count() : 0;
                $navPendingOrdersCount = $canOrders && $navUser && $navUser->restaurant_id ? \App\Models\Order::where('restaurant_id', $navUser->restaurant_id)->whereIn('status', ['ABIERTO', 'ENVIADO', 'EN_PREPARACION', 'LISTO'])->count() : 0;
            @endphp

            @if(auth()->check())
            <div class="sb-label">Operaciones</div>
            @if($canDashboard || $canTables || $canOrders || $canKitchen || $canCashRegister || $canDiscountTypes)
            @if($canDashboard)
            <a href="{{ route('dashboard') }}" class="sb-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <i class="bi bi-grid-3x3-gap sb-ico"></i>
                <span>Página Principal</span>
            </a>
            @endif
            @if($canTables)
            <a href="{{ route('tables.index') }}" class="sb-link {{ request()->routeIs('tables.*') ? 'active' : '' }}">
                <i class="bi bi-table sb-ico"></i>
                <span>Mesas</span>
                @if($navTablesCount > 0)<span class="sb-badge sb-bt">{{ $navTablesCount }}</span>@endif
            </a>
            @endif
            @if($canOrders)
            <a href="{{ route('orders.index') }}" class="sb-link {{ request()->routeIs('orders.*') ? 'active' : '' }}">
                <i class="bi bi-receipt sb-ico"></i>
                <span>Pedidos</span>
                @if($navPendingOrdersCount > 0)<span class="sb-badge sb-ba">{{ $navPendingOrdersCount }}</span>@endif
            </a>
            @endif
            @if($canKitchen)
            {{--
            <a href="{{ route('kitchen.index') }}" class="sb-link {{ request()->routeIs('kitchen.*') ? 'active' : '' }}">
                <i class="bi bi-egg-fried sb-ico"></i>
                <span>Cocina</span>
            </a>
            --}}
            @endif
            @if($canCashRegister)
            <a href="{{ route('cash-register.index') }}" class="sb-link {{ request()->routeIs('cash-register.*') ? 'active' : '' }}">
                <i class="bi bi-cash-coin sb-ico"></i>
                <span>Caja</span>
            </a>
            @endif
            @if($canDiscountTypes)
            <a href="{{ route('discount-types.index') }}" class="sb-link {{ request()->routeIs('discount-types.*') ? 'active' : '' }}">
                <i class="bi bi-percent sb-ico"></i>
                <span>Descuentos</span>
            </a>
            @endif
            @endif

            @if($canSectors || $canCategories || $canProducts || $canStock || $canStockMozoIns || $canUsers || $canPrinters)
            <div class="sb-div"></div>
            <div class="sb-label">Restaurante</div>
            @if($canSectors)
            <a href="{{ route('sectors.index') }}" class="sb-link {{ request()->routeIs('sectors.*') ? 'active' : '' }}">
                <i class="bi bi-building sb-ico"></i>
                <span>Sectores</span>
            </a>
            @endif
            @if($canCategories)
            <a href="{{ route('categories.index') }}" class="sb-link {{ request()->routeIs('categories.*') ? 'active' : '' }}">
                <i class="bi bi-grid-3x3 sb-ico"></i>
                <span>Categorías</span>
            </a>
            @endif
            @if($canProducts)
            <a href="{{ route('products.index') }}" class="sb-link {{ request()->routeIs('products.*') ? 'active' : '' }}">
                <i class="bi bi-tag sb-ico"></i>
                <span>Productos</span>
            </a>
            @endif
            @if($canStockMozoIns)
            <a href="{{ route('stock.mozo-insumos.create') }}" class="sb-link {{ request()->routeIs('stock.mozo-insumos.*') ? 'active' : '' }}">
                <i class="bi bi-box-seam sb-ico"></i>
                <span>Insumos</span>
            </a>
            @endif
            @if($canStock)
            <a href="{{ route('stock.index') }}" class="sb-link {{ request()->routeIs('stock.index') || request()->routeIs('stock.movements') || request()->routeIs('stock.create-movement') || request()->routeIs('stock.store-movement') ? 'active' : '' }}">
                <i class="bi bi-bag sb-ico"></i>
                <span>Stock</span>
            </a>
            @if(in_array($navUser->role ?? '', ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO'], true))
            <a href="{{ route('stock.reset.index') }}" class="sb-link {{ request()->routeIs('stock.reset.*') ? 'active' : '' }}">
                <i class="bi bi-flag sb-ico"></i>
                <span>Puesta a punto</span>
            </a>
            @endif
            @endif
            @if($canUsers)
            <a href="{{ route('users.index') }}" class="sb-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                <i class="bi bi-people sb-ico"></i>
                <span>Usuarios</span>
            </a>
            @endif
            @if($navUser && $navUser->isAdminLevel())
            <a href="{{ route('branches.index') }}" class="sb-link {{ request()->routeIs('branches.*') ? 'active' : '' }}">
                <i class="bi bi-shop sb-ico"></i>
                <span>Sucursales</span>
            </a>
            @endif
            @if($canPrinters)
            {{--
            <a href="{{ route('printers.index') }}" class="sb-link {{ request()->routeIs('printers.*') ? 'active' : '' }}">
                <i class="bi bi-printer sb-ico"></i>
                <span>Impresoras</span>
            </a>
            --}}
            @endif
            @endif

            @if($canEvents || $canRecurring)
            <div class="sb-div"></div>
            <div class="sb-label">Planificación</div>
            @if($canEvents)
            <a href="{{ route('events.index') }}" class="sb-link {{ request()->routeIs('events.*') ? 'active' : '' }}">
                <i class="bi bi-calendar-event sb-ico"></i>
                <span>Eventos</span>
            </a>
            @endif
            @if($canRecurring)
            <a href="{{ route('recurring-activities.index') }}" class="sb-link {{ request()->routeIs('recurring-activities.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-repeat sb-ico"></i>
                <span>Actividades Recurrentes</span>
            </a>
            @endif
            @endif

            @if($canAgenda || $canWorkshops || $canRadio || $canRadioPanel || $canContacts || $canMarket || $canDocuments)
            <div class="sb-div"></div>
            <div class="sb-label">Comunidad</div>
            @if($canAgenda)
            <a href="{{ route('agenda.index') }}" class="sb-link {{ request()->routeIs('agenda.*') ? 'active' : '' }}">
                <i class="bi bi-calendar-week sb-ico"></i>
                <span>Agenda</span>
            </a>
            @endif
            @if($canWorkshops)
            <a href="{{ route('workshops.index') }}" class="sb-link {{ request()->routeIs('workshops.*') ? 'active' : '' }}">
                <i class="bi bi-easel sb-ico"></i>
                <span>Talleres</span>
            </a>
            @endif
            @if($canRadio)
            <a href="{{ route('radio.index') }}" class="sb-link {{ request()->routeIs('radio.*') ? 'active' : '' }}">
                <i class="bi bi-broadcast sb-ico"></i>
                <span>Conur TV</span>
            </a>
            @endif
            @if($canRadioPanel)
            <a href="{{ route('radio.panel') }}" class="sb-link {{ request()->routeIs('radio.panel*') ? 'active' : '' }}">
                <i class="bi bi-broadcast-pin sb-ico"></i>
                <span>Mi panel Conur TV</span>
            </a>
            @endif
            @if($canContacts)
            <a href="{{ route('contacts.index') }}" class="sb-link {{ request()->routeIs('contacts.*') ? 'active' : '' }}">
                <i class="bi bi-person-lines-fill sb-ico"></i>
                <span>Contactos</span>
            </a>
            @endif
            @if($canContacts)
            <a href="{{ route('forms.index') }}" class="sb-link {{ request()->routeIs('forms.*') ? 'active' : '' }}">
                <i class="bi bi-ui-checks sb-ico"></i>
                <span>Formularios</span>
            </a>
            @endif
            @if($canCampaigns)
            <a href="{{ route('campaigns.index') }}" class="sb-link {{ request()->routeIs('campaigns.*') ? 'active' : '' }}">
                <i class="bi bi-megaphone sb-ico"></i>
                <span>Comunicaciones</span>
            </a>
            @endif
            @if($canMarket)
            <a href="{{ route('market.entrepreneurs.index') }}" class="sb-link {{ request()->routeIs('market.entrepreneurs.*') ? 'active' : '' }}">
                <i class="bi bi-shop-window sb-ico"></i>
                <span>Emprendedores</span>
            </a>
            <a href="{{ route('market.products.index') }}" class="sb-link {{ request()->routeIs('market.products.*') ? 'active' : '' }}">
                <i class="bi bi-basket sb-ico"></i>
                <span>Productos y stock</span>
            </a>
            <a href="{{ route('market.consignments.index') }}" class="sb-link {{ request()->routeIs('market.consignments.*') ? 'active' : '' }}">
                <i class="bi bi-box-arrow-in-down sb-ico"></i>
                <span>Consignaciones</span>
            </a>
            <a href="{{ route('market.cycles.index') }}" class="sb-link {{ request()->routeIs('market.cycles.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-repeat sb-ico"></i>
                <span>Ciclos de pedidos</span>
            </a>
            @endif
            @if($canDocuments)
            <a href="{{ route('documents.index') }}" class="sb-link {{ request()->routeIs('documents.*') ? 'active' : '' }}">
                <i class="bi bi-folder2-open sb-ico"></i>
                <span>Documentos</span>
            </a>
            @endif
            @endif

            @if($canFixedExpenses || $canReports || $canActivityFinance)
            <div class="sb-div"></div>
            <div class="sb-label">Finanzas</div>
            @if($canActivityFinance)
            <a href="{{ route('finance.index') }}" class="sb-link {{ request()->routeIs('finance.*') ? 'active' : '' }}">
                <i class="bi bi-pie-chart sb-ico"></i>
                <span>Talleres y eventos</span>
            </a>
            @endif
            @if($canFixedExpenses)
            <a href="{{ route('fixed-expenses.index') }}" class="sb-link {{ request()->routeIs('fixed-expenses.*') ? 'active' : '' }}">
                <i class="bi bi-cash-stack sb-ico"></i>
                <span>Gastos fijos</span>
            </a>
            @endif
            @if($canReports)
            <a href="{{ route('reports.index') }}" class="sb-link {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                <i class="bi bi-graph-up sb-ico"></i>
                <span>Reportes</span>
            </a>
            @endif
            @endif

            @if(auth()->check())
            <div class="sb-div"></div>
            @if($navUser && $navUser->restaurant_id && ($navUnreadMessages > 0 || $canAgenda || $canContacts || $canMarket || $canDocuments))
            <a href="{{ route('messages.index') }}" class="sb-link {{ request()->routeIs('messages.*') ? 'active' : '' }}">
                <i class="bi bi-chat-dots sb-ico"></i>
                <span>Mensajes</span>
                @if($navUnreadMessages > 0)<span class="sb-badge sb-ba">{{ $navUnreadMessages }}</span>@endif
            </a>
            @endif
            @if($navUser && $navUser->isAdminLevel() && ($canAgenda || $canWorkshops || $canContacts || $canMarket || $canDocuments || $canActivityFinance))
            <a href="{{ route('organization.show') }}" class="sb-link {{ request()->routeIs('organization.*') ? 'active' : '' }}">
                <i class="bi bi-diagram-3 sb-ico"></i>
                <span>Organización y miembros</span>
            </a>
            @endif
            <a href="{{ route('manual') }}" class="sb-link {{ request()->routeIs('manual') ? 'active' : '' }}">
                <i class="bi bi-question-circle sb-ico"></i>
                <span>Manual de uso</span>
            </a>
            @endif

            @if($canConfiguration || $canTutorials || ($navUser && $navUser->isAdminLevel()))
            <div class="sb-div"></div>
            @if($canConfiguration)
            {{--
            <a href="{{ route('configuration.index') }}" class="sb-link {{ request()->routeIs('configuration.*') ? 'active' : '' }}">
                <i class="bi bi-gear sb-ico"></i>
                <span>Configuración</span>
            </a>
            --}}
            @endif
            @if($canTutorials)
            {{--
            <a href="{{ route('tutorials.index') }}" class="sb-link {{ request()->routeIs('tutorials.*') ? 'active' : '' }}">
                <i class="bi bi-journal-bookmark sb-ico"></i>
                <span>Tutoriales</span>
            </a>
            --}}
            @endif
            @if($navUser && $navUser->isAdminLevel())
            {{--
            <a href="{{ route('permissions.index') }}" class="sb-link {{ request()->routeIs('permissions.*') ? 'active' : '' }}">
                <i class="bi bi-shield-lock sb-ico"></i>
                <span>Permisos</span>
            </a>
            --}}
            @endif
            @if($navUser && $navUser->isSuperAdmin())
            <a href="{{ route('module-usage.index') }}" class="sb-link {{ request()->routeIs('module-usage.*') ? 'active' : '' }}">
                <i class="bi bi-speedometer2 sb-ico"></i>
                <span>Monitor de módulos</span>
            </a>
            <a href="{{ route('recuperacion.index') }}" class="sb-link {{ request()->routeIs('recuperacion.*') ? 'active' : '' }}">
                <i class="bi bi-clock-history sb-ico"></i>
                <span>Recuperar pedidos</span>
            </a>
            @endif
            @endif
            @endif
        </nav>

        @auth
        @php
            $roleLabels = \App\Models\User::roleLabels() + ['MANAGER' => 'Manager', 'VENDEDOR' => 'Vendedor'];
            $sidebarRoleLabel = $roleLabels[auth()->user()->role ?? ''] ?? auth()->user()->role;
        @endphp
        <div class="sb-footer">
            <div class="sb-user">
                <div class="sb-av">{{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}</div>
                <div>
                    <div class="sb-un">{{ auth()->user()->name }}</div>
                    <div class="sb-ur">{{ $sidebarRoleLabel }}</div>
                </div>
                <a href="#" class="sb-lo" onclick="event.preventDefault(); document.getElementById('sidebar-logout-form').submit();" title="Cerrar sesión">
                    <svg width="14" height="14" viewBox="0 0 16 16" fill="none"><path d="M10 8H3M6 5l-3 3 3 3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/><path d="M9 4V3a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1h-3a1 1 0 0 1-1-1v-1" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                </a>
            </div>
            <form id="sidebar-logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                @csrf
            </form>
        </div>
        @endauth
    </aside>

    <div class="nova-overlay" id="novaOverlay" onclick="toggleSidebar()"></div>

    <div class="main">
        <header class="topbar">
            <button type="button" class="btn btn-g btn-sm d-md-none me-2" id="novaSidebarToggle" onclick="toggleSidebar()" aria-label="Abrir menú de navegación" aria-controls="novaSidebar" aria-expanded="false">
                <i class="bi bi-list"></i>
            </button>
            <span class="tb-title">@yield('title', 'Conurbania')</span>
            <div class="tb-sp"></div>
            @auth
            @include('layouts.partials.command-search')
            @php
                $headerUnreadCount = auth()->user()->unreadNotifications()->count();
                $headerNotifications = auth()->user()->unreadNotifications()->latest()->limit(5)->get();
            @endphp
            <a href="{{ route('notifications.index') }}" class="btn btn-g btn-sm ds-bell"
               aria-label="{{ $headerUnreadCount > 0 ? 'Notificaciones, '.$headerUnreadCount.' sin leer' : 'Notificaciones' }}" title="Notificaciones">
                <i class="bi bi-bell" aria-hidden="true"></i>
                @if($headerUnreadCount > 0)
                    <span class="ds-bell__count" aria-hidden="true">{{ $headerUnreadCount > 99 ? '99+' : $headerUnreadCount }}</span>
                @endif
            </a>
            @isset($branchSwitcher)
            <a href="{{ route('branch.select') }}" class="btn btn-g btn-sm" title="Cambiar de sucursal">
                <i class="bi bi-shop"></i>
                <span class="d-none d-sm-inline">{{ $branchSwitcher['current']->name }}</span>
                <i class="bi bi-arrow-left-right small"></i>
            </a>
            @endisset
            <button type="button" class="btn btn-g btn-sm" data-tema-toggle aria-pressed="false" aria-label="Modo oscuro" title="Modo oscuro">
                <i class="bi bi-moon-stars" aria-hidden="true"></i>
            </button>
            <span class="tb-badge">{{ strtoupper(auth()->user()->role) }}</span>
            <div class="dropdown flex-shrink-0">
                <a href="#" class="tb-user dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="tb-uav">{{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}</div>
                    <span class="tb-user-label text-truncate">{{ auth()->user()->name }}</span>
                    <i class="bi bi-chevron-down small tb-user-chevron"></i>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><span class="dropdown-item-text small text-muted">Rol: {{ auth()->user()->role }}</span></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="{{ route('notifications.index') }}"><i class="bi bi-bell me-2"></i> Notificaciones</a></li>
                    <li><a class="dropdown-item" href="{{ route('notifications.preferences') }}"><i class="bi bi-sliders me-2"></i> Preferencias de avisos</a></li>
                    <li><a class="dropdown-item" href="#" data-abrir-novedades><i class="bi bi-stars me-2" aria-hidden="true"></i> Novedades</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit" class="dropdown-item">
                                <i class="bi bi-box-arrow-right me-2"></i> Cerrar sesión
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
            @endauth
        </header>

        <div class="page">
            @hasSection('breadcrumbs')
                <div class="ds-page-crumbs">@yield('breadcrumbs')</div>
            @endif
            @yield('content')
        </div>
    </div>
    </div>
    </div><!-- /.layout -->

    <!-- Service worker PWA -->
    <script>
        // Escapa texto antes de meterlo en HTML (por ejemplo en Swal html:).
        // Interruptor de modo oscuro (queda guardado en este dispositivo).
        document.addEventListener('DOMContentLoaded', function () {
            const html = document.documentElement;
            document.querySelectorAll('[data-tema-toggle]').forEach(function (btn) {
                const pintar = function () {
                    const oscuro = html.getAttribute('data-tema') === 'oscuro';
                    btn.setAttribute('aria-pressed', oscuro ? 'true' : 'false');
                    btn.setAttribute('aria-label', oscuro ? 'Modo claro' : 'Modo oscuro');
                    btn.title = oscuro ? 'Modo claro' : 'Modo oscuro';
                    btn.querySelector('i').className = oscuro ? 'bi bi-sun' : 'bi bi-moon-stars';
                };
                pintar();
                btn.addEventListener('click', function () {
                    const oscuro = html.getAttribute('data-tema') !== 'oscuro';
                    if (oscuro) { html.setAttribute('data-tema', 'oscuro'); html.setAttribute('data-bs-theme', 'dark'); }
                    else { html.removeAttribute('data-tema'); html.removeAttribute('data-bs-theme'); }
                    try { localStorage.setItem('tema', oscuro ? 'oscuro' : 'claro'); } catch (e) {}
                    pintar();
                });
            });
        });
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function (e) {
                    console.error('SW registration failed', e);
                });
            });
        }
    </script>

    <!-- Scripts para feedback visual mejorado -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Mostrar toasts para mensajes flash
            @if(session('success'))
                Swal.fire({
                    icon: 'success',
                    title: 'Listo',
                    text: '{{ session('success') }}',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 4000,
                    timerProgressBar: true,
                    background: '#e6ffed',
                    color: '#22565e',
                    iconColor: '#1e8081',
                });
            @endif

            @if(session('error'))
                Swal.fire({
                    icon: 'error',
                    title: 'No se pudo completar',
                    text: '{{ session('error') }}',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 5000,
                    timerProgressBar: true,
                    background: '#ffe6e6',
                    color: '#8a3320',
                    iconColor: '#c94a2d',
                });
            @endif

            @if(session('warning'))
                Swal.fire({
                    icon: 'warning',
                    title: 'Atención',
                    text: '{{ session('warning') }}',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 4000,
                    timerProgressBar: true,
                    background: '#fff3cd',
                    color: '#856404',
                    iconColor: '#c9822d',
                });
            @endif

            @if(session('info'))
                Swal.fire({
                    icon: 'info',
                    title: 'Aviso',
                    text: '{{ session('info') }}',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 4000,
                    timerProgressBar: true,
                    background: '#d1ecf1',
                    color: '#0c5460',
                    iconColor: '#17a2b8',
                });
            @endif

            @if(isset($errors) && $errors->any())
                Swal.fire({
                    icon: 'error',
                    title: 'Revisá estos datos',
                    html: '<ul style="text-align: left; margin: 1rem 0;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>',
                    confirmButtonColor: '#c94a2d',
                    confirmButtonText: 'Entendido',
                    width: '500px',
                });
            @endif
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    {{-- drag-drop + notifications se cargan vía Vite (resources/js/app.js). public/js/* está deprecado. --}}
    
    <!-- UI/UX: Sistema de Toasts y Confirmaciones Mejorado -->
    <script>
        // Helper global para toasts
        window.showToast = function(type, title, message, duration = 4000) {
            const configs = {
                success: {
                    icon: 'success',
                    iconColor: '#1e8081',
                    background: '#e6ffed',
                    color: '#1e8081'
                },
                error: {
                    icon: 'error',
                    iconColor: '#c94a2d',
                    background: '#ffe6e6',
                    color: '#c94a2d'
                },
                warning: {
                    icon: 'warning',
                    iconColor: '#c9822d',
                    background: '#fff3cd',
                    color: '#856404'
                },
                info: {
                    icon: 'info',
                    iconColor: '#17a2b8',
                    background: '#d1ecf1',
                    color: '#0c5460'
                }
            };
            
            const config = configs[type] || configs.info;
            
            Swal.fire({
                icon: config.icon,
                title: title,
                text: message,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: duration,
                timerProgressBar: true,
                background: config.background,
                color: config.color,
                iconColor: config.iconColor,
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', Swal.stopTimer);
                    toast.addEventListener('mouseleave', Swal.resumeTimer);
                }
            });
        };
        
        // Helper global para confirmaciones
        window.showConfirm = function(title, message, confirmText = 'Sí', cancelText = 'Cancelar', confirmColor = '#1e8081') {
            return Swal.fire({
                icon: 'question',
                title: title,
                text: message,
                showCancelButton: true,
                confirmButtonColor: confirmColor,
                cancelButtonColor: '#6c6e75',
                confirmButtonText: confirmText,
                cancelButtonText: cancelText
            });
        };
        
        // Helper para mostrar spinner de carga
        window.showLoading = function(message = 'Cargando...') {
            Swal.fire({
                title: message,
                allowOutsideClick: false,
                allowEscapeKey: false,
                allowEnterKey: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
        };
        
        // Helper para ocultar loading
        window.hideLoading = function() {
            Swal.close();
        };
    </script>
    
    <script>
        // Accesibilidad del menú: el enlace de la sección actual lleva aria-current, y Escape cierra el menú móvil.
        document.querySelectorAll('.sb-link.active').forEach(function (link) { link.setAttribute('aria-current', 'page'); });
        document.addEventListener('keydown', function (event) {
            const sidebar = document.getElementById('novaSidebar');
            if (event.key === 'Escape' && sidebar && sidebar.classList.contains('show')) toggleSidebar();
        });

        function toggleSidebar() {
            const sidebar = document.getElementById('novaSidebar');
            const overlay = document.getElementById('novaOverlay');
            const toggle = document.getElementById('novaSidebarToggle');
            const isOpen = sidebar.classList.toggle('show');
            overlay.classList.toggle('show', isOpen);
            if (toggle) {
                toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                toggle.setAttribute('aria-label', isOpen ? 'Cerrar menú de navegación' : 'Abrir menú de navegación');
            }
            if (isOpen) {
                const firstLink = sidebar.querySelector('.sb-link, a');
                if (firstLink) firstLink.focus();
            } else if (toggle) {
                toggle.focus();
            }
        }

        // Cerrar sidebar en móvil al hacer clic en un enlace
        document.querySelectorAll('#novaSidebar .sb-link').forEach(item => {
            item.addEventListener('click', function() {
                if (window.matchMedia('(max-width: 768px)').matches && document.getElementById('novaSidebar').classList.contains('show')) {
                    setTimeout(toggleSidebar, 150);
                }
            });
        });
    </script>
    <script>
        // ─────────────────────────────────────────────────────────────────────
        // Tutorial interactivo (overlay + tooltips), dinámico por route.
        // ─────────────────────────────────────────────────────────────────────
        document.addEventListener('DOMContentLoaded', function () {
            const routeMeta = document.querySelector('meta[name="route-name"]');
            if (!routeMeta) return;

            const routeName = routeMeta.getAttribute('content');
            if (!routeName) return;

            const params = new URLSearchParams(window.location.search);
            const forceStart = params.get('tutorial') === '1';
            const disable = params.get('tutorial') === '0';
            if (disable) return;

            const storageBase = `interactiveTutorial:${routeName}`;
            const completedKey = `${storageBase}:completed`;
            const stepKey = `${storageBase}:step`;

            const completed = localStorage.getItem(completedKey) === '1';
            const progressStep = parseInt(localStorage.getItem(stepKey) || '0', 10);

            // Si ya lo completó y no pedimos forzar, no mostramos nada.
            if (!forceStart && completed) return;

            fetch(`/tutorials/interactive/steps?route=${encodeURIComponent(routeName)}`)
                .then(r => r.ok ? r.json() : Promise.reject(r))
                .then(payload => {
                    const steps = payload && payload.steps ? payload.steps : [];
                    if (!steps.length) return;
                    const startIndex = forceStart ? 0 : Math.min(progressStep, steps.length - 1);
                    runInteractiveTutorial(steps, startIndex, storageBase);
                })
                .catch(() => {});
        });

        function runInteractiveTutorial(steps, startIndex, storageBase) {
            const completedKey = `${storageBase}:completed`;
            const stepKey = `${storageBase}:step`;

            const overlay = document.createElement('div');
            overlay.className = 'it-overlay';

            const tooltip = document.createElement('div');
            tooltip.className = 'it-tooltip';

            document.body.appendChild(overlay);
            document.body.appendChild(tooltip);

            const state = { i: startIndex, targetEl: null };

            function setProgress(i, completed) {
                localStorage.setItem(stepKey, String(i));
                localStorage.setItem(completedKey, completed ? '1' : '0');
            }

            function clamp(v, min, max) {
                return Math.max(min, Math.min(max, v));
            }

            function positionTooltip(rect, placement) {
                const padding = 12;
                const ttRect = tooltip.getBoundingClientRect();
                const ttW = ttRect.width || 320;
                const ttH = ttRect.height || 140;

                let top = rect.top;
                let left = rect.left;

                if (placement === 'bottom') {
                    top = rect.bottom + 12;
                    left = rect.left + (rect.width - ttW) / 2;
                } else if (placement === 'top') {
                    top = rect.top - ttH - 12;
                    left = rect.left + (rect.width - ttW) / 2;
                } else if (placement === 'right') {
                    top = rect.top + (rect.height - ttH) / 2;
                    left = rect.right + 12;
                } else if (placement === 'left') {
                    top = rect.top + (rect.height - ttH) / 2;
                    left = rect.left - ttW - 12;
                } else {
                    // default bottom
                    top = rect.bottom + 12;
                    left = rect.left + (rect.width - ttW) / 2;
                }

                left = clamp(left, padding, window.innerWidth - ttW - padding);
                top = clamp(top, padding, window.innerHeight - ttH - padding);

                tooltip.style.left = `${left}px`;
                tooltip.style.top = `${top}px`;
            }

            function highlight(el) {
                document.querySelectorAll('.it-highlight').forEach(x => x.classList.remove('it-highlight'));
                if (el) el.classList.add('it-highlight');
            }

            function findTarget(selector) {
                try {
                    return document.querySelector(selector);
                } catch (e) {
                    return null;
                }
            }

            function renderStep(i) {
                if (i < 0 || i >= steps.length) return;

                const step = steps[i];
                const target = findTarget(step.target);

                if (!target) {
                    // Si no existe el target (por permisos/responsive), saltamos.
                    setTimeout(() => {
                        state.i++;
                        if (state.i >= steps.length) {
                            setProgress(steps.length - 1, true);
                            teardown();
                            return;
                        }
                        renderStep(state.i);
                    }, 250);
                    return;
                }

                state.targetEl = target;
                highlight(target);
                const rect = target.getBoundingClientRect();

                tooltip.innerHTML = `
                    <h3>${step.title || ''}</h3>
                    <p>${step.text || ''}</p>
                    <div class="it-actions">
                        <button type="button" class="it-btn it-btn-secondary" data-dir="prev" ${i === 0 ? 'style="visibility:hidden"' : ''}>Anterior</button>
                        <div style="flex:1"></div>
                        <button type="button" class="it-btn it-btn-next" data-dir="next">${(step.next === null || step.next === undefined) ? 'Finalizar' : 'Siguiente'}</button>
                    </div>
                `;

                // Reposicionar luego de renderizar contenido
                requestAnimationFrame(() => positionTooltip(rect, step.placement || 'bottom'));
                setProgress(i, false);
            }

            function teardown() {
                document.querySelectorAll('.it-highlight').forEach(x => x.classList.remove('it-highlight'));
                overlay.remove();
                tooltip.remove();
            }

            overlay.addEventListener('click', function () {
                // Click sobre overlay = cerrar (guarda progreso y permite reanudar)
                setProgress(state.i, false);
                teardown();
            });

            tooltip.addEventListener('click', function (e) {
                const btn = e.target.closest('button[data-dir]');
                if (!btn) return;
                const dir = btn.getAttribute('data-dir');

                if (dir === 'prev') {
                    highlight(null);
                    state.i = Math.max(0, state.i - 1);
                    renderStep(state.i);
                    return;
                }

                // next
                const step = steps[state.i];
                const next = step.next === null || step.next === undefined ? null : step.next;
                if (next === null) {
                    setProgress(state.i, true);
                    teardown();
                    return;
                }
                highlight(null);
                state.i = next;
                renderStep(state.i);
            });

            renderStep(state.i);

            // Recalcular posición al redimensionar
            window.addEventListener('resize', function () {
                if (state.targetEl) positionTooltip(state.targetEl.getBoundingClientRect(), (steps[state.i] && steps[state.i].placement) ? steps[state.i].placement : 'bottom');
            });
        }
    </script>
    @auth
    <button type="button" id="print-bridge-toggle" class="btn btn-sm btn-outline-secondary shadow-sm"
            style="position:fixed;right:12px;bottom:12px;z-index:1080;" title="Imprimir en este equipo los pedidos de la app">
        <i class="bi bi-printer"></i> <span>Impresión</span>
    </button>
    @endauth
    @stack('scripts')
    @auth
        @include('layouts.partials.novedades')
    @endauth
</body>
</html>
