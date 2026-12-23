@include('public.sections._open')
    <div class="wrap">
        @include('public.sections._heading')
        @if(count($s['items']))
            <div class="space-grid">
                @foreach($s['items'] as $item)
                    <article>
                        @if($item['icon'] ?? '')<i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i>@endif
                        @if($item['title'] ?? '')<h3>{{ $item['title'] }}</h3>@endif
                        @if($item['text'] ?? '')<p>{{ $item['text'] }}</p>@endif
                    </article>
                @endforeach
            </div>
        @endif
        @if($s['footer'] !== '')<div class="about rich">{!! \App\Support\PublicPage::rich($s['footer']) !!}</div>@endif
    </div>
</section>
