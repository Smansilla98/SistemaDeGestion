{{-- Paleta de marca aplicada a las utilidades de Bootstrap (bg-*, text-*, badges, alertas).
     Recibe $colors = Branding::palette(...). Los colores fijos (oscuro, gris, ámbar) salen de la marca Conurbania. --}}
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
        --brand-accent: {{ $colors['accent'] }};
        --bs-primary: {{ $colors['primary'] }};
        --bs-primary-rgb: {{ $brandRgb($colors['primary']) }};
        --bs-success: {{ $colors['secondary'] }};
        --bs-success-rgb: {{ $brandRgb($colors['secondary']) }};
        --bs-info: {{ $colors['primary'] }};
        --bs-info-rgb: {{ $brandRgb($colors['primary']) }};
        --bs-danger: {{ $colors['accent'] }};
        --bs-danger-rgb: {{ $brandRgb($colors['accent']) }};
    }
</style>
