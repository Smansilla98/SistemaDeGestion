{{--
  Layout mobile Patuka.
  Se mantiene separado de layouts/app.blade.php a propósito:
  - Bottom navigation + safe-area (iOS notch)
  - Toma de pedidos del salón (mozo) con navegación inferior
  - Menos peso en vistas de salón (mozo) vs shell admin completo
  Comparte tokens Vite (app.css + mobile.css) con la web.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    @php
        $user = auth()->user();
        $role = $user?->role;
        $restaurant = $user ? \App\Models\Restaurant::find($user->restaurant_id) : null;
        $settings = $restaurant?->settings ?? [];
        $colors = \App\Support\Branding::palette(is_array($settings) ? $settings : null);
        $roleLabels = [
            'SUPERADMIN' => 'Superadmin',
            'ADMIN' => 'Administrador',
            'GERENTE' => 'Gerente',
            'SUPERVISOR' => 'Supervisor',
            'CAJERO' => 'Cajero',
            'COCINA' => 'Cocina',
            'MOZO' => 'Mozo',
            'ENCARGADO' => 'Encargado',
        ];
        $roleLabel = $roleLabels[$role ?? ''] ?? ($role ?? 'Usuario');
    @endphp
    <meta charset="UTF-8">
    @include('partials.theme-mode')
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="restaurant-id" content="{{ $user?->restaurant_id }}">
    <meta name="theme-color" content="#f5f3ef">
    <title>@yield('title', 'Gestión Mobile')</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    @include('partials.favicon')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    @include('partials.brand-fonts')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.brand-bootstrap-vars')
    @stack('styles')
    @livewireStyles
</head>
<body class="conurbania-app m-app d-flex flex-column min-vh-100">
    <header class="m-header">
        <div class="m-header-row">
            <div>
                <div class="m-hello">Hola,</div>
                <div class="m-name">{{ $user?->name }}</div>
                <div class="m-meta">{{ $roleLabel }}@if($restaurant) · {{ $restaurant->name }}@endif</div>
            </div>
            <div class="d-flex align-items-center gap-2">
                @hasSection('header-actions')
                    @yield('header-actions')
                @else
                    <a href="{{ route('notifications.index') }}" class="m-icon-btn" aria-label="Notificaciones">
                        <i class="bi bi-bell" aria-hidden="true"></i>
                    </a>
                @endif
                <button type="button" class="m-icon-btn" onclick="patukaTema()" aria-label="Cambiar a modo día o noche">
                    <i class="bi bi-moon-stars tema-ico-noche" aria-hidden="true"></i>
                    <i class="bi bi-sun tema-ico-dia" aria-hidden="true"></i>
                </button>
                <form action="{{ route('logout') }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="m-icon-btn" aria-label="Cerrar sesión">
                        <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
        </div>
    </header>

    <div id="connectionBanner" class="m-connection-banner d-none">
        <div class="alert alert-warning text-center mb-0 py-1 small rounded-0">
            <i class="bi bi-wifi-off me-1" aria-hidden="true"></i>
            Sin conexión — los cambios se guardarán al recuperar señal
        </div>
    </div>

    @if(session('success') || session('error'))
        <div class="position-fixed top-0 start-50 translate-middle-x mt-3 z-3" style="padding-top: env(safe-area-inset-top);">
            <div class="toast show toast-mobile {{ session('success') ? 'bg-success text-white' : 'bg-danger text-white' }}" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body">
                        {{ session('success') ?? session('error') }}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
                </div>
            </div>
        </div>
    @endif

    <main class="m-main flex-grow-1">
        @yield('content')
    </main>

    @php
        $currentRoute = \Illuminate\Support\Facades\Route::currentRouteName();
        $cajaRoute = \Illuminate\Support\Facades\Route::has('m.caja.resumen')
            ? 'm.caja.resumen'
            : 'cash-register.index';

        $bottomNav = [
            [
                'label' => 'Inicio',
                'icon' => 'bi-house-door',
                'route' => 'm.dashboard',
                'active' => $currentRoute === 'm.dashboard',
            ],
            [
                'label' => 'Mesas',
                'icon' => 'bi-grid-3x3-gap',
                'route' => 'tables.index',
                'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'tables.'),
            ],
            [
                'label' => 'Pedidos',
                'icon' => 'bi-receipt',
                'route' => 'm.pedidos.index',
                'active' => is_string($currentRoute) && (
                    str_starts_with($currentRoute, 'm.pedidos.')
                    || str_starts_with($currentRoute, 'orders.')
                ),
            ],
            [
                'label' => 'Caja',
                'icon' => 'bi-cash-coin',
                'route' => $cajaRoute,
                'active' => is_string($currentRoute) && (
                    str_starts_with($currentRoute, 'm.caja.')
                    || str_starts_with($currentRoute, 'cash-register.')
                ),
            ],
            [
                'label' => 'Más',
                'icon' => 'bi-three-dots',
                'route' => 'notifications.index',
                'active' => is_string($currentRoute) && (
                    str_starts_with($currentRoute, 'notifications.')
                    || str_starts_with($currentRoute, 'stock.')
                    || str_starts_with($currentRoute, 'kitchen.')
                ),
            ],
        ];

        // Cocina: priorizar su flujo y no empujar a caja/mesas si no aplica.
        if (($role ?? '') === 'COCINA') {
            $bottomNav = [
                [
                    'label' => 'Cocina',
                    'icon' => 'bi-egg-fried',
                    'route' => 'kitchen.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'kitchen.'),
                ],
                [
                    'label' => 'Pedidos',
                    'icon' => 'bi-receipt',
                    'route' => 'orders.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'orders.'),
                ],
                [
                    'label' => 'Inicio',
                    'icon' => 'bi-house-door',
                    'route' => 'm.dashboard',
                    'active' => $currentRoute === 'm.dashboard',
                ],
            ];
        } elseif (($role ?? '') === 'ADMIN') {
            // ADMIN: control total — accesos directos a ABM
            $bottomNav = [
                [
                    'label' => 'Inicio',
                    'icon' => 'bi-house-door',
                    'route' => 'm.dashboard',
                    'active' => $currentRoute === 'm.dashboard',
                ],
                [
                    'label' => 'Productos',
                    'icon' => 'bi-card-list',
                    'route' => 'products.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'products.'),
                ],
                [
                    'label' => 'Stock',
                    'icon' => 'bi-box-seam',
                    'route' => 'stock.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'stock.'),
                ],
                [
                    'label' => 'Cajas',
                    'icon' => 'bi-cash-coin',
                    'route' => 'cash-register.index',
                    'active' => is_string($currentRoute) && (
                        str_starts_with($currentRoute, 'cash-register.')
                        || str_starts_with($currentRoute, 'm.caja.')
                    ),
                ],
                [
                    'label' => 'Más',
                    'icon' => 'bi-three-dots',
                    'route' => 'notifications.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'notifications.'),
                ],
            ];
        } elseif (in_array($role ?? '', ['GERENTE', 'SUPERADMIN'], true)) {
            // GERENTE/SUPERADMIN: supervisión — panorama, sin foco en ABM
            $bottomNav = [
                [
                    'label' => 'Inicio',
                    'icon' => 'bi-house-door',
                    'route' => 'm.dashboard',
                    'active' => $currentRoute === 'm.dashboard',
                ],
                [
                    'label' => 'Reportes',
                    'icon' => 'bi-graph-up',
                    'route' => 'reports.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'reports.'),
                ],
                [
                    'label' => 'Stock',
                    'icon' => 'bi-box-seam',
                    'route' => 'stock.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'stock.'),
                ],
                [
                    'label' => 'Cajas',
                    'icon' => 'bi-cash-coin',
                    'route' => 'cash-register.index',
                    'active' => is_string($currentRoute) && (
                        str_starts_with($currentRoute, 'cash-register.')
                        || str_starts_with($currentRoute, 'm.caja.')
                    ),
                ],
                [
                    'label' => 'Más',
                    'icon' => 'bi-three-dots',
                    'route' => 'notifications.index',
                    'active' => is_string($currentRoute) && str_starts_with($currentRoute, 'notifications.'),
                ],
            ];
        }
    @endphp

    <nav class="m-bottom-nav mobile-bottom-nav" aria-label="Navegación principal">
        @foreach($bottomNav as $item)
            <a
                href="{{ route($item['route']) }}"
                class="nav-item {{ !empty($item['active']) ? 'active' : '' }}"
                @if(!empty($item['active'])) aria-current="page" @endif
            >
                <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                <span>{{ $item['label'] }}</span>
            </a>
        @endforeach
    </nav>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @livewireScripts
    <script>
        document.querySelectorAll('.toast').forEach(function (toastEl) {
            const t = new bootstrap.Toast(toastEl, { delay: 3000 });
            t.show();
        });

        const banner = document.getElementById('connectionBanner');
        function updateConnectionStatus() {
            if (!navigator.onLine) {
                banner.classList.remove('d-none');
            } else {
                banner.classList.add('d-none');
            }
        }
        window.addEventListener('online', updateConnectionStatus);
        window.addEventListener('offline', updateConnectionStatus);
        updateConnectionStatus();

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function (e) {
                    console.error('SW registration failed', e);
                });
            });
        }
    </script>
    @stack('scripts')
</body>
</html>
