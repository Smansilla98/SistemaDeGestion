<?php

namespace App\Http\Controllers\Product;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\EdicionMasivaProductos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Editar varios productos a la vez (nombre, categoría, precio y estado). */
class EdicionMasivaController extends Controller
{
    public function __construct(private EdicionMasivaProductos $edicion) {}

    public function edit(Request $request): View|RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $datos = $request->validate([
            'ids' => 'nullable|array',
            'ids.*' => 'integer',
            'search' => 'nullable|string|max:255',
            'category_id' => 'nullable|integer',
        ]);
        $restaurantId = (int) auth()->user()->restaurant_id;
        $ids = $datos['ids'] ?? $this->idsDeLaBusqueda($restaurantId, $datos);

        if (count($ids) > EdicionMasivaProductos::MAXIMO) {
            return redirect()->route('products.index', $request->only(['search', 'category_id']))
                ->with('error', 'Se pueden editar hasta '.EdicionMasivaProductos::MAXIMO.' productos juntos. Achicá la búsqueda.');
        }

        $productos = $this->edicion->elegidos($restaurantId, $ids);
        if ($productos->isEmpty()) {
            return redirect()->route('products.index')->with('error', 'Elegí al menos un producto para editar.');
        }

        return view('products.edicion-masiva', [
            'productos' => $productos,
            'parecidos' => $this->edicion->parecidos($restaurantId, $productos),
            // Las inactivas se muestran solo si algún producto ya las usa, para no cambiarle la categoría sin querer.
            'categorias' => Category::where('restaurant_id', $restaurantId)
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $productos->pluck('category_id')->filter()))
                ->orderBy('display_order')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);
        $restaurantId = (int) auth()->user()->restaurant_id;
        // Llegan solo las filas con cambios; «lista» trae todas, para volver a la misma pantalla.
        $ids = collect((array) $request->input('lista', []))
            ->merge(array_keys((array) $request->input('items', [])))
            ->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)
            ->unique()->take(EdicionMasivaProductos::MAXIMO)->values()->all();
        $volver = route('products.edicion-masiva', ['ids' => $ids]);

        $validador = validator($request->all(), [
            'items' => 'required|array|min:1|max:'.EdicionMasivaProductos::MAXIMO,
            'items.*.version' => 'required|string',
            'items.*.name' => 'required|string|max:255',
            'items.*.category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('restaurant_id', $restaurantId)],
            'items.*.price' => 'nullable|numeric|min:0|max:99999999',
            'items.*.is_active' => 'required|boolean',
            'items.*.variants' => 'nullable|array',
            'items.*.variants.*' => 'required|numeric|min:0|max:99999999',
        ], [
            'items.*.name.required' => 'Hay un producto sin nombre.',
            'items.*.price.numeric' => 'Hay un precio que no es un número.',
            'items.*.price.min' => 'Los precios no pueden ser negativos.',
            'items.*.variants.*.min' => 'Los precios no pueden ser negativos.',
            'items.*.variants.*.required' => 'Hay una variante sin precio.',
            'items.*.category_id.exists' => 'Una de las categorías elegidas no existe.',
        ]);
        if ($validador->fails()) {
            return redirect($volver)->withErrors($validador)->withInput();
        }

        try {
            $cantidad = $this->edicion->guardar($restaurantId, $validador->validated()['items']);
        } catch (ValidationException $e) {
            // Sin los datos tipeados: hay que partir de lo que está guardado ahora.
            return redirect($volver)->withErrors($e->errors());
        }

        return redirect($volver)->with('success', match ($cantidad) {
            0 => 'No había cambios para guardar.',
            1 => 'Listo: se actualizó 1 producto.',
            default => "Listo: se actualizaron {$cantidad} productos.",
        });
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<int, int>
     */
    private function idsDeLaBusqueda(int $restaurantId, array $filtros): array
    {
        $texto = trim((string) ($filtros['search'] ?? ''));
        if ($texto === '' && empty($filtros['category_id'])) {
            return [];
        }

        return Product::where('restaurant_id', $restaurantId)
            ->where('type', 'PRODUCT')
            ->when(! empty($filtros['category_id']), fn ($q) => $q->where('category_id', $filtros['category_id']))
            ->when($texto !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$texto}%")
                ->orWhere('description', 'like', "%{$texto}%")))
            ->limit(EdicionMasivaProductos::MAXIMO + 1)
            ->pluck('id')->all();
    }
}
