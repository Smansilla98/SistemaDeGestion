@extends('layouts.app')

@section('title', 'Conur TV · Generar horarios')

@section('content')
@include('community._head', ['icon' => 'bi-magic', 'title' => 'Generar horarios', 'back' => route('radio.index'),
    'subtitle' => 'Propone emisiones para los programas que tienen día y hora preferidos. Revisá la propuesta antes de confirmar: lo que choca se corre a otro horario libre o queda sin lugar.'])

<div class="card mb-4"><div class="card-body">
    <form method="POST" action="{{ route('radio.generar.previsualizar') }}" class="row g-2 align-items-end">@csrf
        <div class="col-md-3"><label class="form-label small">Desde</label><input type="date" name="desde" class="form-control" value="{{ old('desde', $desde) }}" required></div>
        <div class="col-md-3"><label class="form-label small">Hasta</label><input type="date" name="hasta" class="form-control" value="{{ old('hasta', $hasta) }}" required></div>
        <div class="col-md-3"><button class="btn btn-outline-primary w-100">Previsualizar</button></div>
    </form>
    @error('hasta')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
    @error('desde')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
</div></div>

@if($propuestas !== null)
    @php
        $ok = collect($propuestas)->whereIn('status', ['ok', 'desplazado']);
        $sinLugar = collect($propuestas)->where('status', 'sin_lugar');
    @endphp
    <div class="card mb-4"><div class="card-body">
        <h6>Propuesta: {{ $ok->count() }} emisiones a agendar · {{ $sinLugar->count() }} sin lugar</h6>
        <p class="small text-muted mb-3">Los programas sin día y hora preferidos no entran acá: agendalos a mano desde el tablero.</p>
        <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Fecha</th><th>Horario</th><th>Programa</th><th>Operadores</th><th>Estado</th></tr></thead>
            <tbody>
            @forelse($propuestas as $p)
                <tr class="{{ $p['status'] === 'sin_lugar' ? 'table-warning' : '' }}">
                    <td>{{ $p['start']->format('d/m') }} ({{ $p['start']->locale('es')->isoFormat('ddd') }})</td>
                    <td>{{ $p['start']->format('H:i') }}–{{ $p['end']->format('H:i') }}</td>
                    <td>{{ $p['program']->name }}</td>
                    <td class="small">{{ $p['program']->operators->whereIn('id', $p['operator_ids'])->pluck('name')->implode(', ') ?: '—' }}</td>
                    <td class="small">
                        @switch($p['status'])
                            @case('ok') <span class="badge text-bg-success">Agendar</span> @break
                            @case('desplazado') <span class="badge text-bg-info">Agendar corrido</span> <div class="text-muted">{{ $p['motivo'] }}</div> @break
                            @case('ya_existe') <span class="badge text-bg-secondary">Ya agendado</span> @break
                            @default <span class="badge text-bg-warning">Sin lugar</span> <div class="text-muted">{{ $p['motivo'] }}</div>
                        @endswitch
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted text-center py-3">No hay programas con día y hora preferidos en ese período.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        @if($ok->isNotEmpty())
        <form method="POST" action="{{ route('radio.generar.aplicar') }}" class="mt-3">@csrf
            <input type="hidden" name="desde" value="{{ $desde }}">
            <input type="hidden" name="hasta" value="{{ $hasta }}">
            <button class="btn btn-primary" onclick="return confirm('¿Agendar {{ $ok->count() }} emisiones?')">Confirmar y agendar {{ $ok->count() }} emisiones</button>
        </form>
        @endif
    </div></div>
@endif
@endsection
