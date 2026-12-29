<?php

namespace App\Http\Controllers\Market;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Entrepreneur;
use App\Models\MarketProduct;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Market\MarketStockService;
use App\Services\Stock\StockEspacioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    use OrganizationContext;

    public function index(Request $request, StockEspacioService $stock): View
    {
        $this->requirePermission('market.view');
        $filtros = [
            'q' => trim((string) $request->input('q', '')),
            'origen' => $request->boolean('espacio') ? StockEspacioService::ORIGEN_ESPACIO : $request->input('origen'),
            'entrepreneur_id' => $request->input('entrepreneur_id'),
            'bajo' => $request->boolean('bajo'),
        ];
        if (($own = $this->ownEntrepreneurId()) !== null) {
            $filtros['entrepreneur_id'] = $own;
        }

        return view('market.products.index', [
            'filas' => $stock->filas($this->org(), $filtros),
            'filtros' => $filtros,
            'entrepreneurs' => Entrepreneur::query()->where('restaurant_id', $this->org())->when($own !== null, fn ($q) => $q->whereKey($own))->orderBy('business_name')->get(['id', 'business_name']),
            'canCreate' => $this->can('market.create'),
            'canUpdate' => $this->can('market.update'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission('market.create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:60'], 'unit' => ['required', 'string', 'max:20'],
            'price' => ['required', 'string', 'max:20'], 'entrepreneur_price' => ['nullable', 'string', 'max:20'], 'min_stock' => ['nullable', 'numeric', 'min:0'],
            'entrepreneur_id' => ['nullable', 'integer', Rule::exists('entrepreneurs', 'id')->where('restaurant_id', $this->org())],
        ]);
        $product = MarketProduct::query()->create([
            'restaurant_id' => $this->org(), 'entrepreneur_id' => $data['entrepreneur_id'] ?? null, 'name' => $data['name'],
            'category' => $data['category'] ?? null, 'unit' => $data['unit'], 'price_cents' => ActivityFinanceService::toCents($data['price']),
            'entrepreneur_price_cents' => filled($data['entrepreneur_price'] ?? null) ? ActivityFinanceService::toCents($data['entrepreneur_price']) : null,
            'min_stock' => $data['min_stock'] ?? null, 'is_active' => true,
        ]);

        return redirect()->route('market.products.show', $product)->with('success', 'Producto creado. Cargá el stock con un ingreso o una consignación.');
    }

    public function show(MarketProduct $product): View
    {
        $this->ensureOrg($product);
        $this->requirePermission('market.view');
        $own = $this->ownEntrepreneurId();
        abort_if($own !== null && $own !== $product->entrepreneur_id, 403);

        return view('market.products.show', [
            'product' => $product->load('entrepreneur'),
            'movements' => $product->movements()->with('user')->paginate(30),
            'canMove' => $this->can('market.update'),
        ]);
    }

    /** Pantalla de edición del producto de Feria (datos, precios y mínimo). */
    public function edit(MarketProduct $product): View
    {
        $this->ensureOrg($product);
        $this->requirePermission('market.update');

        return view('market.products.edit', ['product' => $product->load('entrepreneur')]);
    }

    /** Cambia sólo el mínimo de stock desde el listado unificado. */
    public function minimo(Request $request, MarketProduct $product): RedirectResponse
    {
        $this->ensureOrg($product);
        $this->requirePermission('market.update');
        $data = $request->validate(['min_stock' => ['nullable', 'numeric', 'min:0', 'max:1000000']]);
        $product->update(['min_stock' => $data['min_stock'] !== null && $data['min_stock'] !== '' ? $data['min_stock'] : null]);

        return back()->with('success', 'Mínimo de '.$product->name.' actualizado.');
    }

    public function update(Request $request, MarketProduct $product): RedirectResponse
    {
        $this->ensureOrg($product);
        $this->requirePermission('market.update');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:60'], 'unit' => ['required', 'string', 'max:20'],
            'price' => ['required', 'string', 'max:20'], 'entrepreneur_price' => ['nullable', 'string', 'max:20'],
            'min_stock' => ['nullable', 'numeric', 'min:0'], 'is_active' => ['nullable', 'boolean'],
        ]);
        $product->update(['name' => $data['name'], 'category' => $data['category'] ?? null, 'unit' => $data['unit'],
            'price_cents' => ActivityFinanceService::toCents($data['price']),
            'entrepreneur_price_cents' => filled($data['entrepreneur_price'] ?? null) ? ActivityFinanceService::toCents($data['entrepreneur_price']) : null,
            'min_stock' => $data['min_stock'] ?? null, 'is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Producto actualizado.');
    }

    public function move(Request $request, MarketProduct $product, MarketStockService $stock): RedirectResponse
    {
        $this->ensureOrg($product);
        $this->requirePermission('market.update');
        $data = $request->validate([
            'type' => ['required', Rule::in(['INGRESO', 'VENTA', 'AJUSTE_MAS', 'AJUSTE_MENOS'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'], 'note' => ['nullable', 'string', 'max:255'],
        ]);
        $qty = (float) $data['quantity'];
        match ($data['type']) {
            'VENTA' => $stock->sell($product, $qty, $this->user(), $data['note'] ?? null),
            'INGRESO' => $stock->move($product, 'INGRESO', $qty, $this->user(), $data['note'] ?? null),
            'AJUSTE_MAS' => $stock->move($product, 'AJUSTE', $qty, $this->user(), $data['note'] ?? 'Ajuste'),
            default => $stock->adjustDown($product, $qty, $this->user(), $data['note'] ?? 'Ajuste'), // AJUSTE_MENOS
        };

        return back()->with('success', 'Movimiento registrado.');
    }
}
