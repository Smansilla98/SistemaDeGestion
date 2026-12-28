<?php

namespace App\Http\Controllers\Product;

use App\Exports\ProductosRevisionExport;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\OrderItemModifier;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Sector;
use App\Models\Supplier;
use App\Services\ProductoDuplicador;
use App\Services\ProductosExportJson;
use App\Services\ProductPricingService;
use App\Services\RecipeService;
use App\Support\NombreProducto;
use App\Traits\Auditable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ProductController extends Controller
{
    use Auditable;

    public function __construct(
        private ProductPricingService $pricing
    ) {}

    /**
     * Interfaz web de productos. La API REST CRUD vive en App\Http\Controllers\Api\ProductController
     * y delega en App\Services\ProductService + App\Repositories\ProductRepository (PDO).
     */

    /**
     * Mostrar lista de productos
     * Mejora: Filtrado por sector y categoría, búsqueda mejorada, ordenamiento
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Product::class);

        $restaurantId = auth()->user()->restaurant_id;

        $query = Product::where('restaurant_id', $restaurantId)
            ->with(['category.sector', 'supplier']); // Eager loading optimizado

        // Filtro por tipo (PRODUCT o INSUMO)
        if ($request->filled('type') && in_array($request->type, ['PRODUCT', 'INSUMO'])) {
            $query->where('type', $request->type);
        } else {
            // Por defecto mostrar solo productos vendibles si no se especifica
            $query->where('type', 'PRODUCT');
        }

        // Filtro por sector (a través de categoría) - solo para productos
        if ($request->filled('sector_id')) {
            $query->whereHas('category', function ($q) use ($request) {
                $q->where('sector_id', $request->sector_id);
            });
        }

        // Filtro por categoría
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // Búsqueda mejorada (nombre y descripción)
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Ordenamiento
        $sortBy = $request->get('sort_by', 'name');
        $sortOrder = $request->get('sort_order', 'asc');
        $allowedSorts = ['name', 'price', 'created_at', 'category_id'];

        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortOrder);
        } else {
            $query->orderBy('name', 'asc');
        }

        // Paginación backend real
        $products = $query->paginate(20)->withQueryString();

        // Cargar datos para filtros
        $sectors = Sector::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->whereNull('parent_id') // Solo sectores principales
            ->orderBy('name')
            ->get();

        $categories = Category::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->when($request->filled('sector_id'), function ($q) use ($request) {
                $q->where('sector_id', $request->sector_id);
            })
            ->with('sector')
            ->orderBy('display_order')
            ->get();

        $selectedSector = $request->filled('sector_id')
            ? Sector::find($request->sector_id)
            : null;

        $selectedCategory = $request->filled('category_id')
            ? Category::find($request->category_id)
            : null;

        $selectedType = $request->get('type', 'PRODUCT');

        return view('products.index', compact(
            'products',
            'categories',
            'sectors',
            'selectedSector',
            'selectedCategory',
            'selectedType'
        ));
    }

    /**
     * Mostrar formulario de creación
     */
    public function create(Request $request)
    {
        Gate::authorize('create', Product::class);

        $restaurantId = auth()->user()->restaurant_id;
        $type = $request->get('type', 'PRODUCT'); // PRODUCT o INSUMO

        $categories = Category::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get();

        $suppliers = Supplier::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('products.create', compact('categories', 'suppliers', 'type'));
    }

    /**
     * Crear nuevo producto
     */
    /**
     * Duplica un producto o insumo (receta, variantes y extras incluidos) y abre la copia para revisarla.
     */
    public function duplicate(Product $product, ProductoDuplicador $duplicador)
    {
        Gate::authorize('create', Product::class);
        abort_unless((int) $product->restaurant_id === (int) auth()->user()->restaurant_id, 404);

        $copia = $duplicador->duplicar($product);

        return redirect()->route('products.edit', $copia)
            ->with('success', "Copia creada: {$copia->name}. Revisá el nombre y el precio antes de usarla.");
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Product::class);

        // Convertir checkboxes a booleanos ANTES de validar
        $request->merge([
            'has_stock' => $request->boolean('has_stock'),
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate($this->productValidationRules());

        $validated['restaurant_id'] = auth()->user()->restaurant_id;
        $validated = $this->applyPricingPermissions($validated);

        if ($redireccion = $this->avisarSimilares($request, $validated)) {
            return $redireccion;
        }

        [$validated, $foto, $quitarFoto] = $this->separarFoto($validated);
        $product = Product::create($validated);
        $this->guardarFoto($product, $foto, $quitarFoto);

        // Auditoría
        $this->auditCreate($product, $validated);

        $message = $validated['type'] === 'INSUMO'
            ? 'Insumo creado exitosamente'
            : 'Producto creado exitosamente';

        return redirect()->route('products.index', ['type' => $validated['type']])
            ->with('success', $message);
    }

    /**
     * Mostrar producto
     */
    public function show(Product $product)
    {
        Gate::authorize('view', $product);

        $product->load(['category', 'modifiers', 'stock']);

        return view('products.show', compact('product'));
    }

    /**
     * Mostrar formulario de edición
     */
    public function edit(Product $product)
    {
        Gate::authorize('update', $product);

        $restaurantId = auth()->user()->restaurant_id;
        $product->load(['ingredients', 'modifiers.ingredients']);

        $categories = Category::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get();

        $suppliers = Supplier::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $insumos = Product::where('restaurant_id', $restaurantId)
            ->insumos()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('products.edit', compact('product', 'categories', 'suppliers', 'insumos'));
    }

    /**
     * Agregar insumo a la receta del producto (cantidad fija o % del vaso)
     */
    public function storeIngredient(Request $request, Product $product, RecipeService $recipes)
    {
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'ingredient_id' => 'required|exists:products,id',
            'mode' => 'nullable|in:quantity,percentage',
            'quantity' => 'required_unless:mode,percentage|nullable|numeric|min:0.001',
            'percentage' => 'required_if:mode,percentage|nullable|numeric|min:0.01|max:100',
        ]);

        $byPercentage = ($validated['mode'] ?? 'quantity') === 'percentage';

        try {
            $recipes->addIngredient(
                $product,
                Product::findOrFail($validated['ingredient_id']),
                $byPercentage ? null : (int) round((float) $validated['quantity']),
                $byPercentage ? (float) $validated['percentage'] : null,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Insumo agregado a la receta.');
    }

    /**
     * Medida del vaso para tragos armados por proporción
     */
    public function updateServing(Request $request, Product $product, RecipeService $recipes)
    {
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'serving_size' => 'nullable|integer|min:1|max:100000',
        ]);

        try {
            $recipes->setServingSize($product, isset($validated['serving_size']) ? (int) $validated['serving_size'] : null);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Medida del vaso actualizada. Las cantidades de la receta se recalcularon.');
    }

    /**
     * Agregar variante (define precio) o extra (suma un recargo)
     */
    public function storeVariant(Request $request, Product $product)
    {
        Gate::authorize('update', $product);

        if ($product->type !== 'PRODUCT') {
            return back()->with('error', 'Solo los productos vendibles pueden tener variantes.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'kind' => 'required|in:VARIANT,EXTRA',
            'price' => 'required|numeric|min:0|max:99999999',
        ]);

        $isVariant = $validated['kind'] === ProductModifier::KIND_VARIANT;

        $product->modifiers()->create([
            'name' => $validated['name'],
            'kind' => $validated['kind'],
            'price' => $isVariant ? $validated['price'] : null,
            'price_modifier' => $isVariant ? 0 : $validated['price'],
            'is_active' => true,
            'sort_order' => (int) $product->modifiers()->max('sort_order') + 1,
        ]);

        return back()->with('success', $isVariant ? 'Variante agregada.' : 'Extra agregado.');
    }

    public function updateVariant(Request $request, Product $product, ProductModifier $modifier)
    {
        Gate::authorize('update', $product);
        abort_unless((int) $modifier->product_id === (int) $product->id, 404);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0|max:99999999',
        ]);

        $modifier->update($modifier->isVariant()
            ? ['name' => $validated['name'], 'price' => $validated['price']]
            : ['name' => $validated['name'], 'price_modifier' => $validated['price']]);

        return back()->with('success', 'Variante actualizada. Los pedidos ya cargados conservan su precio.');
    }

    /**
     * Quita la variante. Si ya se vendió, se desactiva para no romper el historial.
     */
    public function destroyVariant(Product $product, ProductModifier $modifier)
    {
        Gate::authorize('update', $product);
        abort_unless((int) $modifier->product_id === (int) $product->id, 404);

        if (OrderItemModifier::where('product_modifier_id', $modifier->id)->exists()) {
            $modifier->update(['is_active' => false]);

            return back()->with('success', 'La variante ya tiene ventas: quedó desactivada y no se ofrece más.');
        }

        $modifier->delete();

        return back()->with('success', 'Variante eliminada.');
    }

    public function storeVariantIngredient(Request $request, Product $product, ProductModifier $modifier)
    {
        Gate::authorize('update', $product);
        abort_unless((int) $modifier->product_id === (int) $product->id, 404);

        $validated = $request->validate([
            'ingredient_id' => 'required|exists:products,id',
            'quantity' => 'required|integer|min:1',
        ]);

        $ingredient = Product::findOrFail($validated['ingredient_id']);
        if ($ingredient->type !== 'INSUMO' || (int) $ingredient->restaurant_id !== (int) $product->restaurant_id) {
            return back()->with('error', 'El insumo no es válido.');
        }

        $modifier->ingredients()->syncWithoutDetaching([
            $ingredient->id => ['quantity' => (int) $validated['quantity']],
        ]);

        return back()->with('success', 'Insumo agregado a la variante.');
    }

    public function destroyVariantIngredient(Product $product, ProductModifier $modifier, Product $ingredient)
    {
        Gate::authorize('update', $product);
        abort_unless((int) $modifier->product_id === (int) $product->id, 404);

        $modifier->ingredients()->detach($ingredient->id);

        return back()->with('success', 'Insumo quitado de la variante.');
    }

    /**
     * Quitar insumo de la receta del producto
     */
    public function destroyIngredient(Product $product, Product $ingredient)
    {
        Gate::authorize('update', $product);

        if (! $product->ingredients()->where('ingredient_id', $ingredient->id)->exists()) {
            return back()->with('error', 'El insumo no está en la receta.');
        }

        $product->ingredients()->detach($ingredient->id);

        return back()->with('success', 'Insumo quitado de la receta.');
    }

    /**
     * Matriz de edición masiva de precios (solo productos vendibles).
     */
    /**
     * Listado en Excel de todos los productos e insumos, para revisar qué hay que modificar.
     */
    public function exportRevision()
    {
        Gate::authorize('viewAny', Product::class);

        $restaurantId = auth()->user()->restaurant_id;

        return Excel::download(
            new ProductosRevisionExport($restaurantId),
            'productos-revision-'.now()->format('Y-m-d').'.xlsx'
        );
    }

    /**
     * Listado completo de productos e insumos en JSON (stock actual, categoría y sabores).
     */
    public function exportJson(ProductosExportJson $exportador)
    {
        Gate::authorize('viewAny', Product::class);

        $usuario = auth()->user();
        $datos = $exportador->construir(
            (int) $usuario->restaurant_id,
            Gate::allows('managePricing', Product::class),
        );

        $contenido = json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return response($contenido, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="productos-'.now()->format('Y-m-d').'.json"',
        ]);
    }

    public function bulkPricing(Request $request)
    {
        Gate::authorize('managePricing', Product::class);

        $restaurantId = auth()->user()->restaurant_id;

        $query = Product::where('restaurant_id', $restaurantId)
            ->where('type', 'PRODUCT')
            ->with('category')
            ->orderBy('name');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('only_without_cost')) {
            $query->whereNull('cost_price');
        }

        $products = $query->get();

        $categories = Category::where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->orderBy('display_order')
            ->get();

        return view('products.bulk-pricing', compact('products', 'categories'));
    }

    /**
     * Guardar precios de varios productos a la vez.
     */
    public function bulkPricingUpdate(Request $request)
    {
        Gate::authorize('managePricing', Product::class);

        $restaurantId = auth()->user()->restaurant_id;

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|integer|exists:products,id',
            'items.*.cost_price' => 'nullable|numeric|min:0.01',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.profit_margin' => 'nullable|numeric|min:0|max:100000',
            'items.*.pricing_source' => 'nullable|in:sale,margin',
        ]);

        $updated = 0;

        foreach ($validated['items'] as $item) {
            $product = Product::where('restaurant_id', $restaurantId)
                ->where('type', 'PRODUCT')
                ->where('id', $item['id'])
                ->first();

            if ($product === null) {
                continue;
            }

            Gate::authorize('update', $product);

            $payload = [
                'cost_price' => $item['cost_price'] ?? null,
                'price' => $item['price'],
                'profit_margin' => $item['profit_margin'] ?? null,
            ];

            if (($item['pricing_source'] ?? 'sale') === 'margin') {
                $payload = $this->pricing->apply($payload, $product->getAttributes());
            }

            unset($payload['profit_margin']);

            $oldAttributes = $product->getAttributes();
            $product->update($payload);
            $this->auditUpdate($product, $oldAttributes, $payload);
            $updated++;
        }

        return redirect()
            ->route('products.bulk-pricing', $request->only(['category_id', 'search', 'only_without_cost']))
            ->with('success', "Se actualizaron {$updated} productos.");
    }

    /**
     * Actualizar producto
     */
    public function update(Request $request, Product $product)
    {
        Gate::authorize('update', $product);

        // Convertir checkboxes a booleanos ANTES de validar
        $request->merge([
            'has_stock' => $request->boolean('has_stock'),
            'is_active' => $request->boolean('is_active'),
        ]);

        $validated = $request->validate($this->productValidationRules());

        $validated['restaurant_id'] = auth()->user()->restaurant_id;
        $validated = $this->applyPricingPermissions($validated, $product);

        // Solo avisa si el nombre cambió: un producto ya existente no se marca a sí mismo.
        if (NombreProducto::normalizar($validated['name']) !== $product->name
            && $redireccion = $this->avisarSimilares($request, $validated, $product)) {
            return $redireccion;
        }

        [$validated, $foto, $quitarFoto] = $this->separarFoto($validated);
        $oldAttributes = $product->getAttributes();
        $product->update($validated);
        $this->guardarFoto($product, $foto, $quitarFoto);

        // Auditoría
        $this->auditUpdate($product, $oldAttributes, $validated);

        $message = $validated['type'] === 'INSUMO'
            ? 'Insumo actualizado exitosamente'
            : 'Producto actualizado exitosamente';

        return redirect()->route('products.index', ['type' => $validated['type']])
            ->with('success', $message);
    }

    /**
     * Eliminar producto
     */
    public function destroy(Product $product)
    {
        Gate::authorize('delete', $product);

        // Verificar que no tenga pedidos asociados
        if ($product->orderItems()->count() > 0) {
            return back()->with('error', 'No se puede eliminar un producto con pedidos asociados');
        }

        // Auditoría antes de eliminar
        $this->auditDelete($product);

        $product->delete();

        return redirect()->route('products.index')
            ->with('success', 'Producto eliminado exitosamente');
    }

    /**
     * Reglas de validación comunes para crear/actualizar productos.
     */
    /**
     * Si ya hay productos de nombre parecido, vuelve al formulario con la lista para confirmar.
     * Con «Crear igual» (confirmar_similar) sigue sin preguntar.
     */
    private function avisarSimilares(Request $request, array $validated, ?Product $product = null): ?RedirectResponse
    {
        if ($request->boolean('confirmar_similar')) {
            return null;
        }

        $similares = NombreProducto::similares(
            (int) $validated['restaurant_id'],
            (string) $validated['type'],
            (string) $validated['name'],
            $product?->id,
        );

        if ($similares->isEmpty()) {
            return null;
        }

        return back()->withInput()->with('similares', $similares->all());
    }

    /**
     * La foto no va por asignación masiva: se guarda aparte en el disco público.
     *
     * @return array{0: array<string, mixed>, 1: UploadedFile|null, 2: bool}
     */
    private function separarFoto(array $validated): array
    {
        $foto = $validated['image'] ?? null;
        $quitar = (bool) ($validated['remove_image'] ?? false);
        unset($validated['image'], $validated['remove_image']);

        return [$validated, $foto instanceof UploadedFile ? $foto : null, $quitar];
    }

    private function guardarFoto(Product $product, ?UploadedFile $foto, bool $quitar): void
    {
        if (! $foto && ! $quitar) {
            return;
        }
        // Un duplicado comparte el archivo con el original: sólo se borra si nadie más lo usa.
        if ($product->image && ! Product::withoutGlobalScopes()->where('image', $product->image)->whereKeyNot($product->id)->exists()) {
            Storage::disk('public')->delete($product->image);
        }
        $product->forceFill(['image' => $foto ? $foto->store('productos/'.$product->restaurant_id, 'public') : null])->save();
    }

    private function productValidationRules(): array
    {
        $rules = [
            'type' => 'required|in:PRODUCT,INSUMO',
            'category_id' => 'required_if:type,PRODUCT|nullable|exists:categories,id',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required_if:type,PRODUCT|nullable|numeric|min:0',
            'has_stock' => 'required|boolean',
            'stock_minimum' => 'required_if:has_stock,true|nullable|integer|min:0',
            'is_active' => 'required|boolean',
            'unit' => 'required_if:type,INSUMO|nullable|string|max:50',
            'unit_cost' => 'required_if:type,INSUMO|nullable|numeric|min:0',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'remove_image' => 'nullable|boolean',
        ];

        if (Gate::allows('managePricing', Product::class)) {
            $rules['cost_price'] = 'nullable|required_with:profit_margin|numeric|min:0.01';
            $rules['profit_margin'] = 'nullable|numeric|min:0|max:100000';
            $rules['pricing_source'] = 'nullable|in:sale,margin';
        }

        return $rules;
    }

    /**
     * Aplica permisos de costo/margen y normaliza los datos de precio.
     */
    private function applyPricingPermissions(array $validated, ?Product $product = null): array
    {
        if (($validated['type'] ?? $product?->type) === 'INSUMO') {
            $validated['price'] = $validated['price'] ?? 0;
            $validated['cost_price'] = null;

            return $validated;
        }

        if (! Gate::allows('managePricing', Product::class)) {
            $validated['cost_price'] = $product?->cost_price;
            unset($validated['profit_margin'], $validated['pricing_source']);

            return $validated;
        }

        if (($validated['pricing_source'] ?? 'sale') === 'margin') {
            $validated = $this->pricing->apply($validated, $product?->getAttributes() ?? []);
        }

        unset($validated['profit_margin'], $validated['pricing_source']);

        return $validated;
    }
}
