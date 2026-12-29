<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductModifier;
use App\Support\NombreProducto;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edición conjunta de productos a la venta: nombre, categoría, precio y estado.
 *
 * Solo escribe lo que cambió, todo o nada, y deja registro en la auditoría.
 */
class EdicionMasivaProductos
{
    use Auditable;

    /** Tope por tanda: con más filas el formulario se acerca al límite de campos de PHP (max_input_vars). */
    public const MAXIMO = 100;

    /** Largo mínimo de la primera palabra para considerarla parecida («Mila» ↔ «Milanesa»). */
    private const RAIZ_MINIMA = 4;

    /**
     * @param  array<int, int|string>  $ids
     * @return Collection<int, Product>
     */
    public function elegidos(int $restaurantId, array $ids): Collection
    {
        return $this->base($restaurantId)
            ->whereIn('id', array_slice(array_unique(array_map('intval', $ids)), 0, self::MAXIMO))
            ->with(['category:id,name', 'variants'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Productos que empiezan con la misma palabra (o su abreviatura) que los elegidos y quedaron afuera.
     *
     * @param  Collection<int, Product>  $elegidos
     * @return Collection<int, Product>
     */
    public function parecidos(int $restaurantId, Collection $elegidos): Collection
    {
        $raices = $elegidos->map(fn (Product $p) => $this->raiz($p->name))->filter()->unique();
        $lugar = self::MAXIMO - $elegidos->count();
        if ($raices->isEmpty() || $lugar <= 0) {
            return collect();
        }

        return $this->base($restaurantId)
            ->whereNotIn('id', $elegidos->pluck('id'))
            ->with('category:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'category_id', 'is_active', 'restaurant_id'])
            ->filter(function (Product $p) use ($raices) {
                $raiz = $this->raiz($p->name);

                return $raiz !== '' && $raices->contains(
                    fn (string $r) => str_starts_with($raiz, $r) || str_starts_with($r, $raiz)
                );
            })
            ->take($lugar)
            ->values();
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $filas  datos validados, por id de producto
     * @return int cantidad de productos modificados
     */
    public function guardar(int $restaurantId, array $filas): int
    {
        return DB::transaction(function () use ($restaurantId, $filas) {
            $productos = $this->base($restaurantId)
                ->whereIn('id', array_map('intval', array_keys($filas)))
                ->with('variants')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($productos->count() !== count($filas)) {
                throw ValidationException::withMessages(['items' => 'Alguno de los productos ya no existe. Volvé al listado y elegilos de nuevo.']);
            }

            $modificados = 0;
            foreach ($filas as $id => $fila) {
                /** @var Product $producto */
                $producto = $productos[(int) $id];
                $modificados += $this->guardarUno($producto, $fila) ? 1 : 0;
            }

            return $modificados;
        });
    }

    /** @param  array<string, mixed>  $fila */
    private function guardarUno(Product $producto, array $fila): bool
    {
        $cambios = [];
        if (trim((string) $fila['name']) !== $producto->name) {
            $cambios['name'] = NombreProducto::normalizar((string) $fila['name']);
        }
        $categoria = isset($fila['category_id']) ? (int) $fila['category_id'] : null;
        if ($categoria !== $producto->category_id) {
            $cambios['category_id'] = $categoria;
        }
        if ((bool) $fila['is_active'] !== $producto->is_active) {
            $cambios['is_active'] = (bool) $fila['is_active'];
        }

        // Con variantes, el precio se define en cada una; el del producto acompaña a la más barata.
        $variantes = $this->variantesCambiadas($producto, $fila['variants'] ?? []);
        if ($producto->variants->isEmpty()) {
            if (isset($fila['price']) && $this->difiere($fila['price'], $producto->price)) {
                $cambios['price'] = $this->precio($fila['price']);
            }
        } elseif ($variantes->isNotEmpty()) {
            $minimo = $producto->variants
                ->map(fn (ProductModifier $v) => (float) ($variantes[$v->id] ?? $v->price))
                ->min();
            if ($this->difiere($minimo, $producto->price)) {
                $cambios['price'] = $this->precio($minimo);
            }
        }

        if ($cambios === [] && $variantes->isEmpty()) {
            return false;
        }

        if ((string) $fila['version'] !== self::version($producto)) {
            throw ValidationException::withMessages([
                'items' => "«{$producto->name}» cambió mientras lo editabas. No se guardó nada: revisá los datos actuales y volvé a intentar.",
            ]);
        }

        foreach ($producto->variants as $variante) {
            if ($variantes->has($variante->id)) {
                $anteriores = $variante->getAttributes();
                $variante->update(['price' => $variantes[$variante->id]]);
                $this->auditUpdate($variante, $anteriores, ['price' => $variantes[$variante->id]]);
            }
        }
        if ($cambios !== []) {
            $anteriores = $producto->getAttributes();
            $producto->update($cambios);
            $this->auditUpdate($producto, $anteriores, $cambios);
        }

        return true;
    }

    /** Huella de lo que se ve en pantalla, para no pisar cambios que otra persona hizo mientras tanto. */
    public static function version(Product $producto): string
    {
        return md5((string) json_encode([
            $producto->name,
            $producto->category_id,
            (string) $producto->price,
            $producto->is_active,
            $producto->variants->map(fn (ProductModifier $v) => [$v->id, (string) $v->price])->all(),
        ]));
    }

    /**
     * @param  array<int|string, mixed>  $precios
     * @return Collection<int, string>
     */
    private function variantesCambiadas(Product $producto, array $precios): Collection
    {
        return $producto->variants
            ->filter(fn (ProductModifier $v) => isset($precios[$v->id]) && $this->difiere($precios[$v->id], $v->price))
            ->mapWithKeys(fn (ProductModifier $v) => [$v->id => $this->precio($precios[$v->id])]);
    }

    private function difiere(mixed $nuevo, mixed $actual): bool
    {
        return $this->precio($nuevo) !== $this->precio($actual);
    }

    private function precio(mixed $valor): string
    {
        return number_format((float) $valor, 2, '.', '');
    }

    private function raiz(string $nombre): string
    {
        $primera = rtrim(explode(' ', NombreProducto::clave($nombre))[0], 's');

        return strlen($primera) >= self::RAIZ_MINIMA ? $primera : '';
    }

    /** @return Builder<Product> */
    private function base(int $restaurantId): Builder
    {
        return Product::withoutGlobalScopes()
            ->where('restaurant_id', $restaurantId)
            ->where('type', 'PRODUCT');
    }
}
