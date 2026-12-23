<div class="pp-add">
    <details>
        <summary><i class="bi bi-plus-lg"></i> Agregar sección</summary>
        <form method="POST" action="{{ route('configuration.public-page.store') }}" class="pp-types">
            @csrf
            <input type="hidden" name="after" value="{{ $after }}">
            @foreach($types as $typeKey => $t)
                <button type="submit" name="type" value="{{ $typeKey }}">
                    <i class="bi bi-{{ $t['icon'] }}"></i>
                    <span><strong>{{ $t['label'] }}</strong><small>{{ \Illuminate\Support\Str::limit($t['help'], 70) }}</small></span>
                </button>
            @endforeach
        </form>
    </details>
</div>
