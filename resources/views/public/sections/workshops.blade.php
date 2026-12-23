@include('public.sections._open')
    <div class="wrap">
        @include('public.sections._heading')
        @if($workshops->isEmpty())
            <div class="empty">{{ $s['empty'] ?: 'Pronto publicamos los talleres de la temporada.' }}</div>
        @else
            <div class="ws-grid">
                @foreach($workshops as $w)
                    @php $left = $w->capacity === null ? null : max(0, $w->capacity - $w->active_count); @endphp
                    <article class="ws">
                        <div class="ws__meta">
                            @if($w->category)<span class="chip"><span class="dot" style="background: {{ $w->category->color ?: '#888' }}"></span>{{ $w->category->name }}</span>@endif
                            @if($w->status === 'EN_CURSO')<span class="chip">En curso</span>@endif
                            @if($left === 0)<span class="chip chip--dark">Lista de espera</span>@elseif($left !== null && $left <= 3)<span class="chip chip--dark">Últimos {{ $left }} lugares</span>@endif
                        </div>
                        <h3>{{ $w->name }}</h3>
                        <ul class="ws__rows">
                            @foreach($w->schedules as $sch)<li><i class="bi bi-clock"></i> {{ $sch->label() }}</li>@endforeach
                            @if($w->teacher)<li><i class="bi bi-person"></i> Con {{ $w->teacher->alias ?: $w->teacher->name }}</li>@endif
                            @if($w->starts_on)<li><i class="bi bi-calendar3"></i> Desde el {{ $w->starts_on->format('d/m') }}</li>@endif
                            <li><i class="bi bi-cash"></i> {{ $w->fee_cents ? \App\Services\Finance\ActivityFinanceService::money((int) $w->fee_cents).' por mes' : 'Gratuito' }}</li>
                        </ul>
                        @if($w->description)<p>{{ \Illuminate\Support\Str::limit($w->description, 140) }}</p>@endif
                        <a href="{{ route('public.workshop', $w) }}" class="btn">{{ $left === 0 ? 'Anotarme en lista de espera' : 'Inscribirme' }} <i class="bi bi-arrow-right"></i></a>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>
