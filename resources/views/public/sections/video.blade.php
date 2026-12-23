@php $embed = \App\Support\PublicPage::embedUrl($s['url']); @endphp
@include('public.sections._open')
    <div class="wrap">
        @include('public.sections._heading')
        @if($embed)
            <div class="video"><iframe src="{{ $embed }}" title="{{ $s['title'] ?: 'Video' }}" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe></div>
        @else
            <div class="empty">Pegá un link de YouTube o Vimeo desde el editor.</div>
        @endif
        @if($s['body'] !== '')<div class="video-text rich">{!! \App\Support\PublicPage::rich($s['body']) !!}</div>@endif
    </div>
</section>
