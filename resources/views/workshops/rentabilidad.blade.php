@extends('layouts.app')

@section('title', 'Rentabilidad de talleres')

@php
    use App\Services\Finance\ActivityFinanceService;
    $money = fn ($c) => ActivityFinanceService::money((int) $c);
    $t = $datos['totales'];
    $porDia = collect($datos['bloques'])->groupBy('weekday')->sortKeys();
    $estadoTexto = ['ok' => 'Conviene', 'pierde' => 'Pierde plata', 'bajo_minimo' => 'Bajo el mínimo'];
    $estadoColor = ['ok' => 'success', 'pierde' => 'danger', 'bajo_minimo' => 'warning'];
@endphp

@section('content')
@include('community._head', ['icon' => 'bi-graph-up', 'title' => 'Rentabilidad de talleres', 'back' => route('workshops.index'),
    'subtitle' => 'Cuánto le queda al espacio por taller, con los datos cargados. Se recalcula solo.'])

@if($t['bajo_minimo'] > 0 || $t['pierden'] > 0 || $datos['stock_espacio_bajo_minimo'] > 0)
<div class="alert alert-warning">
    @if($t['bajo_minimo'] > 0)<div><i class="bi bi-people"></i> {{ $t['bajo_minimo'] }} {{ $t['bajo_minimo'] === 1 ? 'taller está' : 'talleres están' }} por debajo del mínimo de alumnos.</div>@endif
    @if($t['pierden'] > 0)<div><i class="bi bi-arrow-down-circle"></i> {{ $t['pierden'] }} {{ $t['pierden'] === 1 ? 'taller deja' : 'talleres dejan' }} pérdida para el espacio.</div>@endif
    @if($datos['stock_espacio_bajo_minimo'] > 0)<div><i class="bi bi-box-seam"></i> <a href="{{ route('market.products.index', ['espacio' => 1, 'bajo' => 1]) }}">{{ $datos['stock_espacio_bajo_minimo'] }} {{ $datos['stock_espacio_bajo_minimo'] === 1 ? 'producto del espacio está' : 'productos del espacio están' }} bajo mínimo</a>.</div>@endif
</div>
@endif

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Ingreso bruto por mes</div><div class="fs-4 fw-semibold">{{ $money($t['bruto_mes_cents']) }}</div><div class="small text-muted">{{ $t['alumnos'] }} alumnos en {{ $t['talleres'] }} talleres</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Parte de los docentes</div><div class="fs-4 fw-semibold">{{ $money($t['docente_mes_cents']) }}</div><div class="small text-muted">sobre el bruto</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Costos fijos del espacio</div><div class="fs-4 fw-semibold">{{ $money($datos['costos_fijos_mes']) }}</div><div class="small text-muted">por mes, repartidos por horas dictadas</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100 border-{{ $t['neto_mes_cents'] >= 0 ? 'success' : 'danger' }}"><div class="card-body"><div class="small text-muted">Queda para el espacio</div><div class="fs-4 fw-semibold">{{ $money($t['neto_mes_cents']) }} <small class="fs-6 text-muted">/ mes</small></div><div class="small text-muted">{{ $money($t['neto_semana_cents']) }} por semana</div></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">Por taller</h5></div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>
                <th>Taller</th><th class="text-end">Alumnos</th><th class="text-end">Arancel/mes</th><th class="text-end">Bruto/mes</th>
                <th class="text-end">Docente</th><th class="text-end">Fijos</th><th class="text-end">Neto/mes</th>
                <th class="text-end">Neto/semana</th><th class="text-end">Por hora</th><th class="text-end">Equilibrio</th><th>Estado</th>
            </tr></thead>
            <tbody>
            @forelse($datos['talleres'] as $f)
                <tr>
                    <td>
                        <span class="d-inline-block rounded-circle me-2" style="width:10px;height:10px;background:{{ $f['color'] }}"></span>
                        <a href="{{ route('workshops.show', $f['id']) }}" class="fw-semibold text-decoration-none">{{ $f['nombre'] }}</a>
                        <div class="small text-muted">{{ $f['horas_semana'] }} h por semana{{ $f['docente'] ? ' · '.$f['docente'] : '' }}</div>
                        @if($f['sin_reparto'])<div class="small text-warning"><i class="bi bi-exclamation-triangle"></i> Sin parte de docente en el reparto: se cuenta todo para el espacio.</div>@endif
                    </td>
                    <td class="text-end tabular-nums">{{ $f['alumnos'] }}<div class="small text-muted">mín. {{ $f['minimo'] ?? '—' }}{{ $f['cupo'] ? ' · cupo '.$f['cupo'] : '' }}</div></td>
                    <td class="text-end tabular-nums">{{ $money($f['arancel_cents']) }}</td>
                    <td class="text-end tabular-nums">{{ $money($f['bruto_mes_cents']) }}</td>
                    <td class="text-end tabular-nums">{{ $money($f['docente_mes_cents']) }}<div class="small text-muted">{{ $f['porcentaje_docente'] !== null ? rtrim(rtrim(number_format($f['porcentaje_docente'], 2, ',', ''), '0'), ',').'%' : '—' }}</div></td>
                    <td class="text-end tabular-nums">{{ $money($f['fijos_asignados_cents']) }}</td>
                    <td class="text-end tabular-nums fw-semibold {{ $f['neto_mes_cents'] < 0 ? 'text-danger' : '' }}">{{ $money($f['neto_mes_cents']) }}</td>
                    <td class="text-end tabular-nums">{{ $money($f['neto_semana_cents']) }}</td>
                    <td class="text-end tabular-nums">{{ $f['neto_hora_cents'] !== null ? $money($f['neto_hora_cents']) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ $f['equilibrio_alumnos'] !== null ? $f['equilibrio_alumnos'].' alumnos' : '—' }}
                        @if($f['neto_en_cupo_cents'] !== null)<div class="small text-muted">en cupo: {{ $money($f['neto_en_cupo_cents']) }}</div>@endif</td>
                    <td><span class="badge text-bg-{{ $estadoColor[$f['estado']] }}">{{ $estadoTexto[$f['estado']] }}</span></td>
                </tr>
            @empty
                <tr><td colspan="11" class="text-center text-muted py-4">No hay talleres activos. Los talleres en inscripción o en curso aparecen acá.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer small text-muted">
        Cálculo: arancel por mes (un pago único se divide por los meses que dura) × alumnos activos, menos la parte del docente sobre el bruto, menos los costos fijos asignados por horas dictadas.
        Equilibrio: alumnos necesarios para que el taller cubra su parte de fijos.
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">Semana</h5></div>
    <div class="card-body">
        @if($porDia->isEmpty())
            <p class="text-muted mb-0">Cuando un taller tenga horarios, aparece acá por día con su color.</p>
        @else
        <div class="row g-3">
            @foreach($dias as $num => $nombre)
            <div class="col-6 col-md-4 col-xl">
                <div class="fw-semibold mb-2">{{ $nombre }}</div>
                @forelse(($porDia[$num] ?? collect())->sortBy('inicio') as $b)
                    <div class="rounded p-2 mb-2 small" style="background: color-mix(in srgb, {{ $b['color'] }} 14%, transparent); border-left: 4px solid {{ $b['color'] }}">
                        <div class="fw-semibold">{{ $b['inicio'] }}–{{ $b['fin'] }} · {{ $b['nombre'] }}</div>
                        <div class="text-muted">Neto {{ $money($b['neto_mes']) }}/mes</div>
                    </div>
                @empty
                    <div class="small text-muted">—</div>
                @endforelse
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>
@endsection
