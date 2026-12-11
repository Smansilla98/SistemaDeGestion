{{-- Paleta de marca aplicada a las utilidades de Bootstrap (bg-*, text-*, badges, alertas).
     Recibe $colors = Branding::palette(...) (Patuka: negro #111111 / #000000). Éxito, advertencia y
     peligro son fijos de la marca (ver resources/css/components/brand-palette.css). --}}
@php
    $brandRgb = static function (string $hex): string {
        $hex = ltrim($hex, '#');
        return hexdec(substr($hex, 0, 2)).', '.hexdec(substr($hex, 2, 2)).', '.hexdec(substr($hex, 4, 2));
    };
@endphp
<style>
    body.conurbania-app {
        --brand-primary: {{ $colors['primary'] }};
        --brand-secondary: {{ $colors['secondary'] }};
        --bs-primary: {{ $colors['primary'] }};
        --bs-primary-rgb: {{ $brandRgb($colors['primary']) }};
    }
</style>
