<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\ApiResponse;
use App\Models\Contact;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use App\Models\WorkshopEvaluation;
use App\Models\WorkshopSession;
use App\Services\Community\WorkshopService;
use App\Support\OrdenPorLista;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * API de la app: inscripciones, clases y evaluaciones de un taller.
 * Toda regla de negocio vive en WorkshopService (la misma que usa la web).
 */
final class WorkshopOpsController extends ApiController
{
    public function contacts(Request $request, int $id): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        if ($workshop === null) {
            return $this->notFound('Taller no encontrado');
        }
        $contacts = Contact::query()->where('restaurant_id', $workshop->restaurant_id)->where('is_active', true)
            ->orderBy('name')->get(['id', 'name', 'kind']);

        return ApiResponse::success($contacts->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->name, 'kind' => $c->kind])->values()->all());
    }

    public function enrollments(Request $request, int $id): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        if ($workshop === null) {
            return $this->notFound('Taller no encontrado');
        }
        $rows = $workshop->enrollments()->with('contact')
            ->orderByRaw(OrdenPorLista::sql('status', ['ACTIVA', 'EN_ESPERA', 'FINALIZADA', 'CANCELADA']))
            ->orderBy('waitlist_position')->get();

        return ApiResponse::success([
            'capacity' => $workshop->capacity,
            'active_count' => $workshop->activeCount(),
            'enrollments' => $rows->map(fn (WorkshopEnrollment $e) => $this->enrollmentRow($e))->values()->all(),
        ]);
    }

    public function enroll(Request $request, WorkshopService $workshops, int $id): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        if ($workshop === null) {
            return $this->notFound('Taller no encontrado');
        }
        $data = $request->validate([
            'contact_id' => ['nullable', 'integer'],
            'new_name' => ['nullable', 'string', 'max:255'],
            'new_phone' => ['nullable', 'string', 'max:40'],
            'new_email' => ['nullable', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($data['contact_id'])) {
            $contact = Contact::query()->where('restaurant_id', $workshop->restaurant_id)->whereKey($data['contact_id'])->first();
            if ($contact === null) {
                throw ValidationException::withMessages(['contact_id' => 'El contacto no pertenece a esta organización.']);
            }
        } else {
            if (empty($data['new_name'])) {
                throw ValidationException::withMessages(['new_name' => 'Elegí un contacto o escribí el nombre de la persona.']);
            }
            $contact = Contact::query()->create([
                'restaurant_id' => $workshop->restaurant_id, 'kind' => 'ALUMNO', 'name' => $data['new_name'],
                'phone' => $data['new_phone'] ?? null, 'email' => $data['new_email'] ?? null,
            ]);
        }

        $enrollment = $workshops->enroll($workshop, $contact, $data['note'] ?? null, null,
            'cargada por '.$request->user()->name);
        $confirmed = $enrollment->status === WorkshopEnrollment::ACTIVA;

        return ApiResponse::success($this->enrollmentRow($enrollment->load('contact')) + [
            'message' => $confirmed ? "{$contact->name} quedó inscripto/a." : "El taller está completo: {$contact->name} quedó en lista de espera.",
        ], 201, $confirmed ? 'Inscripción confirmada.' : 'Quedó en lista de espera.');
    }

    public function updateEnrollment(Request $request, WorkshopService $workshops, int $id, int $enrollment): JsonResponse
    {
        [$workshop, $model] = $this->enrollmentFor($request, $id, $enrollment);
        if ($model === null) {
            return $this->notFound('Inscripción no encontrada');
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'status' => ['required', Rule::in(array_keys(WorkshopEnrollment::LABELS))],
            'enrolled_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $extra = $workshops->correctEnrollment($workshop, $model, $data);

        return ApiResponse::success($this->enrollmentRow($model->fresh('contact')), 200, "Inscripción de {$data['name']} corregida.".$extra);
    }

    public function cancelEnrollment(Request $request, WorkshopService $workshops, int $id, int $enrollment): JsonResponse
    {
        [, $model] = $this->enrollmentFor($request, $id, $enrollment);
        if ($model === null) {
            return $this->notFound('Inscripción no encontrada');
        }
        $promoted = $workshops->cancel($model);

        return ApiResponse::success(
            $this->enrollmentRow($model->fresh('contact')) + ['promoted' => $promoted?->contact?->name],
            200,
            'Inscripción cancelada.'.($promoted ? " {$promoted->contact->name} pasó de la lista de espera a inscripto/a." : ''),
        );
    }

    public function generateSessions(Request $request, WorkshopService $workshops, int $id): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        if ($workshop === null) {
            return $this->notFound('Taller no encontrado');
        }
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $created = $workshops->generateSessions($workshop, CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to']));

        return ApiResponse::success(['created' => $created],
            200, $created > 0 ? "Se crearon {$created} clases." : 'No había clases nuevas para crear en ese período.');
    }

    public function updateSession(Request $request, WorkshopService $workshops, int $id, int $session): JsonResponse
    {
        [, $model] = $this->sessionFor($request, $id, $session);
        if ($model === null) {
            return $this->notFound('Clase no encontrada');
        }
        $data = $request->validate([
            'action' => ['required', Rule::in(['reschedule', 'cancel', 'reactivate'])],
            'date' => ['required_if:action,reschedule', 'nullable', 'date'],
            'start_time' => ['required_if:action,reschedule', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_if:action,reschedule', 'nullable', 'date_format:H:i', 'after:start_time'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['action'] === 'cancel') {
            $updated = $workshops->cancelSession($model, $data['note'] ?? null);

            return ApiResponse::success($this->sessionRow($updated), 200, 'Clase suspendida. Se avisó a las personas inscriptas.');
        }
        if ($data['action'] === 'reactivate') {
            return ApiResponse::success($this->sessionRow($workshops->reactivateSession($model)), 200, 'La clase vuelve a estar programada.');
        }
        $updated = $workshops->reschedule($model, $data['date'], $data['start_time'], $data['end_time'], $data['note'] ?? null);

        return ApiResponse::success($this->sessionRow($updated), 200, 'Clase reprogramada. Se avisó a las personas inscriptas.');
    }

    public function evaluations(Request $request, int $id): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        if ($workshop === null) {
            return $this->notFound('Taller no encontrado');
        }
        $rows = $workshop->evaluations()->with('contact')->latest('evaluated_on')->get();

        return ApiResponse::success($rows->map(fn (WorkshopEvaluation $e) => $this->evaluationRow($e))->values()->all());
    }

    public function storeEvaluation(Request $request, WorkshopService $workshops, int $id): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        if ($workshop === null) {
            return $this->notFound('Taller no encontrado');
        }
        $data = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('workshop_enrollments', 'contact_id')->where('workshop_id', $workshop->id)],
            'title' => ['required', 'string', 'max:255'],
            'grade' => ['nullable', 'string', 'max:30'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'evaluated_on' => ['required', 'date'],
        ]);
        $evaluation = $workshops->addEvaluation($workshop, $data, $request->user());

        return ApiResponse::success($this->evaluationRow($evaluation->load('contact')), 201, 'Evaluación registrada.');
    }

    public function destroyEvaluation(Request $request, WorkshopService $workshops, int $id, int $evaluation): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        $model = $workshop?->evaluations()->whereKey($evaluation)->first();
        if ($model === null) {
            return $this->notFound('Evaluación no encontrada');
        }
        $workshops->removeEvaluation($model);

        return ApiResponse::success(null, 200, 'Evaluación borrada.');
    }

    /** Taller de la organización del usuario (profesor: sólo los que dicta). */
    private function workshopFor(Request $request, int $id): ?Workshop
    {
        $user = $request->user();
        $workshop = Workshop::withoutGlobalScopes()->where('restaurant_id', (int) $user->restaurant_id)->find($id);
        if ($workshop === null || ($user->role === User::ROLE_PROFESOR && ! $workshop->isTaughtBy($user))) {
            return null;
        }

        return $workshop;
    }

    /** @return array{0: Workshop|null, 1: WorkshopEnrollment|null} */
    /** Borra una inscripción cargada por error (no es una baja: no avisa a la persona). Con pagos registrados, no. */
    public function destroyEnrollment(Request $request, WorkshopService $workshops, int $id, int $enrollment): JsonResponse
    {
        [$workshop, $model] = $this->enrollmentFor($request, $id, $enrollment);
        if ($model === null) {
            return $this->notFound('Inscripción no encontrada');
        }
        if ($workshop->entries()->whereNull('voided_at')->where('workshop_enrollment_id', $model->id)->exists()) {
            return ApiResponse::error('Esta inscripción tiene pagos registrados: anulalos primero o cancelala.', 422, 'HAS_PAYMENTS');
        }
        $name = $model->contact?->name;
        $promoted = $workshops->removeEnrollment($model);

        return ApiResponse::success(null, 200, "Se borró la inscripción de {$name}."
            .($promoted ? " {$promoted->contact->name} pasó de la lista de espera a inscripto/a." : ''));
    }

    public function updateEvaluation(Request $request, WorkshopService $workshops, int $id, int $evaluation): JsonResponse
    {
        $workshop = $this->workshopFor($request, $id);
        $model = $workshop?->evaluations()->whereKey($evaluation)->first();
        if ($model === null) {
            return $this->notFound('Evaluación no encontrada');
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'grade' => ['nullable', 'string', 'max:30'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'evaluated_on' => ['required', 'date'],
        ]);
        $workshops->updateEvaluation($model, $data);

        return ApiResponse::success($this->evaluationRow($model->fresh('contact')), 200, 'Evaluación corregida.');
    }

    private function enrollmentFor(Request $request, int $id, int $enrollment): array
    {
        $workshop = $this->workshopFor($request, $id);
        $model = $workshop?->enrollments()->whereKey($enrollment)->with('contact')->first();

        return [$workshop, $model];
    }

    /** @return array{0: Workshop|null, 1: WorkshopSession|null} */
    private function sessionFor(Request $request, int $id, int $session): array
    {
        $workshop = $this->workshopFor($request, $id);
        $model = $workshop?->sessions()->whereKey($session)->first();

        return [$workshop, $model];
    }

    /** @return array<string, mixed> */
    private function enrollmentRow(WorkshopEnrollment $e): array
    {
        return [
            'id' => $e->id,
            'contact_id' => $e->contact_id,
            'name' => $e->contact?->name,
            'phone' => $e->contact?->phone,
            'email' => $e->contact?->email,
            'status' => $e->status,
            'status_label' => WorkshopEnrollment::LABELS[$e->status] ?? $e->status,
            'waitlist_position' => $e->waitlist_position,
            'enrolled_at' => $e->enrolled_at?->toIso8601String(),
            'note' => $e->note,
        ];
    }

    /** @return array<string, mixed> */
    private function sessionRow(WorkshopSession $s): array
    {
        return [
            'id' => $s->id,
            'date' => $s->date->toDateString(),
            'start' => substr((string) $s->start_time, 0, 5),
            'end' => substr((string) $s->end_time, 0, 5),
            'status' => $s->status,
            'note' => $s->note,
        ];
    }

    /** @return array<string, mixed> */
    private function evaluationRow(WorkshopEvaluation $e): array
    {
        return [
            'id' => $e->id,
            'contact_id' => $e->contact_id,
            'contact_name' => $e->contact?->name,
            'title' => $e->title,
            'grade' => $e->grade,
            'comment' => $e->comment,
            'evaluated_on' => $e->evaluated_on?->toDateString(),
        ];
    }

    private function notFound(string $message): JsonResponse
    {
        return ApiResponse::error($message, 404, 'NOT_FOUND');
    }
}
