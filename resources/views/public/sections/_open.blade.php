{{-- Apertura común de una sección: ancla, fondo y marca para la vista previa del editor. --}}
<section @if(! empty($s['anchor'])) id="{{ $s['anchor'] }}" @endif data-sec="{{ $sid }}" class="block bg-{{ array_key_exists($s['background'] ?? '', \App\Support\PublicPage::BACKGROUNDS) ? $s['background'] : 'oscuro' }} {{ $class ?? '' }}">
