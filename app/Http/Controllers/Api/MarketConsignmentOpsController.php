<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Http\Controllers\Concerns\OrganizationContext;
use App\Models\Consignment;
use App\Models\ConsignmentItem;
use App\Models\ConsignmentSettlement;
use App\Services\Market\ConsignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Consignaciones del mercado desde la app: alta, devoluciones y liquidación al emprendedor.
 * Toda regla de negocio vive en ConsignmentService (la misma que usa la web). La liquidación bloquea
 * la consignación y paga sólo lo adeudado: un segundo envío responde 422 (o la respuesta guardada
 * si repite el mismo Idempotency-Key).
 */
final class MarketConsignmentOpsController extends ApiController
{
    use OrganizationContext;

    public function __construct(private readonly ConsignmentService $service) {}

    public function index(Request $request): JsonResponse
    {
        $q = Consignment::query()->where('restaurant_id', $this->org())->with('entrepreneur')->latest('received_on');
        if (($own = $this->ownEntrepreneurId()) !== null) {
            $q->where('entrepreneur_id', $own);
        }
        $status = $request->input('status', 'ABIERTA') === 'CERRADA' ? 'CERRADA' : 'ABIERTA';
        $rows = $q->where('status', $status)->get()->map(fn (Consignment $c) => self::row($c, $this->service->balance($c)));

        return ApiResponse::success([
            'status' => $status,
            'total_owed_cents' => (int) $rows->sum(fn (array $r) => $r['balance']['owed_cents']),
            'consignments' => $rows->values()->all(),
            'can' => ['create' => $this->can('market.create'), 'update' => $this->can('market.update'), 'settle' => $this->can('market.settle')],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $consignment = $this->service->receiveFromInput($this->org(), $request->validate(ConsignmentService::receiveRules($this->org())), $this->user());

        return ApiResponse::success($this->detail($consignment), 201, 'Consignación registrada y stock actualizado.');
    }

    public function show(int $id): JsonResponse
    {
        $consignment = $this->visible($id);
        if ($consignment === null) {
            return $this->notFound();
        }

        return ApiResponse::success($this->detail($consignment));
    }

    public function returnItem(Request $request, int $id, int $item): JsonResponse
    {
        $consignment = Consignment::query()->where('restaurant_id', $this->org())->find($id);
        $model = $consignment?->items()->whereKey($item)->first();
        if ($consignment === null || ! $model instanceof ConsignmentItem) {
            return $this->notFound();
        }
        $data = $request->validate(ConsignmentService::returnRules());
        $this->service->returnItem($consignment, $model, (float) $data['quantity'], $this->user(), $data['note'] ?? null);

        return ApiResponse::success($this->detail($consignment->fresh()), 200, 'Devolución registrada.');
    }

    public function settle(Request $request, int $id): JsonResponse
    {
        $consignment = Consignment::query()->where('restaurant_id', $this->org())->find($id);
        if ($consignment === null) {
            return $this->notFound();
        }
        $data = $request->validate(ConsignmentService::settleRules());
        $settlement = $this->service->settle($consignment, $data['paid_on'], $data['method'] ?? null, $data['note'] ?? null, $this->user());

        return ApiResponse::success([
            'settlement' => self::settlementRow($settlement),
            'consignment' => $this->detail($consignment->fresh()),
        ], 201, 'Liquidación registrada.');
    }

    /**
     * Fila de listado (también la usa la ficha del emprendedor).
     *
     * @param  array<string, int|float>  $balance  ConsignmentService::balance()
     * @return array<string, mixed>
     */
    public static function row(Consignment $c, array $balance): array
    {
        return [
            'id' => $c->id,
            'entrepreneur' => $c->entrepreneur ? ['id' => $c->entrepreneur->id, 'business_name' => $c->entrepreneur->business_name] : null,
            'received_on' => $c->received_on?->toDateString(),
            'commission_percent' => (float) $c->commission_percent,
            'status' => $c->status,
            'notes' => $c->notes,
            'balance' => $balance,
        ];
    }

    /** @return array<string, mixed> */
    public static function settlementRow(ConsignmentSettlement $s): array
    {
        return [
            'id' => $s->id, 'paid_on' => $s->paid_on?->toDateString(), 'gross_cents' => (int) $s->gross_cents,
            'commission_cents' => (int) $s->commission_cents, 'paid_cents' => (int) $s->paid_cents,
            'method' => $s->method, 'note' => $s->note,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(Consignment $c): array
    {
        $c->load(['entrepreneur', 'items.product', 'settlements']);

        return self::row($c, $this->service->balance($c)) + [
            'items' => $c->items->map(fn (ConsignmentItem $i) => [
                'id' => $i->id,
                'product' => $i->product ? ['id' => $i->product->id, 'name' => $i->product->name, 'unit' => $i->product->unit] : null,
                'unit_price_cents' => (int) $i->unit_price_cents,
                'qty_delivered' => (float) $i->qty_delivered, 'qty_sold' => (float) $i->qty_sold,
                'qty_returned' => (float) $i->qty_returned, 'pending' => (float) $i->pending(), 'sold_cents' => (int) $i->sold_cents,
            ])->values()->all(),
            'settlements' => $c->settlements->map(fn (ConsignmentSettlement $s) => self::settlementRow($s))->values()->all(),
            'can' => ['update' => $this->can('market.update'), 'settle' => $this->can('market.settle')],
        ];
    }

    /** De la organización y, para el EMPRENDEDOR, sólo las propias. */
    private function visible(int $id): ?Consignment
    {
        $consignment = Consignment::query()->where('restaurant_id', $this->org())->find($id);
        $own = $this->ownEntrepreneurId();
        if ($consignment === null || ($own !== null && $own !== $consignment->entrepreneur_id)) {
            return null;
        }

        return $consignment;
    }

    private function notFound(): JsonResponse
    {
        return ApiResponse::error('Consignación no encontrada', 404, 'NOT_FOUND');
    }
}
