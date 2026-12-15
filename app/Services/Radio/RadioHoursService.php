<?php

declare(strict_types=1);

namespace App\Services\Radio;

use App\Models\RadioHour;
use App\Models\RadioOperator;
use App\Models\RadioPayment;
use App\Models\RadioSetting;
use App\Models\RadioSlot;
use App\Models\User;
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Banco de horas de los operadores de Conur TV y sus pagos.
 *
 * Las horas de emisión salen de la grilla (tarea VIDEO); el resto (hora intermedia, feriado, otras)
 * se carga a mano. Cada fila guarda la tarifa aplicada, así un cambio de tarifa no reescribe lo ya cargado.
 * Liquidar un mes junta las horas sin pagar del operador en un pago con número de comprobante.
 */
final class RadioHoursService
{
    public const DISK = 'local';

    public const MIMES = 'pdf,jpg,jpeg,png,webp';

    public const MAX_KB = 10240;

    /**
     * Mes pedido como YYYY-MM (o el actual): primer y último día.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function mes(?string $mes): array
    {
        $mes = (string) $mes;
        $base = preg_match('/^\d{4}-\d{2}$/', $mes) ? CarbonImmutable::createFromFormat('!Y-m', $mes) : CarbonImmutable::now();

        return [$base->startOfMonth(), $base->endOfMonth()];
    }

    /** @return array<string, list<mixed>> */
    public static function horaRules(int $org, bool $correccion = false): array
    {
        return [
            'radio_operator_id' => [$correccion ? 'nullable' : 'required', 'integer', Rule::exists('radio_operators', 'id')->where('restaurant_id', $org)],
            'radio_program_id' => ['nullable', 'integer', Rule::exists('radio_programs', 'id')->where('restaurant_id', $org)],
            'date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'different:starts_at'],
            'task' => ['required', Rule::in(array_keys(RadioHour::TAREAS))],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Carga horas a mano. Cambiar la tarifa de una fila es decidir cuánto se paga: sólo quien maneja los pagos.
     *
     * @param  array<string, mixed>  $data  validado con horaRules()
     */
    public function cargar(int $org, array $data, bool $puedeTarifa, ?int $userId): RadioHour
    {
        $operador = RadioOperator::query()->where('restaurant_id', $org)->findOrFail($data['radio_operator_id']);
        $tarifa = $puedeTarifa && isset($data['rate']) ? (float) $data['rate'] : $this->tarifa($operador);
        $min = self::minutos($data['starts_at'], $data['ends_at']);

        return RadioHour::query()->create([
            'restaurant_id' => $org, 'radio_operator_id' => $operador->id, 'radio_program_id' => $data['radio_program_id'] ?? null,
            'date' => $data['date'], 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'minutes' => $min,
            'task' => $data['task'], 'rate' => $tarifa, 'amount' => self::monto($min, $tarifa),
            'notes' => $data['notes'] ?? null, 'created_by' => $userId,
        ]);
    }

    /**
     * Corrige horas no pagadas; la grilla ya no las pisa.
     *
     * @param  array<string, mixed>  $data  validado con horaRules(…, true)
     */
    public function corregir(RadioHour $hora, array $data, bool $puedeTarifa): RadioHour
    {
        abort_if($hora->pagada(), 422, 'Esas horas ya están pagadas: anulá el pago para corregirlas.');
        $tarifa = $puedeTarifa && isset($data['rate']) ? (float) $data['rate'] : (float) $hora->rate;
        $min = self::minutos($data['starts_at'], $data['ends_at']);

        $hora->update([
            'radio_program_id' => $data['radio_program_id'] ?? null, 'date' => $data['date'],
            'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'minutes' => $min, 'task' => $data['task'],
            'rate' => $tarifa, 'amount' => self::monto($min, $tarifa), 'notes' => $data['notes'] ?? null,
            'from_grid' => false,
        ]);

        return $hora;
    }

    public function quitar(RadioHour $hora): void
    {
        abort_if($hora->pagada(), 422, 'Esas horas ya están pagadas: anulá el pago para quitarlas.');
        $hora->delete();
    }

    /** @return array<string, list<string>> */
    public static function liquidacionRules(): array
    {
        return [
            'paid_at' => ['required', 'date'],
            'method' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'receipt' => ['nullable', 'file', 'max:'.self::MAX_KB, 'mimes:'.self::MIMES],
        ];
    }

    /** @return array<string, list<string>> */
    public static function comprobanteRules(bool $requerido = false): array
    {
        return ['receipt' => [$requerido ? 'required' : 'nullable', 'file', 'max:'.self::MAX_KB, 'mimes:'.self::MIMES]];
    }

    /** @return array<string, list<mixed>> */
    public static function pagoRules(int $org): array
    {
        return [
            'direction' => ['required', Rule::in([RadioPayment::EGRESO, RadioPayment::INGRESO])],
            'concept' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'paid_at' => ['required', 'date'],
            'radio_operator_id' => ['nullable', 'integer', Rule::exists('radio_operators', 'id')->where('restaurant_id', $org)],
            'radio_program_id' => ['nullable', 'integer', Rule::exists('radio_programs', 'id')->where('restaurant_id', $org)],
            'radio_slot_id' => ['nullable', 'integer', Rule::exists('radio_slots', 'id')->where('restaurant_id', $org)],
            'method' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + self::comprobanteRules();
    }

    /**
     * Otro pago (o cobro): por un programa, una emisión o a un operador. Si se eligió una emisión
     * sin programa, el pago queda también en su programa.
     *
     * @param  array<string, mixed>  $data  validado con pagoRules()
     */
    public function registrarOtro(int $org, array $data, ?UploadedFile $comprobante, ?int $userId): RadioPayment
    {
        if (! empty($data['radio_slot_id']) && empty($data['radio_program_id'])) {
            $data['radio_program_id'] = RadioSlot::query()->where('restaurant_id', $org)->whereKey($data['radio_slot_id'])->value('radio_program_id');
        }

        return $this->registrar($org, [
            'direction' => $data['direction'], 'kind' => RadioPayment::OTRO, 'concept' => $data['concept'],
            'amount' => round((float) $data['amount'], 2), 'paid_at' => $data['paid_at'],
            'radio_operator_id' => $data['radio_operator_id'] ?? null, 'radio_program_id' => $data['radio_program_id'] ?? null,
            'radio_slot_id' => $data['radio_slot_id'] ?? null, 'method' => $data['method'] ?? null,
            'reference' => $data['reference'] ?? null, 'notes' => $data['notes'] ?? null,
            'period' => substr((string) $data['paid_at'], 0, 7),
        ], $comprobante, $userId);
    }

    /** Un pago lo ve quien maneja los pagos, o el propio operador (con panel) si el pago es suyo. */
    public function puedeVerPago(User $user, RadioPayment $pago): bool
    {
        $permisos = app(PermissionService::class);
        if ($permisos->allowed($user, 'radio.pagos')) {
            return true;
        }

        return $pago->radio_operator_id !== null && $permisos->allowed($user, 'radio.panel')
            && (int) RadioOperator::query()->whereKey($pago->radio_operator_id)->value('user_id') === (int) $user->id;
    }

    /** Tarifa por hora del local (la del operador, si tiene, manda sobre ésta). */
    public function tarifaLocal(int $org): float
    {
        $rate = RadioSetting::query()->where('restaurant_id', $org)->value('hourly_rate');

        return $rate !== null ? (float) $rate : (float) config('radio.tarifa_hora', 5000);
    }

    public function tarifa(RadioOperator $operador): float
    {
        return $operador->hourly_rate !== null ? (float) $operador->hourly_rate : $this->tarifaLocal((int) $operador->restaurant_id);
    }

    public function guardarTarifaLocal(int $org, float $rate): void
    {
        $setting = RadioSetting::query()->firstOrNew(['restaurant_id' => $org]);
        if (! $setting->exists) {
            $setting->triggers = app(RadioNotifier::class)->disparadoresDelLocal($org);
        }
        $setting->hourly_rate = $rate;
        $setting->save();
    }

    /** Minutos entre dos horas HH:MM; si el fin es menor, cruza la medianoche. */
    public static function minutos(string $desde, string $hasta): int
    {
        $a = self::aMinutos($desde);
        $b = self::aMinutos($hasta);

        return $b > $a ? $b - $a : $b + 1440 - $a;
    }

    public static function monto(int $minutos, float $tarifa): float
    {
        return round($minutos / 60 * $tarifa, 2);
    }

    /** 90 → "1:30" (como la planilla). */
    public static function horas(int $minutos): string
    {
        return intdiv($minutos, 60).':'.str_pad((string) ($minutos % 60), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Trae al banco las emisiones ya hechas del período (sin pasar de ahora) y resincroniza las horas
     * de grilla todavía no pagadas: si la emisión se canceló o el operador ya no está, se quitan;
     * si cambió el horario, se recalculan. Lo pagado no se toca.
     *
     * @return array{creadas:int, actualizadas:int, quitadas:int}
     */
    public function traerDeLaGrilla(int $org, CarbonImmutable $desde, CarbonImmutable $hasta, ?int $userId): array
    {
        $hasta = $hasta->min(CarbonImmutable::now());
        $res = ['creadas' => 0, 'actualizadas' => 0, 'quitadas' => 0];
        if ($hasta->lessThan($desde)) {
            return $res;
        }

        return DB::transaction(function () use ($org, $desde, $hasta, $userId, $res) {
            $slots = RadioSlot::query()->with(['operators', 'program'])
                ->where('restaurant_id', $org)
                ->whereBetween('starts_at', [$desde, $hasta])
                ->where('ends_at', '<=', $hasta)
                ->get();

            $existentes = RadioHour::query()->where('restaurant_id', $org)->where('from_grid', true)
                ->whereIn('radio_slot_id', $slots->pluck('id')->all() ?: [0])
                ->get()->keyBy(fn (RadioHour $h) => $h->radio_slot_id.'-'.$h->radio_operator_id);

            $vigentes = [];
            foreach ($slots as $slot) {
                if ($slot->status === RadioSlot::CANCELADO) {
                    continue;
                }
                foreach ($slot->operators as $op) {
                    $clave = $slot->id.'-'.$op->id;
                    $vigentes[$clave] = true;
                    $inicio = $slot->starts_at->format('H:i');
                    $fin = $slot->ends_at->format('H:i');
                    $min = max(0, (int) round($slot->starts_at->diffInMinutes($slot->ends_at, true)));
                    $hora = $existentes->get($clave);

                    if ($hora === null) {
                        $tarifa = $this->tarifa($op);
                        RadioHour::query()->create([
                            'restaurant_id' => $org, 'radio_operator_id' => $op->id, 'radio_slot_id' => $slot->id,
                            'radio_program_id' => $slot->radio_program_id, 'date' => $slot->starts_at->toDateString(),
                            'starts_at' => $inicio, 'ends_at' => $fin, 'minutes' => $min, 'task' => 'VIDEO',
                            'rate' => $tarifa, 'amount' => self::monto($min, $tarifa), 'from_grid' => true, 'created_by' => $userId,
                        ]);
                        $res['creadas']++;
                    } elseif (! $hora->pagada() && ($hora->minutes !== $min || substr((string) $hora->starts_at, 0, 5) !== $inicio
                        || $hora->date->toDateString() !== $slot->starts_at->toDateString())) {
                        $hora->update(['date' => $slot->starts_at->toDateString(), 'starts_at' => $inicio, 'ends_at' => $fin,
                            'minutes' => $min, 'amount' => self::monto($min, (float) $hora->rate)]);
                        $res['actualizadas']++;
                    }
                }
            }

            foreach ($existentes as $clave => $hora) {
                if (! isset($vigentes[$clave]) && ! $hora->pagada()) {
                    $hora->delete();
                    $res['quitadas']++;
                }
            }

            return $res;
        });
    }

    /**
     * Resumen del período por operador: minutos, monto, pagado y pendiente.
     *
     * @return Collection<int, array{operador: RadioOperator, minutos:int, monto:float, pagado:float, pendiente:float, filas:int}>
     */
    public function resumen(int $org, CarbonImmutable $desde, CarbonImmutable $hasta): Collection
    {
        $horas = RadioHour::query()->where('restaurant_id', $org)
            ->whereBetween('date', [$desde->toDateString(), $hasta->toDateString()])
            ->get()->groupBy('radio_operator_id');

        return RadioOperator::query()->where('restaurant_id', $org)->orderBy('name')->get()
            ->filter(fn (RadioOperator $op) => $op->is_active || $horas->has($op->id))
            ->map(function (RadioOperator $op) use ($horas) {
                $filas = $horas->get($op->id, collect());
                $monto = (float) $filas->sum('amount');
                $pagado = (float) $filas->whereNotNull('radio_payment_id')->sum('amount');

                return ['operador' => $op, 'minutos' => (int) $filas->sum('minutes'), 'monto' => $monto,
                    'pagado' => $pagado, 'pendiente' => round($monto - $pagado, 2), 'filas' => $filas->count()];
            })->values();
    }

    /**
     * Liquida las horas sin pagar del operador en el período: un pago con número de comprobante.
     *
     * @param  array{paid_at:string, method?:?string, reference?:?string, notes?:?string}  $datos
     */
    public function liquidar(RadioOperator $operador, CarbonImmutable $desde, CarbonImmutable $hasta, array $datos, ?UploadedFile $comprobante, ?int $userId): RadioPayment
    {
        return DB::transaction(function () use ($operador, $desde, $hasta, $datos, $comprobante, $userId) {
            $horas = RadioHour::query()->where('radio_operator_id', $operador->id)
                ->whereNull('radio_payment_id')
                ->whereBetween('date', [$desde->toDateString(), $hasta->toDateString()])
                ->lockForUpdate()->get();

            if ($horas->isEmpty()) {
                throw ValidationException::withMessages(['liquidar' => "{$operador->name} no tiene horas sin pagar en el período."]);
            }

            $periodo = $desde->format('Y-m');
            $pago = $this->registrar((int) $operador->restaurant_id, [
                'direction' => RadioPayment::EGRESO, 'kind' => RadioPayment::LIQUIDACION,
                'radio_operator_id' => $operador->id, 'period' => $periodo,
                'concept' => 'Liquidación de horas '.ucfirst($desde->locale('es')->isoFormat('MMMM YYYY')).' · '.$operador->name,
                'minutes' => (int) $horas->sum('minutes'), 'amount' => round((float) $horas->sum('amount'), 2),
            ] + $datos, $comprobante, $userId);

            RadioHour::query()->whereKey($horas->modelKeys())->update(['radio_payment_id' => $pago->id]);

            return $pago;
        });
    }

    /** Registra un pago con número correlativo del local y, si viene, su comprobante. */
    public function registrar(int $org, array $datos, ?UploadedFile $comprobante, ?int $userId): RadioPayment
    {
        return DB::transaction(function () use ($org, $datos, $comprobante, $userId) {
            $ultimo = (int) RadioPayment::query()->where('restaurant_id', $org)->lockForUpdate()->max('number');
            $pago = RadioPayment::query()->create($datos + ['restaurant_id' => $org, 'number' => $ultimo + 1, 'created_by' => $userId]);
            if ($comprobante !== null) {
                $this->adjuntar($pago, $comprobante);
            }

            return $pago;
        });
    }

    public function adjuntar(RadioPayment $pago, UploadedFile $archivo): void
    {
        $anterior = $pago->receipt_path;
        $ext = strtolower($archivo->getClientOriginalExtension() ?: $archivo->extension() ?: 'bin');
        $path = $archivo->storeAs("radio/comprobantes/{$pago->restaurant_id}", "pago-{$pago->id}-".Str::random(12).".{$ext}", self::DISK);
        $pago->update(['receipt_path' => $path, 'receipt_name' => Str::limit($archivo->getClientOriginalName(), 250, ''),
            'receipt_mime' => $archivo->getMimeType()]);
        if ($anterior && $anterior !== $path) {
            Storage::disk(self::DISK)->delete($anterior);
        }
    }

    /** Anula un pago: las horas vuelven a quedar pendientes y se borra el archivo. */
    public function anular(RadioPayment $pago): void
    {
        DB::transaction(function () use ($pago) {
            RadioHour::query()->where('radio_payment_id', $pago->id)->update(['radio_payment_id' => null]);
            if ($pago->receipt_path) {
                Storage::disk(self::DISK)->delete($pago->receipt_path);
            }
            $pago->delete();
        });
    }

    /**
     * Totales del período agrupados por programa y por emisión (lo que costó operar cada uno, pagado o no),
     * más los pagos sueltos ligados a un programa o emisión.
     *
     * @return array{programas: Collection, emisiones: Collection}
     */
    public function totalesPorPrograma(int $org, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $horas = RadioHour::query()->with(['program', 'slot'])->where('restaurant_id', $org)
            ->whereBetween('date', [$desde->toDateString(), $hasta->toDateString()])->get();
        $pagos = RadioPayment::query()->with(['program', 'slot.program'])->where('restaurant_id', $org)
            ->where('kind', RadioPayment::OTRO)
            ->whereBetween('paid_at', [$desde->toDateString(), $hasta->toDateString()])->get();

        $programas = [];
        foreach ($horas as $h) {
            $k = $h->radio_program_id ?? 0;
            $programas[$k] ??= ['nombre' => $h->program?->name ?? 'Sin programa', 'minutos' => 0, 'horas' => 0.0, 'egresos' => 0.0, 'ingresos' => 0.0, 'emisiones' => []];
            $programas[$k]['minutos'] += $h->minutes;
            $programas[$k]['horas'] += (float) $h->amount;
            if ($h->radio_slot_id) {
                $programas[$k]['emisiones'][$h->radio_slot_id] = true;
            }
        }
        foreach ($pagos as $p) {
            $prog = $p->program ?? $p->slot?->program;
            $k = $prog?->id ?? 0;
            $programas[$k] ??= ['nombre' => $prog?->name ?? 'Sin programa', 'minutos' => 0, 'horas' => 0.0, 'egresos' => 0.0, 'ingresos' => 0.0, 'emisiones' => []];
            $programas[$k][$p->direction === RadioPayment::INGRESO ? 'ingresos' : 'egresos'] += (float) $p->amount;
        }

        $emisiones = $horas->whereNotNull('radio_slot_id')->groupBy('radio_slot_id')->map(fn (Collection $g) => [
            'slot' => $g->first()->slot,
            'programa' => $g->first()->program?->name ?? 'Sin programa',
            'fecha' => $g->first()->date,
            'operadores' => $g->count(),
            'minutos' => (int) $g->sum('minutes'),
            'monto' => (float) $g->sum('amount'),
        ])->sortBy(fn (array $e) => $e['fecha']->toDateString().($e['slot']?->starts_at?->format('H:i') ?? ''))->values();

        return [
            'programas' => collect($programas)->map(fn (array $p) => $p + ['cantidad' => count($p['emisiones'])])
                ->sortByDesc(fn (array $p) => $p['horas'] + $p['egresos'])->values(),
            'emisiones' => $emisiones,
        ];
    }

    private static function aMinutos(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hora, 0, 5)) + [0, 0]);

        return $h * 60 + $m;
    }
}
