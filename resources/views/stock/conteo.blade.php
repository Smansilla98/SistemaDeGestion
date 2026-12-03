@extends('layouts.app')

@section('title', 'Conteo de inventario')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-0"><i class="bi bi-clipboard-check"></i> Conteo de inventario</h4>
            <small class="text-muted">Escribí lo que contaste. Solo se ajustan los productos que cambian: los que dejás vacíos no se tocan.</small>
        </div>
        <a href="{{ route('stock.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Volver a stock</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('stock.conteo.store') }}" id="conteoForm">
        @csrf
        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="input-group input-group-sm" style="max-width: 320px;">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" id="conteoBuscar" class="form-control" placeholder="Buscar producto…" aria-label="Buscar producto">
                </div>
                <span class="small text-muted" id="conteoResumen">0 cambios para guardar</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Producto</th>
                            <th>Categoría</th>
                            <th class="text-end">En sistema</th>
                            <th style="width: 170px;">Contado</th>
                            <th class="text-end">Diferencia</th>
                        </tr>
                    </thead>
                    <tbody id="conteoCuerpo">
                    @forelse($filas as $fila)
                        <tr data-nombre="{{ mb_strtolower($fila['name']) }}" data-actual="{{ $fila['actual'] }}">
                            <td><strong>{{ $fila['name'] }}</strong></td>
                            <td class="text-muted">{{ $fila['category'] ?? '—' }}</td>
                            <td class="text-end tabular-nums">{{ $fila['actual'] }}</td>
                            <td>
                                <input type="number" min="0" step="1" class="form-control form-control-sm conteo-input"
                                       name="contados[{{ $fila['id'] }}]" placeholder="—"
                                       aria-label="Contado de {{ $fila['name'] }}">
                            </td>
                            <td class="text-end conteo-dif text-muted">—</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No hay productos con stock controlado.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                <input type="text" name="nota" maxlength="255" class="form-control form-control-sm" style="max-width: 360px;"
                       placeholder="Nota del conteo (ej: cierre de mes)" aria-label="Nota del conteo">
                <button type="submit" class="btn btn-primary btn-sm" id="conteoGuardar" disabled>
                    <i class="bi bi-check2-circle"></i> Guardar conteo
                </button>
            </div>
        </div>
    </form>
</div>

@push('scripts')
<script>
(function () {
    const inputs = document.querySelectorAll('.conteo-input');
    const resumen = document.getElementById('conteoResumen');
    const guardar = document.getElementById('conteoGuardar');
    const buscar = document.getElementById('conteoBuscar');

    function actualizar() {
        let cambios = 0;
        inputs.forEach((input) => {
            const fila = input.closest('tr');
            const celda = fila.querySelector('.conteo-dif');
            const actual = Number(fila.dataset.actual);
            if (input.value === '') {
                celda.className = 'text-end conteo-dif text-muted';
                celda.textContent = '—';
                return;
            }
            const diferencia = Number(input.value) - actual;
            if (diferencia === 0) {
                celda.className = 'text-end conteo-dif text-success fw-bold';
                celda.textContent = 'Coincide';
            } else {
                cambios++;
                celda.className = 'text-end conteo-dif fw-bold ' + (diferencia > 0 ? 'text-warning' : 'text-danger');
                celda.textContent = (diferencia > 0 ? '+' : '') + diferencia;
            }
        });
        resumen.textContent = cambios === 1 ? '1 cambio para guardar' : `${cambios} cambios para guardar`;
        guardar.disabled = cambios === 0;
    }

    inputs.forEach((input) => input.addEventListener('input', actualizar));
    buscar.addEventListener('input', () => {
        const q = buscar.value.trim().toLowerCase();
        document.querySelectorAll('#conteoCuerpo tr[data-nombre]').forEach((fila) => {
            fila.classList.toggle('d-none', q !== '' && !fila.dataset.nombre.includes(q));
        });
    });

    document.getElementById('conteoForm').addEventListener('submit', (e) => {
        const cambios = [...inputs].filter((i) => i.value !== '' && Number(i.value) !== Number(i.closest('tr').dataset.actual)).length;
        if (!confirm(`Se van a ajustar ${cambios} producto(s). Los demás no cambian. ¿Guardar el conteo?`)) {
            e.preventDefault();
        }
    });
    actualizar();
})();
</script>
@endpush
@endsection
