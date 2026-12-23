@extends('layouts.app')

@section('title', 'Editor de la web pública')

@push('styles')
<style>
    .pp { display: grid; grid-template-columns: minmax(0, 500px) minmax(0, 1fr); gap: 24px; align-items: start; }
    .pp > * { min-width: 0; }
    .pp-preview { position: sticky; top: 76px; }
    .pp-frame-wrap { border: 1px solid var(--bs-border-color); border-radius: 14px; overflow: hidden; background: #0d0d0d; height: calc(100vh - 170px); min-height: 520px; display: flex; justify-content: center; }
    .pp-frame-wrap iframe { border: 0; width: 100%; height: 100%; background: #0d0d0d; transition: width .2s; }
    .pp-frame-wrap.is-mobile iframe { width: 390px; border-left: 1px solid #333; border-right: 1px solid #333; }
    .pp-card { border: 1px solid var(--bs-border-color); border-radius: 14px; background: var(--bs-body-bg, #fff); margin-bottom: 0; scroll-margin-top: 80px; }
    .pp-card.is-hidden { opacity: .62; }
    .pp-card.is-frame { border-style: dashed; }
    .pp-card > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 12px; padding: 12px 14px; }
    .pp-card > summary::-webkit-details-marker { display: none; }
    .pp-card[open] > summary { border-bottom: 1px solid var(--bs-border-color); }
    .pp-card__icon { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; background: #1f1f1f; color: #fff; flex: none; font-size: 1.05rem; }
    .pp-card__name { min-width: 0; flex: 1; }
    .pp-card__name strong { display: block; line-height: 1.2; }
    .pp-card__name small { display: block; color: var(--bs-secondary-color); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pp-card__tools { display: flex; gap: 4px; flex: none; }
    .pp-card__tools form { margin: 0; }
    .pp-card__tools .btn { width: 36px; height: 36px; padding: 0; display: inline-grid; place-items: center; }
    .pp-card__body { padding: 16px; }
    .pp-card__help { font-size: .9rem; color: var(--bs-secondary-color); margin-bottom: 14px; }
    .pp-add { display: flex; justify-content: center; padding: 6px 0; position: relative; }
    .pp-add::before { content: ""; position: absolute; left: 0; right: 0; top: 50%; border-top: 1px dashed var(--bs-border-color); }
    .pp-add > details { position: relative; background: var(--bs-body-bg, #f5f3ef); padding: 0 8px; }
    .pp-add summary { list-style: none; cursor: pointer; font-size: .85rem; font-weight: 600; color: var(--bs-secondary-color); padding: 4px 10px; border-radius: 999px; border: 1px solid var(--bs-border-color); background: #fff; }
    .pp-add summary::-webkit-details-marker { display: none; }
    .pp-add summary:hover { color: var(--bs-body-color); }
    .pp-types { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; padding: 10px; margin-top: 8px; width: min(460px, 86vw); background: #fff; border: 1px solid var(--bs-border-color); border-radius: 14px; box-shadow: 0 10px 30px rgba(0,0,0,.12); }
    .pp-types button { text-align: left; border: 1px solid var(--bs-border-color); background: #fff; border-radius: 10px; padding: 10px; display: flex; gap: 10px; align-items: flex-start; font-size: .88rem; }
    .pp-types button:hover { border-color: #1f1f1f; }
    .pp-types i { font-size: 1.15rem; }
    .pp-types small { display: block; color: var(--bs-secondary-color); font-size: .78rem; line-height: 1.3; }
    .pp-thumb { width: 96px; height: 64px; object-fit: cover; border-radius: 8px; border: 1px solid var(--bs-border-color); }
    .pp-gallery { display: grid; grid-template-columns: repeat(auto-fill, minmax(72px, 1fr)); gap: 6px; }
    .pp-gallery__item { position: relative; cursor: pointer; }
    .pp-gallery__item img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 8px; border: 1px solid var(--bs-border-color); }
    .pp-gallery__item input { position: absolute; top: 4px; right: 4px; width: 18px; height: 18px; }
    .pp-gallery__item:has(input:not(:checked)) img { opacity: .3; }
    .pp-rows { display: grid; gap: 8px; }
    .pp-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 6px; padding: 8px; border: 1px solid var(--bs-border-color); border-radius: 10px; }
    .pp-row:has(textarea, input[name$="[text]"]) { grid-template-columns: 140px 1fr; }
    .pp-row input[name$="[text]"] { grid-column: 1 / -1; }
    .pp-list { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0; }
    .pp-card, .pp-add { min-width: 0; }
    @media (max-width: 1280px) {
        .pp { grid-template-columns: 1fr; }
        .pp-preview { position: static; order: -1; }
        .pp-frame-wrap { height: 60vh; min-height: 380px; }
    }
</style>
@endpush

@section('content')
@php
    $label = fn ($s) => $types[$s['type']]['label'];
    $summary = function (array $d) {
        foreach (['title', 'kicker', 'text', 'body', 'url'] as $k) {
            if (! empty($d[$k]) && is_string($d[$k])) { return \Illuminate\Support\Str::limit(strip_tags($d[$k]), 60); }
        }
        return '';
    };
    $openId = old('_section') ?: $open;
@endphp

<div class="row mb-3">
    <div class="col-12">
        <a href="{{ route('configuration.index') }}" class="text-white-50 small"><i class="bi bi-arrow-left"></i> Configuración</a>
        <h1 class="text-white mb-1" style="font-weight: 700; font-size: 2.1rem;"><i class="bi bi-layout-text-window"></i> Página principal</h1>
        <p class="text-white-50 mb-0">Armá la portada de la web por secciones: encabezado, contenido y pie. Abrí una sección para editarla, usá las flechas para ordenarla y el ojo para ocultarla. Los cambios se publican al guardar.</p>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> No se guardó: {{ $errors->first() }}</div>
@endif

<div class="pp" id="sec-top">
    <div class="pp-list">
        {{-- Encabezado --}}
        @include('configuration.public-page._card', ['sid' => 'header', 'def' => $frames['header'], 'data' => $page['header'], 'frame' => true, 'visible' => true, 'first' => true, 'last' => true])

        @include('configuration.public-page._add', ['after' => '__start'])

        @foreach($page['sections'] as $i => $section)
            @include('configuration.public-page._card', [
                'sid' => $section['id'], 'def' => $types[$section['type']], 'type' => $section['type'], 'data' => $section['data'],
                'frame' => false, 'visible' => $section['visible'], 'first' => $i === 0, 'last' => $i === count($page['sections']) - 1,
            ])
            @include('configuration.public-page._add', ['after' => $section['id']])
        @endforeach

        {{-- Pie --}}
        @include('configuration.public-page._card', ['sid' => 'footer', 'def' => $frames['footer'], 'data' => $page['footer'], 'frame' => true, 'visible' => true, 'first' => true, 'last' => true])

        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mt-4">
            <a href="{{ route('configuration.index') }}#web-publica" class="small"><i class="bi bi-telephone"></i> Datos de contacto y presentación</a>
            <form method="POST" action="{{ route('configuration.public-page.reset') }}" onsubmit="return confirm('¿Volver al diseño original? Se pierden los cambios y las fotos que subiste a la página.')">
                @csrf
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-counterclockwise"></i> Volver al diseño original</button>
            </form>
        </div>
    </div>

    <div class="pp-preview">
        <div class="d-flex align-items-center gap-2 mb-2">
            <strong class="me-auto"><i class="bi bi-eye"></i> Vista previa</strong>
            <div class="btn-group btn-group-sm" role="group" aria-label="Tamaño de la vista previa">
                <button type="button" class="btn btn-outline-secondary active" data-size="desktop" title="Computadora"><i class="bi bi-display"></i></button>
                <button type="button" class="btn btn-outline-secondary" data-size="mobile" title="Celular"><i class="bi bi-phone"></i></button>
            </div>
            <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary" title="Abrir la web pública (en una ventana sin sesión iniciada)"><i class="bi bi-box-arrow-up-right"></i></a>
        </div>
        <div class="pp-frame-wrap" id="pp-frame-wrap">
            <iframe id="pp-frame" src="{{ route('configuration.public-page.preview') }}" title="Vista previa de la página principal"></iframe>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const frame = document.getElementById('pp-frame');
    const wrap = document.getElementById('pp-frame-wrap');
    const openId = @json($openId);

    // Lleva la vista previa a la sección y la resalta un momento.
    function focusSection(id) {
        const doc = frame.contentDocument;
        if (!doc) return;
        const el = id === 'header' ? doc.querySelector('header.nav') : id === 'footer' ? doc.querySelector('footer') : doc.querySelector(`[data-sec="${id}"]`);
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        el.style.transition = 'box-shadow .3s';
        el.style.boxShadow = 'inset 0 0 0 3px #f5c542';
        setTimeout(() => { el.style.boxShadow = ''; }, 1400);
    }

    frame.addEventListener('load', () => {
        // Dentro de la vista previa, los links a otras páginas se abren aparte.
        frame.contentDocument?.querySelectorAll('a[href]').forEach((a) => {
            if (!a.getAttribute('href').startsWith('#')) a.target = '_blank';
        });
        if (openId) setTimeout(() => focusSection(openId), 150);
    });

    document.querySelectorAll('.pp-card').forEach((card) => {
        card.addEventListener('toggle', () => { if (card.open) focusSection(card.dataset.sid); });
    });

    document.querySelectorAll('[data-size]').forEach((btn) => btn.addEventListener('click', () => {
        document.querySelectorAll('[data-size]').forEach((b) => b.classList.toggle('active', b === btn));
        wrap.classList.toggle('is-mobile', btn.dataset.size === 'mobile');
    }));

    // Un solo menú de "Agregar sección" abierto a la vez.
    document.querySelectorAll('.pp-add details').forEach((d) => d.addEventListener('toggle', () => {
        if (d.open) document.querySelectorAll('.pp-add details[open]').forEach((o) => { if (o !== d) o.open = false; });
    }));
})();
</script>
@endpush
