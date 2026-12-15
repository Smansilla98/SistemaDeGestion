<?php

declare(strict_types=1);

namespace App\Services\Radio;

use App\Models\RadioNotification;
use App\Models\RadioProgram;
use App\Models\RadioSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Emisiones de la grilla de Conur TV: alta, edición y cancelación con chequeo de cruces
 * (operadores, estudio y actividades del espacio) y avisos a los operadores. Lo usan la web y la API.
 */
final class RadioGridService
{
    public function __construct(private readonly RadioScheduleService $horarios, private readonly RadioNotifier $avisos) {}

    /** @return array<string, list<mixed>> */
    public static function emisionRules(int $org): array
    {
        return [
            'radio_program_id' => ['required', Rule::exists('radio_programs', 'id')->where('restaurant_id', $org)],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'operator_ids' => ['required', 'array', 'min:1'],
            'operator_ids.*' => ['integer', Rule::exists('radio_operators', 'id')->where('restaurant_id', $org)],
            'notes' => ['nullable', 'string', 'max:500'],
            // Un campo por disparador (aunque esté vacío): así "desmarcado" se distingue de "no enviado".
            'triggers' => ['nullable', 'array'],
            'triggers.*' => ['array'],
            'triggers.*.*' => ['nullable', 'in:app,whatsapp'],
        ];
    }

    /**
     * Agenda una emisión. Con cruces lanza ValidationException con la lista en «conflictos».
     *
     * @param  array<string, mixed>  $data  validado con emisionRules()
     */
    public function crear(int $org, array $data, ?int $userId): RadioSlot
    {
        [$programa, $inicio, $fin, $operadores] = $this->horario($org, $data, null);

        $slot = DB::transaction(function () use ($org, $data, $programa, $inicio, $fin, $operadores, $userId) {
            $slot = RadioSlot::query()->create([
                'restaurant_id' => $org, 'radio_program_id' => $programa->id, 'starts_at' => $inicio, 'ends_at' => $fin,
                'requires_studio' => $programa->requires_studio, 'status' => RadioSlot::PROGRAMADO,
                'notes' => $data['notes'] ?? null, 'created_by' => $userId,
                'triggers' => $this->avisos->normalizarDisparadores((array) ($data['triggers'] ?? []), $org),
            ]);
            $slot->operators()->sync($operadores);

            return $slot;
        });
        $this->avisos->asignacion($slot);

        return $slot;
    }

    /**
     * Cambia programa, horario u operadores; avisa a quien entra, sale o cambia de horario.
     *
     * @param  array<string, mixed>  $data  validado con emisionRules()
     */
    public function actualizar(RadioSlot $slot, array $data): RadioSlot
    {
        $this->asegurarEditable($slot);
        $org = (int) $slot->restaurant_id;
        [$programa, $inicio, $fin, $operadores] = $this->horario($org, $data, $slot->id);

        $antesOperadores = $slot->operators->pluck('id')->map(fn ($id) => (int) $id)->all();
        $antesInicio = $slot->starts_at->format('Y-m-d H:i:s');

        DB::transaction(function () use ($slot, $data, $programa, $inicio, $fin, $operadores, $org) {
            $slot->update([
                'radio_program_id' => $programa->id, 'starts_at' => $inicio, 'ends_at' => $fin,
                'requires_studio' => $programa->requires_studio, 'notes' => $data['notes'] ?? null,
                'triggers' => $this->avisos->normalizarDisparadores((array) ($data['triggers'] ?? []), $org),
            ]);
            $slot->operators()->sync($operadores);
        });
        $fresca = $slot->fresh(['program', 'operators']);
        $this->avisos->modificacion($fresca, $antesOperadores, $operadores, $antesInicio);

        return $fresca;
    }

    /** Una emisión cancelada no se edita (422, igual que la web). */
    public function asegurarEditable(RadioSlot $slot): void
    {
        abort_if($slot->status === RadioSlot::CANCELADO, 422, 'Una emisión cancelada no se edita.');
    }

    /** Cancela la emisión (su horario queda libre) y avisa a los operadores. */
    public function cancelar(RadioSlot $slot): RadioSlot
    {
        $slot->update(['status' => RadioSlot::CANCELADO]);
        $this->avisos->cancelacion($slot);

        return $slot;
    }

    /** El operador general marca como enviado un aviso de WhatsApp después de mandarlo desde el enlace. */
    public function marcarWhatsappEnviado(RadioNotification $aviso): RadioNotification
    {
        $aviso->update(['status' => RadioNotification::ENVIADA, 'sent_at' => now()]);

        return $aviso;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: RadioProgram, 1: CarbonImmutable, 2: CarbonImmutable, 3: list<int>}
     */
    private function horario(int $org, array $data, ?int $excluir): array
    {
        $programa = RadioProgram::query()->where('restaurant_id', $org)->findOrFail($data['radio_program_id']);
        $inicio = CarbonImmutable::parse($data['date'].' '.$data['time']);
        $fin = $inicio->addMinutes($programa->duration_minutes);
        $operadores = array_values(array_map('intval', (array) $data['operator_ids']));

        // En una edición se excluye la propia emisión: si no cambia el horario, no choca consigo misma.
        $motivos = $this->horarios->conflictos($org, $inicio, $fin, $operadores, $programa->requires_studio, $excluir);
        if ($motivos !== []) {
            throw ValidationException::withMessages(['conflictos' => $motivos]);
        }

        return [$programa, $inicio, $fin, $operadores];
    }
}
