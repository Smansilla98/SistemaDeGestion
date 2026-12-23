{{-- Tarjeta de una sección (o del encabezado/pie) con su formulario. --}}
<details class="pp-card {{ $visible ? '' : 'is-hidden' }} {{ $frame ? 'is-frame' : '' }}" id="sec-{{ $sid }}" data-sid="{{ $sid }}" @if($openId === $sid) open @endif>
    <summary>
        <span class="pp-card__icon"><i class="bi bi-{{ $def['icon'] }}"></i></span>
        <span class="pp-card__name">
            <strong>{{ $def['label'] }}
                @if(! $visible)<span class="badge bg-secondary ms-1">Oculta</span>@endif
                @if(! empty($def['dynamic']))<span class="badge bg-light text-dark border ms-1" title="El contenido se completa solo">Automática</span>@endif
            </strong>
            <small>{{ $summary($data) ?: $def['help'] }}</small>
        </span>
        @unless($frame)
            <span class="pp-card__tools" onclick="event.stopPropagation()">
                <form method="POST" action="{{ route('configuration.public-page.move', $sid) }}">@csrf<input type="hidden" name="dir" value="up">
                    <button class="btn btn-sm btn-outline-secondary" @disabled($first) title="Subir" aria-label="Subir"><i class="bi bi-arrow-up"></i></button></form>
                <form method="POST" action="{{ route('configuration.public-page.move', $sid) }}">@csrf<input type="hidden" name="dir" value="down">
                    <button class="btn btn-sm btn-outline-secondary" @disabled($last) title="Bajar" aria-label="Bajar"><i class="bi bi-arrow-down"></i></button></form>
                <form method="POST" action="{{ route('configuration.public-page.toggle', $sid) }}">@csrf
                    <button class="btn btn-sm btn-outline-secondary" title="{{ $visible ? 'Ocultar' : 'Mostrar' }}" aria-label="{{ $visible ? 'Ocultar' : 'Mostrar' }}"><i class="bi bi-{{ $visible ? 'eye' : 'eye-slash' }}"></i></button></form>
                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más opciones"><i class="bi bi-three-dots"></i></button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><form method="POST" action="{{ route('configuration.public-page.duplicate', $sid) }}">@csrf<button class="dropdown-item"><i class="bi bi-copy"></i> Duplicar</button></form></li>
                        <li><form method="POST" action="{{ route('configuration.public-page.destroy', $sid) }}" onsubmit="return confirm('¿Eliminar la sección «{{ $def['label'] }}»?')">@csrf @method('DELETE')<button class="dropdown-item text-danger"><i class="bi bi-trash"></i> Eliminar</button></form></li>
                    </ul>
                </div>
            </span>
        @endunless
    </summary>
    <div class="pp-card__body">
        @if($summary($data) !== '')<p class="pp-card__help">{{ $def['help'] }}</p>@endif
        <form method="POST" action="{{ route('configuration.public-page.update', $sid) }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <input type="hidden" name="_section" value="{{ $sid }}">
            @if(old('_section') === $sid && $errors->any())
                <div class="alert alert-danger py-2 small">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif
            @foreach(\App\Support\PublicPage::fieldsFor($frame ? $sid : $type) as $f)
                @include('configuration.public-page._field', ['f' => $f, 'value' => $data[$f['key']] ?? null])
            @endforeach
            <div class="d-flex justify-content-end gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Guardar</button>
            </div>
        </form>
    </div>
</details>
