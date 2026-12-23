<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Restaurant;
use Illuminate\Support\Str;

/**
 * Página principal de la web pública armada por secciones (estilo constructor de páginas).
 *
 * Se guarda en settings['public_page'] de la organización:
 *   ['header' => [...], 'footer' => [...], 'sections' => [['id','type','visible','data'], ...]]
 *
 * Cada tipo de sección declara sus campos; con eso se arma el formulario del editor, se valida
 * lo que llega y se dibuja la sección en resources/views/public/sections/{tipo}.blade.php.
 */
final class PublicPage
{
    public const MAX_SECTIONS = 30;

    /** Fondos disponibles para cada sección. */
    public const BACKGROUNDS = [
        'oscuro' => 'Oscuro',
        'negro' => 'Negro profundo',
        'grafito' => 'Grafito (un poco más claro)',
        'claro' => 'Claro (papel)',
    ];

    /** Íconos sugeridos (Bootstrap Icons) para tarjetas y enlaces. */
    public const ICONS = [
        'easel' => 'Taller', 'music-note-beamed' => 'Música', 'mic' => 'Micrófono', 'palette' => 'Arte',
        'camera-reels' => 'Cine', 'book' => 'Libro', 'people' => 'Comunidad', 'heart' => 'Corazón',
        'shop-window' => 'Feria', 'cup-hot' => 'Barra', 'egg-fried' => 'Comida', 'basket' => 'Nodo',
        'calendar-event' => 'Fecha', 'star' => 'Estrella', 'lightbulb' => 'Idea', 'tree' => 'Naturaleza',
        'house-heart' => 'Casa', 'balloon' => 'Fiesta', 'brush' => 'Pincel', 'scissors' => 'Oficios',
        'geo-alt' => 'Ubicación', 'clock' => 'Horario', 'whatsapp' => 'WhatsApp', 'instagram' => 'Instagram',
    ];

    /**
     * Tipos de sección. Campos: text, textarea (admite **negrita**, listas y links), url, bool,
     * select, icon, image, images (galería) y repeater (lista de ítems con sus propios campos).
     *
     * @return array<string, array{label: string, icon: string, help: string, dynamic?: bool, fields: array<int, array<string, mixed>>}>
     */
    public static function types(): array
    {
        $button = fn (string $n, string $label) => [
            ['key' => "{$n}_label", 'label' => "{$label}: texto", 'type' => 'text', 'max' => 40],
            ['key' => "{$n}_url", 'label' => "{$label}: enlace", 'type' => 'url', 'help' => 'Ej.: #talleres, /taller/3, https://…, https://wa.me/…'],
        ];
        $heading = [
            ['key' => 'kicker', 'label' => 'Antetítulo', 'type' => 'text', 'max' => 60, 'help' => 'La línea chiquita en mayúsculas arriba del título.'],
            ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'max' => 120],
        ];

        return [
            'hero' => [
                'label' => 'Portada', 'icon' => 'stars',
                'help' => 'La primera pantalla: logo o título, una frase y botones. Puede llevar una foto de fondo.',
                'fields' => [
                    ['key' => 'show_logo', 'label' => 'Mostrar el logo grande', 'type' => 'bool'],
                    ['key' => 'title', 'label' => 'Título (opcional, va debajo del logo)', 'type' => 'text', 'max' => 120],
                    ['key' => 'text', 'label' => 'Frase', 'type' => 'textarea', 'max' => 600, 'help' => 'Si la dejás vacía se usa la presentación de Configuración → Web pública.'],
                    ['key' => 'image', 'label' => 'Foto de fondo (opcional)', 'type' => 'image'],
                    ...$button('button1', 'Botón principal'),
                    ...$button('button2', 'Botón secundario'),
                ],
            ],
            'workshops' => [
                'label' => 'Talleres', 'icon' => 'easel', 'dynamic' => true,
                'help' => 'Se completa solo con los talleres con inscripción abierta o en curso.',
                'fields' => [...$heading, ['key' => 'empty', 'label' => 'Texto cuando no hay talleres', 'type' => 'text', 'max' => 200]],
            ],
            'nodo' => [
                'label' => 'Pedidos del Nodo', 'icon' => 'basket', 'dynamic' => true,
                'help' => 'Muestra los ciclos de pedidos abiertos. Si no hay ninguno, la sección no aparece.',
                'fields' => $heading,
            ],
            'agenda' => [
                'label' => 'Agenda', 'icon' => 'calendar-event', 'dynamic' => true,
                'help' => 'Eventos, ferias y fechas especiales de los próximos 90 días.',
                'fields' => [...$heading, ['key' => 'empty', 'label' => 'Texto cuando no hay fechas', 'type' => 'text', 'max' => 200]],
            ],
            'features' => [
                'label' => 'Tarjetas con íconos', 'icon' => 'grid',
                'help' => 'Hasta 8 tarjetas con ícono, título y texto. Ideal para contar qué hay en el espacio.',
                'fields' => [
                    ...$heading,
                    ['key' => 'items', 'label' => 'Tarjetas', 'type' => 'repeater', 'max_items' => 8, 'fields' => [
                        ['key' => 'icon', 'label' => 'Ícono', 'type' => 'icon'],
                        ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'max' => 60],
                        ['key' => 'text', 'label' => 'Texto', 'type' => 'text', 'max' => 220],
                    ]],
                    ['key' => 'footer', 'label' => 'Texto al pie', 'type' => 'textarea', 'max' => 400],
                ],
            ],
            'text' => [
                'label' => 'Texto', 'icon' => 'text-paragraph',
                'help' => 'Un bloque de texto libre, con botón opcional.',
                'fields' => [
                    ...$heading,
                    ['key' => 'body', 'label' => 'Texto', 'type' => 'textarea', 'max' => 4000],
                    ['key' => 'align', 'label' => 'Alineación', 'type' => 'select', 'options' => ['left' => 'Izquierda', 'center' => 'Centrado']],
                    ...$button('button', 'Botón'),
                ],
            ],
            'image_text' => [
                'label' => 'Imagen y texto', 'icon' => 'layout-split',
                'help' => 'Una foto al costado de un texto.',
                'fields' => [
                    ...$heading,
                    ['key' => 'body', 'label' => 'Texto', 'type' => 'textarea', 'max' => 3000],
                    ['key' => 'image', 'label' => 'Foto', 'type' => 'image'],
                    ['key' => 'image_side', 'label' => 'Lado de la foto', 'type' => 'select', 'options' => ['left' => 'Izquierda', 'right' => 'Derecha']],
                    ...$button('button', 'Botón'),
                ],
            ],
            'gallery' => [
                'label' => 'Galería de fotos', 'icon' => 'images',
                'help' => 'Hasta 12 fotos en grilla.',
                'fields' => [...$heading, ['key' => 'images', 'label' => 'Fotos', 'type' => 'images', 'max_items' => 12]],
            ],
            'video' => [
                'label' => 'Video', 'icon' => 'play-btn',
                'help' => 'Un video de YouTube o Vimeo.',
                'fields' => [
                    ...$heading,
                    ['key' => 'url', 'label' => 'Link del video', 'type' => 'url', 'help' => 'Pegá el link de YouTube o Vimeo.'],
                    ['key' => 'body', 'label' => 'Texto (opcional)', 'type' => 'textarea', 'max' => 800],
                ],
            ],
            'cta' => [
                'label' => 'Llamado a la acción', 'icon' => 'megaphone',
                'help' => 'Una franja destacada con un mensaje y un botón.',
                'fields' => [
                    ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'max' => 120],
                    ['key' => 'text', 'label' => 'Texto', 'type' => 'textarea', 'max' => 400],
                    ...$button('button', 'Botón'),
                ],
            ],
            'contact' => [
                'label' => 'Contacto', 'icon' => 'geo-alt', 'dynamic' => true,
                'help' => 'Dirección, horarios, WhatsApp, Instagram, teléfono y email. Son los mismos datos de Configuración → Web pública: cambiarlos acá los cambia allá.',
                'fields' => [
                    ...$heading,
                    ['key' => 'contact_info', 'label' => 'Datos de contacto', 'type' => 'contact_info'],
                    ['key' => 'empty', 'label' => 'Texto cuando no hay ningún dato cargado', 'type' => 'text', 'max' => 200],
                ],
            ],
        ];
    }

    /** Campos comunes a todas las secciones del contenido. */
    public static function commonFields(): array
    {
        return [
            ['key' => 'anchor', 'label' => 'Ancla (para el menú)', 'type' => 'text', 'max' => 40, 'help' => 'Ej.: talleres → se llega con el enlace #talleres. Solo letras, números y guiones.'],
            ['key' => 'background', 'label' => 'Fondo', 'type' => 'select', 'options' => self::BACKGROUNDS],
        ];
    }

    /** Encabezado (siempre arriba) y pie (siempre abajo). */
    public static function frameTypes(): array
    {
        $links = fn (int $max) => ['key' => 'links', 'label' => 'Enlaces', 'type' => 'repeater', 'max_items' => $max, 'fields' => [
            ['key' => 'label', 'label' => 'Texto', 'type' => 'text', 'max' => 40],
            ['key' => 'url', 'label' => 'Enlace', 'type' => 'url'],
        ]];

        return [
            'header' => [
                'label' => 'Encabezado', 'icon' => 'window-dock',
                'help' => 'La barra de arriba, fija al hacer scroll: logo, menú y botón para el equipo.',
                'fields' => [
                    ['key' => 'show_logo', 'label' => 'Mostrar el logo', 'type' => 'bool'],
                    ['key' => 'brand_text', 'label' => 'Texto junto al logo (opcional)', 'type' => 'text', 'max' => 60],
                    $links(7),
                    ['key' => 'show_team', 'label' => 'Mostrar el botón de ingreso del equipo', 'type' => 'bool'],
                    ['key' => 'team_label', 'label' => 'Texto del botón del equipo', 'type' => 'text', 'max' => 30],
                ],
            ],
            'footer' => [
                'label' => 'Pie de página', 'icon' => 'window-desktop',
                'help' => 'El cierre de la página: logo, texto, redes y enlaces.',
                'fields' => [
                    ['key' => 'show_logo', 'label' => 'Mostrar el logo', 'type' => 'bool'],
                    ['key' => 'text', 'label' => 'Texto', 'type' => 'textarea', 'max' => 400],
                    ['key' => 'show_social', 'label' => 'Mostrar Instagram y WhatsApp', 'type' => 'bool'],
                    $links(6),
                    ['key' => 'copyright', 'label' => 'Línea final', 'type' => 'text', 'max' => 120, 'help' => '{año} se reemplaza por el año actual.'],
                ],
            ],
        ];
    }

    /** Definición de un tipo (sección o marco). */
    public static function definition(string $type): ?array
    {
        return self::types()[$type] ?? self::frameTypes()[$type] ?? null;
    }

    /** Campos que edita el formulario de una sección (los suyos + los comunes si es del contenido). */
    public static function fieldsFor(string $type): array
    {
        $def = self::definition($type);
        if (! $def) {
            return [];
        }

        return isset(self::types()[$type]) ? [...$def['fields'], ...self::commonFields()] : $def['fields'];
    }

    /** Contenido inicial de cada tipo al agregarlo. */
    public static function blank(string $type): array
    {
        $brand = Branding::name();

        return match ($type) {
            'hero' => ['show_logo' => true, 'title' => '', 'text' => '', 'image' => null,
                'button1_label' => 'Ver talleres', 'button1_url' => '#talleres', 'button2_label' => 'Próximas fechas', 'button2_url' => '#agenda', 'background' => 'negro'],
            'workshops' => ['kicker' => 'Inscripción abierta', 'title' => 'Talleres', 'anchor' => 'talleres', 'background' => 'oscuro',
                'empty' => 'Pronto publicamos los talleres de la temporada. Seguinos para enterarte primero.'],
            'nodo' => ['kicker' => 'Nodo', 'title' => 'Pedidos abiertos', 'anchor' => 'nodo', 'background' => 'oscuro'],
            'agenda' => ['kicker' => 'Agenda', 'title' => 'Próximas fechas', 'anchor' => 'agenda', 'background' => 'grafito',
                'empty' => 'Estamos armando la agenda. Muy pronto, nuevas fechas.'],
            'features' => ['kicker' => 'El espacio', 'title' => 'Mucho más que talleres', 'anchor' => 'espacio', 'background' => 'oscuro',
                'items' => [
                    ['icon' => 'easel', 'title' => 'Talleres', 'text' => 'Música, teatro, danza, artes y oficios, con grupos reducidos y profes del barrio.'],
                    ['icon' => 'music-note-beamed', 'title' => 'Shows y eventos', 'text' => 'Fechas en vivo, varietés, presentaciones de fin de taller y propuestas para toda la familia.'],
                    ['icon' => 'shop-window', 'title' => 'Feria', 'text' => 'Emprendedores y productores locales con sus productos todo el año.'],
                    ['icon' => 'cup-hot', 'title' => 'Barra', 'text' => 'Algo rico para tomar y picar antes, durante y después de cada actividad.'],
                ],
                'footer' => '¿Querés dar un taller, tocar o sumarte a la feria? Escribinos y armamos algo juntos.'],
            'text' => ['kicker' => '', 'title' => 'Nuevo bloque de texto', 'body' => 'Escribí acá. Podés usar **negrita**, listas con guiones y [links](https://…).', 'align' => 'left', 'background' => 'oscuro'],
            'image_text' => ['kicker' => '', 'title' => 'Imagen y texto', 'body' => 'Contá algo sobre esta foto.', 'image' => null, 'image_side' => 'left', 'background' => 'oscuro'],
            'gallery' => ['kicker' => 'Fotos', 'title' => 'Así se vive '.$brand, 'images' => [], 'background' => 'grafito'],
            'video' => ['kicker' => '', 'title' => 'Video', 'url' => '', 'body' => '', 'background' => 'negro'],
            'cta' => ['title' => '¿Te sumás?', 'text' => 'Escribinos y armamos algo juntos.', 'button_label' => 'Escribinos', 'button_url' => '#contacto', 'background' => 'claro'],
            'contact' => ['kicker' => 'Contacto', 'title' => 'Vení a '.$brand, 'anchor' => 'contacto', 'background' => 'negro',
                'empty' => 'Muy pronto vas a encontrar acá cómo llegar y cómo escribirnos.'],
            'header' => ['show_logo' => true, 'brand_text' => '', 'show_team' => true, 'team_label' => 'Equipo', 'links' => [
                ['label' => 'Talleres', 'url' => '#talleres'], ['label' => 'Agenda', 'url' => '#agenda'],
                ['label' => 'El espacio', 'url' => '#espacio'], ['label' => 'Contacto', 'url' => '#contacto'],
            ]],
            'footer' => ['show_logo' => true, 'text' => '', 'show_social' => true,
                'links' => [['label' => 'Privacidad', 'url' => '/privacidad']], 'copyright' => '© {año} '.$brand.' · Espacio cultural'],
            default => [],
        };
    }

    /** La página tal como estaba antes del editor: portada, talleres, nodo, agenda, el espacio y contacto. */
    public static function defaults(): array
    {
        $sections = [];
        // Ids fijos: la página de fábrica tiene que poder editarse antes de guardarse por primera vez.
        foreach (['portada' => 'hero', 'talleres' => 'workshops', 'nodo' => 'nodo', 'agenda' => 'agenda', 'espacio' => 'features', 'contacto' => 'contact'] as $id => $type) {
            $sections[] = ['id' => $id, 'type' => $type, 'visible' => true, 'data' => self::blank($type)];
        }

        return ['header' => self::blank('header'), 'footer' => self::blank('footer'), 'sections' => $sections];
    }

    /** Página de la organización (o la de fábrica si todavía no se editó). */
    public static function load(?Restaurant $org): array
    {
        $settings = is_array($org?->settings) ? $org->settings : [];
        $saved = $settings['public_page'] ?? null;
        if (! is_array($saved) || ! isset($saved['sections']) || ! is_array($saved['sections'])) {
            return self::defaults();
        }

        $sections = [];
        foreach ($saved['sections'] as $s) {
            if (! is_array($s) || ! isset(self::types()[$s['type'] ?? ''])) {
                continue;
            }
            $sections[] = [
                'id' => is_string($s['id'] ?? null) ? $s['id'] : self::newId(),
                'type' => $s['type'],
                'visible' => (bool) ($s['visible'] ?? true),
                'data' => array_merge(self::blankShape($s['type']), is_array($s['data'] ?? null) ? $s['data'] : []),
            ];
        }

        return [
            'header' => array_merge(self::blank('header'), is_array($saved['header'] ?? null) ? $saved['header'] : []),
            'footer' => array_merge(self::blank('footer'), is_array($saved['footer'] ?? null) ? $saved['footer'] : []),
            'sections' => $sections,
        ];
    }

    public static function save(Restaurant $org, array $page): void
    {
        $settings = is_array($org->settings) ? $org->settings : [];
        $settings['public_page'] = [
            'header' => $page['header'],
            'footer' => $page['footer'],
            'sections' => array_values($page['sections']),
        ];
        $org->settings = $settings;
        $org->save();
    }

    public static function newId(): string
    {
        return Str::lower(Str::random(10));
    }

    /** Ruta de todas las imágenes que usa la página (para borrar las que ya no se usan). */
    public static function imagesIn(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (($k === 'image') && is_string($v) && $v !== '') {
                $out[] = $v;
            } elseif ($k === 'images' && is_array($v)) {
                $out = [...$out, ...array_filter($v, 'is_string')];
            }
        }

        return $out;
    }

    /** Enlace seguro: interno (#ancla, /ruta), web, mail, teléfono o WhatsApp. Nada de javascript:. */
    public static function safeUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (preg_match('~^(https?://|mailto:|tel:|#|/(?!/))~i', $url)) {
            return $url;
        }
        // "www.algo.com" o "algo.com/…": se completa con https://
        if (preg_match('~^[\w.-]+\.[a-z]{2,}(/.*)?$~i', $url)) {
            return 'https://'.$url;
        }

        return null;
    }

    /** Texto con formato simple (negrita, cursiva, listas, links) sin HTML propio. */
    public static function rich(?string $text): string
    {
        $text = trim((string) $text);

        return $text === '' ? '' : Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /** URL embebible de YouTube o Vimeo (o null si el link no es de ahí). */
    public static function embedUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if (preg_match('~(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~i', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~i', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }

    /** Ancla limpia a partir de lo que se escribió. */
    public static function anchor(?string $value): ?string
    {
        $slug = Str::slug((string) $value);

        return $slug === '' ? null : Str::limit($slug, 40, '');
    }

    /** Claves que debe tener cada tipo (para que secciones guardadas antes sigan funcionando). */
    private static function blankShape(string $type): array
    {
        $shape = [];
        foreach (self::fieldsFor($type) as $f) {
            if ($f['type'] === 'contact_info') {
                continue; // no se guarda en la sección: vive en los datos de la organización
            }
            $shape[$f['key']] = match ($f['type']) {
                'bool' => false,
                'repeater', 'images' => [],
                'image' => null,
                default => '',
            };
        }

        return $shape;
    }
}
