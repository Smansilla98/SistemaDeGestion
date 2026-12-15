<?php

declare(strict_types=1);

namespace App\Services\Community;

use App\Models\ActivityCategory;
use App\Models\AgendaNotice;
use App\Models\Event;
use App\Models\User;
use App\Models\Workshop;
use App\Services\Notifier;
use Illuminate\Validation\Rule;

/**
 * Avisos de agenda y categorías de actividades: reglas y altas compartidas por la web y la API.
 */
final class AgendaNoticeService
{
    public function __construct(
        private readonly OrganizationDirectory $directory,
        private readonly Notifier $notifier,
    ) {}

    /** @return array<string, list<mixed>> */
    public static function noticeRules(int $restaurantId): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(AgendaNotice::KINDS))], 'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:2000'], 'date' => ['required', 'date'], 'end_date' => ['nullable', 'date', 'after_or_equal:date'],
            'time' => ['nullable', 'date_format:H:i'], 'notify' => ['nullable', 'boolean'],
            'activity_category_id' => ['nullable', 'integer', Rule::exists('activity_categories', 'id')->where('restaurant_id', $restaurantId)],
        ];
    }

    /**
     * Crea el aviso y, si se pide, avisa a todos los miembros (categoría «agenda»).
     *
     * @param  array<string, mixed>  $data  validado con noticeRules()
     * @return array{0: AgendaNotice, 1: int} aviso y personas avisadas
     */
    public function createNotice(int $restaurantId, User $by, array $data, bool $notify): array
    {
        $notice = AgendaNotice::query()->create(collect($data)->except('notify')->all() + ['restaurant_id' => $restaurantId, 'created_by' => $by->id]);

        $sent = 0;
        if ($notify) {
            $sent = $this->notifier->sendMany($this->directory->members($restaurantId)->map(fn ($m) => $m['user']), 'agenda', $notice->title,
                ($notice->body ?: AgendaNotice::KINDS[$notice->kind]).' — '.$notice->date->format('d/m/Y'), route('agenda.index', ['desde' => $notice->date->toDateString()]),
                "notice-now:{$notice->id}", $restaurantId);
        }

        return [$notice, $sent];
    }

    /** @return array<string, list<mixed>> */
    public static function categoryRules(int $restaurantId, ?ActivityCategory $current = null): array
    {
        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('activity_categories')->where('restaurant_id', $restaurantId)->ignore($current?->id)],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    /** Talleres, eventos y avisos que usan la categoría (al borrarla quedan sin categoría). */
    public function categoryUses(ActivityCategory $category): int
    {
        return Workshop::query()->withoutGlobalScopes()->where('activity_category_id', $category->id)->count()
            + Event::query()->withoutGlobalScopes()->where('activity_category_id', $category->id)->count()
            + AgendaNotice::query()->withoutGlobalScopes()->where('activity_category_id', $category->id)->count();
    }
}
