@extends('layouts.app')

@section('title', 'Conur TV · Banco de horas')

@section('content')
@use('App\Services\Radio\RadioHoursService', 'Banco')
@php
    $plata = fn ($n) => '$'.number_format((float) $n, 0, ',', '.');
    $mes = $desde->format('Y-m');
    $rotulo = ucfirst($desde->locale('es')->isoFormat('MMMM YYYY'));
    $url = fn (array $extra = []) => route('radio.horas.index', array_filter(['mes' => $mes, 'operador' => $operador?->id] + $extra));
@endphp
@include('community._head', ['icon' => 'bi-hourglass-split', 'title' => 'Banco de horas', 'back' => route('radio.index'),
    'subtitle' => 'Horas trabajadas por cada operador en el mes y cuánto hay que pagarle. Las emisiones salen de la grilla; las horas intermedias y feriados se cargan a mano.',
    'actions' => ($canPagos ? '<a class="btn btn-outline-light btn-sm" href="'.route('radio.pagos.index', ['mes' => $mes]).'"><i class="bi bi-receipt"></i> Pagos y comprobantes</a>' : '')])

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a class="btn btn-sm btn-secondary" href="{{ route('radio.horas.index', array_filter(['mes' => $anterior, 'operador' => $operador?->id])) }}"><i class="bi bi-chevron-left"></i> Mes anterior</a>
    <strong class="text-white">{{ $rotulo }}</strong>
    <a class="btn btn-sm btn-secondary" href="{{ route('radio.horas.index', array_filter(['mes' => $siguiente, 'operador' => $operador?->id])) }}">Mes siguiente <i class="bi bi-chevron-right"></i></a>
    @if($canEdit)
    <form method="POST" action="{{ route('radio.horas.importar') }}">@csrf
        <input type="hidden" name="mes" value="{{ $mes }}">
        <button class="btn btn-sm btn-primary"><i class="bi bi-arrow-down-circle"></i> Traer emisiones de la grilla</button>
    </form>
    @endif
</div>
@error('liquidar')<div class="alert alert-danger">{{ $message }}</div>@enderror

<div class="row g-4">
    <div class="col-xl-5">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-people"></i> Resumen del mes</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Operador</th><th class="text-end">Horas</th><th class="text-end">Total</th><th class="text-end">Pendiente</th></tr></thead>
                    <tbody>
                    @forelse($resumen as $r)
                        <tr class="{{ $operador?->id === $r['operador']->id ? 'table-active' : '' }}">
                            <td><a href="{{ route('radio.horas.index', ['mes' => $mes, 'operador' => $r['operador']->id]) }}" class="fw-semibold">{{ $r['operador']->name }}</a></td>
                            <td class="text-end">{{ Banco::horas($r['minutos']) }}</td>
                            <td class="text-end">{{ $plata($r['monto']) }}</td>
                            <td class="text-end">
                                @if($r['pendiente'] > 0)<span class="badge text-bg-warning">{{ $plata($r['pendiente']) }}</span>
                                @elseif($r['monto'] > 0)<span class="badge text-bg-success">Pagado</span>
                                @else<span class="text-muted">—</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">Todavía no hay operadores.</td></tr>
                    @endforelse
                    </tbody>
                    @if($resumen->isNotEmpty())
                    <tfoot><tr class="fw-semibold">
                        <td>Total</td>
                        <td class="text-end">{{ Banco::horas((int) $resumen->sum('minutos')) }}</td>
                        <td class="text-end">{{ $plata($resumen->sum('monto')) }}</td>
                        <td class="text-end">{{ $plata($resumen->sum('pendiente')) }}</td>
                    </tr></tfoot>
                    @endif
                </table>
            </div>
        </div>

        @if($canPagos)
        <div class="card mb-4"><div class="card-body">
            <h6 class="mb-2">Tarifa por hora</h6>
            <form method="POST" action="{{ route('radio.horas.tarifa') }}" class="d-flex gap-2 align-items-end">@csrf @method('PUT')
                <div class="flex-grow-1">
                    <label class="form-label small" for="tarifa-local">Tarifa del espacio ($ por hora)</label>
                    <input id="tarifa-local" type="number" name="hourly_rate" class="form-control" min="0" step="1" value="{{ (int) $tarifaLocal }}" required>
                </div>
                <button class="btn btn-outline-primary">Guardar</button>
            </form>
            <p class="small text-muted mb-0 mt-2">Cada operador puede tener una tarifa propia (se carga en su ficha). Las horas ya cargadas mantienen la tarifa con la que entraron.</p>
        </div></div>
        @endif

        @if($canEdit)
        <div class="card mb-4"><div class="card-body">
            <h6 class="mb-2">Cargar horas a mano</h6>
            <form method="POST" action="{{ route('radio.horas.store') }}" class="row g-2">@csrf
                <div class="col-12"><label class="form-label small" for="h-op">Operador</label>
                    <select id="h-op" name="radio_operator_id" class="form-select" required>
                        @foreach($operadores as $op)<option value="{{ $op->id }}" @selected($operador?->id === $op->id)>{{ $op->name }}</option>@endforeach
                    </select></div>
                <div class="col-sm-6"><label class="form-label small" for="h-tarea">Tarea</label>
                    <select id="h-tarea" name="task" class="form-select">@foreach($tareas as $k => $t)<option value="{{ $k }}" @selected($k === 'HORA_INTERMEDIA')>{{ $t }}</option>@endforeach</select></div>
                <div class="col-sm-6"><label class="form-label small" for="h-fecha">Fecha</label>
                    <input id="h-fecha" type="date" name="date" class="form-control" required value="{{ old('date', now()->format('Y-m') === $mes ? now()->toDateString() : $desde->toDateString()) }}"></div>
                <div class="col-6"><label class="form-label small" for="h-ini">Inicio</label><input id="h-ini" type="time" name="starts_at" class="form-control" required></div>
                <div class="col-6"><label class="form-label small" for="h-fin">Fin</label><input id="h-fin" type="time" name="ends_at" class="form-control" required></div>
                <div class="col-12"><label class="form-label small" for="h-prog">Programa (opcional)</label>
                    <select id="h-prog" name="radio_program_id" class="form-select"><option value="">—</option>
                        @foreach($programas as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                @if($canPagos)
                <div class="col-12"><label class="form-label small" for="h-rate">Tarifa por hora (vacío = la del operador)</label>
                    <input id="h-rate" type="number" name="rate" class="form-control" min="0" step="1"></div>
                @endif
                <div class="col-12"><input name="notes" class="form-control" maxlength="500" placeholder="Nota (opcional)"></div>
                <div class="col-12"><button class="btn btn-primary w-100">Agregar al banco</button></div>
            </form>
        </div></div>
        @endif
    </div>

    <div class="col-xl-7">
        @if($operador === null)
            <div class="card"><div class="card-body text-muted">
                Elegí un operador del resumen para ver su detalle del mes, corregir horas y liquidarle el pago.
            </div></div>
        @else
            @php
                $total = (float) $detalle->sum('amount');
                $pendientes = $detalle->whereNull('radio_payment_id');
            @endphp
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span><i class="bi bi-person-badge"></i> {{ $operador->name }} · {{ $rotulo }}</span>
                    <span class="small">Tarifa: {{ $plata($tarifaOperador) }}/h{{ $operador->hourly_rate !== null ? ' (propia)' : '' }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Fecha</th><th>Tarea</th><th>Programa</th><th>Horario</th><th class="text-end">Horas</th><th class="text-end">Pago</th><th></th></tr></thead>
                        <tbody>
                        @forelse($detalle as $h)
                            <tr>
                                <td class="text-nowrap">{{ $h->date->format('d/m') }}</td>
                                <td><span class="badge radio-tarea radio-tarea--{{ strtolower($h->task) }}">{{ $h->tareaLabel() }}</span></td>
                                <td class="small">{{ $h->program?->name ?? '—' }}@if($h->notes)<div class="text-muted">{{ $h->notes }}</div>@endif</td>
                                <td class="text-nowrap small">{{ substr((string) $h->starts_at, 0, 5) }}–{{ substr((string) $h->ends_at, 0, 5) }}</td>
                                <td class="text-end">{{ Banco::horas($h->minutes) }}</td>
                                <td class="text-end">{{ $plata($h->amount) }}</td>
                                <td class="text-end text-nowrap">
                                    @if($h->pagada())
                                        <a class="badge text-bg-success text-decoration-none" href="{{ route('radio.pagos.show', $h->radio_payment_id) }}" title="Ver comprobante">N.º {{ $h->payment?->numero() }}</a>
                                    @elseif($canEdit)
                                        <button type="button" class="btn btn-sm btn-link p-1" data-bs-toggle="collapse" data-bs-target="#editar-hora-{{ $h->id }}" title="Editar" aria-label="Editar"><i class="bi bi-pencil"></i></button>
                                        <form method="POST" action="{{ route('radio.horas.destroy', $h) }}" class="d-inline" onsubmit="return confirm('¿Quitar estas horas del banco?')">@csrf @method('DELETE')
                                            <button class="btn btn-sm btn-link text-danger p-1" title="Quitar" aria-label="Quitar"><i class="bi bi-trash"></i></button></form>
                                    @endif
                                </td>
                            </tr>
                            @if(! $h->pagada() && $canEdit)
                            <tr class="collapse" id="editar-hora-{{ $h->id }}"><td colspan="7">
                                <form method="POST" action="{{ route('radio.horas.update', $h) }}" class="row g-2 align-items-end">@csrf @method('PUT')
                                    <div class="col-md-3"><label class="form-label small">Fecha</label><input type="date" name="date" class="form-control form-control-sm" value="{{ $h->date->toDateString() }}" required></div>
                                    <div class="col-md-3"><label class="form-label small">Tarea</label>
                                        <select name="task" class="form-select form-select-sm">@foreach($tareas as $k => $t)<option value="{{ $k }}" @selected($h->task === $k)>{{ $t }}</option>@endforeach</select></div>
                                    <div class="col-md-2"><label class="form-label small">Inicio</label><input type="time" name="starts_at" class="form-control form-control-sm" value="{{ substr((string) $h->starts_at, 0, 5) }}" required></div>
                                    <div class="col-md-2"><label class="form-label small">Fin</label><input type="time" name="ends_at" class="form-control form-control-sm" value="{{ substr((string) $h->ends_at, 0, 5) }}" required></div>
                                    <div class="col-md-2">@if($canPagos)<label class="form-label small">$/h</label><input type="number" name="rate" class="form-control form-control-sm" min="0" step="1" value="{{ (int) $h->rate }}">@endif</div>
                                    <div class="col-md-5"><select name="radio_program_id" class="form-select form-select-sm"><option value="">Sin programa</option>
                                        @foreach($programas as $p)<option value="{{ $p->id }}" @selected($h->radio_program_id === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                                    <div class="col-md-5"><input name="notes" class="form-control form-control-sm" maxlength="500" value="{{ $h->notes }}" placeholder="Nota"></div>
                                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Guardar</button></div>
                                </form>
                            </td></tr>
                            @endif
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Sin horas en el mes. Traé las emisiones de la grilla o cargalas a mano.</td></tr>
                        @endforelse
                        </tbody>
                        @if($detalle->isNotEmpty())
                        <tfoot><tr class="fw-semibold">
                            <td colspan="4">Total del mes</td>
                            <td class="text-end">{{ Banco::horas((int) $detalle->sum('minutes')) }}</td>
                            <td class="text-end">{{ $plata($total) }}</td>
                            <td></td>
                        </tr></tfoot>
                        @endif
                    </table>
                </div>
            </div>

            @if($canPagos && $pendientes->isNotEmpty())
            <div class="card border-warning"><div class="card-body">
                <h6 class="mb-1"><i class="bi bi-cash-coin"></i> Liquidar {{ $rotulo }}</h6>
                <p class="small text-muted">{{ $pendientes->count() }} filas sin pagar: {{ Banco::horas((int) $pendientes->sum('minutes')) }} h por <strong>{{ $plata($pendientes->sum('amount')) }}</strong>. Queda un comprobante numerado con el detalle.</p>
                <form method="POST" action="{{ route('radio.horas.liquidar', $operador) }}" enctype="multipart/form-data" class="row g-2 align-items-end">@csrf
                    <input type="hidden" name="mes" value="{{ $mes }}">
                    <div class="col-md-4"><label class="form-label small" for="l-fecha">Fecha de pago</label><input id="l-fecha" type="date" name="paid_at" class="form-control" value="{{ now()->toDateString() }}" required></div>
                    <div class="col-md-4"><label class="form-label small" for="l-metodo">Medio</label>
                        <select id="l-metodo" name="method" class="form-select">@foreach($metodos as $m)<option>{{ $m }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label small" for="l-ref">Referencia</label><input id="l-ref" name="reference" class="form-control" maxlength="120" placeholder="N.º de transferencia"></div>
                    <div class="col-md-8"><label class="form-label small" for="l-comp">Comprobante (PDF o imagen, opcional)</label><input id="l-comp" type="file" name="receipt" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp"></div>
                    <div class="col-md-4"><button class="btn btn-warning w-100" onclick="return confirm('¿Liquidar {{ $plata($pendientes->sum('amount')) }} a {{ $operador->name }}?')">Registrar pago</button></div>
                </form>
            </div></div>
            @endif
        @endif
    </div>
</div>

@push('styles')
<style>
    .radio-tarea { font-weight: 600; }
    .radio-tarea--video { background: #2f6fdf; color: #fff; }
    .radio-tarea--hora_intermedia { background: #c0263d; color: #fff; }
    .radio-tarea--feriado { background: #6c2bb3; color: #fff; }
    .radio-tarea--otra { background: #5b6472; color: #fff; }
</style>
@endpush
@endsection
