@extends('layouts.app')

@section('title', 'Mi panel · Conur TV')

@section('content')
@include('community._head', ['icon' => 'bi-broadcast-pin', 'title' => 'Mi panel · Conur TV',
    'subtitle' => $operador ? 'Hola, '.$operador['name'].'. Acá está todo lo de Conur TV que te toca.' : 'Tu panel de Conur TV'])

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

@if($operador === null)
    <div class="alert alert-warning">
        Tu cuenta todavía no está vinculada a un operador de Conur TV. Pedile al operador general que te
        vincule desde <strong>Conur TV › Operadores</strong>. Hasta entonces no hay emisiones para mostrar.
    </div>
@else
<div class="row g-3">
    {{-- Avisos: lo primero que conviene leer --}}
    <div class="col-lg-5 order-lg-2">
        <div class="card mb-3 {{ $noLeidos > 0 ? 'border-warning' : '' }}">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-bell"></i> Avisos</span>
                @if($noLeidos > 0)<span class="badge text-bg-warning">{{ $noLeidos }} sin leer</span>@endif
            </div>
            <div class="card-body p-0">
                @forelse($avisos as $aviso)
                    <div class="d-flex justify-content-between align-items-start gap-2 p-3 border-bottom border-secondary {{ $aviso['read'] ? 'opacity-75' : '' }}">
                        <div>
                            <div class="fw-semibold text-white">{{ $aviso['title'] }}</div>
                            <div class="small text-white">{{ $aviso['message'] }}</div>
                            <div class="small text-muted">{{ \Illuminate\Support\Carbon::parse($aviso['created_at'])->format('d/m H:i') }}</div>
                        </div>
                        @unless($aviso['read'])
                            <form method="POST" action="{{ route('radio.panel.avisos.leer', $aviso['id']) }}">@csrf
                                <button class="btn btn-sm btn-outline-light">Leído</button>
                            </form>
                        @endunless
                    </div>
                @empty
                    <div class="p-3 small text-muted">No tenés avisos todavía.</div>
                @endforelse
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-calendar-week"></i> Mi disponibilidad</div>
            <div class="card-body">
                @if(count($disponibilidad) === 0)
                    <div class="small text-white">Sin ventanas cargadas: estás disponible en cualquier horario.</div>
                @else
                    <ul class="list-unstyled mb-0 small text-white">
                        @foreach($disponibilidad as $v)
                            <li>{{ $v['dia'] }}: {{ $v['desde'] }} a {{ $v['hasta'] }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-mic"></i> Programas en los que participo</div>
            <div class="card-body">
                @forelse($programas as $p)
                    <div class="mb-2">
                        <div class="fw-semibold text-white">{{ $p['name'] }}</div>
                        <div class="small text-white">{{ $p['host'] ? 'Conduce: '.$p['host'].' · ' : '' }}{{ $p['duration_minutes'] }} min</div>
                    </div>
                @empty
                    <div class="small text-muted">No estás asignado a ningún programa.</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Emisiones próximas con su equipo --}}
    <div class="col-lg-7 order-lg-1">
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-broadcast"></i> Próximas emisiones <span class="small text-muted">(próximos 30 días)</span></div>
            <div class="card-body p-0">
                @if(count($emisiones) === 0)
                    <div class="p-3 small text-muted">No tenés emisiones asignadas en los próximos 30 días.</div>
                @else
                    <table class="table table-sm mb-0 align-middle text-white" style="--bs-table-bg: transparent; color: #e9ecef;">
                        <thead><tr><th>Día</th><th>Horario</th><th>Programa</th><th>Con</th></tr></thead>
                        <tbody>
                        @foreach($emisiones as $e)
                            <tr class="{{ $e['cancelled'] ? 'text-decoration-line-through opacity-50' : '' }}">
                                <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($e['date'])->format('d/m') }}</td>
                                <td class="text-nowrap">{{ $e['start'] }}–{{ $e['end'] }}</td>
                                <td>
                                    {{ $e['program'] }}
                                    @if($e['cancelled'])<span class="badge text-bg-danger ms-1">Cancelada</span>@endif
                                    @if($e['host'])<div class="small text-muted">{{ $e['host'] }}</div>@endif
                                </td>
                                <td class="small">{{ $e['companeros'] ? implode(', ', $e['companeros']) : 'Solo/a' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</div>
@endif
@endsection
