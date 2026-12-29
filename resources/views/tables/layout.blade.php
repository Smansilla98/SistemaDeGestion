@extends('layouts.app')

@section('title', 'Plano del salón')

@php
    $authUser = auth()->user();
    $role = $authUser->role ?? '';
    $canTakeOrder = in_array($role, \App\Models\Table::ORDER_TAKER_ROLES, true);
    $canOperate = in_array($role, \App\Policies\TablePolicy::UPDATE_ROLES, true);
    $canEdit = $authUser->can('create', \App\Models\Table::class);
    $statusLabels = ['LIBRE' => 'Libre', 'OCUPADA' => 'Ocupada', 'RESERVADA' => 'Reservada', 'CERRADA' => 'Cerrada'];

    $grid = \App\Support\PlanoSalon::GRILLA;
    $autoPlaced = $plano ? $tables->filter(fn ($t) => $plano->mesas[$t->id]['x'] !== $t->position_x || $plano->mesas[$t->id]['y'] !== $t->position_y)->count() : 0;
    $counts = collect($statusLabels)->map(fn ($l, $s) => $tables->where('status', $s)->count());
@endphp

@push('styles')
<style>
    .pl, #tableActions { --pl-libre: #217a53; --pl-ocupada: #0f4f57; --pl-reservada: #946200; --pl-cerrada: #646d71; }
    .pl-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 1rem; margin-bottom: 1.1rem; }
    .pl-head h1 { color: #fff; font-weight: 800; font-size: clamp(1.6rem, 3vw, 2.3rem); margin: 0; }
    .pl-head p { color: rgba(255,255,255,.85); margin: .25rem 0 0; }
    .pl-head-actions { display: flex; gap: .5rem; flex-wrap: wrap; }
    .pl-btn { border: 0; border-radius: 12px; font-weight: 700; padding: .6rem 1rem; background: rgba(255,255,255,.95); color: var(--conurbania-dark); text-decoration: none; display: inline-flex; align-items: center; gap: .4rem; }
    .pl-btn:hover { background: #fff; color: var(--conurbania-dark); }
    .pl-btn.is-on { background: var(--conurbania-dark); color: #fff; }

    .pl-panel { background: #fff; border-radius: 18px; box-shadow: 0 10px 30px rgba(0,0,0,.12); padding: .9rem 1rem; margin-bottom: 1rem; }
    .pl-tabs { display: flex; gap: .45rem; overflow-x: auto; scrollbar-width: thin; padding-bottom: .15rem; }
    .pl-tab { flex: 0 0 auto; border: 1.5px solid #e2e5e7; background: #fff; color: #33403f; border-radius: 999px; padding: .45rem .95rem; font-weight: 700; font-size: .9rem; text-decoration: none; white-space: nowrap; }
    .pl-tab.is-active { background: var(--conurbania-primary); border-color: var(--conurbania-primary); color: #fff; }
    .pl-legend { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .75rem; }
    .pl-filtro { display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; padding: .4rem .9rem; border: 1.5px solid #d5dddf; border-radius: 999px; background: #fff; color: #33403f; font-weight: 700; font-size: .92rem; }
    .pl-filtro i { width: 14px; height: 14px; border-radius: 5px; }
    .pl-filtro[aria-pressed="true"] { background: var(--conurbania-dark); border-color: var(--conurbania-dark); color: #fff; }
    .pl-buscar { position: relative; flex: 1 1 210px; max-width: 320px; }
    .pl-buscar i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: #4a5b5f; pointer-events: none; }
    .pl-buscar input { width: 100%; min-height: 44px; border: 1.5px solid #d5dddf; border-radius: 999px; padding: .4rem 1rem .4rem 2.5rem; background: #fff; color: #1a2326; }
    .pl-resultado { font-weight: 700; font-size: .92rem; color: #4a5b5f; }
    :is(.pl-filtro, .pl-buscar input, .pl-zoom button, .pl-table, .pl-seat):focus-visible { outline: 3px solid var(--conurbania-primary); outline-offset: 2px; }

    .pl-editbar { display: none; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; background: #fff8e6; border: 1.5px solid #f2d48a; border-radius: 14px; padding: .65rem .9rem; margin-bottom: 1rem; }
    .pl.is-editing .pl-editbar { display: flex; }
    .pl-editbar p { margin: 0; font-weight: 600; color: #6b5212; font-size: .9rem; }
    .pl-editbar .btn { border-radius: 10px; font-weight: 700; }

    .pl-board { background: #fff; border-radius: 24px; box-shadow: 0 10px 30px rgba(0,0,0,.12); padding: .75rem; }
    .pl-zoom { display: flex; align-items: center; justify-content: flex-end; gap: .4rem; margin-bottom: .6rem; }
    .pl-zoom button { min-width: 44px; height: 44px; border: 1.5px solid #d5dddf; border-radius: 999px; background: #fff; color: #33403f; font-weight: 700; padding: 0 .9rem; }
    .pl-zoom output { min-width: 3.4rem; text-align: center; font-weight: 700; color: #4a5b5f; }
    /* Sin alto fijo: el plano se ve completo y nunca corta la última fila. */
    .pl-scroll { overflow-x: auto; overflow-y: hidden; border-radius: 20px; -webkit-overflow-scrolling: touch; background-color: #f3f6f6; }
    .pl-lienzo { margin: 0 auto; overflow: hidden; }
    #plCanvas { position: relative; transform-origin: 0 0; }
    .pl.is-editing #plCanvas { background-image: linear-gradient(to right, rgba(148,163,184,.22) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,.22) 1px, transparent 1px); background-size: {{ $grid }}px {{ $grid }}px; outline: 2px dashed #f2d48a; outline-offset: -2px; }
    .pl-zona { position: absolute; background: #fff; border: 1.5px solid #dde5e6; border-radius: 28px; pointer-events: none; }
    .pl-zona h2 { font-size: 1.25rem !important; font-weight: 800; margin: 0; padding: .6rem 1.25rem; color: #1a2326; }
    .pl-zona small { font-weight: 600; color: #4a5b5f; }
    .pl.is-editing .pl-zona { display: none; }

    .pl-table, .pl-seat { --f: #eef0f1; --b: #9aa4a8; --t: #3d474b; background: var(--f); border: 2px solid var(--b); color: var(--t); }
    .pl-table { position: absolute; border-radius: 18px; padding: 0 .3rem; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; user-select: none; touch-action: manipulation; }
    /* Libre: claro. Ocupada: lleno. Se distinguen aunque no se perciban bien los colores. */
    .libre:is(.pl-table, .pl-seat) { --f: #e4f5ec; --b: #2f8f64; --t: #12512f; }
    .ocupada:is(.pl-table, .pl-seat) { --f: #0f4f57; --b: #0f4f57; --t: #fff; }
    .reservada:is(.pl-table, .pl-seat) { --f: #fff1cf; --b: #b57b00; --t: #5f4100; }
    .cerrada:is(.pl-table, .pl-seat) { border-style: dashed; }
    .pl-table.cuenta { --f: #b45309; --b: #b45309; --t: #fff; }
    .pl-table .s--lugares { font-weight: 600; font-size: .95rem; }
    .pl-table .n { font-size: 1.85rem; font-weight: 900; line-height: 1; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pl-table .n.largo { font-size: 1.1rem; }
    .pl-table .s { font-size: 1.02rem; font-weight: 700; line-height: 1.1; white-space: nowrap; }
    .pl-table .ready { position: absolute; top: -10px; right: -8px; background: #fff; color: #12512f; border: 2px solid #2f8f64; border-radius: 999px; font-size: .78rem; font-weight: 800; padding: .1rem .5rem; }
    .pl-table:hover { filter: brightness(.96); }
    .is-off:is(.pl-table, .pl-seat) { opacity: .22; }
    .pl .pl-card.is-off, .pl .pl-items--barra .is-off { display: none; }
    .pl.is-editing .pl-table.auto { outline: 3px dashed #946200; outline-offset: 3px; }
    .pl.is-editing .pl-table, .pl.is-editing .pl-fixture, .pl.is-editing .pl-sub { cursor: grab; touch-action: none; }
    .pl.is-editing .pl-seat { pointer-events: none; }
    .pl.is-editing .is-dragging { cursor: grabbing; z-index: 50; box-shadow: 0 10px 24px rgba(15,23,42,.28); }

    .pl-fixture { position: absolute; border-radius: 24px; background: linear-gradient(135deg, #262c3b, #22565e); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.05rem; user-select: none; }
    .pl-sub { position: absolute; background: #fff; border: 1.5px solid #dde5e6; border-radius: 24px; padding: 14px; user-select: none; overflow: hidden; }
    .pl-sub-title { font-weight: 800; font-size: 1.05rem; height: 48px; line-height: 1.25; margin-bottom: 8px; color: #1a2326; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pl-sub-title small { font-size: 1rem; font-weight: 600; color: #4a5b5f; }
    .pl-sub-items { display: grid; gap: 8px; justify-content: start; }
    .pl-seat { width: 44px; height: 44px; border-radius: 50%; font-weight: 800; padding: 0; }
    .pl-empty { padding: 3rem 1rem; text-align: center; color: #6c6e75; }

    /* Tres formas de ver las mesas: plano, por tamaño y por estado */
    .pl-tab small { font-weight: 600; font-size: .8rem; }
    .pl-vistas { display: inline-flex; flex-wrap: wrap; gap: .25rem; margin-top: .75rem; padding: .25rem; background: #eef2f3; border-radius: 24px; }
    .pl-vista { border: 0; background: transparent; color: #33403f; border-radius: 999px; padding: .5rem 1rem; min-height: 44px; font-weight: 700; }
    .pl-vista[aria-pressed="true"] { background: #fff; color: var(--conurbania-dark); box-shadow: 0 2px 8px rgba(15,23,42,.16); }
    .pl-vista:focus-visible, .pl-card:focus-visible { outline: 3px solid var(--conurbania-primary); outline-offset: 2px; }
    .pl[data-vista="tamano"] .pl-board, .pl[data-vista="estado"] .pl-board { display: none; }
    .pl-grupo { background: #fff; color: #1a2326; border-radius: 24px; box-shadow: 0 10px 30px rgba(0,0,0,.12); padding: 1rem; min-width: 0; }
    #plRoot .pl-grupo h2 { font-size: 1.1rem; font-weight: 800; margin: 0 0 .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .15rem .5rem; }
    .pl-grupo h2 small { margin-left: auto; white-space: nowrap; font-weight: 600; font-size: .85rem; color: #4a5b5f; }
    .pl-punto { width: 14px; height: 14px; border-radius: 5px; flex: none; background: var(--c); }
    .pl-card { --c: var(--pl-cerrada); border: 0; border-left: 7px solid var(--c); border-radius: 16px; background: #f3f6f6; color: #1a2326; text-align: left; width: 100%; padding: .75rem .85rem; min-height: 64px; }
    .pl-card:hover { background: #e7eeee; }
    .pl-card.libre, .pl-punto.libre { --c: var(--pl-libre); } .pl-card.ocupada, .pl-punto.ocupada { --c: var(--conurbania-primary); }
    .pl-card.reservada, .pl-punto.reservada { --c: var(--pl-reservada); } .pl-card.cuenta, .pl-punto.cuenta { --c: #b45309; } .pl-punto.cerrada { --c: var(--pl-cerrada); }
    .pl-card b { display: block; font-size: 1.15rem; line-height: 1.2; overflow-wrap: anywhere; }
    .pl-card span { display: block; font-size: .9rem; font-weight: 600; color: #4a5b5f; }
    .pl-card .pl-listo { color: #176844; font-weight: 800; }
    .pl[data-vista="tamano"] .pl-grupos { display: grid; gap: 1rem; }
    .pl[data-vista="tamano"] .pl-items { display: grid; grid-template-columns: repeat(auto-fill, minmax(var(--ancho, 150px), 1fr)); gap: .75rem; }
    .pl[data-vista="tamano"] .pl-card b { font-size: 1.5rem; }
    .pl[data-vista="estado"] .pl-grupos { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); gap: 1rem; align-items: start; }
    .pl[data-vista="estado"] .pl-items { display: grid; gap: .6rem; }
    .pl .pl-items--barra { display: flex !important; flex-wrap: wrap; gap: .5rem; }
    .pl .pl-items--barra .pl-seat { width: 48px; height: 48px; }
    .pl .pl-grupos[hidden] { display: none; }
    html[data-tema="oscuro"] :is(.pl-panel, .pl-board, .pl-grupo) { background: var(--osc-panel); color: var(--osc-ink); }
    html[data-tema="oscuro"] .pl-scroll { background-color: var(--osc-bg); }
    html[data-tema="oscuro"] :is(.pl-zona, .pl-sub) { background: var(--osc-panel); border-color: var(--osc-line); }
    html[data-tema="oscuro"] .pl :is(.pl-zona h2, .pl-sub-title) { color: var(--osc-ink); }
    html[data-tema="oscuro"] :is(.pl-zona small, .pl-sub-title small, .pl-resultado, .pl-buscar i, .pl-zoom output, .ta-datos dt, .ta-destinos small) { color: var(--osc-muted) !important; }
    html[data-tema="oscuro"] :is(.pl-filtro, .pl-zoom button, .pl-buscar input) { background: var(--osc-panel-2); border-color: var(--osc-line); color: var(--osc-ink); }
    html[data-tema="oscuro"] .pl-filtro[aria-pressed="true"] { background: #0f6068; border-color: #5cc4d4; }
    html[data-tema="oscuro"] :is(.pl-table, .pl-seat) { --f: #2a3437; --b: #7d8b90; --t: #dfe7e9; }
    html[data-tema="oscuro"] .libre:is(.pl-table, .pl-seat) { --f: #143a29; --b: #48b684; --t: #d6f5e5; }
    html[data-tema="oscuro"] .ocupada:is(.pl-table, .pl-seat) { --f: #bfe6ea; --b: #bfe6ea; --t: #0b3a40; }
    html[data-tema="oscuro"] .reservada:is(.pl-table, .pl-seat) { --f: #4a3500; --b: #e0a526; --t: #ffeec2; }
    html[data-tema="oscuro"] .pl-table.cuenta { --f: #ffb066; --b: #ffb066; --t: #3f1d00; }
    html[data-tema="oscuro"] #tableActions { background: var(--osc-panel); color: var(--osc-ink); }
    html[data-tema="oscuro"] .ta-datos { background: var(--osc-panel-2); }
    html[data-tema="oscuro"] .ta-datos .ta-total { border-color: var(--osc-line); }
    html[data-tema="oscuro"] #tableActions .ta-list :is(a, button):not(.is-main) { background: var(--osc-panel-2); border-color: var(--osc-line); color: var(--osc-ink) !important; }
    html[data-tema="oscuro"] #tableActions .ta-list :is(a, button):not(.is-main) i { color: var(--osc-acento); }
    html[data-tema="oscuro"] .pl-tab:not(.is-active) { background: var(--osc-panel-2); border-color: var(--osc-line); color: var(--osc-ink); }
    html[data-tema="oscuro"] :is(.pl-grupo h2 small, .pl-card span) { color: var(--osc-muted); }
    html[data-tema="oscuro"] body.conurbania-app .page #plRoot .pl-tabs a.pl-tab.is-active, html[data-tema="oscuro"] .pl .pl-tab.is-active small { color: #fff !important; }
    html[data-tema="oscuro"] .pl .pl-tab.is-active { background: #0f5f66; border-color: #0f5f66; }
    html[data-tema="oscuro"] .pl .pl-btn { background: var(--osc-panel-2); color: var(--osc-ink) !important; }
    html[data-tema="oscuro"] .pl-vistas { background: var(--osc-panel-2); }
    html[data-tema="oscuro"] .pl-vista { color: var(--osc-ink); }
    html[data-tema="oscuro"] .pl-vista[aria-pressed="true"] { background: var(--conurbania-primary); color: #fff; }
    html[data-tema="oscuro"] .pl-card { background: var(--osc-panel-2); color: var(--osc-ink); }
    html[data-tema="oscuro"] .pl-card:hover { background: #26363b; }
    html[data-tema="oscuro"] .pl-card .pl-listo { color: #7fe0b0; }

    #tableActions { border: 0; border-radius: 28px 0 0 28px; width: min(400px, 100%); background: #fff; color: #1a2326; }
    #tableActions:focus { outline: none; }
    body:has(#tableActions:is(.show, .showing)) #print-bridge-toggle { display: none; }
    #tableActions .offcanvas-body { padding: 1.25rem; }
    .ta-head { display: flex; align-items: center; gap: .85rem; }
    .ta-num { min-width: 64px; height: 64px; padding: 0 .6rem; border-radius: 20px; display: grid; place-items: center; font-weight: 900; font-size: 1.4rem; color: #fff; background: var(--pl-cerrada); flex: 0 0 auto; }
    .ta-num.libre { background: var(--pl-libre); } .ta-num.ocupada { background: var(--pl-ocupada); } .ta-num.reservada { background: var(--pl-reservada); } .ta-num.cuenta { background: #b45309; }
    .ta-datos { margin: 1rem 0 0; padding: .4rem 1rem; background: #f3f6f6; border-radius: 20px; }
    .ta-datos div { display: flex; justify-content: space-between; gap: 1rem; padding: .5rem 0; }
    .ta-datos dt { font-weight: 600; color: #4a5b5f; } .ta-datos dd { margin: 0; font-weight: 800; text-align: right; overflow-wrap: anywhere; }
    .ta-datos .ta-total { border-top: 1px solid #d5dddf; font-size: 1.15rem; }
    .ta-destinos { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }
    .ta-destinos h3 { grid-column: 1 / -1; font-size: .95rem; font-weight: 800; margin: .75rem 0 0; }
    #tableActions .ta-destinos button { display: block; min-height: 56px; }
    .ta-destinos small { display: block; font-weight: 600; color: #4a5b5f; }
    .ta-list { display: grid; gap: .5rem; margin-top: 1rem; }
    .ta-list a, .ta-list button { display: flex; align-items: center; gap: .75rem; width: 100%; text-align: left; border: 1.5px solid #e6e8ea; background: #fff; border-radius: 999px; padding: .75rem 1.2rem; font-weight: 700; color: #1a2326; text-decoration: none; min-height: 52px; }
    .ta-list a:hover, .ta-list button:hover { border-color: var(--conurbania-primary); }
    .ta-list i { font-size: 1.2rem; color: var(--conurbania-secondary); width: 1.4rem; text-align: center; }
    .ta-list .is-main { background: #0f6068; color: #fff; border: 0; }
    .ta-list .is-main i { color: #fff; }
    @media (max-width: 575.98px) {
        #tableActions { top: auto; bottom: 0; left: 0; right: 0; width: 100%; max-width: none; height: auto; max-height: 88vh; border-radius: 28px 28px 0 0; padding-bottom: env(safe-area-inset-bottom); }
        #tableActions:is(:not(.show):not(.showing), .hiding) { transform: translateY(100%); }
        .pl-buscar { flex-basis: 100%; max-width: none; }
        .pl-head-actions { width: 100%; }
        .pl-head-actions .pl-btn { flex: 1; justify-content: center; }
    }
</style>
@endpush

@section('content')
@include('partials.variant-picker')
<div class="pl" id="plRoot">
    <div class="pl-head">
        <div>
            <h1><i class="bi bi-diagram-3"></i> Plano del salón</h1>
            <p>Tocá una mesa para ver qué podés hacer con ella.</p>
        </div>
        <div class="pl-head-actions">
            <a href="{{ route('tables.index') }}" class="pl-btn"><i class="bi bi-grid-3x3-gap"></i> Ver como lista</a>
            @if($canEdit && $selectedSector)
            <button type="button" class="pl-btn" id="plEditToggle"><i class="bi bi-arrows-move"></i> <span>Editar plano</span></button>
            @endif
        </div>
    </div>

    <div class="pl-panel">
        @if($sectors->isEmpty())
            <p class="mb-0 text-muted">Todavía no hay sectores. {{ $canEdit ? 'Creá uno desde Sectores para empezar a armar el plano.' : '' }}</p>
        @else
        <nav class="pl-tabs" aria-label="Sectores">
            @foreach($sectors as $sector)
            <a href="{{ route('tables.layout', $sector->id) }}" class="pl-tab {{ $selectedSector && $selectedSector->id === $sector->id ? 'is-active' : '' }}" @if($selectedSector && $selectedSector->id === $sector->id) aria-current="page" @endif>{{ $sector->name }} <small>· {{ $sector->lugares }} {{ $sector->lugares === 1 ? 'lugar' : 'lugares' }}</small></a>
            @endforeach
        </nav>
        @if($tables->isNotEmpty())
        <div class="pl-vistas" role="group" aria-label="Forma de ver las mesas">
            <button type="button" class="pl-vista" data-vista="plano" aria-pressed="true"><i class="bi bi-map" aria-hidden="true"></i> Plano</button>
            <button type="button" class="pl-vista" data-vista="tamano" aria-pressed="false"><i class="bi bi-people" aria-hidden="true"></i> Por tamaño</button>
            <button type="button" class="pl-vista" data-vista="estado" aria-pressed="false"><i class="bi bi-kanban" aria-hidden="true"></i> Por estado</button>
        </div>
        @endif
        <div class="pl-legend" role="group" aria-label="Filtrar mesas">
            @foreach(['LIBRE' => 'Libres', 'OCUPADA' => 'Ocupadas', 'RESERVADA' => 'Reservadas', 'CERRADA' => 'Cerradas'] as $clave => $texto)
            <button type="button" class="pl-filtro" data-filtro="{{ $clave }}" aria-pressed="false"><i style="background: var(--pl-{{ strtolower($clave) }})" aria-hidden="true"></i> {{ $texto }} <strong data-count="{{ $clave }}">{{ $counts[$clave] }}</strong></button>
            @endforeach
            <div class="pl-buscar"><i class="bi bi-search" aria-hidden="true"></i><input type="search" id="plBuscar" placeholder="Buscar mesa (ej: 3B)" aria-label="Buscar mesa por número" autocomplete="off"></div>
            <span class="pl-resultado" id="plResultado" role="status"></span>
        </div>
        @endif
    </div>

    @if($selectedSector)
    @if($canEdit)
    <div class="pl-editbar" role="region" aria-label="Edición del plano">
        <p><i class="bi bi-hand-index"></i> Arrastrá mesas, barras y escenario. Se acomodan a la grilla.
            @if($autoPlaced)<br><small>{{ $autoPlaced }} {{ $autoPlaced === 1 ? 'mesa no tenía' : 'mesas no tenían' }} lugar o se superponían, y se ubicaron solas (borde punteado). Guardá para fijarlas.</small>@endif
        </p>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="plAuto"><i class="bi bi-grid"></i> Ordenar automáticamente</button>
            <button type="button" class="btn btn-light btn-sm" id="plCancel">Cancelar</button>
            <button type="button" class="btn btn-primary btn-sm" id="plSave"><i class="bi bi-check2"></i> Guardar plano</button>
        </div>
    </div>
    @endif

    @php
        $subsectors = $selectedSector->subsectors ?? collect();
    @endphp
    <div class="pl-grupos" id="plGrupos" hidden></div>
    @php $caja = fn (array $c) => "left: {$c['x']}px; top: {$c['y']}px; width: {$c['w']}px; height: {$c['h']}px;"; @endphp
    <div class="pl-board">
        <div class="pl-zoom" role="group" aria-label="Tamaño del plano">
            <button type="button" data-zoom="-1" aria-label="Alejar"><i class="bi bi-dash-lg" aria-hidden="true"></i></button>
            <output id="plZoom">100%</output>
            <button type="button" data-zoom="1" aria-label="Acercar"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
            <button type="button" data-zoom="0"><i class="bi bi-arrows-angle-contract" aria-hidden="true"></i> Centrar</button>
        </div>
        <div class="pl-scroll" id="plScroll" tabindex="0" role="region" aria-label="Plano de {{ $selectedSector->name }}">
          <div class="pl-lienzo" id="plLienzo">
            <div id="plCanvas" data-grid="{{ $grid }}" data-ancho="{{ $plano->ancho }}" data-alto="{{ $plano->alto }}" data-inicio-mesas="{{ $plano->inicioMesas }}" style="width: {{ $plano->ancho }}px; height: {{ $plano->alto }}px;">
                @if($plano->zona)
                <div class="pl-zona" style="{{ $caja($plano->zona) }}"><h2>{{ $selectedSector->name }} <small>· {{ $tables->count() }} {{ $tables->count() === 1 ? 'mesa' : 'mesas' }}</small></h2></div>
                @endif
                @if($plano->escenario)
                <div class="pl-fixture pl-drag" data-kind="fixture" data-id="stage" style="{{ $caja($plano->escenario) }}">
                    <span><i class="bi bi-music-note-beamed"></i> Escenario</span>
                </div>
                @endif

                @foreach($subsectors as $subsector)
                @php $nombreBarra = is_numeric($subsector->name) ? 'Barra '.$subsector->name : $subsector->name; @endphp
                <div class="pl-sub pl-drag" data-kind="subsector" data-id="{{ $subsector->id }}" style="{{ $caja($plano->barras[$subsector->id]) }}">
                    <div class="pl-sub-title">{{ $nombreBarra }}<small class="d-block">{{ $subsector->items->count() }} {{ $subsector->items->count() === 1 ? 'lugar' : 'lugares' }}</small></div>
                    <div class="pl-sub-items" style="grid-template-columns: repeat({{ \App\Support\PlanoSalon::medidaBarra($subsector->items->count())['columnas'] }}, 44px)">
                        @foreach($subsector->items as $item)
                        <button type="button" class="pl-seat {{ strtolower($item->status) }}"
                                data-seat-id="{{ $item->id }}" data-seat-label="{{ $nombreBarra }} · {{ $item->name }}" data-seat-status="{{ $item->status }}"
                                title="{{ $item->name }} · {{ $statusLabels[$item->status] ?? $item->status }}"
                                aria-label="{{ $nombreBarra }} {{ $item->name }}, {{ $statusLabels[$item->status] ?? $item->status }}">{{ $item->position }}</button>
                        @endforeach
                    </div>
                </div>
                @endforeach

                @forelse($tables as $table)
                @php
                    $lugar = $plano->mesas[$table->id];
                    $status = $table->status;
                    $session = $table->currentSession;
                    $order = $table->currentOrder;
                    $isAuto = $lugar['x'] !== $table->position_x || $lugar['y'] !== $table->position_y;
                    $corta = $etiquetas[$table->id];
                    $label = \App\Support\EtiquetaMesa::conMesa($corta);
                    $canUpdateThis = $canOperate && $authUser->can('update', $table);
                @endphp
                <button type="button" class="pl-table pl-drag {{ strtolower($status) }} {{ $status === 'OCUPADA' && $session?->bill_requested_at ? 'cuenta' : '' }} {{ $isAuto && $canEdit ? 'auto' : '' }}"
                        data-kind="table" data-id="{{ $table->id }}"
                        style="{{ $caja($lugar) }}"
                        data-label="{{ $label }}"
                        data-numero="{{ $corta }}"
                        data-nombre="{{ $table->number }}"
                        data-status="{{ $status }}"
                        data-status-label="{{ $statusLabels[$status] ?? $status }}"
                        data-pidio-cuenta="{{ $status === 'OCUPADA' && $session?->bill_requested_at ? '1' : '0' }}"
                        @if($canOperate && $status === 'OCUPADA') data-bill-url="{{ route('tables.bill-request', $table) }}" @endif
                        data-capacity="{{ $table->capacity }}"
                        data-waiter="{{ $session?->waiter?->name }}"
                        data-since="{{ $status === 'OCUPADA' ? $session?->started_at?->toIso8601String() : '' }}"
                        data-total="{{ $order && (float) $order->total > 0 ? '$'.number_format((float) $order->total, 2, ',', '.') : '' }}"
                        @if($canTakeOrder && in_array($status, ['LIBRE', 'OCUPADA', 'RESERVADA'], true)) data-order-url="{{ route('tables.orders.store', $table) }}" @endif
                        @if($status === 'OCUPADA') data-orders-url="{{ route('tables.orders', $table) }}" @endif
                        @if($canUpdateThis)
                            data-can-status="1"
                            data-edit-url="{{ route('tables.edit', $table) }}"
                            @if($status === 'OCUPADA') data-close-url="{{ route('tables.show-close', $table) }}" data-move-url="{{ route('tables.transfer', $table) }}" @endif
                            @if($status === 'LIBRE') data-reserve-url="{{ route('tables.reserve', $table) }}" @endif
                        @endif
                        aria-label="{{ $label }}, {{ $statusLabels[$status] ?? $status }}, {{ $table->capacity }} lugares">
                    @if($order && $order->status === \App\Models\Order::STATUS_LISTO)<span class="ready">Listo</span>@endif
                    <span class="n {{ mb_strlen($corta) > 4 ? 'largo' : '' }}">{{ $corta }}</span>
                    <span class="s">{{ $status === 'OCUPADA' && $session?->bill_requested_at ? 'Cuenta' : ($statusLabels[$status] ?? $status) }}</span>
                    <span class="s s--lugares">{{ $table->capacity }} {{ $table->capacity === 1 ? 'lugar' : 'lugares' }}</span>
                </button>
                @empty
                <div class="pl-empty">
                    <i class="bi bi-grid-3x3-gap" style="font-size: 2rem; opacity: .4"></i>
                    <p class="mt-2 mb-0">Este sector no tiene mesas todavía.@if($canEdit) Creálas desde <a href="{{ route('tables.index') }}">Mesas → Nueva mesa</a>.@endif</p>
                </div>
                @endforelse
            </div>
          </div>
        </div>
    </div>
    <script type="application/json" id="plLibres">@json($libres)</script>
    @endif
</div>

{{-- Ficha de una mesa: datos y accesos directos (en el celular sube desde abajo) --}}
<div class="offcanvas offcanvas-end" id="tableActions" tabindex="-1" aria-labelledby="taTitle">
    <div class="offcanvas-body">
        <div class="ta-head">
            <div class="ta-num" id="taNum" aria-hidden="true"></div>
            <h2 class="h4 mb-0 fw-bold flex-grow-1" id="taTitle"></h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
        </div>
        <dl class="ta-datos" id="taDatos"></dl>
        <div class="ta-list" id="taList"></div>
    </div>
</div>
<form method="POST" id="moverForm" hidden>
    @csrf
    <input type="hidden" name="target_table_id">
    <input type="hidden" name="return_to" value="{{ request()->getPathInfo() }}">
</form>

@if($canOperate)
    @include('tables.partials.status-modal')
@endif
@if($canTakeOrder)
    @include('tables.partials.order-modal')
@endif

<script>
(function () {
    const root = document.getElementById('plRoot');
    const canvas = document.getElementById('plCanvas');
    if (!canvas) return;
    const GRID = Number(canvas.dataset.grid) || 24;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let editing = false;

    const elapsed = (iso) => {
        if (!iso) return '';
        const m = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60000));
        return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')} min`;
    };

    // ===== Modo servicio: acciones de la mesa =====
    const actionsModal = () => bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('tableActions'));
    function openActions(t) {
        const d = t.dataset;
        const num = document.getElementById('taNum');
        num.textContent = d.numero;
        num.className = 'ta-num ' + (d.pidioCuenta === '1' ? 'cuenta' : d.status.toLowerCase());
        document.getElementById('taTitle').textContent = d.label;
        const datos = [
            ['Estado', d.pidioCuenta === '1' ? 'Pidió la cuenta' : d.statusLabel],
            ['Lugares', d.capacity],
            ['Mozo', d.waiter],
            ['Tiempo', elapsed(d.since)],
            // El plano usa una etiqueta corta; en tickets y pedidos sigue el nombre cargado.
            ['En tickets figura como', d.nombre.trim() !== d.numero ? d.nombre : ''],
            ['Total', d.total, 'ta-total'],
        ];
        document.getElementById('taDatos').innerHTML = datos.filter((x) => x[1])
            .map(([k, v, c]) => `<div class="${c || ''}"><dt>${esc(k)}</dt><dd>${esc(v)}</dd></div>`).join('');
        const items = [];
        if (d.orderUrl) items.push(`<button type="button" class="is-main" data-act="order"><i class="bi bi-plus-lg"></i>${d.status === 'OCUPADA' ? 'Agregar al pedido' : 'Tomar pedido'}</button>`);
        if (d.ordersUrl) items.push(`<a href="${esc(d.ordersUrl)}"><i class="bi bi-receipt"></i>Ver pedidos</a>`);
        if (d.closeUrl) items.push(`<a href="${esc(d.closeUrl)}"><i class="bi bi-cash-coin"></i>Cobrar y cerrar</a>`);
        if (d.moveUrl) items.push('<button type="button" data-act="move"><i class="bi bi-arrow-right-circle"></i>Mover a otra mesa</button>');
        if (d.billUrl) items.push(`<button type="button" data-act="bill"><i class="bi bi-receipt-cutoff"></i>${d.pidioCuenta === '1' ? 'Quitar pedido de cuenta' : 'Pidió la cuenta'}</button>`);
        if (d.canStatus) items.push(`<button type="button" data-act="status"><i class="bi bi-arrow-left-right"></i>Cambiar estado</button>`);
        if (d.reserveUrl) items.push(`<a href="${esc(d.reserveUrl)}"><i class="bi bi-calendar-check"></i>Reservar</a>`);
        if (d.editUrl) items.push(`<a href="${esc(d.editUrl)}"><i class="bi bi-pencil"></i>Editar mesa</a>`);
        document.getElementById('taList').innerHTML = items.join('') || '<p class="text-muted mb-0 mt-2">Solo lectura para tu rol.</p>';
        document.getElementById('taList').onclick = (e) => {
            const act = e.target.closest('[data-act]')?.dataset.act;
            if (!act) return;
            if (act === 'move') return elegirDestino(d);
            actionsModal().hide();
            if (act === 'order' && window.TakeOrder) window.TakeOrder.open(d.orderUrl, d.label);
            if (act === 'bill') {
                fetch(d.billUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then((res) => { if (!res.ok) throw new Error(); window.location.reload(); })
                    .catch(() => alert('No se pudo actualizar la cuenta de la mesa.'));
            }
            if (act === 'status' && window.openChangeStatusModal) window.openChangeStatusModal(d.id, d.status, Number(d.capacity), d.status === 'LIBRE' ? 'OCUPADA' : 'LIBRE');
        };
        actionsModal().show();
    }

    // Segundo paso de la ficha: a qué mesa libre pasa la cuenta.
    function elegirDestino(d) {
        const lista = document.getElementById('taList');
        const libres = JSON.parse(document.getElementById('plLibres').textContent);
        const nombre = (m) => (/^\d/.test(m.etiqueta) ? `Mesa ${m.etiqueta}` : m.etiqueta);
        let sector = null;
        const opciones = libres.map((m) => {
            const titulo = m.sector !== sector ? `<h3>${esc(m.sector)}</h3>` : '';
            sector = m.sector;
            return `${titulo}<button type="button" data-destino="${m.id}">${esc(nombre(m))}<small>${lugares(m.lugares)}</small></button>`;
        }).join('');
        lista.innerHTML = `<button type="button" data-volver><i class="bi bi-arrow-left"></i>Volver</button>
            <p class="mb-0 fw-bold">¿A qué mesa pasa la cuenta de ${esc(d.label)}?</p>
            ${opciones ? `<div class="ta-destinos">${opciones}</div>` : '<p class="mb-0">No hay mesas libres en este momento.</p>'}`;
        lista.querySelector('[data-volver]').focus();
        lista.onclick = (e) => {
            if (e.target.closest('[data-volver]')) return openActions({ dataset: d });
            const boton = e.target.closest('[data-destino]');
            if (!boton) return;
            const m = libres.find((x) => String(x.id) === boton.dataset.destino);
            actionsModal().hide();
            Swal.fire({
                icon: 'question', title: `¿Pasar ${d.label} a ${nombre(m)}?`,
                text: `Se mudan los pedidos abiertos y la cuenta. ${d.label} queda libre.${m.lugares < Number(d.capacity) ? ` Ojo: ${nombre(m)} tiene menos lugares (${m.lugares}).` : ''}`,
                showCancelButton: true, confirmButtonText: 'Sí, mover', cancelButtonText: 'Cancelar', reverseButtons: true,
            }).then((r) => {
                if (!r.isConfirmed) return;
                const f = document.getElementById('moverForm');
                f.action = d.moveUrl;
                f.elements.target_table_id.value = m.id;
                f.submit();
            });
        };
    }

    const alTocar = (e) => {
        if (editing) return;
        const t = e.target.closest('.pl-table, .pl-card');
        if (t) return openActions(t);
        const seat = e.target.closest('.pl-seat');
        if (seat && window.TakeOrder && ['LIBRE', 'OCUPADA'].includes(seat.dataset.seatStatus)) {
            window.TakeOrder.open(`/tables/subsector-items/${seat.dataset.seatId}/orders`, seat.dataset.seatLabel);
        }
    };
    canvas.addEventListener('click', alTocar);

    // ===== Formas de ver: plano, por tamaño y por estado =====
    // Las tarjetas salen de las mesas del plano, así las acciones y la actualización en vivo son las mismas.
    const grupos = document.getElementById('plGrupos');
    grupos.addEventListener('click', alTocar);
    const VISTAS = ['plano', 'tamano', 'estado'];
    const CLAVE_VISTA = 'plano-vista';
    let vista = 'plano';
    const lugares = (n) => `${n} ${n === 1 ? 'lugar' : 'lugares'}`;
    const cap = (t) => Number(t.dataset.capacity) || 0;
    const porTamano = (a, b) => cap(b) - cap(a) || a.dataset.label.localeCompare(b.dataset.label, 'es', { numeric: true });
    const porEspera = (a, b) => (a.dataset.since || '9').localeCompare(b.dataset.since || '9') || porTamano(a, b);
    const esCuenta = (t) => t.dataset.pidioCuenta === '1';
    const esEstado = (s) => (t) => t.dataset.status === s && !esCuenta(t);

    function tarjeta(t) {
        const d = t.dataset;
        const c = document.createElement('button');
        c.type = 'button';
        Object.assign(c.dataset, d);
        c.className = `pl-card ${esCuenta(t) ? 'cuenta' : d.status.toLowerCase()}`;
        const estado = esCuenta(t) ? 'Pidió la cuenta' : d.statusLabel;
        const detalle = [d.waiter, elapsed(d.since), d.total].filter(Boolean).join(' · ');
        const lineas = vista === 'estado' ? [lugares(cap(t)), detalle] : [lugares(cap(t)), estado];
        c.innerHTML = `<b>${esc(vista === 'estado' ? d.label : d.numero)}</b>`
            + lineas.filter(Boolean).map((l) => `<span>${esc(l)}</span>`).join('')
            + (t.querySelector('.ready') ? '<span class="pl-listo">Pedido listo</span>' : '');
        c.setAttribute('aria-label', [d.label, estado, ...lineas.filter((l) => l && l !== estado), t.querySelector('.ready') ? 'pedido listo' : ''].filter(Boolean).join(', '));
        return c;
    }

    function dibujarGrupos() {
        grupos.hidden = vista === 'plano';
        if (vista === 'plano') return grupos.replaceChildren();
        const enfocada = grupos.contains(document.activeElement) ? document.activeElement.dataset.id : null;
        const mesas = [...canvas.querySelectorAll('.pl-table')];
        const definicion = vista === 'tamano'
            ? [
                { titulo: 'Grandes (6 lugares o más)', filtro: (t) => cap(t) >= 6, ancho: '210px' },
                { titulo: 'Medianas (3 a 5 lugares)', filtro: (t) => cap(t) >= 3 && cap(t) < 6, ancho: '140px' },
                { titulo: 'Chicas (1 o 2 lugares)', filtro: (t) => cap(t) < 3, ancho: '120px' },
            ]
            : [
                { titulo: 'Pidieron la cuenta', punto: 'cuenta', filtro: esCuenta, orden: porEspera },
                { titulo: 'Ocupadas', punto: 'ocupada', filtro: esEstado('OCUPADA'), orden: porEspera },
                { titulo: 'Reservadas', punto: 'reservada', filtro: esEstado('RESERVADA') },
                { titulo: 'Libres', punto: 'libre', filtro: esEstado('LIBRE') },
                { titulo: 'Cerradas', punto: 'cerrada', filtro: esEstado('CERRADA') },
            ];
        const seccion = (titulo, resumen, punto) => {
            const s = document.createElement('section');
            s.className = 'pl-grupo';
            s.innerHTML = `<h2>${punto ? `<i class="pl-punto ${punto}" aria-hidden="true"></i>` : ''}${esc(titulo)} <small>${esc(resumen)}</small></h2><div class="pl-items"></div>`;
            return s;
        };
        const secciones = [];
        definicion.forEach((g) => {
            const suyas = mesas.filter(g.filtro).sort(g.orden || porTamano);
            if (!suyas.length) return;
            const s = seccion(g.titulo, `${suyas.length} ${suyas.length === 1 ? 'mesa' : 'mesas'} · ${lugares(suyas.reduce((n, t) => n + cap(t), 0))}`, g.punto);
            if (g.ancho) s.style.setProperty('--ancho', g.ancho);
            s.lastElementChild.append(...suyas.map(tarjeta));
            secciones.push(s);
        });
        canvas.querySelectorAll('.pl-sub').forEach((b) => {
            const asientos = [...b.querySelectorAll('.pl-seat')];
            if (!asientos.length) return;
            const s = seccion(b.querySelector('.pl-sub-title').firstChild.textContent.trim(), lugares(asientos.length));
            s.lastElementChild.classList.add('pl-items--barra');
            s.lastElementChild.append(...asientos.map((a) => a.cloneNode(true)));
            secciones.push(s);
        });
        grupos.replaceChildren(...secciones);
        if (enfocada) grupos.querySelector(`[data-id="${enfocada}"]`)?.focus();
    }

    // ===== Filtro por estado y buscador =====
    let filtro = null;
    const buscador = document.getElementById('plBuscar');
    const limpio = (t) => String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/^mesa\s*/, '').trim();
    function coincide(t, q) {
        const d = t.dataset;
        if (filtro && d.status !== filtro) return false;
        if (!q) return true;
        const n = limpio(d.numero);
        // «3» trae la 3 y sus bis, no la 30.
        return /^\d+$/.test(q) ? (n.match(/^\d+/) || [])[0] === q : n.startsWith(q) || limpio(d.nombre).includes(q);
    }
    function filtrar() {
        const q = limpio(buscador?.value);
        const mesas = [...canvas.querySelectorAll('.pl-table')];
        const quedan = mesas.filter((t) => coincide(t, q));
        [...mesas, ...grupos.querySelectorAll('.pl-card')].forEach((t) => t.classList.toggle('is-off', !coincide(t, q)));
        root.querySelectorAll('.pl-seat').forEach((a) => a.classList.toggle('is-off', !!q || (!!filtro && a.dataset.seatStatus !== filtro)));
        grupos.querySelectorAll('.pl-grupo').forEach((g) => { g.hidden = !g.querySelector('.pl-items > :not(.is-off)'); });
        document.querySelectorAll('[data-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.filtro === filtro)));
        document.getElementById('plResultado').textContent = !filtro && !q ? ''
            : quedan.length === 0 ? 'Ninguna mesa coincide' : `${quedan.length} ${quedan.length === 1 ? 'mesa' : 'mesas'}`;
        return quedan;
    }
    document.querySelectorAll('[data-filtro]').forEach((b) => b.addEventListener('click', () => {
        filtro = filtro === b.dataset.filtro ? null : b.dataset.filtro;
        filtrar();
    }));
    const mostrar = (t) => (vista === 'plano' ? t : grupos.querySelector(`[data-id="${t.dataset.id}"]`))?.scrollIntoView({ block: 'center', inline: 'center' });
    buscador?.addEventListener('input', () => { const q = filtrar(); if (buscador.value.trim() && q.length) mostrar(q[0]); buscador.focus({ preventScroll: true }); });
    buscador?.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { buscador.value = ''; filtrar(); }
        if (e.key !== 'Enter' || editing || !buscador.value.trim()) return;
        const q = filtrar();
        const exacta = q.find((t) => limpio(t.dataset.numero) === limpio(buscador.value)) || (q.length === 1 ? q[0] : null);
        if (exacta) openActions(exacta);
    });

    // ===== Zoom: entra a lo ancho; «Centrar» vuelve a ese tamaño =====
    const scroll = document.getElementById('plScroll');
    const lienzo = document.getElementById('plLienzo');
    let zoom = 1, zoomManual = false;
    const medida = () => ({ w: parseFloat(canvas.style.width), h: parseFloat(canvas.style.height) });
    // En el celular no se achica tanto como para que las mesas no se puedan leer ni tocar.
    const zoomJusto = () => Math.min(1.3, Math.max(window.innerWidth >= 992 ? .62 : .8, scroll.clientWidth / medida().w));
    function aplicarZoom(z) {
        if (!scroll.clientWidth) return; // Plano oculto (otra vista).
        zoom = Math.min(1.8, Math.max(.5, z));
        const { w, h } = medida();
        canvas.style.transform = `scale(${zoom})`;
        lienzo.style.width = `${Math.floor(w * zoom)}px`;
        lienzo.style.height = `${Math.ceil(h * zoom)}px`;
        document.getElementById('plZoom').textContent = `${Math.round(zoom * 100)}%`;
    }
    const centrar = () => { zoomManual = false; aplicarZoom(zoomJusto()); scroll.scrollLeft = 0; };
    document.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => {
        const paso = Number(b.dataset.zoom);
        if (!paso) return centrar();
        zoomManual = true;
        aplicarZoom(zoom + paso * .15);
    }));
    new ResizeObserver(() => aplicarZoom(zoomManual ? zoom : zoomJusto())).observe(scroll);

    function verComo(nueva, recordar) {
        vista = VISTAS.includes(nueva) ? nueva : 'plano';
        root.dataset.vista = vista;
        document.querySelectorAll('[data-vista][aria-pressed]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.vista === vista)));
        dibujarGrupos();
        filtrar();
        if (recordar) { try { localStorage.setItem(CLAVE_VISTA, vista); } catch (e) { /* sin almacenamiento: no se recuerda */ } }
    }
    const botonesVista = document.querySelectorAll('.pl-vista');
    if (botonesVista.length) {
        let guardada = null;
        try { guardada = localStorage.getItem(CLAVE_VISTA); } catch (e) { /* idem */ }
        verComo(guardada, false);
    }
    @unless($canEdit)
    botonesVista.forEach((b) => b.addEventListener('click', () => verComo(b.dataset.vista, true)));
    @endunless

    // ===== Actualización en vivo (solo en modo servicio) =====
    async function refresh() {
        if (editing) return;
        try {
            const res = await fetch(window.location.href, { credentials: 'same-origin' });
            if (!res.ok || res.redirected) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const fresh = doc.getElementById('plCanvas');
            if (fresh && !editing) {
                canvas.innerHTML = fresh.innerHTML;
                canvas.style.width = fresh.style.width;
                canvas.style.height = fresh.style.height;
                document.getElementById('plLibres').textContent = doc.getElementById('plLibres').textContent;
                dibujarGrupos();
                filtrar();
                aplicarZoom(zoomManual ? zoom : zoomJusto());
            }
            doc.querySelectorAll('[data-count]').forEach((n) => {
                const mine = document.querySelector(`[data-count="${n.dataset.count}"]`);
                if (mine) mine.textContent = n.textContent;
            });
        } catch (e) { /* se reintenta en el próximo ciclo */ }
    }
    document.addEventListener('altoque:order-created', refresh);
    setInterval(() => {
        if (document.visibilityState === 'visible' && !document.querySelector('.modal.show, .offcanvas.show, .swal2-container')) refresh();
    }, 30000);

@if($canEdit)
    // ===== Modo edición: arrastrar y guardar =====
    const toggle = document.getElementById('plEditToggle');
    if (!toggle) return;
    const snap = (v) => Math.max(0, Math.round(v / GRID) * GRID);

    function setEditing(on) {
        editing = on;
        root.classList.toggle('is-editing', on);
        toggle.classList.toggle('is-on', on);
        toggle.querySelector('span').textContent = on ? 'Editando…' : 'Editar plano';
    }
    toggle.addEventListener('click', () => {
        if (!editing) verComo('plano', false); // Para mover mesas hace falta verlas en su lugar.
        if (!editing) { filtro = null; buscador.value = ''; filtrar(); } // Editando se ven todas.
        setEditing(!editing);
    });
    botonesVista.forEach((b) => b.addEventListener('click', () => {
        if (editing) return Swal.fire({ icon: 'info', title: 'Estás editando el plano', text: 'Guardá o cancelá antes de cambiar la vista.' });
        verComo(b.dataset.vista, true);
    }));
    document.getElementById('plCancel').addEventListener('click', () => window.location.reload());

    let drag = null;
    canvas.addEventListener('pointerdown', (e) => {
        if (!editing) return;
        const el = e.target.closest('.pl-drag');
        if (!el) return;
        e.preventDefault();
        el.setPointerCapture(e.pointerId);
        drag = { el, x0: e.clientX, y0: e.clientY, left: parseFloat(el.style.left) || 0, top: parseFloat(el.style.top) || 0 };
        el.classList.add('is-dragging');
    });
    canvas.addEventListener('pointermove', (e) => {
        if (!drag) return;
        const left = snap(drag.left + (e.clientX - drag.x0) / zoom);
        const top = snap(drag.top + (e.clientY - drag.y0) / zoom);
        drag.el.style.left = left + 'px';
        drag.el.style.top = top + 'px';
        // El lienzo crece si se arrastra hacia el borde.
        const { w, h } = medida();
        const w2 = Math.max(w, left + drag.el.offsetWidth + 40), h2 = Math.max(h, top + drag.el.offsetHeight + 40);
        if (w2 !== w || h2 !== h) { canvas.style.width = `${w2}px`; canvas.style.height = `${h2}px`; aplicarZoom(zoom); }
    });
    const endDrag = () => { if (drag) { drag.el.classList.remove('is-dragging'); drag.el.classList.remove('auto'); drag = null; } };
    canvas.addEventListener('pointerup', endDrag);
    canvas.addEventListener('pointercancel', endDrag);

    document.getElementById('plAuto').addEventListener('click', () => {
        const tables = [...canvas.querySelectorAll('.pl-table')]
            .sort((a, b) => a.dataset.numero.localeCompare(b.dataset.numero, 'es', { numeric: true }));
        const perRow = Math.max(3, Math.floor((canvas.offsetWidth - 48) / 144));
        const top0 = Number(canvas.dataset.inicioMesas);
        tables.forEach((t, i) => {
            t.style.left = (24 + (i % perRow) * 144) + 'px';
            t.style.top = (top0 + Math.floor(i / perRow) * 144) + 'px';
            t.classList.remove('auto');
        });
        const filas = Math.ceil(tables.length / perRow);
        canvas.style.height = `${Math.max(medida().h, top0 + filas * 144)}px`;
        aplicarZoom(zoom);
    });

    document.getElementById('plSave').addEventListener('click', async () => {
        const pos = (el) => ({ id: el.dataset.id, position_x: Math.round(parseFloat(el.style.left) || 0), position_y: Math.round(parseFloat(el.style.top) || 0) });
        const body = {
            sector_id: {{ $selectedSector->id ?? 'null' }},
            tables: [...canvas.querySelectorAll('.pl-table')].map(pos),
            fixtures: [...canvas.querySelectorAll('.pl-fixture')].map(pos),
            subsectors: [...canvas.querySelectorAll('.pl-sub')].map(pos),
        };
        try {
            const res = await fetch('{{ route('tables.update-layout') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify(body),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) throw new Error(data.message || 'No se pudo guardar el plano.');
            setEditing(false);
            canvas.querySelectorAll('.auto').forEach((el) => el.classList.remove('auto'));
            Swal.fire({ icon: 'success', title: 'Plano guardado', timer: 1400, showConfirmButton: false });
        } catch (err) {
            Swal.fire({ icon: 'error', title: 'No se pudo guardar', text: err.message, confirmButtonColor: '#c94a2d' });
        }
    });
@endif
})();
</script>
@endsection
