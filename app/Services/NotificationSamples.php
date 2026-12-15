<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\SendExpoPushNotification;
use App\Models\DeviceToken;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Models\Workshop;
use App\Notifications\LowStockNotification;
use App\Notifications\OrderCreatedNotification;
use App\Notifications\OrderDispatchedNotification;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Probador de notificaciones: genera un aviso de ejemplo de cada tipo (todas las categorías
 * configurables de Notifier::CATEGORIES y los avisos operativos de pedidos y stock), por el
 * mismo camino que los reales, para comprobar campana, mail y push en la app.
 *
 * Los textos imitan a los reales y llevan el enlace a la misma pantalla, así al tocar el push
 * se prueba también a dónde abre la app. Una categoría nueva sin ejemplo propio sale con un
 * texto genérico: "todas" siempre son todas.
 */
final class NotificationSamples
{
    public const PREFIX = 'Prueba · ';

    /** Avisos que no dependen de las preferencias (pedidos de la barra y stock del salón). */
    public const OPERATIVE = [
        'op:order_created' => 'Pedido nuevo (campana de cocina y salón)',
        'op:order_dispatched' => 'Pedido listo para entregar (campana)',
        'op:order_ready_push' => 'Pedido listo (push al celular del mozo)',
        'op:low_stock' => 'Stock bajo de un producto de la barra (campana)',
    ];

    public function __construct(private readonly Notifier $notifier) {}

    /**
     * Todos los tipos que se pueden probar: clave => etiqueta, agrupados.
     *
     * @return array{configurables: array<string, string>, operativos: array<string, string>}
     */
    public function catalog(): array
    {
        return ['configurables' => Notifier::CATEGORIES, 'operativos' => self::OPERATIVE];
    }

    /** @return list<string> */
    public function allKeys(): array
    {
        return [...array_keys(Notifier::CATEGORIES), ...array_keys(self::OPERATIVE)];
    }

    /**
     * Envía un ejemplo de cada tipo pedido a $to.
     *
     * @param  list<string>  $keys
     * @return list<array{key: string, label: string, in_app: bool, email: bool, push: int, skipped: ?string}>
     */
    public function send(User $to, int $restaurantId, array $keys, bool $ignorePreferences = false, bool $email = false): array
    {
        $labels = Notifier::CATEGORIES + self::OPERATIVE;
        $out = [];
        foreach ($keys as $key) {
            if (! isset($labels[$key])) {
                continue;
            }
            $r = str_starts_with($key, 'op:')
                ? $this->operative($to, $restaurantId, $key)
                : $this->configurable($to, $restaurantId, $key, $ignorePreferences, $email);
            $out[] = ['key' => $key, 'label' => $labels[$key]] + $r;
        }

        return $out;
    }

    /** @return array{in_app: bool, email: bool, push: int, skipped: ?string} */
    private function configurable(User $to, int $org, string $category, bool $ignorePreferences, bool $email): array
    {
        [$title, $message, $url] = $this->sample($org, $category);

        return $this->notifier->sendSample($to, $category, self::PREFIX.$title, $message, $url, $ignorePreferences, $email, $org);
    }

    /** @return array{0: string, 1: string, 2: ?string} */
    private function sample(int $org, string $category): array
    {
        $workshop = Workshop::query()->where('restaurant_id', $org)->orderByDesc('id')->first();
        $taller = $workshop->name ?? 'Taller de ejemplo';
        $orgName = Restaurant::query()->whereKey($org)->value('name') ?? 'el espacio';
        $tallerUrl = $workshop ? $this->route('workshops.show', $workshop) : $this->route('workshops.index');

        return match ($category) {
            'inscripciones' => ['Nueva inscripción: Ana Pérez', "Taller {$taller} · por la web", $tallerUrl],
            'clases' => ["Mañana tenés clase: {$taller}", 'A las 18:00 en la sala grande.', $this->route('agenda.index')],
            'agenda' => ['Aviso de agenda: cambio de horario', 'El viernes la actividad empieza a las 20:00 — '.now()->next('Friday')->format('d/m/Y'), $this->route('agenda.index')],
            'mensajes' => ['Mensaje de la coordinación', 'Hola, ¿podés confirmar la reunión del jueves?', $this->route('messages.index')],
            'administrativo' => ['Aviso administrativo', 'Recordá cargar la asistencia y los cobros del mes antes del cierre.', $this->route('dashboard')],
            'stock' => ['Stock bajo: yerba', 'Quedan 2 paquetes (mínimo 5).', $this->route('stock.index')],
            'pedidos' => ['Tu pedido fue entregado', 'Pedido del ciclo «Feria de diciembre».', $this->route('market.cycles.index')],
            'consignaciones' => ['Recibimos tu mercadería en consignación', 'Consignación #1 del '.today()->format('d/m/Y').'.', $this->route('market.consignments.index')],
            'pagos' => ["Saldo pendiente: {$taller}", 'Te queda por abonar $ 12.000,00.', null],
            'documentos' => ['Nuevo documento: Reglamento interno', 'Documento de la organización', $this->route('documents.index')],
            'difusion' => ["Novedades de {$orgName}", 'Este sábado hay feria y música en vivo. ¡Te esperamos!', null],
            'radio' => ['Conur TV: tu emisión empieza en 30 minutos', 'Programa de ejemplo · Estudio principal.', $this->route('radio.index')],
            default => [Notifier::CATEGORIES[$category] ?? $category, 'Aviso de ejemplo de esta categoría.', $this->route('notifications.index')],
        };
    }

    /** @return array{in_app: bool, email: bool, push: int, skipped: ?string} */
    private function operative(User $to, int $org, string $key): array
    {
        $none = ['in_app' => false, 'email' => false, 'push' => 0];
        try {
            if ($key === 'op:low_stock') {
                $product = Product::query()->where('restaurant_id', $org)->orderBy('name')->first();
                if (! $product) {
                    return $none + ['skipped' => 'No hay productos cargados para usar de ejemplo.'];
                }
                $to->notify(new LowStockNotification($product, 2, 5, $org));

                return ['in_app' => true] + $none + ['skipped' => null];
            }

            $order = Order::query()->where('restaurant_id', $org)->latest('id')->first();
            if (! $order) {
                return $none + ['skipped' => 'Todavía no hay pedidos para usar de ejemplo.'];
            }
            if ($key === 'op:order_created') {
                $to->notify(new OrderCreatedNotification($order));

                return ['in_app' => true] + $none + ['skipped' => null];
            }
            if ($key === 'op:order_dispatched') {
                $to->notify(new OrderDispatchedNotification($order, 'LISTO'));

                return ['in_app' => true] + $none + ['skipped' => null];
            }

            // Pedido listo: el push que recibe el mozo (abre el pedido en la app).
            $tokens = DeviceToken::query()->where('user_id', $to->id)->pluck('token')->filter()->unique()->values()->all();
            if ($tokens === []) {
                return $none + ['skipped' => 'La persona no tiene la app instalada con sesión iniciada.'];
            }
            SendExpoPushNotification::dispatch($tokens, self::PREFIX.'Pedido listo',
                'Mesa '.($order->table->number ?? '?').' — '.$order->number, ['type' => 'order_ready', 'order_id' => $order->id]);

            return ['push' => count($tokens)] + $none + ['skipped' => null];
        } catch (Throwable $e) {
            return $none + ['skipped' => 'No se pudo enviar: '.$e->getMessage()];
        }
    }

    /** @param  mixed  $param */
    private function route(string $name, $param = null): ?string
    {
        return Route::has($name) ? route($name, $param ?? []) : null;
    }
}
