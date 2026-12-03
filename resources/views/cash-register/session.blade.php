@extends('layouts.app')

@section('title', 'Sesión de Caja')

@section('content')
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
@endif
<div class="row mb-4">
    <div class="col-12">
        <a href="{{ route('cash-register.index') }}" class="btn btn-secondary mb-2">
            <i class="bi bi-arrow-left"></i> Volver
        </a>
        <h1 class="text-white mb-2" style="font-weight: 700; font-size: 2.5rem;"><i class="bi bi-cash-coin"></i> Sesión de Caja: {{ $session->cashRegister->name }}</h1>
        <p class="text-muted">
            Abierta por {{ $session->user->name }} - 
            {{ $session->opened_at->format('d/m/Y H:i') }}
        </p>
    </div>
</div>

<div class="row mb-4">
    <div class="col-md-3">
        <div class="card bg-primary text-white">
            <div class="card-body text-center">
                <h6>Monto Inicial</h6>
                <h3>${{ number_format($session->initial_amount, 2) }}</h3>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-success text-white">
            <div class="card-body text-center">
                <h6>Ventas</h6>
                <h3>${{ number_format($totalPayments, 2) }}</h3>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-info text-white">
            <div class="card-body text-center">
                <h6>Efectivo esperado</h6>
                <h3>${{ number_format($expectedAmount, 2) }}</h3>
                <small class="text-white-50">Solo efectivo — no incluye tarjeta/transferencia/QR</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card bg-warning text-white">
            <div class="card-body text-center">
                <h6>Estado</h6>
                <h3>{{ $session->status }}</h3>
            </div>
        </div>
    </div>
</div>

@if(!empty($paymentBreakdown))
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-pie-chart"></i> Ventas por medio de pago</h6>
            </div>
            <div class="card-body">
                <div class="row text-center">
                    @foreach($paymentBreakdown as $method => $amount)
                    <div class="col">
                        <div class="text-muted small">{{ $method }}</div>
                        <div class="fs-5 fw-bold">${{ number_format($amount, 2) }}</div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@php
    $etiquetasMedios = \App\Models\PaymentMethodConfiguration::defaultLabels();
    $mediosActivos = $movementMethods->mapWithKeys(fn ($m) => [$m->type => $m->label]);
    $arqueoMedios = collect($mediosActivos->isNotEmpty() ? $mediosActivos : $etiquetasMedios);
    foreach (array_keys($arqueo) as $medioConMovimiento) {
        $arqueoMedios[$medioConMovimiento] ??= $etiquetasMedios[$medioConMovimiento] ?? $medioConMovimiento;
    }
    $arqueoMedios = $arqueoMedios->sortKeysUsing(fn ($a, $b) => $a === 'EFECTIVO' ? -1 : ($b === 'EFECTIVO' ? 1 : 0));
@endphp
@if($session->status === 'ABIERTA')
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Arqueo y cierre de caja</h5>
                <small class="text-muted">Contá cada medio de pago. Si un medio no cuadra, explicá la diferencia.</small>
            </div>
            <div class="card-body">
                <form action="{{ route('cash-register.close-session', $session) }}" method="POST" id="closeSessionForm">
                    @csrf
                    <div class="table-responsive">
                        <table class="table align-middle mb-3" id="arqueoTabla">
                            <thead>
                                <tr>
                                    <th>Medio de pago</th>
                                    <th class="text-end">Esperado</th>
                                    <th style="width: 170px;">Contado</th>
                                    <th class="text-end">Diferencia</th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($arqueoMedios as $medio => $etiqueta)
                                @php $esperadoMedio = (float) ($arqueo[$medio] ?? 0); @endphp
                                <tr data-medio="{{ $medio }}">
                                    <td>
                                        <strong>{{ $etiqueta }}</strong>
                                        @if($medio === 'EFECTIVO')<br><small class="text-muted">incluye fondo inicial y movimientos en efectivo</small>@endif
                                    </td>
                                    <td class="text-end">
                                        ${{ number_format($esperadoMedio, 2) }}
                                        <input type="hidden" class="arqueo-esperado" value="{{ number_format($esperadoMedio, 2, '.', '') }}">
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" class="form-control form-control-sm arqueo-contado"
                                               name="counts[{{ $medio }}]" value="{{ number_format($esperadoMedio, 2, '.', '') }}"
                                               aria-label="Contado en {{ $etiqueta }}" required>
                                    </td>
                                    <td class="text-end arqueo-diferencia">—</td>
                                </tr>
                                <tr class="arqueo-motivo d-none" data-motivo-para="{{ $medio }}">
                                    <td colspan="4">
                                        <input type="text" class="form-control form-control-sm" name="reasons[{{ $medio }}]" maxlength="255"
                                               placeholder="Motivo de la diferencia en {{ $etiqueta }} (obligatorio)" aria-label="Motivo de la diferencia en {{ $etiqueta }}">
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mb-3">
                        <label for="notes" class="form-label">Notas (opcional)</label>
                        <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Observaciones sobre el cierre..."></textarea>
                    </div>
                    <button type="button" class="btn btn-danger w-100" onclick="confirmCloseSession()">
                        <i class="bi bi-lock"></i> Cerrar Sesión
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@elseif($conteos->isNotEmpty())
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Arqueo al cierre</h5></div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Medio de pago</th><th class="text-end">Esperado</th><th class="text-end">Contado</th><th class="text-end">Diferencia</th><th>Motivo</th></tr></thead>
                        <tbody>
                        @foreach($conteos as $conteo)
                            <tr>
                                <td>{{ $arqueoMedios[$conteo->payment_method] ?? $conteo->payment_method }}</td>
                                <td class="text-end">${{ number_format($conteo->expected_amount, 2) }}</td>
                                <td class="text-end">${{ number_format($conteo->counted_amount, 2) }}</td>
                                <td class="text-end fw-bold {{ abs($conteo->difference) < 0.01 ? 'text-success' : ($conteo->difference > 0 ? 'text-warning' : 'text-danger') }}">
                                    {{ abs($conteo->difference) < 0.01 ? 'Cuadra' : (($conteo->difference > 0 ? '+' : '−').'$'.number_format(abs($conteo->difference), 2)) }}
                                </td>
                                <td>{{ $conteo->reason ?? '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
// Arqueo: diferencia por medio de pago y motivo obligatorio cuando no cuadra.
const TOLERANCIA = 0.009;
function actualizarArqueo() {
    document.querySelectorAll('#arqueoTabla tbody tr[data-medio]').forEach((fila) => {
        const medio = fila.dataset.medio;
        const esperado = parseFloat(fila.querySelector('.arqueo-esperado').value) || 0;
        const contado = parseFloat(fila.querySelector('.arqueo-contado').value) || 0;
        const diferencia = Math.round((contado - esperado) * 100) / 100;
        const celda = fila.querySelector('.arqueo-diferencia');
        const motivo = document.querySelector(`tr[data-motivo-para="${medio}"]`);

        if (Math.abs(diferencia) > TOLERANCIA) {
            celda.className = 'text-end arqueo-diferencia fw-bold ' + (diferencia > 0 ? 'text-warning' : 'text-danger');
            celda.textContent = (diferencia > 0 ? '+' : '−') + '$' + Math.abs(diferencia).toFixed(2);
            motivo.classList.remove('d-none');
        } else {
            celda.className = 'text-end arqueo-diferencia text-success fw-bold';
            celda.textContent = 'Cuadra';
            motivo.classList.add('d-none');
            motivo.querySelector('input').value = '';
        }
    });
}

document.querySelectorAll('.arqueo-contado').forEach((input) => input.addEventListener('input', actualizarArqueo));
actualizarArqueo();

function confirmCloseSession() {
    const form = document.getElementById('closeSessionForm');
    let faltaMotivo = false;
    let filas = '';
    document.querySelectorAll('#arqueoTabla tbody tr[data-medio]').forEach((fila) => {
        const medio = fila.dataset.medio;
        const nombre = fila.querySelector('td').innerText.trim().split('\n')[0];
        const esperado = parseFloat(fila.querySelector('.arqueo-esperado').value) || 0;
        const contado = parseFloat(fila.querySelector('.arqueo-contado').value) || 0;
        const diferencia = Math.round((contado - esperado) * 100) / 100;
        const motivo = form.querySelector(`input[name="reasons[${medio}]"]`);
        if (Math.abs(diferencia) > TOLERANCIA && !motivo.value.trim()) faltaMotivo = true;
        const textoDif = Math.abs(diferencia) > TOLERANCIA ? (diferencia > 0 ? '+' : '−') + '$' + Math.abs(diferencia).toFixed(2) : 'Cuadra';
        filas += `<tr><td>${nombre}</td><td class="text-end">$${esperado.toFixed(2)}</td><td class="text-end">$${contado.toFixed(2)}</td><td class="text-end">${textoDif}</td></tr>`;
    });

    if (faltaMotivo) {
        Swal.fire({ icon: 'warning', title: 'Falta el motivo', text: 'Explicá cada diferencia antes de cerrar la caja.' });
        return;
    }

    Swal.fire({
        icon: 'question',
        title: 'Cerrar Sesión',
        html: `<table class="table table-sm"><thead><tr><th>Medio</th><th class="text-end">Esperado</th><th class="text-end">Contado</th><th class="text-end">Diferencia</th></tr></thead><tbody>${filas}</tbody></table>`,
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="bi bi-lock"></i> Sí, cerrar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
}

function confirmDeleteMovement(movementId, description) {
    Swal.fire({
        icon: 'warning',
        title: '¿Eliminar Movimiento?',
        html: `
            <p>¿Estás seguro de eliminar el movimiento:</p>
            <p><strong>${description}</strong>?</p>
            <div class="alert alert-warning mt-3">
                <small><i class="bi bi-info-circle"></i> Solo administradores. Si la sesión ya está cerrada, el cierre registrado no se recalcula automáticamente.</small>
            </div>
            <p class="text-danger small mt-2"><strong>Esta acción no se puede deshacer.</strong></p>
        `,
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="bi bi-trash"></i> Sí, eliminar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true
    }).then((result) => {
        if (result.isConfirmed) {
            // Mostrar loading
            Swal.fire({
                title: 'Eliminando...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });
            
            // Enviar formulario
            document.getElementById('deleteMovementForm' + movementId).submit();
        }
    });
}
</script>
@endpush
@endsection

