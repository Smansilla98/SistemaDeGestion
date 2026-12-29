<?php

namespace App\Http\Controllers\Market;

use App\Http\Controllers\Concerns\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Models\Entrepreneur;
use App\Models\MarketProduct;
use App\Services\Market\MarketCatalogService;
use App\Services\Market\MarketStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    use OrganizationContext;

    public function index(Request $request): View
    {
        $this->requirePermission('market.view');
        $q = MarketProduct::query()->where('restaurant_id', $this->org())->with('entrepreneur')->orderBy('category')->orderBy('name');
        if (($own = $this->ownEntrepreneurId()) !== null) {
            $q->where('entrepreneur_id', $own);
        }
        if ($request->filled('entrepreneur_id')) {
            $q->where('entrepreneur_id', (int) $request->input('entrepreneur_id'));
        }
        if ($request->filled('q')) {
            $q->where('name', 'like', '%'.$request->string('q')->trim().'%');
        }
        if ($request->boolean('bajo')) {
            $q->whereNotNull('min_stock')->whereColumn('stock_quantity', '<=', 'min_stock');
        }

        return view('market.products.index', [
            'products' => $q->paginate(40)->withQueryString(),
            'entrepreneurs' => Entrepreneur::query()->where('restaurant_id', $this->org())->when($own !== null, fn ($q) => $q->whereKey($own))->orderBy('business_name')->get(['id', 'business_name']),
            'canCreate' => $this->can('market.create'),
        ]);
    }

    public function store(Request $request, MarketCatalogService $catalog): RedirectResponse
    {
        $this->requirePermission('market.create');
        $product = $catalog->createProduct($this->org(), $request->validate(MarketCatalogService::productRules($this->org())));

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

    public function update(Request $request, MarketProduct $product, MarketCatalogService $catalog): RedirectResponse
    {
        $this->ensureOrg($product);
        $this->requirePermission('market.update');
        $catalog->updateProduct($product, $request->validate(MarketCatalogService::productRules($this->org(), true)), $request->boolean('is_active'));

        return back()->with('success', 'Producto actualizado.');
    }

    public function move(Request $request, MarketProduct $product, MarketStockService $stock): RedirectResponse
    {
        $this->ensureOrg($product);
        $this->requirePermission('market.update');
        $data = $request->validate(MarketCatalogService::movementRules());
        $stock->manual($product, $data['type'], (float) $data['quantity'], $this->user(), $data['note'] ?? null);

        return back()->with('success', 'Movimiento registrado.');
    }
}
