@extends('layouts.app')

@section('title', 'Conur TV · Horarios')

@section('content')
@php
    $dia = fn ($d) => ucfirst($d->locale('es')->isoFormat('dddd D/MM'));
    $notificador = app(\App\Services\Radio\RadioNotifier::class);
    $permisos = app(\App\Services\PermissionService::class);
    $canHoras = $permisos->allowed(auth()->user(), 'radio.horas');
    $canPagos = $permisos->allowed(auth()->user(), 'radio.pagos');
@endphp
@include('community._head', ['icon' => 'bi-broadcast', 'title' => 'Conur TV · Horarios',
    'subtitle' => $vista === 'mes'
        ? 'Calendario del mes: emisiones de Conur TV junto con la agenda del espacio (talleres, eventos, actividades y avisos).'
        : 'Emisiones de la semana. Un operador no puede estar en dos emisiones y el estudio no se superpone con actividades del espacio.',
    'actions' => '<a class="btn btn-outline-light btn-sm" href="'.route('radio.programas.index').'"><i class="bi bi-list-ul"></i> Planilla de programas</a>'
        .'<a class="btn btn-outline-light btn-sm" href="'.route('radio.operadores.index').'"><i class="bi bi-people"></i> Operadores</a>'
        .'<a class="btn btn-outline-light btn-sm" href="'.route('radio.configuracion').'"><i class="bi bi-bell"></i> Avisos</a>'
        .($canHoras ? '<a class="btn btn-outline-light btn-sm" href="'.route('radio.horas.index').'"><i class="bi bi-hourglass-split"></i> Banco de horas</a>' : '')
        .($canPagos ? '<a class="btn btn-outline-light btn-sm" href="'.route('radio.pagos.index').'"><i class="bi bi-receipt"></i> Pagos</a>' : '')
        .($canCreate ? '<a class="btn btn-primary btn-sm" href="'.route('radio.generar').'"><i class="bi bi-magic"></i> Generar horarios</a>' : '')])

@php
    $navegar = fn ($dia) => route('radio.index', array_filter(['vista' => $vista === 'mes' ? 'mes' : null, 'desde' => $dia, 'operador' => $operadorFiltro?->id]));
    $vistaUrl = fn ($v) => route('radio.index', array_filter(['vista' => $v === 'mes' ? 'mes' : null, 'desde' => $desde->toDateString(), 'operador' => $operadorFiltro?->id]));
    $rotulo = $vista === 'mes' ? ucfirst($desde->locale('es')->isoFormat('MMMM YYYY')) : $desde->format('d/m').' – '.$hasta->format('d/m/Y');
@endphp
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a class="btn btn-sm btn-secondary" href="{{ $navegar($anterior) }}"><i class="bi bi-chevron-left"></i> {{ $vista === 'mes' ? 'Mes anterior' : 'Semana anterior' }}</a>
    <strong class="text-white">{{ $rotulo }}</strong>
    <a class="btn btn-sm btn-secondary" href="{{ $navegar($siguiente) }}">{{ $vista === 'mes' ? 'Mes siguiente' : 'Semana siguiente' }} <i class="bi bi-chevron-right"></i></a>
    <div class="btn-group btn-group-sm" role="group" aria-label="Forma de ver los horarios">
        <a class="btn btn-{{ $vista === 'semana' ? 'primary' : 'outline-light' }}" href="{{ $vistaUrl('semana') }}" @if($vista === 'semana') aria-current="page" @endif><i class="bi bi-list-ul"></i> Grilla</a>
        <a class="btn btn-{{ $vista === 'mes' ? 'primary' : 'outline-light' }}" href="{{ $vistaUrl('mes') }}" @if($vista === 'mes') aria-current="page" @endif><i class="bi bi-calendar3"></i> Calendario</a>
    </div>
</div>

<form method="GET" action="{{ route('radio.index') }}" class="d-flex align-items-center gap-2 mb-3 flex-wrap">
    <input type="hidden" name="desde" value="{{ $desde->toDateString() }}">
    <label class="small text-white" for="filtro-operador">Grilla por operador:</label>
    <select id="filtro-operador" name="operador" class="form-select form-select-sm" style="max-width: 260px;" onchange="this.form.submit()">
        <option value="">Todos (grilla completa)</option>
        @foreach($operadores as $op)
            <option value="{{ $op->id }}" @selected((int) optional($operadorFiltro)->id === (int) $op->id)>{{ $op->name }}</option>
        @endforeach
    </select>
    @if($operadorFiltro)
        <span class="small text-white">Disponibilidad: {{ $operadorFiltro->availabilities->isEmpty() ? 'siempre' : $operadorFiltro->availabilities->map(fn ($a) => \App\Models\RadioProgram::DIAS[$a->weekday].' '.substr((string) $a->starts_at, 0, 5).'–'.substr((string) $a->ends_at, 0, 5))->implode(', ') }}</span>
    @endif
</form>

@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

@if($pendientesWhatsapp->isNotEmpty())
<div class="card mb-4 border-warning"><div class="card-body">
    <h6 class="mb-2"><i class="bi bi-whatsapp"></i> Avisos de WhatsApp pendientes <span class="badge text-bg-warning">{{ $pendientesWhatsapp->count() }}</span></h6>
    <p class="small text-muted mb-2">Abrí el enlace: WhatsApp se abre con el mensaje listo. Tocá enviar y después marcá el aviso como enviado.</p>
    <ul class="list-unstyled mb-0">
    @foreach($pendientesWhatsapp as $aviso)
        <li class="d-flex justify-content-between align-items-center gap-2 py-1 border-bottom">
            <span class="small">{{ $aviso->operator?->name ?? 'Operador' }} · {{ $aviso->title }}</span>
            <span class="d-flex gap-2">
                <a class="btn btn-sm btn-success" href="{{ $aviso->whatsapp_url }}" target="_blank" rel="noopener">Abrir WhatsApp</a>
                @if($canUpdate)
                <form method="POST" action="{{ route('radio.avisos.enviado', $aviso) }}">@csrf
                    <button class="btn btn-sm btn-outline-light">Marcar enviado</button>
                </form>
                @endif
            </span>
        </li>
    @endforeach
    </ul>
</div></div>
@endif

@if($canCreate && $vista === 'semana')
<div class="card mb-4"><div class="card-body">
    <h6 class="mb-3">Agendar una emisión</h6>
    <form method="POST" action="{{ route('radio.slots.store') }}" class="row g-2 align-items-end">@csrf
        <div class="col-md-3">
            <label class="form-label small">Programa</label>
            <select name="radio_program_id" class="form-select" required>
                <option value="">Elegir…</option>
                @foreach($programas as $p)<option value="{{ $p->id }}" @selected(old('radio_program_id') == $p->id)>{{ $p->name }} ({{ $p->duration_minutes }} min)</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><label class="form-label small">Fecha</label><input type="date" name="date" class="form-control" value="{{ old('date', $desde->toDateString()) }}" required></div>
        <div class="col-md-2"><label class="form-label small">Inicio</label><input type="time" name="time" class="form-control" value="{{ old('time', '18:00') }}" required></div>
        <div class="col-md-3">
            <label class="form-label small">Operadores</label>
            <select name="operator_ids[]" class="form-select" multiple required size="3">
                @foreach($operadores as $op)<option value="{{ $op->id }}" @selected(in_array($op->id, (array) old('operator_ids', [])))>{{ $op->name }}</option>@endforeach
            </select>
        </div>
        <div class="col-md-2"><button class="btn btn-primary w-100">Agendar</button></div>

        <div class="col-12 mt-3">
            <div class="small text-muted mb-1">Avisos de esta emisión (precargados desde <a href="{{ route('radio.configuracion') }}">Avisos</a>)</div>
            @include('radio._disparadores', ['valores' => old('triggers', $disparadores)])
        </div>
    </form>
</div></div>
@endif

@if($vista === 'semana')
@foreach($dias as $fecha => $d)
    @php $items = $d['slots']->map(fn ($s) => ['t' => $s->starts_at, 'slot' => $s])->concat($d['espacio']->map(fn ($b) => ['t' => $b['start'], 'bloque' => $b]))->sortBy('t'); @endphp
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between">
            <strong>{{ $dia($d['fecha']) }}</strong>
            @php
                $activas = $d['slots']->where('status', '!=', \App\Models\RadioSlot::CANCELADO)->count();
                $canceladas = $d['slots']->count() - $activas;
            @endphp
            <span class="small text-muted">{{ $activas }} {{ $activas === 1 ? 'emisión' : 'emisiones' }}@if($canceladas) · {{ $canceladas }} {{ $canceladas === 1 ? 'cancelada' : 'canceladas' }}@endif</span>
        </div>
        <ul class="list-group list-group-flush">
            @if($items->isEmpty())
                <li class="list-group-item text-muted small">Sin emisiones ni actividades cargadas.</li>
            @endif
            @foreach($items as $it)
                @if(isset($it['slot']))
                    @php $cancelada = $it['slot']->status === \App\Models\RadioSlot::CANCELADO; @endphp
                    <li class="list-group-item d-flex justify-content-between align-items-center gap-3 flex-wrap {{ $cancelada ? 'radio-slot--cancelada' : '' }}">
                        <div>
                            @if($cancelada)<span class="badge text-bg-secondary me-1">Cancelada</span>@endif
                            <span class="fw-semibold radio-slot__texto">{{ $it['slot']->starts_at->format('H:i') }}–{{ $it['slot']->ends_at->format('H:i') }}</span>
                            <span class="ms-2 radio-slot__texto">{{ $it['slot']->program->name }}</span>
                            @if($it['slot']->program->host)<span class="text-muted small"> · {{ $it['slot']->program->host }}</span>@endif
                            <div class="small text-muted radio-slot__texto">
                                Operadores:
                                @forelse($it['slot']->operators as $op)
                                    @php $wa = $notificador->enlaceManual($it['slot'], $op); @endphp
                                    {{ $op->name }}@if($wa) <a href="{{ $wa }}" target="_blank" rel="noopener" title="Escribirle por WhatsApp" class="text-success"><i class="bi bi-whatsapp"></i></a>@endif@if(! $loop->last), @endif
                                @empty
                                    —
                                @endforelse
                                @if($it['slot']->requires_studio)· estudio @endif
                                @if($it['slot']->notes)· {{ $it['slot']->notes }}@endif
                            </div>
                        </div>
                        @if($canUpdate && ! $cancelada)
                        <div class="d-flex gap-2">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('radio.slots.edit', $it['slot']) }}"><i class="bi bi-pencil"></i> Editar</a>
                            <form method="POST" action="{{ route('radio.slots.cancel', $it['slot']) }}" onsubmit="return confirm('¿Cancelar esta emisión? Se avisa a los operadores y el horario queda libre.')">@csrf
                                <button class="btn btn-sm btn-outline-danger">Cancelar</button>
                            </form>
                        </div>
                        @endif
                    </li>
                @else
                    <li class="list-group-item bg-light text-muted small">
                        <i class="bi bi-building"></i>
                        {{ $it['bloque']['start']->format('H:i') }}–{{ $it['bloque']['end']->format('H:i') }} · {{ $it['bloque']['label'] }}
                        <span class="badge text-bg-secondary ms-1">espacio</span>
                    </li>
                @endif
            @endforeach
        </ul>
    </div>
@endforeach
@else
@include('radio._mes')
@endif

@push('styles')
<style>
    .radio-slot--cancelada { background: #f4f5f7; }
    .radio-slot--cancelada .radio-slot__texto { text-decoration: line-through; opacity: .6; }
</style>
@endpush
@endsection
