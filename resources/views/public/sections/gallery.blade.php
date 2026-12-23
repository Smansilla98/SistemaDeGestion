@include('public.sections._open')
    <div class="wrap">
        @include('public.sections._heading')
        @if(count($s['images']))
            <div class="gallery">
                @foreach($s['images'] as $path)
                    @php $url = \Illuminate\Support\Facades\Storage::disk('public')->url($path); @endphp
                    <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="" loading="lazy"></a>
                @endforeach
            </div>
        @else
            <div class="empty">Todavía no hay fotos en esta galería.</div>
        @endif
    </div>
</section>
