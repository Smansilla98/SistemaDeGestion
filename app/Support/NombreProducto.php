<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;
use Transliterator;

/**
 * Nombres de productos e insumos: formato prolijo y detección de duplicados.
 *
 * "lata ipa sin alcohol" → "Lata IPA sin Alcohol". Las palabras de unión (de, sin, con…)
 * quedan en minúscula salvo al principio; las siglas cortas (IPA, XL) se respetan.
 */
final class NombreProducto
{
    /** Puntaje mínimo (0 a 1) de parecido para avisar de un posible duplicado. */
    public const UMBRAL_PARECIDO = 0.6;

    /** @var list<string> Siglas que siempre van en mayúscula, aunque se carguen en minúscula. */
    private const SIGLAS = ['ipa', 'xl', 'xxl', 'bbq'];

    /** @var list<string> Palabras que van en minúscula (salvo al inicio del nombre). */
    private const CONECTORES = ['de', 'del', 'la', 'las', 'el', 'los', 'y', 'o', 'e', 'con', 'sin', 'a', 'al', 'en', 'por', 'para'];

    public static function normalizar(?string $nombre): string
    {
        $palabras = preg_split('/\s+/u', trim((string) $nombre), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $resultado = [];
        foreach ($palabras as $indice => $palabra) {
            $minuscula = mb_strtolower($palabra);

            if (preg_match('/\d/', $palabra)) {
                // Medidas y números: "500ml", "2x1", "1,5l".
                $resultado[] = $minuscula;

                continue;
            }

            if ($indice > 0 && in_array($minuscula, self::CONECTORES, true)) {
                $resultado[] = $minuscula;

                continue;
            }

            // Siglas conocidas (IPA, XL) van en mayúscula; si ya vienen escritas en mayúscula, se respetan.
            if (in_array($minuscula, self::SIGLAS, true)) {
                $resultado[] = mb_strtoupper($palabra);

                continue;
            }
            if (mb_strlen($palabra) <= 3 && mb_strtoupper($palabra) === $palabra && mb_strtolower($palabra) !== $palabra) {
                $resultado[] = $palabra;

                continue;
            }

            // Mayúscula también después de signos al inicio: "(copia)" → "(Copia)".
            $titulo = mb_convert_case($minuscula, MB_CASE_TITLE);
            $resultado[] = preg_replace_callback(
                '/^([^\p{L}\d]+)(\p{L})/u',
                fn (array $m) => $m[1].mb_strtoupper($m[2]),
                $titulo,
            ) ?? $titulo;
        }

        return implode(' ', $resultado);
    }

    /**
     * Clave para comparar: minúsculas, sin tildes ni signos, espacios simples.
     * "Pizzá  Napolitana!" → "pizza napolitana".
     */
    public static function clave(string $nombre): string
    {
        $sinTildes = mb_strtolower(self::quitarTildes($nombre));
        $limpia = preg_replace('/[^a-z0-9]+/', ' ', $sinTildes) ?? '';

        return trim($limpia);
    }

    /**
     * Quita tildes y diéresis. Usa la extensión intl si está; si no (en el contenedor no está),
     * reemplaza las letras del español y sus variantes con un mapa fijo.
     */
    public static function quitarTildes(string $texto): string
    {
        if (class_exists(Transliterator::class)) {
            $resultado = Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($texto);

            if ($resultado !== null) {
                return $resultado;
            }
        }

        return self::quitarTildesManual($texto);
    }

    /** Sin intl: mapa fijo de letras con tilde del español y variantes. */
    public static function quitarTildesManual(string $texto): string
    {
        return strtr($texto, self::MAPA_TILDES);
    }

    /** @var array<string, string> */
    private const MAPA_TILDES = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e', 'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
        'ñ' => 'n', 'Ñ' => 'N', 'ç' => 'c', 'Ç' => 'C',
    ];

    /**
     * Parecido entre dos nombres (1 = igual, 0 = nada en común), según la distancia de edición
     * entre sus claves: "pizza" con "pisa", "piza", "picsa" o "pixa" da entre 0,6 y 0,8.
     */
    public static function parecido(string $a, string $b): float
    {
        $claveA = self::clave($a);
        $claveB = self::clave($b);

        if ($claveA === '' || $claveB === '') {
            return 0.0;
        }
        if ($claveA === $claveB) {
            return 1.0;
        }

        $largo = max(strlen($claveA), strlen($claveB));

        return max(0.0, 1 - levenshtein($claveA, $claveB) / $largo);
    }

    /**
     * Productos del mismo tipo y restaurante con un nombre parecido, del más parecido al menos.
     * Incluye inactivos: conviene reactivar el existente antes que crear otro.
     *
     * @return Collection<int, array{id: int, name: string, category: string|null, is_active: bool, parecido: float}>
     */
    public static function similares(int $restaurantId, string $tipo, string $nombre, ?int $excluirId = null, int $limite = 5): Collection
    {
        return Product::query()
            ->withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->where('type', $tipo)
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))
            ->with('category:id,name')
            ->get(['id', 'name', 'category_id', 'is_active'])
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'category' => $p->category?->name,
                'is_active' => (bool) $p->is_active,
                'parecido' => round(self::parecido($nombre, (string) $p->name), 2),
            ])
            ->filter(fn (array $p) => $p['parecido'] >= self::UMBRAL_PARECIDO)
            ->sortByDesc('parecido')
            ->take($limite)
            ->values();
    }
}
