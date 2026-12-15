<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Http\Controllers\Concerns\OrganizationContext;
use App\Models\Consignment;
use App\Models\Entrepreneur;
use App\Models\EntrepreneurGroup;
use App\Models\MarketProduct;
use App\Models\MarketStockMovement;
use App\Services\Market\ConsignmentService;
use App\Services\Market\MarketCatalogService;
use App\Services\Market\MarketStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mercado desde la app: emprendedores, productos y movimientos de stock.
 * Mismas reglas que /mercado de la web (MarketCatalogService, MarketStockService). El rol EMPRENDEDOR
 * sólo ve su ficha y sus productos; lo ajeno (de otra organización o de otro emprendedor) responde 404.
 */
final class MarketOpsController extends ApiController
{
    use OrganizationContext;

    public function __construct(private readonly MarketCatalogService $catalog) {}

    public function entrepreneurs(Request $request): JsonResponse
    {
        $q = Entrepreneur::query()->where('restaurant_id', $this->org())->with('groups')->withCount('products')->orderBy('business_name');
        if (($own = $this->ownEntrepreneurId()) !== null) {
            $q->whereKey($own);
        }
        if ($request->filled('group_id')) {
            $q->whereHas('groups', fn ($g) => $g->whereKey((int) $request->input('group_id')));
        }

        return ApiResponse::success([
            'entrepreneurs' => $q->get()->map(fn (Entrepreneur $e) => $this->entrepreneurRow($e) + ['products_count' => (int) $e->products_count])->values()->all(),
            'groups' => EntrepreneurGroup::query()->where('restaurant_id', $this->org())->orderBy('name')->get(['id', 'name'])
                ->map(fn (EntrepreneurGroup $g) => ['id' => $g->id, 'name' => $g->name])->values()->all(),
            'can' => ['create' => $this->can('market.create'), 'update' => $this->can('market.update')],
        ]);
    }

    public function storeEntrepreneur(Request $request): JsonResponse
    {
        $data = $request->validate(MarketCatalogService::entrepreneurRules($this->org()));
        $entrepreneur = $this->catalog->createEntrepreneur($this->org(), $this->catalog->entrepreneurFields($data, $request->boolean('is_active', true)),
            (array) ($data['group_ids'] ?? []));

        return ApiResponse::success($this->entrepreneurDetail($entrepreneur->fresh()), 201, 'Emprendedor creado.');
    }

    public function entrepreneur(ConsignmentService $consignments, int $id): JsonResponse
    {
        $entrepreneur = $this->visibleEntrepreneur($id);
        if ($entrepreneur === null) {
            return $this->notFound('Emprendedor no encontrado');
        }

        return ApiResponse::success($this->entrepreneurDetail($entrepreneur) + [
            'products' => $entrepreneur->products()->orderBy('name')->get()->map(fn (MarketProduct $p) => self::productRow($p))->values()->all(),
            'consignments' => $entrepreneur->consignments()->latest('received_on')->get()
                ->map(fn (Consignment $c) => MarketConsignmentOpsController::row($c, $consignments->balance($c)))->values()->all(),
        ]);
    }

    public function updateEntrepreneur(Request $request, int $id): JsonResponse
    {
        $entrepreneur = Entrepreneur::query()->where('restaurant_id', $this->org())->find($id);
        if ($entrepreneur === null) {
            return $this->notFound('Emprendedor no encontrado');
        }
        $data = $request->validate(MarketCatalogService::entrepreneurRules($this->org()));
        $this->catalog->updateEntrepreneur($entrepreneur, $this->catalog->entrepreneurFields($data, $request->boolean('is_active', true)),
            (array) ($data['group_ids'] ?? []));

        return ApiResponse::success($this->entrepreneurDetail($entrepreneur->fresh()), 200, 'Emprendedor actualizado.');
    }

    public function products(Request $request): JsonResponse
    {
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
        if ($request->boolean('low')) {
            $q->whereNotNull('min_stock')->whereColumn('stock_quantity', '<=', 'min_stock');
        }
        $page = $q->paginate(40)->through(fn (MarketProduct $p) => self::productRow($p));

        return ApiResponse::paginated($page);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $product = $this->catalog->createProduct($this->org(), $request->validate(MarketCatalogService::productRules($this->org())));

        return ApiResponse::success(self::productRow($product->fresh(['entrepreneur'])), 201, 'Producto creado. Cargá el stock con un ingreso o una consignación.');
    }

    public function product(int $id): JsonResponse
    {
        $product = $this->visibleProduct($id);
        if ($product === null) {
            return $this->notFound('Producto no encontrado');
        }

        return ApiResponse::success(self::productRow($product) + [
            'movements' => $product->movements()->with('user')->limit(30)->get()
                ->map(fn (MarketStockMovement $m) => [
                    'id' => $m->id, 'type' => $m->type, 'type_label' => MarketStockMovement::TYPES[$m->type] ?? $m->type,
                    'quantity' => (float) $m->quantity, 'balance_after' => (float) $m->balance_after, 'note' => $m->note,
                    'user' => $m->user?->name, 'created_at' => $m->created_at?->toIso8601String(),
                ])->values()->all(),
            'can' => ['update' => $this->can('market.update')],
        ]);
    }

    public function updateProduct(Request $request, int $id): JsonResponse
    {
        $product = MarketProduct::query()->where('restaurant_id', $this->org())->find($id);
        if ($product === null) {
            return $this->notFound('Producto no encontrado');
        }
        $this->catalog->updateProduct($product, $request->validate(MarketCatalogService::productRules($this->org(), true)), $request->boolean('is_active'));

        return ApiResponse::success(self::productRow($product->fresh(['entrepreneur'])), 200, 'Producto actualizado.');
    }

    public function storeMovement(Request $request, MarketStockService $stock, int $id): JsonResponse
    {
        $product = MarketProduct::query()->where('restaurant_id', $this->org())->find($id);
        if ($product === null) {
            return $this->notFound('Producto no encontrado');
        }
        $data = $request->validate(MarketCatalogService::movementRules());
        $stock->manual($product, $data['type'], (float) $data['quantity'], $this->user(), $data['note'] ?? null);

        return ApiResponse::success(self::productRow($product->fresh(['entrepreneur'])), 201, 'Movimiento registrado.');
    }

    /** Emprendedor de la organización y dentro del alcance personal (EMPRENDEDOR: sólo el propio). */
    private function visibleEntrepreneur(int $id): ?Entrepreneur
    {
        $own = $this->ownEntrepreneurId();
        if ($own !== null && $own !== $id) {
            return null;
        }

        return Entrepreneur::query()->where('restaurant_id', $this->org())->find($id);
    }

    private function visibleProduct(int $id): ?MarketProduct
    {
        $product = MarketProduct::query()->where('restaurant_id', $this->org())->with('entrepreneur')->find($id);
        $own = $this->ownEntrepreneurId();
        if ($product === null || ($own !== null && $own !== $product->entrepreneur_id)) {
            return null;
        }

        return $product;
    }

    /** @return array<string, mixed> */
    private function entrepreneurRow(Entrepreneur $e): array
    {
        return [
            'id' => $e->id,
            'business_name' => $e->business_name,
            'description' => $e->description,
            'payment_alias' => $e->payment_alias,
            'is_active' => (bool) $e->is_active,
            'contact_id' => $e->contact_id,
            'user_id' => $e->user_id,
            'groups' => $e->groups->map(fn (EntrepreneurGroup $g) => ['id' => $g->id, 'name' => $g->name])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function entrepreneurDetail(Entrepreneur $e): array
    {
        $e->loadMissing(['contact', 'groups']);
        $brand = is_array($e->brand) ? $e->brand : [];

        return $this->entrepreneurRow($e) + [
            'contact' => $e->contact ? ['id' => $e->contact->id, 'name' => $e->contact->name, 'phone' => $e->contact->phone, 'email' => $e->contact->email] : null,
            'brand' => [
                'tagline' => $brand['tagline'] ?? null, 'colors' => array_values((array) ($brand['colors'] ?? [])),
                'font_primary' => $brand['font_primary'] ?? null, 'font_secondary' => $brand['font_secondary'] ?? null,
                'values' => $brand['values'] ?? null, 'usage' => $brand['usage'] ?? null,
            ],
            'can' => ['update' => $this->can('market.update')],
        ];
    }

    /** @return array<string, mixed> */
    public static function productRow(MarketProduct $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'category' => $p->category,
            'unit' => $p->unit,
            'price_cents' => (int) $p->price_cents,
            'stock_quantity' => (float) $p->stock_quantity,
            'min_stock' => $p->min_stock !== null ? (float) $p->min_stock : null,
            'is_low' => $p->isLow(),
            'is_active' => (bool) $p->is_active,
            'entrepreneur' => $p->entrepreneur ? ['id' => $p->entrepreneur->id, 'business_name' => $p->entrepreneur->business_name] : null,
        ];
    }

    private function notFound(string $message): JsonResponse
    {
        return ApiResponse::error($message, 404, 'NOT_FOUND');
    }
}
