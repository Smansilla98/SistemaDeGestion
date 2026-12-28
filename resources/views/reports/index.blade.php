@extends('layouts.app')

@section('title', 'Reportes')

@section('content')
<div class="row mb-4">
    <div class="col-12 d-flex justify-content-between align-items-center">
        <div>
            <h1 class="text-white mb-2 page-hero-title"><i class="bi bi-graph-up" aria-hidden="true"></i> Reportes</h1>
            <p class="mb-0">Elegí qué querés mirar. Cada reporte se filtra por fechas.</p>
        </div>
    </div>
</div>

@php
    $reportCards = [
        ['route' => 'reports.sales', 'icon' => 'bi-currency-dollar', 'title' => 'Ventas', 'question' => '¿Cuánto vendimos?', 'text' => 'Total por día y por medio de pago, con el detalle de cada cobro.', 'cta' => 'Ver ventas'],
        ['route' => 'reports.products', 'icon' => 'bi-box-seam', 'title' => 'Productos', 'question' => '¿Qué se vende más?', 'text' => 'Ranking de los más vendidos, con cantidades e ingresos.', 'cta' => 'Ver productos'],
        ['route' => 'reports.staff', 'icon' => 'bi-people', 'title' => 'Personal', 'question' => '¿Cómo rinde cada mozo?', 'text' => 'Pedidos, ventas y ticket promedio de cada mozo.', 'cta' => 'Ver personal'],
    ];
@endphp

<div class="row g-4">
    @foreach($reportCards as $card)
    <div class="col-md-4">
        <a href="{{ route($card['route']) }}" class="card card-link report-hub-card h-100 text-decoration-none">
            <div class="card-body d-flex flex-column gap-2">
                <span class="report-hub-icon" aria-hidden="true"><i class="bi {{ $card['icon'] }}"></i></span>
                <span class="report-hub-kicker">{{ $card['title'] }}</span>
                <h2 class="report-hub-title mb-0">{{ $card['question'] }}</h2>
                <p class="text-muted mb-2">{{ $card['text'] }}</p>
                <span class="report-hub-cta mt-auto">{{ $card['cta'] }} <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
            </div>
        </a>
    </div>
    @endforeach
</div>
@endsection
