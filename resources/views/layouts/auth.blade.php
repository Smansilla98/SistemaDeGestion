<!DOCTYPE html>
<html lang="es">
<head>
    @php
        // Definir $colors y $fonts PRIMERO para que estén disponibles en todo el layout (evitar "Undefined variable $colors")
        $restaurant = \App\Models\Restaurant::first();
        $settings = $restaurant?->settings ?? [];
        $colors = \App\Support\Branding::palette(is_array($settings) ? $settings : null);
        $fonts = $settings['fonts'] ?? [
            'primary' => 'Inter',
            'secondary' => 'Roboto',
        ];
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Login') - {{ \App\Support\Branding::name() }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="{{ $colors['primary'] }}">
    @include('partials.favicon')
    @if($primaryFont !== $secondaryFont)
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family={{ $primaryFont }}:wght@300;400;500;600;700&family={{ $secondaryFont }}:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @else
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family={{ $primaryFont }}:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    @endif
    
    <style>
        :root {
            /* Paleta personalizable - Colores del restaurante */
            --conurbania-primary: {{ $colors['primary'] }};
            --conurbania-secondary: {{ $colors['secondary'] }};
            --conurbania-accent: {{ $colors['accent'] }};
            --conurbania-dark: #16343b;
            --conurbania-medium: #7b7d84;
            --conurbania-light: #cfcecd;
            --conurbania-success: {{ $colors['primary'] }};
            --conurbania-success-end: {{ $colors['secondary'] }};
            --conurbania-warning: #7b7d84;
            --conurbania-warning-end: {{ $colors['secondary'] }};
            --conurbania-info: {{ $colors['primary'] }};
            --conurbania-info-end: {{ $colors['secondary'] }};
            --conurbania-danger: {{ $colors['accent'] }};
            --conurbania-danger-end: #e67e51;
            --mosaic-bg: linear-gradient(135deg, {{ $colors['primary'] }} 0%, {{ $colors['secondary'] }} 50%, #16343b 100%);
            --mosaic-card-bg: #ffffff;
            --mosaic-text-primary: #1a2326;
            --mosaic-text-secondary: #7b7d84;
            --mosaic-border: #cfcecd;
            
            /* Colores con transparencia */
            --conurbania-primary-10: {{ $primaryRgba10 }};
            --conurbania-primary-30: {{ $primaryRgba30 }};
            --conurbania-secondary-10: {{ $secondaryRgba10 }};
            --conurbania-secondary-30: {{ $secondaryRgba30 }};
            --conurbania-accent-10: {{ $accentRgba10 }};
            
            /* Fuentes personalizables */
            --font-primary: '{{ $fonts['primary'] }}', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-secondary: '{{ $fonts['secondary'] }}', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-primary) !important;
            background: var(--mosaic-bg) !important;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem 1rem;
        }

        .auth-wrap {
            width: 100%;
            max-width: @yield('card-width', '400px');
            margin: 0 auto;
        }

        .auth-card {
            background: var(--mosaic-card-bg);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            border: none;
            overflow: hidden;
            position: relative;
        }

        .auth-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(135deg, var(--conurbania-primary), var(--conurbania-secondary));
        }

        .auth-card .card-body {
            padding: 1.75rem 2rem;
        }

        .auth-logo {
            width: 80px;
            height: 80px;
            margin: 0 auto 1.25rem;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background: linear-gradient(135deg, var(--conurbania-primary-10), var(--conurbania-secondary-10));
            border-radius: 20px;
            padding: 1rem;
        }

        .auth-logo img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }

        .auth-logo i {
            font-size: 3rem;
            color: var(--conurbania-primary);
        }

        .auth-title {
            font-family: var(--font-primary);
            font-weight: 700;
            background: linear-gradient(135deg, var(--conurbania-primary), var(--conurbania-secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
        }

        .auth-tagline,
        .auth-modules,
        .auth-subtitle {
            color: var(--mosaic-text-secondary);
            font-family: var(--font-secondary);
            margin: 0;
            line-height: 1.4;
        }

        .auth-tagline {
            font-size: 0.95rem;
        }

        .auth-modules {
            font-size: 0.8rem;
            margin-top: 0.35rem;
        }

        .auth-subtitle {
            margin-top: 0.6rem;
            font-size: .95rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--mosaic-text-primary);
            font-family: var(--font-primary);
            margin-bottom: 0.35rem;
            font-size: .92rem;
        }

        .form-control,
        .form-select {
            border-radius: 12px;
            border: 2px solid var(--mosaic-border);
            padding: 0.55rem 0.9rem;
            transition: all 0.3s ease;
            font-family: var(--font-secondary);
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--conurbania-primary);
            box-shadow: 0 0 0 3px var(--conurbania-primary-10);
            outline: none;
        }

        .form-check-input:checked {
            background-color: var(--conurbania-primary);
            border-color: var(--conurbania-primary);
        }

        .form-check-input:focus {
            border-color: var(--conurbania-primary);
            box-shadow: 0 0 0 3px var(--conurbania-primary-10);
        }

        .btn {
            border-radius: 12px;
            font-weight: 600;
            padding: 0.6rem 1.25rem;
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            font-family: var(--font-primary);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
        }

        .btn-primary,
        button.btn-primary {
            background: linear-gradient(135deg, var(--conurbania-primary), var(--conurbania-secondary)) !important;
            color: white !important;
        }

        .btn-primary:hover,
        button.btn-primary:hover {
            background: linear-gradient(135deg, var(--conurbania-secondary), var(--conurbania-primary)) !important;
            color: white !important;
        }

        .alert {
            border-radius: 15px;
            border: none;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            padding: .75rem 1rem;
            font-size: .92rem;
        }

        .alert-danger {
            background: linear-gradient(135deg, var(--conurbania-accent-10), rgba(230, 126, 81, 0.1));
            color: var(--conurbania-danger);
            border-left: 4px solid var(--conurbania-danger);
        }

        .alert-success {
            background: linear-gradient(135deg, var(--conurbania-primary-10), var(--conurbania-secondary-10));
            color: var(--conurbania-primary);
            border-left: 4px solid var(--conurbania-primary);
        }

        .text-muted {
            color: var(--mosaic-text-secondary) !important;
            font-family: var(--font-secondary);
        }

        .spinner-border-sm {
            width: 1rem;
            height: 1rem;
            border-width: 0.15em;
        }

        .border-top {
            border-color: var(--mosaic-border) !important;
        }

        .invalid-feedback {
            display: block;
            width: 100%;
            margin-top: 0.25rem;
            font-size: 0.875rem;
            color: var(--conurbania-danger);
        }

        /* Notebooks y pantallas bajas: todo entra sin scroll */
        @media (max-height: 760px) {
            body { padding-top: .75rem; padding-bottom: .75rem; }
            .auth-card .card-body { padding: 1.25rem 1.5rem; }
            .auth-logo { max-width: 160px; }
            .auth-logo img { max-height: 56px !important; }
            .auth-modules { display: none; }
            .auth-card .mb-4 { margin-bottom: .85rem !important; }
        }

        @media (max-width: 768px) {
            .auth-card .card-body {
                padding: 1.5rem 1.1rem;
            }
            .auth-title { font-size: 1.5rem; }
            .container { padding-left: 0.75rem; padding-right: 0.75rem; }
        }
        .auth-card .form-control {
            font-size: 16px;
            min-height: 42px;
        }
    </style>
</head>
<body>
    <div class="auth-wrap">
                <div class="card auth-card">
                    <div class="card-body">
                        <div class="text-center mb-3">
                            <div class="auth-logo">
                                <x-brand-logo :settings="$settings ?? null" variant="auth" max-height="64px" />
                            </div>
                            <h2 class="auth-title">{{ \App\Support\Branding::name() }}</h2>
                            <p class="auth-tagline">{{ \App\Support\Branding::tagline() }}</p>
                            <p class="auth-modules">{{ \App\Support\Branding::modulesLine() }}</p>
                            <p class="auth-subtitle">@yield('subtitle', 'Inicia sesión para continuar')</p>
                        </div>

                        @if(isset($errors) && $errors->any())
                            <div class="alert alert-danger mb-4">
                                @foreach($errors->all() as $error)
                                    <div><i class="bi bi-exclamation-circle"></i> {{ $error }}</div>
                                @endforeach
                            </div>
                        @endif

                        @if(session('success'))
                            <div class="alert alert-success mb-4">
                                <i class="bi bi-check-circle"></i> {{ session('success') }}
                            </div>
                        @endif

                        @yield('content')
                    </div>
                </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
    <script>
        // Integrar SweetAlert2 para mensajes de error
        @if(isset($errors) && $errors->any())
            Swal.fire({
                icon: 'error',
                title: 'Error de Validación',
                html: `{!! implode('<br>', $errors->all()) !!}`,
                confirmButtonColor: 'var(--conurbania-danger)',
            });
        @endif
    </script>
</body>
</html>
