@php
    $bg = array_key_exists($s['background'] ?? '', \App\Support\PublicPage::BACKGROUNDS) ? $s['background'] : 'negro';
    $img = $s['image'] ? \Illuminate\Support\Facades\Storage::disk('public')->url($s['image']) : null;
    $logo = asset(config($bg === 'claro' && ! $img ? 'app.brand.logo_light' : 'app.brand.logo'));
    $text = $s['text'] !== '' ? $s['text'] : $info['about'];
@endphp
<section @if(! empty($s['anchor'])) id="{{ $s['anchor'] }}" @endif data-sec="{{ $sid }}" class="hero bg-{{ $bg }} {{ $img ? 'has-image' : '' }}">
    @if($img)<img class="hero__bg" src="{{ $img }}" alt="" fetchpriority="high">@endif
    <div class="wrap">
        @if($s['show_logo'])<img class="hero__logo" src="{{ $logo }}" alt="{{ \App\Support\Branding::name() }} Espacio Cultural">@endif
        @if($s['title'] !== '')
            @if($s['show_logo'])<h2 style="font-size:clamp(1.5rem,3.6vw,2.4rem);font-weight:900;margin:0 0 14px">{{ $s['title'] }}</h2>@else<h1>{{ $s['title'] }}</h1>@endif
        @endif
        @if($text !== '')<div class="hero__text rich">{!! \App\Support\PublicPage::rich($text) !!}</div>@endif
        @if($s['button1_label'] !== '' || $s['button2_label'] !== '')
            <div class="actions">
                @if($s['button1_label'] !== '')<a href="{{ $s['button1_url'] ?: '#' }}" class="btn">{{ $s['button1_label'] }}</a>@endif
                @if($s['button2_label'] !== '')<a href="{{ $s['button2_url'] ?: '#' }}" class="btn btn--light">{{ $s['button2_label'] }}</a>@endif
            </div>
        @endif
    </div>
</section>
