<?php

declare(strict_types=1);

namespace App\Services\Radio;

use App\Models\RadioNotification;
use App\Models\RadioOperator;
use App\Models\RadioSetting;
use App\Models\RadioSlot;
use App\Services\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Avisos a operadores de Conur TV.
 *
 * Cada disparador (asignación, cambio de operador, cambio de horario, cancelación, recordatorios) se envía
 * por los canales que tiene la emisión: app (push + bandeja) y/o WhatsApp (enlace click-to-chat con el mensaje
 * precargado). La bandeja deduplica: un mismo aviso no se crea dos veces aunque el comando corra de más.
 */
final class RadioNotifier
{
    public const CANALES = ['app', 'whatsapp'];

    /** Minutos antes del inicio en que sale cada recordatorio. */
    private const RECORDATORIOS = ['RECORDATORIO_24H' => 1440, 'RECORDATORIO_1H' => 60];

    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Disparadores vigentes del local (lo que el operador general dejó configurado), con sus canales.
     *
     * @return array<string, list<string>>
     */
    public function disparadoresDelLocal(int $restaurantId): array
    {
        $guardados = (array) (RadioSetting::query()->where('restaurant_id', $restaurantId)->value('triggers') ?? []);
        $salida = [];
        foreach (array_keys(config('radio.disparadores')) as $disparador) {
            $salida[$disparador] = array_key_exists($disparador, $guardados)
                ? $this->limpiarCanales((array) $guardados[$disparador])
                : config("radio.disparadores.{$disparador}.canales");
        }

        return $salida;
    }

    /**
     * Mapa completo de disparadores con canales válidos, para guardar en una emisión.
     *
     * @param  array<string, mixed>  $entrada  disparador => canales (lo que llegó del formulario)
     * @return array<string, list<string>>
     */
    public function normalizarDisparadores(array $entrada, int $restaurantId): array
    {
        $base = $this->disparadoresDelLocal($restaurantId);
        $salida = [];
        foreach (array_keys(config('radio.disparadores')) as $disparador) {
            $salida[$disparador] = array_key_exists($disparador, $entrada)
                ? $this->limpiarCanales((array) $entrada[$disparador])
                : ($base[$disparador] ?? []);
        }

        return $salida;
    }

    /** @return list<string> */
    public function canales(RadioSlot $slot, string $disparador): array
    {
        if (is_array($slot->triggers)) {
            return $this->limpiarCanales((array) ($slot->triggers[$disparador] ?? []));
        }

        return $this->disparadoresDelLocal($slot->restaurant_id)[$disparador] ?? [];
    }

    /**
     * Enlace de WhatsApp (click-to-chat) a un operador, con el mensaje precargado.
     * Devuelve null si el teléfono no se puede normalizar.
     */
    public function enlaceWhatsapp(?string $telefono, string $mensaje): ?string
    {
        $numero = $this->telefonoInternacional($telefono);
        if ($numero === null) {
            return null;
        }

        return 'https://api.whatsapp.com/send?phone='.rawurlencode('+'.$numero).'&text='.rawurlencode($mensaje);
    }

    /**
     * Teléfono en formato internacional sólo con dígitos (ej. 5491155554444). Para móviles argentinos:
     * agrega el 9 después del 54 si falta. Espera código de área (sin 0 ni 15); con el "15" después del
     * área el número queda mal, por eso el formulario pide código de área. Null si no queda un número razonable.
     */
    public function telefonoInternacional(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $telefono) ?? '';
        if ($digitos === '') {
            return null;
        }
        $pais = (string) config('radio.pais', '54');
        $resto = str_starts_with($digitos, $pais) ? substr($digitos, strlen($pais)) : ltrim($digitos, '0');
        if ($resto !== '' && ! str_starts_with($resto, '9')) {
            $resto = '9'.$resto;
        }
        $numero = $pais.$resto;

        return strlen($numero) >= 11 && strlen($numero) <= 15 ? $numero : null;
    }

    /** Enlace de WhatsApp para escribirle a un operador sobre una emisión (sin registrar aviso). */
    public function enlaceManual(RadioSlot $slot, RadioOperator $operador): ?string
    {
        $slot->loadMissing('program');
        $texto = "Hola {$operador->name}, te toca «{$slot->program->name}» el {$this->cuando($slot)}.";

        return $this->enlaceWhatsapp($operador->phone, $texto);
    }

    /** Asignación nueva (alta manual o generación de horarios). */
    public function asignacion(RadioSlot $slot): int
    {
        $slot->loadMissing('program', 'operators');

        return $this->avisar($slot, 'ASIGNACION', $slot->operators,
            "Te asignaron a «{$slot->program->name}»",
            $this->detalle($slot), $this->url($slot), uniqid('', true));
    }

    /** Cancelación: avisa a quienes tenían la emisión. */
    public function cancelacion(RadioSlot $slot): int
    {
        $slot->loadMissing('program', 'operators');

        return $this->avisar($slot, 'CANCELACION', $slot->operators,
            "Se canceló «{$slot->program->name}»",
            'La emisión del '.$this->cuando($slot).' fue cancelada. Su horario quedó libre.', $this->url($slot), uniqid('', true));
    }

    /**
     * Modificación de una emisión. Si cambió el operador, avisa a los que salen y a los que entran (CAMBIO_OPERADOR).
     * Si cambió la fecha u horario, avisa a los que siguen (CAMBIO_HORARIO).
     *
     * @param  list<int>  $operadoresAntes
     * @param  list<int>  $operadoresDespues
     */
    public function modificacion(RadioSlot $slot, array $operadoresAntes, array $operadoresDespues, string $inicioAntes): int
    {
        $slot->loadMissing('program', 'operators');
        $clave = uniqid('', true);
        $enviados = 0;

        $salen = RadioOperator::query()->whereIn('id', array_values(array_diff($operadoresAntes, $operadoresDespues)))->get();
        $entran = RadioOperator::query()->whereIn('id', array_values(array_diff($operadoresDespues, $operadoresAntes)))->get();
        $seguian = $slot->operators->whereIn('id', array_values(array_intersect($operadoresAntes, $operadoresDespues)));

        $enviados += $this->avisar($slot, 'CAMBIO_OPERADOR', $salen,
            "Ya no estás en «{$slot->program->name}»",
            "Dejaste la emisión del {$this->cuando($slot)}. Si tenés dudas, consultá con el operador general.", $this->url($slot), $clave);
        $enviados += $this->avisar($slot, 'CAMBIO_OPERADOR', $entran,
            "Te asignaron a «{$slot->program->name}»",
            $this->detalle($slot), $this->url($slot), $clave);

        $cambioHorario = $slot->starts_at->format('Y-m-d H:i') !== CarbonImmutable::parse($inicioAntes)->format('Y-m-d H:i');
        if ($cambioHorario) {
            $enviados += $this->avisar($slot, 'CAMBIO_HORARIO', $seguian,
                "Cambió el horario de «{$slot->program->name}»",
                'Ahora es el '.$this->cuando($slot).'.', $this->url($slot), $clave);
        }

        return $enviados;
    }

    /** Recordatorios para las emisiones que arrancan dentro de cada ventana. Idempotente. */
    public function recordatorios(CarbonImmutable $ahora): int
    {
        $enviados = 0;
        foreach (self::RECORDATORIOS as $disparador => $minutos) {
            $hasta = $ahora->addMinutes($minutos);
            $desde = $hasta->subMinutes(30);
            $slots = RadioSlot::query()->with(['program', 'operators'])
                ->where('status', RadioSlot::PROGRAMADO)
                ->whereBetween('starts_at', [$desde, $hasta])
                ->get();

            foreach ($slots as $slot) {
                $enviados += $this->avisar($slot, $disparador, $slot->operators,
                    $disparador === 'RECORDATORIO_1H'
                        ? "En 1 hora: «{$slot->program->name}»"
                        : "Mañana: «{$slot->program->name}»",
                    $this->detalle($slot), $this->url($slot), 'recordatorio');
            }
        }

        return $enviados;
    }

    /**
     * Crea los avisos de un disparador para cada operador y canal. Devuelve cuántos avisos nuevos se crearon.
     *
     * @param  iterable<RadioOperator>  $operadores
     */
    private function avisar(RadioSlot $slot, string $disparador, iterable $operadores, string $titulo, string $mensaje, ?string $url, string $clave): int
    {
        $creados = 0;
        $canales = $this->canales($slot, $disparador);
        if ($canales === []) {
            return 0;
        }
        // Cuentas de todos los operadores de una vez (con dos o más, la carga diferida rompe el modo estricto).
        if ($operadores instanceof EloquentCollection) {
            $operadores->loadMissing('user');
        }

        foreach ($operadores as $operador) {
            foreach ($canales as $canal) {
                $dedupe = implode(':', ['radio', $slot->id, $disparador, $operador->id, $canal, $clave]);
                if (RadioNotification::query()->where('dedupe_key', $dedupe)->exists()) {
                    continue;
                }

                if ($canal === 'app') {
                    if ($operador->user_id === null) {
                        continue; // sin cuenta de app: sólo le llega por WhatsApp
                    }
                    $enviado = $this->notifier->send($operador->user, 'radio', $titulo, $mensaje, $url, $dedupe, $slot->restaurant_id);
                    RadioNotification::query()->create($this->fila($slot, $operador, $disparador, $canal, $titulo, $mensaje, $url, null, $dedupe)
                        + ['user_id' => $operador->user_id, 'status' => $enviado ? RadioNotification::ENVIADA : RadioNotification::FALLIDA,
                            'sent_at' => $enviado ? now() : null]);
                    $creados++;

                    continue;
                }

                // WhatsApp: queda pendiente con el enlace; lo envía el operador general al abrirlo.
                $texto = "Conur TV · {$titulo}\n\n{$mensaje}".($url ? "\n{$url}" : '');
                $enlace = $this->enlaceWhatsapp($operador->phone, $texto);
                if ($enlace === null) {
                    continue; // sin teléfono válido
                }
                RadioNotification::query()->create($this->fila($slot, $operador, $disparador, $canal, $titulo, $mensaje, $url, $enlace, $dedupe)
                    + ['status' => RadioNotification::PENDIENTE]);
                $creados++;
            }
        }

        return $creados;
    }

    /** @return array<string, mixed> */
    private function fila(RadioSlot $slot, RadioOperator $operador, string $disparador, string $canal, string $titulo, string $mensaje, ?string $url, ?string $enlace, string $dedupe): array
    {
        return [
            'restaurant_id' => $slot->restaurant_id, 'radio_slot_id' => $slot->id, 'radio_operator_id' => $operador->id,
            'trigger' => $disparador, 'channel' => $canal, 'title' => $titulo, 'message' => $mensaje, 'url' => $url,
            'whatsapp_url' => $enlace, 'dedupe_key' => $dedupe,
        ];
    }

    /** @return list<string> */
    private function limpiarCanales(array $canales): array
    {
        return array_values(array_intersect(self::CANALES, array_map('strval', $canales)));
    }

    private function detalle(RadioSlot $slot): string
    {
        $otros = $slot->operators->pluck('name')->implode(', ');

        return 'Emisión del '.$this->cuando($slot).'.'.($otros !== '' ? " Operadores: {$otros}." : '');
    }

    private function cuando(RadioSlot $slot): string
    {
        return $slot->starts_at->locale('es')->isoFormat('dddd D/MM').' a las '.$slot->starts_at->format('H:i');
    }

    private function url(RadioSlot $slot): string
    {
        return route('radio.index', ['desde' => $slot->starts_at->toDateString()]);
    }
}
