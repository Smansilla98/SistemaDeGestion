@extends('layouts.app')

@section('title', 'Caja')

@section('content')
@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar aviso"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar aviso"></button>
    </div>
@endif
<div class="row mb-4">
    <div class="col-12">
        <a href="{{ route('cash-register.index') }}" class="btn btn-secondary mb-2">
            <i class="bi bi-arrow-left"></i> Volver
        </a>
        <h1 class="text-white mb-2"><i class="bi bi-cash-coin" aria-hidden="true"></i> Caja: {{ $session->cashRegister->name }}</h1>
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
                <small class="d-block">Sólo efectivo: no incluye tarjeta, transferencia ni QR</small>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-white" style="background:#8a5418">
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
                <h5 class="mb-0">Cerrar la caja</h5>
                <ol class="cierre-pasos" aria-label="Pasos del cierre">
                    <li data-paso-ind="1" aria-current="step"><span>1</span> Contar</li>
                    <li data-paso-ind="2"><span>2</span> Revisar diferencias</li>
                    <li data-paso-ind="3"><span>3</span> Cerrar e imprimir</li>
                </ol>
            </div>
            <div class="card-body">
                <form action="{{ route('cash-register.close-session', $session) }}" method="POST" id="closeSessionForm" data-cierre-paso="1">
                    @csrf
                    <p class="cierre-ayuda" data-solo-paso="1">Contá lo que hay en la caja y lo cobrado por cada medio. Lo esperado aparece en el paso siguiente.</p>
                    <p class="cierre-ayuda" data-solo-paso="2" hidden>Compará lo contado con lo esperado. Si algo no cuadra, escribí el motivo.</p>
                    <div class="table-responsive" data-solo-paso="1 2" tabindex="0" role="region" aria-label="Conteo por medio de pago">
                        <table class="table align-middle mb-3" id="arqueoTabla">
                            <thead>
                                <tr>
                                    <th>Medio de pago</th>
                                    <th class="text-end col-revision">Esperado</th>
                                    <th style="width: 190px;">Contado</th>
                                    <th class="text-end col-revision">Diferencia</th>
                                </tr>
                            </thead>
                            <tbody>
                            @foreach($arqueoMedios as $medio => $etiqueta)
                                @php $esperadoMedio = (float) ($arqueo[$medio] ?? 0); @endphp
                                <tr data-medio="{{ $medio }}">
                                    <td>
                                        <strong>{{ $etiqueta }}</strong>
                                        @if($medio === 'EFECTIVO')<br><small class="text-muted">billetes y monedas, con el fondo inicial</small>@endif
                                    </td>
                                    <td class="text-end col-revision">
                                        ${{ number_format($esperadoMedio, 2) }}
                                        <input type="hidden" class="arqueo-esperado" value="{{ number_format($esperadoMedio, 2, '.', '') }}">
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" inputmode="decimal" class="form-control arqueo-contado"
                                               name="counts[{{ $medio }}]" value="" placeholder="0,00"
                                               aria-label="Contado en {{ $etiqueta }}" required>
                                    </td>
                                    <td class="text-end arqueo-diferencia col-revision">—</td>
                                </tr>
                                <tr class="arqueo-motivo d-none" data-motivo-para="{{ $medio }}">
                                    <td colspan="4">
                                        <input type="text" class="form-control" name="reasons[{{ $medio }}]" maxlength="255"
                                               placeholder="¿Por qué no cuadra {{ $etiqueta }}? (obligatorio)" aria-label="Motivo de la diferencia en {{ $etiqueta }}">
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div data-solo-paso="3" hidden>
                        <div class="row g-3 mb-3 text-center">
                            <div class="col-sm-4"><div class="cierre-resumen"><div class="sl">Esperado</div><div class="sv" id="cierreEsperado">$0</div></div></div>
                            <div class="col-sm-4"><div class="cierre-resumen"><div class="sl">Contado</div><div class="sv" id="cierreContado">$0</div></div></div>
                            <div class="col-sm-4"><div class="cierre-resumen"><div class="sl">Diferencia</div><div class="sv" id="cierreDiferencia">Cuadra</div></div></div>
                        </div>
                        <div class="mb-3">
                            <label for="notes" class="form-label">Notas para el próximo turno (opcional)</label>
                            <textarea class="form-control" id="notes" name="notes" rows="2" placeholder="Ej.: quedó cambio chico, falta cargar una factura"></textarea>
                        </div>
                        <p class="cierre-ayuda">Al cerrar vas a ver el resumen del cierre listo para imprimir.</p>
                    </div>

                    <div class="d-flex gap-2 justify-content-between flex-wrap">
                        <button type="button" class="btn btn-outline-secondary" id="cierreAtras" hidden><i class="bi bi-arrow-left" aria-hidden="true"></i> Atrás</button>
                        <button type="button" class="btn btn-primary ms-auto" id="cierreSiguiente">Siguiente: revisar diferencias <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                        <button type="button" class="btn btn-danger ms-auto" id="cierreConfirmar" hidden onclick="confirmCloseSession()">
                            <i class="bi bi-lock" aria-hidden="true"></i> Cerrar caja
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@elseif($conteos->isNotEmpty())
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                <h5 class="mb-0">Cierre de caja{{ $session->closed_at ? ' · '.$session->closed_at->format('d/m/Y H:i') : '' }}</h5>
                <button type="button" class="btn btn-primary no-print" onclick="window.print()" data-imprimir-cierre>
                    <i class="bi bi-printer" aria-hidden="true"></i> Imprimir cierre
                </button>
            </div>
            <div class="card-body">
                <div class="table-responsive" tabindex="0" role="region" aria-label="Tabla desplazable">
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

<div class="row mb-4">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0">Movimientos</h5>
                @if($session->status === 'ABIERTA')
                <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#movementModal">
                    <i class="bi bi-plus-lg"></i> Registrar salida / ingreso
                </button>
                @endif
            </div>
            <div class="card-body">
                @if($session->cashMovements->count() > 0)
                <p class="small text-muted mb-2">
                    <strong>Ingresos:</strong> ${{ number_format($totalIngresos, 2) }} —
                    <strong>Egresos:</strong> ${{ number_format($totalEgresos, 2) }}
                </p>
                @endif
                <div class="table-responsive" tabindex="0" role="region" aria-label="Tabla desplazable">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Descripción</th>
                                <th>Medio</th>
                                <th>Monto</th>
                                <th>Fecha</th>
                                @if(auth()->user()->isAdminLevel() || $session->status === 'ABIERTA')
                                <th>Acciones</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($session->cashMovements as $movement)
                            <tr>
                                <td>
                                    <span class="badge bg-{{ $movement->type === 'INGRESO' ? 'success' : 'danger' }}">
                                        {{ $movement->type }}
                                    </span>
                                </td>
                                <td>{{ $movement->description }}</td>
                                <td>{{ $movementMethods->firstWhere('type', $movement->payment_method)->label ?? \App\Models\PaymentMethodConfiguration::defaultLabels()[$movement->payment_method] ?? $movement->payment_method }}</td>
                                <td>${{ number_format($movement->amount, 2) }}</td>
                                <td>{{ $movement->created_at->format('H:i') }}</td>
                                @php
                                    $canDeleteMovement = auth()->user()->isAdminLevel()
                                        || ($session->status === 'ABIERTA' && (int) $movement->user_id === (int) auth()->id());
                                @endphp
                                @if($canDeleteMovement)
                                <td>
                                    <form action="{{ route('cash-register.destroy-movement', $movement) }}" 
                                          method="POST" 
                                          class="d-inline" 
                                          id="deleteMovementForm{{ $movement->id }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" 
                                                class="btn btn-sm btn-outline-danger" 
                                                onclick="confirmDeleteMovement({{ $movement->id }}, {{ Js::from($movement->description) }})"
                                                title="Eliminar">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                                @endif
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@if($session->status === 'ABIERTA')
<!-- Modal Registrar movimiento de caja (salida/ingreso) -->
<div class="modal fade" id="movementModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="{{ route('cash-register.session.store-movement', $session) }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cash-stack"></i> Registrar movimiento de caja</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Usá <strong>Salida (egreso)</strong> para pagos a empleados, pago a proveedores (cerveza, servilletas, insumos), gastos o retiros. <strong>Ingreso</strong> para entradas de efectivo (ej. cambio, reintegro).</p>
                    <div class="mb-3">
                        <label for="movement_type" class="form-label">Tipo <span class="text-danger">*</span></label>
                        <select class="form-select" id="movement_type" name="type" required>
                            <option value="EGRESO" {{ old('type') === 'INGRESO' ? '' : 'selected' }}>Salida (egreso)</option>
                            <option value="INGRESO" {{ old('type') === 'INGRESO' ? 'selected' : '' }}>Ingreso</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="movement_payment_method" class="form-label">Medio <span class="text-danger">*</span></label>
                        <select class="form-select" id="movement_payment_method" name="payment_method" required>
                            @foreach($movementMethods as $method)
                                <option value="{{ $method->type }}" {{ old('payment_method', 'EFECTIVO') === $method->type ? 'selected' : '' }}>{{ $method->label }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted">Solo los movimientos en efectivo afectan el efectivo esperado de la caja.</small>
                    </div>
                    <div class="mb-3">
                        <label for="movement_amount" class="form-label">Monto ($) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" class="form-control" id="movement_amount" name="amount" value="{{ old('amount') }}" placeholder="0.00" required>
                        @error('amount')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="movement_description" class="form-label">Descripción <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="movement_description" name="description" value="{{ old('description') }}" placeholder="Ej: Pago empleados / Pago proveedor cerveza / Servilletas" maxlength="500" required>
                        @error('description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label for="movement_reference" class="form-label">Referencia (opcional)</label>
                        <input type="text" class="form-control" id="movement_reference" name="reference" value="{{ old('reference') }}" placeholder="Ej: Recibo Nº 001" maxlength="255">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Registrar</button>
                </div>
            </form>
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

// Cierre guiado: 1 contar (a ciegas) → 2 revisar diferencias → 3 confirmar.
(function () {
    const form = document.getElementById('closeSessionForm');
    if (!form) return;
    const atras = document.getElementById('cierreAtras');
    const siguiente = document.getElementById('cierreSiguiente');
    const confirmar = document.getElementById('cierreConfirmar');
    const plata = (n) => '$' + n.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function totales() {
        let esperado = 0, contado = 0;
        form.querySelectorAll('tr[data-medio]').forEach((fila) => {
            esperado += parseFloat(fila.querySelector('.arqueo-esperado').value) || 0;
            contado += parseFloat(fila.querySelector('.arqueo-contado').value) || 0;
        });
        return { esperado, contado, diferencia: Math.round((contado - esperado) * 100) / 100 };
    }

    function ir(paso) {
        form.dataset.cierrePaso = String(paso);
        form.querySelectorAll('[data-solo-paso]').forEach((el) => {
            el.hidden = !el.dataset.soloPaso.split(' ').includes(String(paso));
        });
        document.querySelectorAll('[data-paso-ind]').forEach((li) => {
            const n = Number(li.dataset.pasoInd);
            li.toggleAttribute('aria-current', n === paso);
            if (n === paso) li.setAttribute('aria-current', 'step');
            li.classList.toggle('is-hecho', n < paso);
        });
        // En el paso 1 no se ve lo esperado ni la diferencia (conteo a ciegas).
        form.classList.toggle('cierre-a-ciegas', paso === 1);
        atras.hidden = paso === 1;
        siguiente.hidden = paso === 3;
        confirmar.hidden = paso !== 3;
        siguiente.innerHTML = paso === 1
            ? 'Siguiente: revisar diferencias <i class="bi bi-arrow-right" aria-hidden="true"></i>'
            : 'Siguiente: confirmar <i class="bi bi-arrow-right" aria-hidden="true"></i>';
        if (paso === 3) {
            const t = totales();
            document.getElementById('cierreEsperado').textContent = plata(t.esperado);
            document.getElementById('cierreContado').textContent = plata(t.contado);
            const dif = document.getElementById('cierreDiferencia');
            dif.textContent = Math.abs(t.diferencia) > TOLERANCIA ? (t.diferencia > 0 ? '+' : '−') + plata(Math.abs(t.diferencia)) : 'Cuadra';
            dif.className = 'sv ' + (Math.abs(t.diferencia) > TOLERANCIA ? (t.diferencia > 0 ? 'text-warning' : 'text-danger') : 'text-success');
        }
        form.closest('.card').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    siguiente.addEventListener('click', () => {
        const paso = Number(form.dataset.cierrePaso);
        if (paso === 1) {
            const vacio = [...form.querySelectorAll('.arqueo-contado')].find((i) => i.value.trim() === '');
            if (vacio) {
                vacio.focus();
                Swal.fire({ icon: 'info', title: 'Falta contar', text: 'Completá cada medio. Si no hubo, poné 0.' });
                return;
            }
            actualizarArqueo();
            ir(2);
            return;
        }
        const sinMotivo = [...form.querySelectorAll('tr.arqueo-motivo:not(.d-none) input')].find((i) => !i.value.trim());
        if (sinMotivo) {
            sinMotivo.focus();
            Swal.fire({ icon: 'warning', title: 'Falta el motivo', text: 'Explicá cada diferencia antes de seguir.' });
            return;
        }
        ir(3);
    });
    atras.addEventListener('click', () => ir(Number(form.dataset.cierrePaso) - 1));
    ir(1);
})();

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
        filas += `<tr><td>${escHtml(nombre)}</td><td class="text-end">$${esperado.toFixed(2)}</td><td class="text-end">$${contado.toFixed(2)}</td><td class="text-end">${textoDif}</td></tr>`;
    });

    if (faltaMotivo) {
        Swal.fire({ icon: 'warning', title: 'Falta el motivo', text: 'Explicá cada diferencia antes de cerrar la caja.' });
        return;
    }

    Swal.fire({
        icon: 'question',
        title: '¿Cerrar la caja?',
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
            <p><strong>${escHtml(description)}</strong>?</p>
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

