@include('public.sections._open')
    <div class="wrap">
        <div class="cta-box">
            @if($s['title'] !== '')<h2>{{ $s['title'] }}</h2>@endif
            @if($s['text'] !== '')<div class="rich">{!! \App\Support\PublicPage::rich($s['text']) !!}</div>@endif
            @if($s['button_label'] !== '')<a href="{{ $s['button_url'] ?: '#' }}" class="btn">{{ $s['button_label'] }}</a>@endif
        </div>
    </div>
</section>
