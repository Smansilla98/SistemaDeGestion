@extends('layouts.app')

@section('title', 'Conur TV · Pagos')

@section('content')
@use('App\Services\Radio\RadioHoursService', 'Banco')
@use('App\Models\RadioPayment')
@php
    $plata = fn ($n) => '$'.number_format((float) $n, 0, ',', '.');
    $mes = $desde->format('Y-m');
    $rotulo = ucfirst($desde->locale('es')->isoFormat('MMMM YYYY'));
    $nav = fn ($m) => route('radio.pagos.index', array_filter(['mes' => $m, 'operador' => $filtroOperador, 'programa' => $filtroPrograma]));
@endphp
@include('community._head', ['icon' => 'bi-receipt', 'title' => 'Pagos y comprobantes', 'back' => route('radio.horas.index', ['mes' => $mes]),
    'subtitle' => 'Liquidaciones del banco de horas y otros pagos o cobros de Conur TV, con su comprobante. Totales por operador, programa y emisión.'])

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a class="btn btn-sm btn-secondary" href="{{ $nav($anterior) }}"><i class="bi bi-chevron-left"></i> Mes anterior</a>
    <strong class="text-white">{{ $rotulo }}</strong>
    <a class="btn btn-sm btn-secondary" href="{{ $nav($siguiente) }}">Mes siguiente <i class="bi bi-chevron-right"></i></a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="card h-100"><div class="card-body">
        <div class="small text-muted">Pagado en el mes</div><div class="fs-4 fw-bold">{{ $plata($egresos) }}</div>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body">
        <div class="small text-muted">Cobrado en el mes</div><div class="fs-4 fw-bold">{{ $plata($ingresos) }}</div>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body">
        <div class="small text-muted">Costo de operación del mes (banco de horas)</div>
        <div class="fs-4 fw-bold">{{ $plata($totales['programas']->sum('horas')) }}</div>
    </div></div></div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span><i class="bi bi-list-check"></i> Pagos del mes</span>
                <form method="GET" class="d-flex gap-2 flex-wrap radio-pagos-filtros">
                    <input type="hidden" name="mes" value="{{ $mes }}">
                    <select name="operador" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Filtrar por operador">
                        <option value="">Todos los operadores</option>
                        @foreach($operadores as $op)<option value="{{ $op->id }}" @selected((string) $filtroOperador === (string) $op->id)>{{ $op->name }}</option>@endforeach
                    </select>
                    <select name="programa" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Filtrar por programa">
                        <option value="">Todos los programas</option>
                        @foreach($programas as $p)<option value="{{ $p->id }}" @selected((string) $filtroPrograma === (string) $p->id)>{{ $p->name }}</option>@endforeach
                    </select>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>N.º</th><th>Fecha</th><th>Concepto</th><th>Ligado a</th><th class="text-end">Monto</th><th></th></tr></thead>
                    <tbody>
                    @forelse($pagos as $p)
                        <tr>
                            <td><a href="{{ route('radio.pagos.show', $p) }}" class="fw-semibold">{{ $p->numero() }}</a></td>
                            <td class="text-nowrap">{{ $p->paid_at->format('d/m') }}</td>
                            <td>{{ $p->concept }}
                                <div class="small text-muted">{{ $p->kind === RadioPayment::LIQUIDACION ? 'Liquidación · '.Banco::horas($p->minutes).' h' : 'Otro pago' }}{{ $p->method ? ' · '.$p->method : '' }}</div></td>
                            <td class="small">
                                {{ collect([$p->operator?->name, $p->program?->name ?? $p->slot?->program?->name, $p->slot ? 'Emisión '.$p->slot->starts_at->format('d/m H:i') : null])->filter()->implode(' · ') ?: '—' }}
                            </td>
                            <td class="text-end text-nowrap {{ $p->direction === RadioPayment::INGRESO ? 'text-success' : '' }}">
                                {{ $p->direction === RadioPayment::INGRESO ? '+' : '−' }} {{ $plata($p->amount) }}
                            </td>
                            <td class="text-end">
                                @if($p->receipt_path)
                                    <a href="{{ route('radio.pagos.comprobante', $p) }}" target="_blank" rel="noopener" title="Ver comprobante adjunto"><i class="bi bi-paperclip"></i></a>
                                @else
                                    <span class="badge text-bg-secondary">Sin adjunto</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-4">No hay pagos registrados en {{ $rotulo }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-mic"></i> Por programa</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Programa</th><th class="text-end">Emisiones</th><th class="text-end">Horas operadas</th><th class="text-end">Costo operadores</th><th class="text-end">Otros pagos</th><th class="text-end">Cobros</th></tr></thead>
                    <tbody>
                    @forelse($totales['programas'] as $t)
                        <tr>
                            <td>{{ $t['nombre'] }}</td>
                            <td class="text-end">{{ $t['cantidad'] }}</td>
                            <td class="text-end">{{ Banco::horas($t['minutos']) }}</td>
                            <td class="text-end">{{ $plata($t['horas']) }}</td>
                            <td class="text-end">{{ $t['egresos'] ? $plata($t['egresos']) : '—' }}</td>
                            <td class="text-end">{{ $t['ingresos'] ? $plata($t['ingresos']) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">Sin movimientos por programa en el mes.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-broadcast"></i> Por emisión <span class="small text-muted">(costo de operadores)</span></div>
            <div class="table-responsive" style="max-height: 420px;">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Fecha</th><th>Programa</th><th class="text-end">Operadores</th><th class="text-end">Horas</th><th class="text-end">Costo</th></tr></thead>
                    <tbody>
                    @forelse($totales['emisiones'] as $e)
                        <tr>
                            <td class="text-nowrap">{{ $e['slot']?->starts_at?->format('d/m H:i') ?? $e['fecha']->format('d/m') }}</td>
                            <td>{{ $e['programa'] }}</td>
                            <td class="text-end">{{ $e['operadores'] }}</td>
                            <td class="text-end">{{ Banco::horas($e['minutos']) }}</td>
                            <td class="text-end">{{ $plata($e['monto']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-3">Sin emisiones en el banco de horas este mes.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-person-badge"></i> Por operador</div>
            <ul class="list-group list-group-flush">
                @forelse($porOperador as $o)
                    <li class="list-group-item d-flex justify-content-between">
                        <span>{{ $o['nombre'] }} <span class="small text-muted">· {{ $o['pagos'] }} {{ $o['pagos'] === 1 ? 'pago' : 'pagos' }}</span></span>
                        <strong>{{ $plata($o['monto']) }}</strong>
                    </li>
                @empty
                    <li class="list-group-item text-muted">Sin pagos a operadores este mes.</li>
                @endforelse
            </ul>
        </div>

        <div class="card mb-4"><div class="card-body">
            <h6 class="mb-2">Registrar otro pago o cobro</h6>
            <p class="small text-muted">Para lo que no es banco de horas: un pago por un programa o una emisión, un adelanto, lo que paga un programa por su espacio.</p>
            <form method="POST" action="{{ route('radio.pagos.store') }}" enctype="multipart/form-data" class="row g-2">@csrf
                <div class="col-12">
                    <div class="btn-group w-100" role="group" aria-label="Tipo de movimiento">
                        <input type="radio" class="btn-check" name="direction" id="dir-egreso" value="{{ RadioPayment::EGRESO }}" checked>
                        <label class="btn btn-outline-primary" for="dir-egreso">Pago</label>
                        <input type="radio" class="btn-check" name="direction" id="dir-ingreso" value="{{ RadioPayment::INGRESO }}">
                        <label class="btn btn-outline-primary" for="dir-ingreso">Cobro</label>
                    </div>
                </div>
                <div class="col-12"><label class="form-label small" for="p-concepto">Concepto</label><input id="p-concepto" name="concept" class="form-control" maxlength="200" required value="{{ old('concept') }}"></div>
                <div class="col-6"><label class="form-label small" for="p-monto">Monto</label><input id="p-monto" type="number" name="amount" class="form-control" min="0.01" step="0.01" required value="{{ old('amount') }}"></div>
                <div class="col-6"><label class="form-label small" for="p-fecha">Fecha</label><input id="p-fecha" type="date" name="paid_at" class="form-control" required value="{{ old('paid_at', now()->toDateString()) }}"></div>
                <div class="col-12"><label class="form-label small" for="p-prog">Programa</label>
                    <select id="p-prog" name="radio_program_id" class="form-select"><option value="">—</option>
                        @foreach($programas as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label small" for="p-slot">Emisión de {{ $rotulo }}</label>
                    <select id="p-slot" name="radio_slot_id" class="form-select"><option value="">—</option>
                        @foreach($emisiones as $s)<option value="{{ $s->id }}">{{ $s->starts_at->format('d/m H:i') }} · {{ $s->program?->name }}</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label small" for="p-op">Operador</label>
                    <select id="p-op" name="radio_operator_id" class="form-select"><option value="">—</option>
                        @foreach($operadores as $op)<option value="{{ $op->id }}">{{ $op->name }}</option>@endforeach</select></div>
                <div class="col-6"><label class="form-label small" for="p-metodo">Medio</label>
                    <select id="p-metodo" name="method" class="form-select">@foreach($metodos as $m)<option>{{ $m }}</option>@endforeach</select></div>
                <div class="col-6"><label class="form-label small" for="p-ref">Referencia</label><input id="p-ref" name="reference" class="form-control" maxlength="120"></div>
                <div class="col-12"><label class="form-label small" for="p-comp">Comprobante (PDF o imagen)</label><input id="p-comp" type="file" name="receipt" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp"></div>
                <div class="col-12"><button class="btn btn-primary w-100">Registrar</button></div>
            </form>
        </div></div>
    </div>
</div>
@push('styles')
<style>
    .radio-pagos-filtros .form-select { width: auto; min-width: 11rem; }
</style>
@endpush
@endsection
