@extends('layouts.app')

@section('title', 'Editar varios productos')
@section('breadcrumbs')
    <x-ds.breadcrumbs :items="[['label' => 'Inicio', 'url' => route('dashboard')], ['label' => 'Productos', 'url' => route('products.index')], ['label' => 'Editar varios']]" />
@endsection

@section('content')
@php $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); @endphp
<div class="row mb-4">
    <div class="col-12">
        <h1 class="text-white mb-2"><i class="bi bi-pencil-square" aria-hidden="true"></i> Editar varios productos</h1>
        <p class="mb-0 text-white">Cambiá todos juntos con las herramientas, o cada uno en su fila. Nada se guarda hasta que toques «Guardar cambios».</p>
    </div>
</div>

@if($errors->any())
<div class="alert alert-danger" role="alert">
    <ul class="mb-0">@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if($parecidos->isNotEmpty())
<details class="card mb-4 em-parecidos">
    <summary><i class="bi bi-lightbulb" aria-hidden="true"></i> Hay {{ $parecidos->count() }} {{ $parecidos->count() === 1 ? 'producto parecido que no elegiste' : 'productos parecidos que no elegiste' }}</summary>
    <form method="GET" action="{{ route('products.edicion-masiva') }}" class="card-body" data-sumar-parecidos>
        @foreach($productos as $p)<input type="hidden" name="ids[]" value="{{ $p->id }}">@endforeach
        <div class="av-lista mb-3">
            @foreach($parecidos as $p)
            <label class="av-item">
                <input type="checkbox" class="form-check-input" name="ids[]" value="{{ $p->id }}">
                <span class="av-item__nombre">
                    <strong>{{ $p->name }}</strong>
                    <small>{{ $p->category->name ?? 'Sin categoría' }}{{ $p->is_active ? '' : ' · Inactivo' }}</small>
                </span>
                <span class="av-item__precio">${{ number_format((float) $p->price, 0, ',', '.') }}</span>
            </label>
            @endforeach
        </div>
        <button type="submit" class="btn btn-outline-primary">Sumar los tildados</button>
    </form>
</details>
@endif

<form method="POST" action="{{ route('products.edicion-masiva.update') }}" id="formMasiva" novalidate>
    @csrf
    @method('PUT')
    @foreach($productos as $p)<input type="hidden" name="lista[]" value="{{ $p->id }}" data-lista="{{ $p->id }}">@endforeach

    <div class="card mb-4">
        <div class="card-header"><h2 class="h5 mb-0">Aplicar a todos los de la lista</h2></div>
        <div class="card-body em-herramientas">
            <fieldset>
                <legend>Precio</legend>
                <div class="em-linea">
                    <select class="form-select" id="precioModo" aria-label="Qué hacer con el precio">
                        <option value="subir">Subir %</option>
                        <option value="bajar">Bajar %</option>
                        <option value="sumar">Sumar $</option>
                        <option value="restar">Restar $</option>
                        <option value="fijar">Dejar en $</option>
                    </select>
                    <input type="number" class="form-control" id="precioValor" min="0" step="0.01" inputmode="decimal" placeholder="Ej: 10" aria-label="Porcentaje o monto">
                    <select class="form-select em-redondeo" id="precioRedondeo" aria-label="Redondeo">
                        <option value="1">Sin redondear</option>
                        <option value="100" selected>Redondear a $100</option>
                        <option value="500">Redondear a $500</option>
                        <option value="1000">Redondear a $1.000</option>
                    </select>
                    <button type="button" class="btn btn-outline-primary" data-aplicar="precio">Aplicar</button>
                </div>
                <small class="text-muted">Se calcula siempre sobre el precio guardado: aplicarlo dos veces no lo aumenta dos veces.</small>
            </fieldset>
            <fieldset>
                <legend>Categoría</legend>
                <div class="em-linea">
                    <select class="form-select" id="categoriaTodos" aria-label="Categoría para todos">
                        <option value="">Elegí una categoría</option>
                        @foreach($categorias as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                    </select>
                    <button type="button" class="btn btn-outline-primary" data-aplicar="categoria">Aplicar</button>
                </div>
            </fieldset>
            <fieldset>
                <legend>Cambiar una palabra del nombre</legend>
                <div class="em-linea">
                    <input type="text" class="form-control" id="nombreBuscar" placeholder="Ej: mila" aria-label="Palabra a reemplazar">
                    <span aria-hidden="true">→</span>
                    <input type="text" class="form-control" id="nombrePoner" placeholder="Ej: Milanesa" aria-label="Palabra nueva">
                    <button type="button" class="btn btn-outline-primary" data-aplicar="nombre">Aplicar</button>
                </div>
            </fieldset>
            <fieldset>
                <legend>Estado</legend>
                <div class="em-linea">
                    <button type="button" class="btn btn-outline-primary" data-estado="1">Activar todos</button>
                    <button type="button" class="btn btn-outline-secondary" data-estado="0">Desactivar todos</button>
                </div>
            </fieldset>
        </div>
    </div>

    <div class="card em-lista-card">
        <div class="card-header"><h2 class="h5 mb-0">Productos de la lista: <b data-total>{{ $productos->count() }}</b></h2></div>
        <div class="card-body">
            @foreach($productos as $p)
            @php $k = "items.{$p->id}"; $n = "items[{$p->id}]"; @endphp
            <div class="em-fila" data-fila="{{ $p->id }}" role="group" aria-label="{{ $p->name }}">
                <input type="hidden" name="{{ $n }}[version]" value="{{ old("$k.version", \App\Services\EdicionMasivaProductos::version($p)) }}">
                <div class="em-campo em-campo--nombre">
                    <label for="n{{ $p->id }}">Nombre</label>
                    <input type="text" class="form-control" id="n{{ $p->id }}" name="{{ $n }}[name]" value="{{ old("$k.name", $p->name) }}" data-original="{{ $p->name }}" data-campo="nombre" maxlength="255" required>
                    <small class="em-antes" hidden></small>
                </div>
                <div class="em-campo">
                    <label for="c{{ $p->id }}">Categoría</label>
                    <select class="form-select" id="c{{ $p->id }}" name="{{ $n }}[category_id]" data-original="{{ $p->category_id }}" data-campo="categoria">
                        @if(! $p->category_id)<option value="">Sin categoría</option>@endif
                        @foreach($categorias as $c)<option value="{{ $c->id }}" @selected((string) old("$k.category_id", $p->category_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                    <small class="em-antes" hidden></small>
                </div>
                @if($p->variants->isEmpty())
                <div class="em-campo em-campo--precio">
                    <label for="p{{ $p->id }}">Precio ($)</label>
                    <input type="number" class="form-control" id="p{{ $p->id }}" name="{{ $n }}[price]" value="{{ old("$k.price", $num($p->price)) }}" data-original="{{ $num($p->price) }}" data-campo="precio" min="0" max="99999999" step="0.01" inputmode="decimal" required>
                    <small class="em-antes" hidden></small>
                </div>
                @else
                <div class="em-campo em-campo--precio"><span class="em-rotulo">Precio</span><span class="text-muted">Según la variante</span></div>
                @endif
                <div class="em-campo em-campo--estado">
                    <label for="e{{ $p->id }}">Estado</label>
                    <select class="form-select" id="e{{ $p->id }}" name="{{ $n }}[is_active]" data-original="{{ (int) $p->is_active }}" data-campo="estado">
                        <option value="1" @selected((string) old("$k.is_active", (int) $p->is_active) === '1')>Activo</option>
                        <option value="0" @selected((string) old("$k.is_active", (int) $p->is_active) === '0')>Inactivo</option>
                    </select>
                    <small class="em-antes" hidden></small>
                </div>
                <button type="button" class="btn btn-outline-secondary em-quitar" data-quitar aria-label="Sacar {{ $p->name }} de la lista" title="Sacar de la lista (no borra el producto)"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                @if($p->variants->isNotEmpty())
                <div class="em-variantes">
                    @foreach($p->variants as $v)
                    <div class="em-campo">
                        <label for="v{{ $v->id }}">{{ $v->name }} ($)</label>
                        <input type="number" class="form-control" id="v{{ $v->id }}" name="{{ $n }}[variants][{{ $v->id }}]" value="{{ old("$k.variants.{$v->id}", $num($v->price)) }}" data-original="{{ $num($v->price) }}" data-campo="precio" min="0" max="99999999" step="0.01" inputmode="decimal" required>
                        <small class="em-antes" hidden></small>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>
            @endforeach
        </div>
    </div>

    <div class="em-barra" role="region" aria-label="Guardar cambios">
        <strong aria-live="polite" data-resumen>Sin cambios todavía</strong>
        <button type="button" class="btn btn-outline-secondary" data-deshacer disabled>Deshacer</button>
        <button type="submit" class="btn btn-primary" data-guardar disabled><i class="bi bi-check-lg" aria-hidden="true"></i> Guardar cambios</button>
    </div>
</form>

@push('scripts')
<script>
(() => {
    const form = document.getElementById('formMasiva');
    const $ = (s) => form.querySelector(s);
    const campos = (tipo) => [...form.querySelectorAll(tipo ? `[data-campo="${tipo}"]` : '[data-campo]')];
    const plata = (v) => '$' + Number(v).toLocaleString('es-AR', { maximumFractionDigits: 2 });
    let enviando = false;

    const cambio = (c) => c.dataset.campo === 'precio'
        ? c.value === '' || Number(c.value) !== Number(c.dataset.original)
        : c.value.trim() !== c.dataset.original;
    const antes = (c) => {
        if (c.dataset.campo === 'precio') return plata(c.dataset.original);
        if (c.tagName === 'SELECT') return [...c.options].find((o) => o.value === c.dataset.original)?.text ?? 'Sin categoría';
        return c.dataset.original;
    };
    const filasCambiadas = () => [...form.querySelectorAll('[data-fila]')].filter((f) => [...f.querySelectorAll('[data-campo]')].some(cambio));

    const actualizar = () => {
        campos().forEach((c) => {
            const nota = c.parentElement.querySelector('.em-antes');
            const si = cambio(c);
            nota.hidden = !si;
            nota.textContent = si ? `Antes: ${antes(c)}` : '';
        });
        const cambiadas = filasCambiadas();
        form.querySelectorAll('[data-fila]').forEach((f) => f.classList.toggle('em-fila--cambio', cambiadas.includes(f)));
        const n = cambiadas.length;
        $('[data-resumen]').textContent = n === 0 ? 'Sin cambios todavía' : (n === 1 ? '1 producto con cambios' : `${n} productos con cambios`);
        $('[data-guardar]').disabled = $('[data-deshacer]').disabled = n === 0;
    };
    const avisar = (title, text) => Swal.fire({ icon: 'info', title, text });

    const aplicar = {
        precio() {
            const texto = $('#precioValor').value, modo = $('#precioModo').value, paso = Number($('#precioRedondeo').value);
            const valor = Number(texto);
            if (texto === '' || !(valor >= 0)) return avisar('Falta el número', 'Escribí el porcentaje o el monto a aplicar.');
            campos('precio').forEach((c) => {
                const base = Number(c.dataset.original);
                let nuevo = { subir: base * (1 + valor / 100), bajar: base * (1 - valor / 100), sumar: base + valor, restar: base - valor, fijar: valor }[modo];
                // «Dejar en $» respeta el número escrito, sin redondeo.
                nuevo = modo === 'fijar' || paso === 1 ? Math.round(nuevo * 100) / 100 : Math.round(nuevo / paso) * paso;
                c.value = Math.max(0, nuevo);
            });
        },
        categoria() {
            const v = $('#categoriaTodos').value;
            if (!v) return avisar('Falta la categoría', 'Elegí a qué categoría pasan los productos.');
            campos('categoria').forEach((c) => { c.value = v; });
        },
        nombre() {
            const buscar = $('#nombreBuscar').value.trim(), poner = $('#nombrePoner').value.trim();
            if (!buscar) return avisar('Falta la palabra', 'Escribí qué palabra del nombre querés cambiar.');
            // Palabra entera: «mila» no toca «Milanesa».
            const re = new RegExp(`(?<![\\p{L}\\d])${buscar.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(?![\\p{L}\\d])`, 'giu');
            let tocados = 0;
            campos('nombre').forEach((c) => {
                const nuevo = c.value.replace(re, () => poner).replace(/\s+/g, ' ').trim();
                if (nuevo && nuevo !== c.value) { c.value = nuevo; tocados++; }
            });
            if (!tocados) avisar('No encontramos esa palabra', `Ningún nombre de la lista tiene «${buscar}» para cambiar.`);
        },
    };

    form.addEventListener('input', actualizar);
    form.addEventListener('change', actualizar);
    form.querySelectorAll('[data-aplicar]').forEach((b) => b.addEventListener('click', () => { aplicar[b.dataset.aplicar](); actualizar(); }));
    form.querySelectorAll('[data-estado]').forEach((b) => b.addEventListener('click', () => { campos('estado').forEach((c) => { c.value = b.dataset.estado; }); actualizar(); }));
    // Enter en una herramienta la aplica, en vez de guardar todo.
    form.querySelector('.em-herramientas').addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') return;
        e.preventDefault();
        e.target.closest('fieldset').querySelector('[data-aplicar]').click();
    });
    $('[data-deshacer]').addEventListener('click', () => { campos().forEach((c) => { c.value = c.dataset.original; }); actualizar(); });
    form.querySelectorAll('[data-quitar]').forEach((b) => b.addEventListener('click', () => {
        const filas = form.querySelectorAll('[data-fila]');
        if (filas.length === 1) return avisar('Es el último', 'Para elegir otros productos, volvé al listado.');
        const fila = b.closest('[data-fila]');
        const vecina = fila.nextElementSibling ?? fila.previousElementSibling;
        form.querySelector(`[data-lista="${fila.dataset.fila}"]`).remove();
        fila.remove();
        vecina?.querySelector('[data-quitar]').focus();
        $('[data-total]').textContent = filas.length - 1;
        actualizar();
    }));

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const malo = campos().find((c) => !c.checkValidity());
        if (malo) { malo.reportValidity(); return; }
        const filas = filasCambiadas();
        if (!filas.length) return;
        const nombres = filas.slice(0, 8).map((f) => escHtml(f.querySelector('[data-campo="nombre"]').value));
        const bajas = filas.filter((f) => { const c = f.querySelector('[data-campo="estado"]'); return cambio(c) && c.value === '0'; }).length;
        Swal.fire({
            icon: 'question',
            title: filas.length === 1 ? '¿Guardar los cambios de 1 producto?' : `¿Guardar los cambios de ${filas.length} productos?`,
            html: `<p class="mb-2">${nombres.join(' · ')}${filas.length > 8 ? ` y ${filas.length - 8} más` : ''}</p>`
                + (bajas ? `<p class="mb-2"><strong>${bajas === 1 ? '1 deja' : `${bajas} dejan`} de estar a la venta.</strong></p>` : '')
                + '<small>Los pedidos ya cargados conservan su precio.</small>',
            showCancelButton: true, confirmButtonText: 'Sí, guardar', cancelButtonText: 'Seguir editando', reverseButtons: true,
        }).then((r) => {
            if (!r.isConfirmed) return;
            // Solo viajan las filas con cambios.
            enviando = true;
            form.querySelectorAll('[data-fila]').forEach((f) => { if (!filas.includes(f)) f.querySelectorAll('input, select').forEach((c) => { c.disabled = true; }); });
            form.submit();
        });
    });
    window.addEventListener('beforeunload', (e) => { if (!enviando && filasCambiadas().length) e.preventDefault(); });
    actualizar();
})();
</script>
@endpush
@endsection
