@extends('layouts.app')

@section('title', 'Mis mesas')

@php
    $user = auth()->user();
    $canTakeOrder = in_array($user->role, \App\Models\Table::ORDER_TAKER_ROLES, true);
    $canBill = in_array($user->role, \App\Policies\TablePolicy::UPDATE_ROLES, true);
    $filtros = [
        'TODAS' => ['Todas', $mesas->count()],
        'LISTO' => ['Listo', $resumen['LISTO'] ?? 0],
        'CUENTA' => ['Cuenta', $resumen['CUENTA'] ?? 0],
        'OCUPADA' => ['En consumo', $resumen['OCUPADA'] ?? 0],
        'LIBRE' => ['Libres', $resumen['LIBRE'] ?? 0],
    ];
@endphp

@push('styles')
<style>
    .mz { --mz-libre: #2f9e6e; --mz-ocupada: #2b6cb0; --mz-cuenta: #d97706; --mz-listo: #16a34a; --mz-reservada: #8b5cf6; --mz-cerrada: #8a9397; }
    .mz-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: .75rem; margin-bottom: 1rem; }
    .mz-head h1 { font-size: 1.6rem; font-weight: 800; margin: 0; color: #fff; }
    .mz-head p { margin: .15rem 0 0; color: rgba(255,255,255,.85); font-size: .9rem; }
    .mz-filtros { display: flex; gap: .45rem; overflow-x: auto; padding-bottom: .25rem; margin-bottom: 1rem; scrollbar-width: none; }
    .mz-filtro { flex: 0 0 auto; border: 1.5px solid #dfe3e6; background: #fff; border-radius: 999px; padding: .4rem .9rem; font-weight: 700; font-size: .88rem; color: #33403f; }
    .mz-filtro span { opacity: .6; margin-left: .25rem; }
    .mz-filtro.is-active { background: #1f2937; border-color: #1f2937; color: #fff; }
    .mz-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
    @media (min-width: 768px) { .mz-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; } }
    @media (min-width: 1200px) { .mz-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); } }

    .mz-card { position: relative; background: #fff; border-radius: 18px; padding: .9rem; box-shadow: 0 6px 18px rgba(15,23,42,.08); border-top: 6px solid var(--mz-cerrada); display: flex; flex-direction: column; gap: .5rem; min-width: 0; }
    .mz-card.estado-LIBRE { border-top-color: var(--mz-libre); }
    .mz-card.estado-OCUPADA { border-top-color: var(--mz-ocupada); }
    .mz-card.estado-CUENTA { border-top-color: var(--mz-cuenta); background: linear-gradient(180deg, #fff7ed, #fff 60%); box-shadow: 0 10px 28px rgba(217,119,6,.22); }
    .mz-card.estado-LISTO { border-top-color: var(--mz-listo); background: linear-gradient(180deg, #f0fdf4, #fff 60%); box-shadow: 0 10px 28px rgba(22,163,74,.22); }
    .mz-card.estado-RESERVADA { border-top-color: var(--mz-reservada); }
    .mz-card.is-oculta { display: none; }

    .mz-top { display: flex; justify-content: space-between; align-items: flex-start; gap: .4rem; }
    .mz-num { font-size: 1.6rem; font-weight: 800; line-height: 1; color: #111827; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mz-sector { font-size: .75rem; color: #6b7280; margin-top: .2rem; }
    .mz-chip { font-size: .7rem; font-weight: 800; border-radius: 999px; padding: .25rem .5rem; white-space: nowrap; color: #fff; background: var(--mz-cerrada); }
    .mz-tu { font-size: .66rem; font-weight: 800; background: #111827; color: #fff; border-radius: 6px; padding: .15rem .4rem; white-space: nowrap; align-self: flex-start; }
    .mz-top-chips { display: flex; flex-direction: column; align-items: flex-end; gap: .3rem; }
    .mz-card.estado-LIBRE .mz-chip { background: var(--mz-libre); }
    .mz-card.estado-OCUPADA .mz-chip { background: var(--mz-ocupada); }
    .mz-card.estado-CUENTA .mz-chip { background: var(--mz-cuenta); }
    .mz-card.estado-LISTO .mz-chip { background: var(--mz-listo); animation: mzPulso 1.4s ease-in-out infinite; }
    .mz-card.estado-RESERVADA .mz-chip { background: var(--mz-reservada); }
    @keyframes mzPulso { 50% { opacity: .7; } }

    .mz-info { font-size: .85rem; color: #374151; display: flex; flex-direction: column; gap: .15rem; }
    .mz-info strong { font-size: 1.05rem; color: #111827; }
        .mz-acciones { margin-top: auto; display: grid; gap: .4rem; grid-template-columns: 1fr; min-width: 0; }
    .mz-acciones .mz-pareja { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem; }
    .mz-btn { border: 0; border-radius: 12px; padding: .55rem .4rem; font-weight: 800; font-size: .8rem; text-align: center; text-decoration: none; background: #f3f4f6; color: #111827; display: inline-flex; align-items: center; justify-content: center; gap: .3rem; min-width: 0; white-space: normal; line-height: 1.15; }
    .mz-btn:hover { background: #e5e7eb; color: #111827; }
    .mz-btn.primary { background: #111827; color: #fff; }
    .mz-btn.primary:hover { background: #000; color: #fff; }
    .mz-btn.cobrar { background: var(--mz-cuenta); color: #fff; }
    .mz-btn.cobrar:hover { color: #fff; filter: brightness(.95); }
    .mz-vacio { grid-column: 1 / -1; text-align: center; color: #6b7280; padding: 2rem 0; }
    .mz-foot { margin-top: .75rem; font-size: .78rem; color: #6b7280; text-align: right; }
</style>
@endpush

@section('content')
@include('partials.variant-picker')
<div class="mz" id="mzRoot">
    <div class="mz-head">
        <div>
            <h1><i class="bi bi-person-badge"></i> Mis mesas</h1>
            <p>Lo urgente arriba: pedidos listos, cuentas pedidas y las mesas en consumo más antiguas.</p>
        </div>
        <a href="{{ route('tables.layout') }}" class="mz-btn"><i class="bi bi-diagram-3"></i> Plano del salón</a>
    </div>

    <div class="mz-filtros" role="tablist" aria-label="Filtrar mesas">
        @foreach($filtros as $clave => [$etiqueta, $cantidad])
        <button type="button" class="mz-filtro {{ $clave === 'TODAS' ? 'is-active' : '' }}" data-filtro="{{ $clave }}" role="tab" aria-selected="{{ $clave === 'TODAS' ? 'true' : 'false' }}">
            {{ $etiqueta }}<span data-cuenta="{{ $clave }}">{{ $cantidad }}</span>
        </button>
        @endforeach
    </div>

    <div class="mz-grid" id="mzGrid">
        @forelse($mesas as $mesa)
        <article class="mz-card estado-{{ $mesa['estado'] }}" data-estado="{{ $mesa['estado'] }}" aria-label="{{ $mesa['etiqueta'] }}, {{ $mesa['estado_label'] }}">
            <div class="mz-top">
                <div style="min-width: 0;">
                    <div class="mz-num">{{ is_numeric($mesa['numero']) ? $mesa['numero'] : $mesa['etiqueta'] }}</div>
                    <div class="mz-sector">{{ $mesa['sector'] ?? '' }}</div>
                </div>
                <div class="mz-top-chips">
                    <span class="mz-chip">{{ $mesa['estado_label'] }}</span>
                    @if($mesa['es_mia'])<span class="mz-tu">Tu mesa</span>@endif
                </div>
            </div>

            <div class="mz-info">
                <span>{{ $mesa['capacidad'] }} lugares @if($mesa['mozo']) · {{ $mesa['mozo'] }} @endif</span>
                @if($mesa['minutos'] !== null)<span>Hace <strong>{{ $mesa['minutos'] >= 60 ? intdiv($mesa['minutos'], 60).' h '.str_pad((string) ($mesa['minutos'] % 60), 2, '0', STR_PAD_LEFT).' min' : $mesa['minutos'].' min' }}</strong></span>@endif
                @if($mesa['total'])<span>Consumo <strong>${{ number_format($mesa['total'], 2, ',', '.') }}</strong></span>@endif
            </div>

            <div class="mz-acciones">
                @if($mesa['estado'] === 'LIBRE' && $canTakeOrder)
                    <button type="button" class="mz-btn primary" data-order-url="{{ route('tables.orders.store', ['table' => $mesa['id']]) }}" data-label="{{ $mesa['etiqueta'] }}"><i class="bi bi-plus-lg"></i> Tomar pedido</button>
                @endif
                @if($mesa['puede_cobrar'] || $mesa['estado'] === 'LISTO')
                    <div class="mz-pareja">
                        @if($canTakeOrder)
                        <button type="button" class="mz-btn" data-order-url="{{ route('tables.orders.store', ['table' => $mesa['id']]) }}" data-label="{{ $mesa['etiqueta'] }}"><i class="bi bi-plus-lg"></i> Agregar</button>
                        @endif
                        <a href="{{ route('tables.orders', ['table' => $mesa['id']]) }}" class="mz-btn"><i class="bi bi-receipt"></i> Pedidos</a>
                    </div>
                    @if($canBill)
                    <a href="{{ route('tables.show-close', ['table' => $mesa['id']]) }}" class="mz-btn cobrar"><i class="bi bi-cash-coin"></i> Cobrar</a>
                    @endif
                @endif
                @if($mesa['puede_cobrar'] && $canBill)
                    <button type="button" class="mz-btn" data-bill-url="{{ route('tables.bill-request', ['table' => $mesa['id']]) }}" data-pidio="{{ $mesa['pidio_cuenta_at'] ? '1' : '0' }}">
                        <i class="bi bi-receipt-cutoff"></i> {{ $mesa['pidio_cuenta_at'] ? 'Quitar pedido de cuenta' : 'Pidió la cuenta' }}
                    </button>
                @endif
            </div>
        </article>
        @empty
        <p class="mz-vacio">No hay mesas cargadas todavía.</p>
        @endforelse
    </div>
    <p class="mz-foot">Se actualiza sola cada 20 segundos · <span id="mzHora">{{ now()->format('H:i') }}</span></p>
</div>

@if($canTakeOrder)
    @include('tables.partials.order-modal')
@endif

@push('scripts')
<script>
(function () {
    const root = document.getElementById('mzRoot');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    // Filtros por estado (en la misma pantalla, sin recargar).
    function aplicarFiltro(clave) {
        root.querySelectorAll('.mz-filtro').forEach((b) => {
            const activo = b.dataset.filtro === clave;
            b.classList.toggle('is-active', activo);
            b.setAttribute('aria-selected', activo ? 'true' : 'false');
        });
        root.querySelectorAll('.mz-card').forEach((c) => {
            c.classList.toggle('is-oculta', clave !== 'TODAS' && c.dataset.estado !== clave);
        });
    }
    root.addEventListener('click', async (e) => {
        const filtro = e.target.closest('.mz-filtro');
        if (filtro) return aplicarFiltro(filtro.dataset.filtro);

        const pedido = e.target.closest('[data-order-url]');
        if (pedido && window.TakeOrder) return window.TakeOrder.open(pedido.dataset.orderUrl, pedido.dataset.label);

        const cuenta = e.target.closest('[data-bill-url]');
        if (cuenta) {
            cuenta.disabled = true;
            try {
                const res = await fetch(cuenta.dataset.billUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' });
                if (!res.ok) throw new Error((await res.json().catch(() => ({}))).message || 'No se pudo actualizar.');
                await refrescar();
            } catch (err) {
                alert(err.message);
            } finally {
                cuenta.disabled = false;
            }
        }
    });

    // Actualización en vivo: trae la vista nueva y reemplaza la grilla (sin tocar si hay una ventana abierta).
    let filtroActual = 'TODAS';
    async function refrescar() {
        if (document.body.classList.contains('modal-open')) return;
        try {
            const res = await fetch(window.location.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } });
            if (!res.ok) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const nuevo = doc.getElementById('mzRoot');
            if (!nuevo) return;
            root.querySelector('.mz-grid').replaceWith(nuevo.querySelector('.mz-grid'));
            root.querySelector('.mz-filtros').replaceWith(nuevo.querySelector('.mz-filtros'));
            document.getElementById('mzHora').textContent = nuevo.querySelector('#mzHora').textContent;
            aplicarFiltro(filtroActual);
        } catch (_) { /* sin conexión: se reintenta en el próximo ciclo */ }
    }
    root.addEventListener('click', (e) => {
        const f = e.target.closest('.mz-filtro');
        if (f) filtroActual = f.dataset.filtro;
    });
    setInterval(refrescar, 20000);
})();
</script>
@endpush
@endsection
