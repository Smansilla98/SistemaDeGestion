@extends('layouts.app')

@section('title', 'Agrupar en variantes')
@section('breadcrumbs')
    <x-ds.breadcrumbs :items="[['label' => 'Inicio', 'url' => route('dashboard')], ['label' => 'Productos', 'url' => route('products.index')], ['label' => 'Agrupar en variantes']]" />
@endsection

@section('content')
<div class="row mb-4">
    <div class="col-12">
        <h1 class="text-white mb-2"><i class="bi bi-diagram-3" aria-hidden="true"></i> Agrupar en variantes</h1>
        <p class="mb-0 text-white">Juntá los sabores sueltos en un solo producto: en la carta queda una tarjeta «Pizza» y al tocarla se elige el sabor.</p>
    </div>
</div>

<div class="card mb-4 av-explica">
    <div class="card-body">
        <ol class="mb-0">
            <li>Revisá el nombre del producto base y destildá lo que no corresponda.</li>
            <li>Cada producto pasa a ser una variante con su propio precio y su receta.</li>
            <li>Los productos sueltos quedan <strong>inactivos</strong>, no se borran: los pedidos y reportes anteriores siguen intactos.</li>
        </ol>
    </div>
</div>

@forelse($sugerencias as $i => $s)
    <form method="POST" action="{{ route('products.agrupar-variantes.store') }}" class="card mb-4 av-grupo" data-av-grupo>
        @csrf
        <div class="card-header d-flex flex-wrap gap-3 align-items-end justify-content-between">
            <div class="flex-grow-1" style="max-width: 360px">
                <label class="form-label" for="base{{ $i }}">Nombre del producto base</label>
                <input type="text" class="form-control" id="base{{ $i }}" name="base" value="{{ $s['base'] }}" required maxlength="255">
            </div>
            <span class="badge bg-teal">{{ count($s['productos']) }} productos parecidos</span>
        </div>
        <div class="card-body">
            <div class="av-lista">
                @foreach($s['productos'] as $p)
                    <label class="av-item">
                        <input type="checkbox" class="form-check-input" name="ids[]" value="{{ $p['id'] }}" checked>
                        <span class="av-item__nombre">
                            <strong>{{ $p['variante'] }}</strong>
                            <small>hoy: {{ $p['nombre'] }}</small>
                        </span>
                        <span class="av-item__precio">${{ number_format($p['precio'], 0, ',', '.') }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end">
            <button type="submit" class="btn btn-primary"><i class="bi bi-diagram-3" aria-hidden="true"></i> Agrupar como variantes</button>
        </div>
    </form>
@empty
    <div class="card">
        <div class="empty">
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <div class="empty-t">No encontramos productos para agrupar</div>
            <div class="empty-s">Buscamos productos activos de la misma categoría que empiezan con la misma palabra, sin stock propio.</div>
        </div>
    </div>
@endforelse

@push('scripts')
<script>
document.querySelectorAll('[data-av-grupo]').forEach((form) => {
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const base = form.querySelector('input[name="base"]').value.trim();
        const elegidos = [...form.querySelectorAll('input[name="ids[]"]:checked')]
            .map((c) => c.closest('.av-item').querySelector('strong').textContent.trim());
        if (elegidos.length < 2) {
            Swal.fire({ icon: 'info', title: 'Elegí al menos dos', text: 'Para agrupar hacen falta dos productos o más.' });
            return;
        }
        Swal.fire({
            icon: 'question',
            title: `¿Crear «${escHtml(base)}» con ${elegidos.length} variantes?`,
            html: `<p class="mb-2">${elegidos.map(escHtml).join(' · ')}</p><small>Los productos sueltos quedan inactivos y conservan su historial.</small>`,
            showCancelButton: true,
            confirmButtonText: 'Sí, agrupar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
        }).then((r) => { if (r.isConfirmed) form.submit(); });
    });
});
</script>
@endpush
@endsection
