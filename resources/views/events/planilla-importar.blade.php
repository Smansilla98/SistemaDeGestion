@extends('layouts.app')

@section('title', 'Importar planilla de agenda')

@section('content')
@include('community._head', ['icon' => 'bi-upload', 'title' => 'Importar planilla de agenda', 'back' => route('events.index'),
    'subtitle' => 'Subí el Excel de la agenda (una hoja por mes). Primero ves qué se crea y qué se actualiza; no se borra nada.'])

@if($previa === null)
<div class="row g-4">
    <div class="col-lg-6"><div class="card"><div class="card-body">
        <form method="POST" action="{{ route('events.planilla.previsualizar') }}" enctype="multipart/form-data" class="d-grid gap-3">@csrf
            <div>
                <label class="form-label" for="pl-file">Archivo (.xlsx)</label>
                <input id="pl-file" type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".xlsx,.xls" required>
                @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div>
                <label class="form-label" for="pl-year">Año</label>
                <input id="pl-year" type="number" name="year" class="form-control" min="2000" max="2100" placeholder="Se toma del nombre del archivo (ej. «Agenda 2026»)">
            </div>
            <button class="btn btn-primary"><i class="bi bi-eye"></i> Ver qué se importa</button>
        </form>
    </div></div></div>
    <div class="col-lg-6"><div class="card"><div class="card-body small">
        <h6>Cómo se lee la planilla</h6>
        <ul class="mb-2">
            <li>Cada hoja es un mes (ENERO, FEBRERO… DICIEMBRE). Las demás hojas se ignoran.</li>
            <li>Una fila con EVENTO es un evento. Si un día tiene dos, la segunda fila puede dejar DÍA y FECHA vacíos.</li>
            <li>HS («21hs», «16:30 hs») es la hora; TIPO DE EVENTO es la categoría (si no existe, se crea).</li>
            <li>DISPONIBILIDAD «A CONFIRMAR» marca el evento como a confirmar. LIBRE y COMPLETO salen solos de los eventos.</li>
            <li>Un evento que ya está en el sistema el mismo día y con el mismo nombre se actualiza, no se duplica.</li>
        </ul>
        <p class="mb-0">Para volver al Excel, exportá abajo: sale con el mismo formato, los días libres y las mismas listas desplegables.</p>
    </div></div>
    <div class="card mt-4"><div class="card-body">
        <h6>Exportar a Excel</h6>
        <form method="GET" action="{{ route('events.planilla.exportar') }}" class="row g-2 align-items-end">
            <div class="col-sm-5"><label class="form-label small" for="ex-desde">Desde el mes</label>
                <input id="ex-desde" type="month" name="desde" class="form-control" value="{{ now()->format('Y-m') }}" required></div>
            <div class="col-sm-4"><label class="form-label small" for="ex-meses">Meses</label>
                <select id="ex-meses" name="meses" class="form-select">
                    <option value="1">1 (el mes)</option><option value="3">3</option><option value="6">6</option><option value="12" selected>12 (temporada)</option>
                </select></div>
            <div class="col-sm-3"><button class="btn btn-outline-primary w-100"><i class="bi bi-download"></i> Descargar</button></div>
        </form>
    </div></div>
    </div>
</div>
@else
@php
    $filas = collect($previa['filas']);
    $cuenta = $filas->countBy('accion');
@endphp
<div class="card mb-3"><div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <strong>{{ $previa['archivo'] }}</strong> · año {{ $previa['anio'] }}
        <div class="small text-muted">
            {{ $cuenta['nuevo'] ?? 0 }} nuevos · {{ $cuenta['actualiza'] ?? 0 }} con cambios · {{ $cuenta['igual'] ?? 0 }} sin cambios
        </div>
    </div>
    <div class="d-flex gap-2">
        <form method="POST" action="{{ route('events.planilla.descartar') }}">@csrf<button class="btn btn-secondary">Elegir otro archivo</button></form>
        @if($filas->isNotEmpty())
        <form method="POST" action="{{ route('events.planilla.aplicar') }}">@csrf
            <button class="btn btn-primary" @disabled(($cuenta['nuevo'] ?? 0) + ($cuenta['actualiza'] ?? 0) === 0)><i class="bi bi-check2"></i> Importar</button>
        </form>
        @endif
    </div>
</div></div>

@foreach($previa['avisos'] as $aviso)<div class="alert alert-warning py-2 small mb-2">{{ $aviso }}</div>@endforeach

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th></th><th>Fecha</th><th>HS</th><th>Evento</th><th>Tipo</th><th>Horario</th><th>Responsable</th><th>Sonidista</th><th>Salón</th><th>Entrada</th></tr></thead>
            <tbody>
            @forelse($filas as $f)
                <tr>
                    <td>
                        @if($f['accion'] === 'nuevo')<span class="badge text-bg-success">Nuevo</span>
                        @elseif($f['accion'] === 'actualiza')<span class="badge text-bg-warning">Actualiza</span>
                        @else<span class="badge text-bg-secondary">Igual</span>@endif
                        @if($f['to_confirm'])<span class="badge text-bg-info">A confirmar</span>@endif
                    </td>
                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($f['date'])->locale('es')->isoFormat('ddd D/MM') }}</td>
                    <td>{{ $f['time'] ?? '—' }}</td>
                    <td>{{ $f['name'] }}@if($f['description'])<div class="small text-muted">{{ \Illuminate\Support\Str::limit($f['description'], 80) }}</div>@endif</td>
                    <td>{{ $f['tipo'] ?: '—' }}</td>
                    <td class="small">{{ $f['time_slot'] ?? '—' }}</td>
                    <td>{{ $f['responsible'] ?? '—' }}</td>
                    <td>{{ $f['sound_tech'] ?? '—' }}</td>
                    <td>{{ $f['room_setup'] ?? '—' }}</td>
                    <td>{{ $f['entry'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted py-4">La planilla no tiene eventos para importar.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
