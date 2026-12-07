{{-- Migas de pan. Items: [['label' => 'Conur TV', 'url' => route(...)], ['label' => 'Horarios']]. El último no es enlace. --}}
@props(['items' => []])
<nav aria-label="Migas de pan" class="ds-breadcrumbs">
    <ol class="ds-breadcrumbs__list">
        @foreach($items as $item)
            @php $esUltimo = $loop->last; @endphp
            <li class="ds-breadcrumbs__item">
                @if(! $esUltimo && ! empty($item['url']))
                    <a href="{{ $item['url'] }}" class="ds-breadcrumbs__link">{{ $item['label'] }}</a>
                @else
                    <span class="ds-breadcrumbs__current" @if($esUltimo) aria-current="page" @endif>{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
