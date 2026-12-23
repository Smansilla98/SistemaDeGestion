@include('public.sections._open')
    <div class="wrap">
        <div class="split {{ $s['image_side'] === 'right' ? 'is-right' : '' }}">
            <div class="split__media">
                @if($s['image'])
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($s['image']) }}" alt="{{ $s['title'] }}" loading="lazy">
                @else
                    <div class="empty">Subí una foto desde el editor.</div>
                @endif
            </div>
            <div class="split__body">
                @include('public.sections._heading')
                <div class="rich">{!! \App\Support\PublicPage::rich($s['body']) !!}</div>
                @if($s['button_label'] !== '')<a href="{{ $s['button_url'] ?: '#' }}" class="btn">{{ $s['button_label'] }}</a>@endif
            </div>
        </div>
    </div>
</section>
