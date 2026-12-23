@php
    $brand = \App\Support\Branding::name();
    $page ??= \App\Support\PublicPage::load($org ?? null);
    $header = $page['header'];
    $footer = $page['footer'];
    $onHome = trim($__env->yieldContent('on_home')) === '1';
    // En la portada los "#ancla" quedan como están; en las demás páginas llevan a la portada.
    $href = fn (?string $url) => $url && str_starts_with($url, '#') && ! $onHome ? route('home').$url : $url;
    $logoDark = asset(config('app.brand.logo'));        // logo blanco, para fondo oscuro
    $logoLight = asset(config('app.brand.logo_light')); // logo negro, para fondo claro
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $brand.' — Espacio cultural')</title>
    <meta name="description" content="@yield('description', $info['about'])">
    <meta name="theme-color" content="#0d0d0d">
    <meta name="color-scheme" content="dark">
    <meta property="og:title" content="@yield('title', $brand.' — Espacio cultural')">
    <meta property="og:description" content="@yield('description', $info['about'])">
    <meta property="og:image" content="{{ asset('icons/icon-512.png') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lato:ital,wght@0,300;0,400;0,700;0,900;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        /* Tema oscuro sutil: carbón (no negro puro), superficies apenas más claras y texto marfil. */
        :root, .bg-oscuro, .bg-negro, .bg-grafito {
            --ink: #f3f1ec; --ink-2: #dcd8d0; --muted: #b3ada3; --on-ink: #111;
            --line: rgba(255,255,255,.10); --line-strong: rgba(255,255,255,.28);
            --surface: #1a1a1a; --surface-2: #222; --field: #141414; --field-border: #6f695f;
            --hover: rgba(255,255,255,.06); --shadow: 0 1px 2px rgba(0,0,0,.4), 0 8px 24px rgba(0,0,0,.35);
            --ok-bg: rgba(46,160,90,.16); --ok-ink: #9fe0b5; --err-bg: rgba(220,70,60,.16); --err-ink: #f3aaa4; --err: #f08a80;
        }
        .bg-claro {
            --ink: #1f1f1f; --ink-2: #333; --muted: #5f5b55; --on-ink: #fff;
            --line: #e6e1d8; --line-strong: #cfc9bf;
            --surface: #fff; --surface-2: #f5f3ef; --field: #fff; --field-border: #948e83;
            --hover: #f0ede7; --shadow: 0 1px 2px rgba(40,32,20,.04), 0 6px 18px rgba(40,32,20,.06);
            --ok-bg: #e6efe9; --ok-ink: #1f4a37; --err-bg: #f8e9e8; --err-ink: #7d1a15; --err: #b3261e;
            background: #f5f3ef; color: var(--ink);
        }
        .bg-oscuro { background: #101010; color: var(--ink); }
        .bg-negro { background: #080808; color: var(--ink); }
        .bg-grafito { background: #171717; color: var(--ink); }

        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0; font-family: 'Lato', system-ui, sans-serif; color: var(--ink); line-height: 1.55;
            background: radial-gradient(1100px 520px at 50% -180px, rgba(255,255,255,.07), transparent 70%), #0d0d0d;
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; }
        img { max-width: 100%; }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 0 20px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 48px; padding: 12px 22px; border-radius: 999px; font: inherit; font-weight: 700; text-decoration: none; border: 2px solid var(--ink); background: var(--ink); color: var(--on-ink); cursor: pointer; transition: background .15s, color .15s, border-color .15s, opacity .15s; }
        .btn:hover { opacity: .88; }
        .btn:focus-visible, a:focus-visible, button:focus-visible { outline: 2px solid var(--ink); outline-offset: 3px; }
        .btn--light, .btn--ghost { background: transparent; color: var(--ink); border-color: var(--line-strong); }
        .btn--light:hover, .btn--ghost:hover { background: var(--hover); border-color: var(--ink); opacity: 1; }

        .nav { position: sticky; top: 0; z-index: 20; background: rgba(13,13,13,.82); backdrop-filter: saturate(1.2) blur(10px); -webkit-backdrop-filter: saturate(1.2) blur(10px); border-bottom: 1px solid var(--line); }
        .nav .wrap { display: flex; align-items: center; gap: 24px; min-height: 64px; }
        .nav__brand { display: inline-flex; align-items: center; gap: 10px; text-decoration: none; font-weight: 900; font-size: 1.05rem; }
        .nav__brand img { height: 44px; width: auto; display: block; }
        .nav__links { display: flex; gap: 22px; margin-left: auto; }
        .nav__links a { text-decoration: none; color: var(--muted); font-weight: 600; padding: 10px 2px; }
        .nav__links a:hover { color: var(--ink); }
        .nav__team { color: var(--ink); text-decoration: none; font-size: .9rem; font-weight: 600; border: 1px solid var(--line-strong); min-height: 40px; display: inline-flex; align-items: center; gap: 6px; padding: 6px 16px; border-radius: 999px; }
        .nav__team:hover { background: var(--hover); }
        .nav__toggle { display: none; margin-left: auto; background: transparent; border: 1px solid var(--line-strong); color: var(--ink); border-radius: 12px; width: 44px; height: 44px; font-size: 1.3rem; cursor: pointer; }
        .nav__links + .nav__team { margin-left: 0; }

        .kicker { text-transform: uppercase; letter-spacing: .14em; font-size: .78rem; font-weight: 700; color: var(--muted); margin: 0 0 8px; }
        section.block { padding: 72px 0; scroll-margin-top: 64px; }
        section.block h2 { font-size: clamp(1.7rem, 3.5vw, 2.4rem); font-weight: 900; letter-spacing: -.01em; margin: 0 0 28px; }
        .alert { border-radius: 14px; padding: 14px 18px; margin: 0 0 20px; display: flex; gap: 10px; align-items: flex-start; }
        .alert--ok { background: var(--ok-bg); color: var(--ok-ink); }
        .alert--err { background: var(--err-bg); color: var(--err-ink); }
        .chip { display: inline-block; font-size: .75rem; font-weight: 700; padding: 3px 10px; border-radius: 999px; border: 1px solid var(--line); background: var(--surface-2); color: var(--ink); }
        .chip--dark { background: var(--ink); color: var(--on-ink); border-color: var(--ink); }
        .rich > :first-child { margin-top: 0; } .rich > :last-child { margin-bottom: 0; }
        .rich a { text-decoration: underline; text-underline-offset: 3px; }

        footer.site-footer { background: #080808; color: var(--muted); border-top: 1px solid var(--line); padding: 44px 0; font-size: .95rem; }
        .site-footer .wrap { display: grid; gap: 22px; }
        .site-footer__top { display: flex; flex-wrap: wrap; gap: 24px; justify-content: space-between; align-items: center; }
        .site-footer img { height: 54px; width: auto; }
        .site-footer a { color: var(--ink); text-decoration: none; }
        .site-footer a:hover { text-decoration: underline; }
        .site-footer nav { display: flex; gap: 18px; flex-wrap: wrap; }
        .site-footer__text { max-width: 40em; }
        .site-footer__copy { font-size: .88rem; border-top: 1px solid var(--line); padding-top: 18px; }

        @media (max-width: 760px) {
            .nav__toggle { display: inline-grid; place-items: center; }
            .nav__links { display: none; position: absolute; top: 100%; left: 0; right: 0; flex-direction: column; gap: 0; background: #0d0d0d; border-bottom: 1px solid var(--line); padding: 8px 16px 16px; }
            .nav.is-open .nav__links { display: flex; }
            .nav__links a { padding: 14px 4px; border-bottom: 1px solid var(--line); }
            .nav__team { margin-left: 0; }
            section.block { padding: 48px 0; }
            .wrap { padding: 0 16px; }
        }
        @yield('styles')
    </style>
</head>
<body>
<header class="nav" id="sec-header">
    <div class="wrap">
        <a href="{{ $onHome ? '#' : route('home') }}" class="nav__brand" aria-label="{{ $brand }}">
            @if($header['show_logo'])<img src="{{ $logoDark }}" alt="{{ $brand }} Espacio Cultural">@endif
            @if($header['brand_text'] !== '')<span>{{ $header['brand_text'] }}</span>@elseif(! $header['show_logo'])<span>{{ $brand }}</span>@endif
        </a>
        @if(count($header['links']))
            <button type="button" class="nav__toggle" aria-label="Abrir menú" aria-expanded="false" onclick="const n=this.closest('.nav');n.classList.toggle('is-open');this.setAttribute('aria-expanded',n.classList.contains('is-open'))"><i class="bi bi-list"></i></button>
            <nav class="nav__links" aria-label="Secciones">
                @foreach($header['links'] as $link)
                    <a href="{{ $href($link['url']) ?: '#' }}" onclick="this.closest('.nav').classList.remove('is-open')">{{ $link['label'] }}</a>
                @endforeach
            </nav>
        @endif
        @if($header['show_team'])
            <a href="{{ route('login') }}" class="nav__team" @if(! count($header['links'])) style="margin-left:auto" @endif><i class="bi bi-person"></i> {{ $header['team_label'] ?: 'Equipo' }}</a>
        @endif
    </div>
</header>

<main>
    @yield('content')
</main>

<footer class="site-footer" id="sec-footer">
    <div class="wrap">
        <div class="site-footer__top">
            @if($footer['show_logo'])<img src="{{ $logoDark }}" alt="{{ $brand }}">@endif
            <nav aria-label="Enlaces del pie">
                @if($footer['show_social'])
                    @if($info['instagram_url'])<a href="{{ $info['instagram_url'] }}" target="_blank" rel="noopener"><i class="bi bi-instagram"></i> {{ '@'.$info['instagram'] }}</a>@endif
                    @if($info['whatsapp_url'])<a href="{{ $info['whatsapp_url'] }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> WhatsApp</a>@endif
                @endif
                @foreach($footer['links'] as $link)
                    <a href="{{ $href($link['url']) ?: '#' }}" @if(str_starts_with((string) $link['url'], 'http')) target="_blank" rel="noopener" @endif>{{ $link['label'] }}</a>
                @endforeach
            </nav>
        </div>
        @if($footer['text'] !== '')<div class="site-footer__text rich">{!! \App\Support\PublicPage::rich($footer['text']) !!}</div>@endif
        @if($footer['copyright'] !== '')<div class="site-footer__copy">{{ str_replace('{año}', date('Y'), $footer['copyright']) }}</div>@endif
    </div>
</footer>
</body>
</html>
