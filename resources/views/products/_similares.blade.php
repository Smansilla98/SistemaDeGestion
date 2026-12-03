@if(session('similares'))
    <div class="alert alert-warning" role="alert">
        <strong><i class="bi bi-exclamation-triangle"></i> Ya hay productos con un nombre parecido</strong>
        <p class="mb-2 small">Si es el mismo, usá el que ya existe en vez de crear otro.</p>
        <ul class="mb-3 small">
            @foreach(session('similares') as $similar)
                <li>
                    <strong>{{ $similar['name'] }}</strong>
                    @if($similar['category'])<span class="text-muted">· {{ $similar['category'] }}</span>@endif
                    @unless($similar['is_active'])<span class="badge bg-secondary">Inactivo</span>@endunless
                    <a href="{{ route('products.edit', $similar['id']) }}" class="ms-1">Ver / editar</a>
                </li>
            @endforeach
        </ul>
        <button type="submit" name="confirmar_similar" value="1" class="btn btn-sm btn-warning">
            <i class="bi bi-plus-circle"></i> Es un producto distinto, crear igual
        </button>
    </div>
@endif
