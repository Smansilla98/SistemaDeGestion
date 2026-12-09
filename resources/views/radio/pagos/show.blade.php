@extends('layouts.app')

@section('title', 'Comprobante N.º '.$pago->numero())

@section('content')
@use('App\Services\Radio\RadioHoursService', 'Banco')
@use('App\Models\RadioPayment')
@php
    $plata = fn ($n) => '$'.number_format((float) $n, 2, ',', '.');
    $esIngreso = $pago->direction === RadioPayment::INGRESO;
@endphp
<div class="d-print-none">
@include('community._head', ['icon' => 'bi-receipt', 'title' => 'Comprobante N.º '.$pago->numero(),
    'back' => $canPagos ? route('radio.pagos.index', ['mes' => $pago->paid_at->format('Y-m')]) : route('radio.panel'),
    'actions' => '<button type="button" class="btn btn-primary btn-sm" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir o guardar PDF</button>'])
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card radio-comprobante"><div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
                <div>
                    <div class="fs-5 fw-bold">{{ $local?->name ?? 'Conur TV' }}</div>
                    <div class="small text-muted">Conur TV · Comprobante interno de {{ $esIngreso ? 'cobro' : 'pago' }}</div>
                </div>
                <div class="text-end">
                    <div class="fw-bold">N.º {{ $pago->numero() }}</div>
                    <div class="small">Fecha: {{ $pago->paid_at->format('d/m/Y') }}</div>
                </div>
            </div>

            <dl class="row mb-4">
                <dt class="col-sm-4">Concepto</dt><dd class="col-sm-8">{{ $pago->concept }}</dd>
                @if($pago->operator)<dt class="col-sm-4">{{ $esIngreso ? 'Operador' : 'Pagado a' }}</dt><dd class="col-sm-8">{{ $pago->operator->name }}</dd>@endif
                @if($pago->program ?? $pago->slot?->program)<dt class="col-sm-4">Programa</dt><dd class="col-sm-8">{{ ($pago->program ?? $pago->slot->program)->name }}</dd>@endif
                @if($pago->slot)<dt class="col-sm-4">Emisión</dt><dd class="col-sm-8">{{ $pago->slot->starts_at->format('d/m/Y H:i') }}–{{ $pago->slot->ends_at->format('H:i') }}</dd>@endif
                @if($pago->period)<dt class="col-sm-4">Período</dt><dd class="col-sm-8">{{ ucfirst(\Carbon\Carbon::createFromFormat('!Y-m', $pago->period)->locale('es')->isoFormat('MMMM YYYY')) }}</dd>@endif
                @if($pago->method)<dt class="col-sm-4">Medio</dt><dd class="col-sm-8">{{ $pago->method }}{{ $pago->reference ? ' · Ref. '.$pago->reference : '' }}</dd>@endif
                @if($pago->notes)<dt class="col-sm-4">Notas</dt><dd class="col-sm-8">{{ $pago->notes }}</dd>@endif
            </dl>

            @if($pago->hours->isNotEmpty())
            <div class="table-responsive mb-4">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Fecha</th><th>Tarea</th><th>Programa</th><th>Inicio</th><th>Fin</th><th class="text-end">Horas</th><th class="text-end">$/h</th><th class="text-end">Parcial</th></tr></thead>
                    <tbody>
                    @foreach($pago->hours as $h)
                        <tr>
                            <td>{{ $h->date->format('d/m') }}</td>
                            <td>{{ $h->tareaLabel() }}</td>
                            <td>{{ $h->program?->name ?? '—' }}</td>
                            <td>{{ substr((string) $h->starts_at, 0, 5) }}</td>
                            <td>{{ substr((string) $h->ends_at, 0, 5) }}</td>
                            <td class="text-end">{{ Banco::horas($h->minutes) }}</td>
                            <td class="text-end">{{ $plata($h->rate) }}</td>
                            <td class="text-end">{{ $plata($h->amount) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr class="fw-semibold"><td colspan="5">Total horas</td><td class="text-end">{{ Banco::horas($pago->minutes) }}</td><td></td><td class="text-end">{{ $plata($pago->amount) }}</td></tr></tfoot>
                </table>
            </div>
            @endif

            <div class="d-flex justify-content-end">
                <div class="text-end">
                    <div class="small text-muted">Total {{ $esIngreso ? 'cobrado' : 'pagado' }}</div>
                    <div class="fs-3 fw-bold">{{ $plata($pago->amount) }}</div>
                </div>
            </div>

            <div class="row mt-5 pt-4 small text-muted radio-comprobante__firmas">
                <div class="col-6"><div class="border-top pt-1">Firma {{ $esIngreso ? 'de quien paga' : 'de quien recibe' }}</div></div>
                <div class="col-6"><div class="border-top pt-1">Registró: {{ $pago->creator?->name ?? '—' }}</div></div>
            </div>
            <div class="small text-muted mt-3">Comprobante interno, no válido como factura fiscal.</div>
        </div></div>
    </div>

    <div class="col-lg-4 d-print-none">
        <div class="card mb-4"><div class="card-body">
            <h6>Comprobante adjunto</h6>
            @if($pago->receipt_path)
                <a href="{{ route('radio.pagos.comprobante', $pago) }}" target="_blank" rel="noopener" class="btn btn-outline-primary w-100 mb-2">
                    <i class="bi bi-paperclip"></i> {{ $pago->receipt_name ?: 'Ver comprobante' }}</a>
            @else
                <p class="small text-muted">Todavía no se adjuntó la transferencia o el recibo firmado.</p>
            @endif
            @if($canPagos)
            <form method="POST" action="{{ route('radio.pagos.adjuntar', $pago) }}" enctype="multipart/form-data" class="d-grid gap-2">@csrf
                <label class="form-label small mb-0" for="adj">{{ $pago->receipt_path ? 'Reemplazar' : 'Adjuntar' }} (PDF o imagen, hasta 10 MB)</label>
                <input id="adj" type="file" name="receipt" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                <button class="btn btn-primary">Subir</button>
            </form>
            @endif
        </div></div>

        @if($canPagos)
        <div class="card border-danger"><div class="card-body">
            <h6 class="text-danger">Anular pago</h6>
            <p class="small text-muted">{{ $pago->kind === RadioPayment::LIQUIDACION ? 'Las horas vuelven a quedar pendientes en el banco.' : 'El movimiento se borra de los totales.' }}</p>
            <form method="POST" action="{{ route('radio.pagos.destroy', $pago) }}" onsubmit="return confirm('¿Anular el comprobante N.º {{ $pago->numero() }}?')">@csrf @method('DELETE')
                <button class="btn btn-outline-danger w-100">Anular</button></form>
        </div></div>
        @endif
    </div>
</div>

@push('styles')
<style>
    @media print {
        .radio-comprobante { border: 0 !important; box-shadow: none !important; }
        .radio-comprobante, .radio-comprobante * { color: #000 !important; background: #fff !important; }
        .col-lg-8 { width: 100% !important; flex: 0 0 100% !important; max-width: 100% !important; }
    }
</style>
@endpush
@endsection
