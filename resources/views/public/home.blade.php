@extends('public.layout')

@section('on_home', '1')

@section('styles')
        .hero { position: relative; overflow: hidden; text-align: center; padding: 88px 0 96px; border-bottom: 1px solid var(--line); }
        .hero::before { content: ""; position: absolute; inset: 0; background: radial-gradient(700px 340px at 50% 0, rgba(255,255,255,.08), transparent 70%); pointer-events: none; }
        .hero.bg-claro::before { background: none; }
        .hero__bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .hero.has-image::after { content: ""; position: absolute; inset: 0; background: linear-gradient(180deg, rgba(0,0,0,.55), rgba(0,0,0,.72)); }
        .hero.has-image { --ink: #fff; --muted: rgba(255,255,255,.86); --on-ink: #111; --line-strong: rgba(255,255,255,.55); --hover: rgba(255,255,255,.12); color: #fff; }
        .hero .wrap { position: relative; z-index: 1; }
        .hero__logo { width: min(520px, 86%); height: auto; margin: 0 auto 18px; display: block; }
        .hero h1 { font-size: clamp(2rem, 5.4vw, 3.6rem); font-weight: 900; letter-spacing: -.02em; margin: 0 0 14px; line-height: 1.1; }
        .hero__text { font-size: clamp(1.05rem, 2.2vw, 1.3rem); font-weight: 300; color: var(--muted); max-width: 34em; margin: 0 auto 30px; }
        .hero .actions { display: flex; gap: 12px; justify-content: center; flex-wrap: wrap; }

        .ws-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 18px; }
        .ws { border: 1px solid var(--line); box-shadow: var(--shadow); border-radius: 18px; padding: 22px; display: flex; flex-direction: column; gap: 10px; background: var(--surface); transition: transform .15s, box-shadow .15s, border-color .15s; }
        .ws:hover { transform: translateY(-2px); border-color: var(--line-strong); }
        .ws h3 { margin: 0; font-size: 1.3rem; font-weight: 900; }
        .ws__meta { display: flex; flex-wrap: wrap; gap: 6px; }
        .ws__rows { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; color: var(--muted); font-size: .94rem; }
        .ws__rows i { width: 18px; display: inline-block; color: var(--ink); }
        .ws p { margin: 0; color: var(--muted); font-size: .95rem; }
        .ws .btn { margin-top: auto; align-self: flex-start; padding: 10px 18px; }
        .empty { border: 2px dashed var(--line-strong); border-radius: 18px; padding: 32px; text-align: center; color: var(--muted); }

        .agenda { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
        .agenda li { display: grid; grid-template-columns: 76px 1fr; gap: 18px; align-items: start; padding: 14px 0; border-bottom: 1px solid var(--line); }
        .date { background: var(--ink); color: var(--on-ink); border-radius: 14px; text-align: center; padding: 8px 4px; line-height: 1.1; }
        .date b { display: block; font-size: 1.7rem; font-weight: 900; }
        .date span { font-size: .72rem; text-transform: uppercase; letter-spacing: .1em; }
        .agenda h3 { margin: 0 0 4px; font-size: 1.12rem; }
        .agenda small { color: var(--muted); }
        .agenda p { margin: 6px 0 0; color: var(--muted); }
        .dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 4px; vertical-align: middle; }

        .space-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
        .space-grid article { background: var(--surface); border: 1px solid var(--line); border-radius: 18px; padding: 22px; }
        .space-grid i { font-size: 1.6rem; }
        .space-grid h3 { margin: 10px 0 4px; font-size: 1.08rem; }
        .space-grid p { margin: 0; color: var(--muted); font-size: .94rem; }
        .about { font-size: 1.15rem; max-width: 46em; margin: 28px 0 0; }

        .contact-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
        .contact-grid a, .contact-grid div { display: flex; gap: 12px; align-items: flex-start; padding: 18px; border: 1px solid var(--line); background: var(--surface); border-radius: 16px; text-decoration: none; }
        .contact-grid a:hover { border-color: var(--line-strong); }
        .contact-grid i { font-size: 1.4rem; }
        .contact-grid small { display: block; color: var(--muted); }

        .text-block { max-width: 46em; font-size: 1.08rem; }
        .text-block.is-center { margin: 0 auto; text-align: center; }
        .text-block .btn, .split .btn { margin-top: 22px; }
        .split { display: grid; grid-template-columns: 1fr 1fr; gap: 44px; align-items: center; }
        .split.is-right .split__media { order: 2; }
        .split__media img { width: 100%; border-radius: 20px; display: block; aspect-ratio: 4 / 3; object-fit: cover; border: 1px solid var(--line); }
        .split__body { font-size: 1.06rem; }
        .split__body h2 { margin-bottom: 18px !important; }
        .gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 10px; }
        .gallery a { display: block; border-radius: 14px; overflow: hidden; aspect-ratio: 1; background: var(--surface); }
        .gallery img { width: 100%; height: 100%; object-fit: cover; transition: transform .3s; }
        .gallery a:hover img { transform: scale(1.04); }
        .video { position: relative; aspect-ratio: 16 / 9; border-radius: 18px; overflow: hidden; border: 1px solid var(--line); background: #000; }
        .video iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
        .video-text { margin-top: 18px; max-width: 46em; color: var(--muted); }
        .cta-box { text-align: center; max-width: 40em; margin: 0 auto; }
        .cta-box h2 { margin-bottom: 12px !important; }
        .cta-box .rich { font-size: 1.12rem; color: var(--muted); margin-bottom: 24px; }

        @media (max-width: 820px) { .split { grid-template-columns: 1fr; gap: 24px; } .split.is-right .split__media { order: 0; } }
        @media (max-width: 560px) { .hero { padding: 64px 0 72px; } .hero .btn { width: 100%; } }
@endsection

@section('content')
    @foreach($page['sections'] as $section)
        @continue(! $section['visible'])
        @include('public.sections.'.$section['type'], ['s' => $section['data'], 'sid' => $section['id']])
    @endforeach
@endsection
