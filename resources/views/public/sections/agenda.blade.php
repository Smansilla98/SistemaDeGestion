@include('public.sections._open')
    <div class="wrap">
        @include('public.sections._heading')
        @if($upcoming->isEmpty())
            <div class="empty">{{ $s['empty'] ?: 'Muy pronto, nuevas fechas.' }}</div>
        @else
            <ul class="agenda">
                @foreach($upcoming as $item)
                    <li>
                        <div class="date"><b>{{ $item['date']->format('d') }}</b><span>{{ $item['date']->locale('es')->isoFormat('MMM') }}</span></div>
                        <div>
                            <div class="ws__meta">
                                <span class="chip">{{ $item['kind'] }}</span>
                                @if($item['category'])<span class="chip"><span class="dot" style="background: {{ $item['color'] ?: '#888' }}"></span>{{ $item['category'] }}</span>@endif
                            </div>
                            <h3 style="margin-top: 6px">{{ $item['title'] }}</h3>
                            <small>{{ ucfirst($item['date']->locale('es')->isoFormat('dddd D [de] MMMM')) }}@if($item['time']) · {{ $item['time'] }} h @endif</small>
                            @if($item['description'])<p>{{ \Illuminate\Support\Str::limit($item['description'], 180) }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
