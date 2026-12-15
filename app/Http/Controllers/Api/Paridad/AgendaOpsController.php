<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Paridad;

use App\Core\ApiResponse;
use App\Http\Controllers\Api\ApiController;
use App\Models\ActivityCategory;
use App\Models\AgendaNotice;
use App\Services\Community\AgendaNoticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Avisos de agenda y categorías de actividades desde la app. Reglas y aviso a miembros viven en
 * AgendaNoticeService (los mismos que la web). Lo de otra organización responde 404.
 */
final class AgendaOpsController extends ApiController
{
    public function __construct(private readonly AgendaNoticeService $service) {}

    /** Avisos de los últimos 30 días en adelante (lo que la web muestra a quien puede crearlos). */
    public function notices(Request $request): JsonResponse
    {
        $rows = AgendaNotice::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)
            ->whereDate('date', '>=', today()->subDays(30))->orderBy('date')->get();

        return ApiResponse::success([
            'kinds' => AgendaNotice::KINDS,
            'notices' => $rows->map(fn (AgendaNotice $n) => $this->noticeRow($n))->values()->all(),
        ]);
    }

    public function storeNotice(Request $request): JsonResponse
    {
        $user = $request->user();
        $rid = (int) $user->restaurant_id;
        $data = $request->validate(AgendaNoticeService::noticeRules($rid));
        [$notice, $sent] = $this->service->createNotice($rid, $user, $data, $request->boolean('notify'));

        return ApiResponse::success($this->noticeRow($notice->fresh()) + ['notified' => $sent], 201,
            'Aviso agregado a la agenda.'.($sent ? " Se avisó a {$sent} personas." : ''));
    }

    public function destroyNotice(Request $request, int $id): JsonResponse
    {
        $notice = AgendaNotice::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)->find($id);
        if ($notice === null) {
            return ApiResponse::error('Aviso no encontrado', 404, 'NOT_FOUND');
        }
        $notice->delete();

        return ApiResponse::success(null, 200, 'Aviso quitado de la agenda.');
    }

    public function categories(Request $request): JsonResponse
    {
        $rows = ActivityCategory::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)->orderBy('name')->get();

        return ApiResponse::success($rows->map(fn (ActivityCategory $c) => $this->categoryRow($c) + ['uses' => $this->service->categoryUses($c)])->values()->all());
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $rid = (int) $request->user()->restaurant_id;
        $category = ActivityCategory::query()->create($request->validate(AgendaNoticeService::categoryRules($rid)) + ['restaurant_id' => $rid]);

        return ApiResponse::success($this->categoryRow($category), 201, 'Categoría creada.');
    }

    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $category = $this->findCategory($request, $id);
        if ($category === null) {
            return $this->categoryNotFound();
        }
        $category->update($request->validate(AgendaNoticeService::categoryRules((int) $category->restaurant_id, $category)));

        return ApiResponse::success($this->categoryRow($category->fresh()), 200, 'Categoría actualizada.');
    }

    public function destroyCategory(Request $request, int $id): JsonResponse
    {
        $category = $this->findCategory($request, $id);
        if ($category === null) {
            return $this->categoryNotFound();
        }
        $category->delete(); // talleres, eventos y avisos quedan sin categoría

        return ApiResponse::success(null, 200, 'Categoría eliminada.');
    }

    private function findCategory(Request $request, int $id): ?ActivityCategory
    {
        return ActivityCategory::query()->withoutGlobalScopes()->where('restaurant_id', (int) $request->user()->restaurant_id)->find($id);
    }

    private function categoryNotFound(): JsonResponse
    {
        return ApiResponse::error('Categoría no encontrada', 404, 'NOT_FOUND');
    }

    /** @return array<string, mixed> */
    private function noticeRow(AgendaNotice $n): array
    {
        return [
            'id' => $n->id,
            'kind' => $n->kind,
            'kind_label' => AgendaNotice::KINDS[$n->kind] ?? $n->kind,
            'title' => $n->title,
            'body' => $n->body,
            'date' => $n->date?->toDateString(),
            'end_date' => $n->end_date?->toDateString(),
            'time' => $n->time ? substr((string) $n->time, 0, 5) : null,
            'activity_category_id' => $n->getAttribute('activity_category_id'),
        ];
    }

    /** @return array{id: int, name: string, color: string} */
    private function categoryRow(ActivityCategory $c): array
    {
        return ['id' => (int) $c->id, 'name' => (string) $c->name, 'color' => (string) $c->color];
    }
}
