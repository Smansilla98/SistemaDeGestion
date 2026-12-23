@include('public.sections._open')
    <div class="wrap">
        <div class="text-block {{ $s['align'] === 'center' ? 'is-center' : '' }}">
            @include('public.sections._heading')
            <div class="rich">{!! \App\Support\PublicPage::rich($s['body']) !!}</div>
            @if($s['button_label'] !== '')<a href="{{ $s['button_url'] ?: '#' }}" class="btn">{{ $s['button_label'] }}</a>@endif
        </div>
    </div>
</section>
