<?php

namespace App\Support;

/**
 * Datos de los paneles del dashboard (pedidos, top productos, mozos, métodos de pago, mesas y stock)
 * ya formateados para la isla React `dashboard-paneles`. Los formatos de dinero, fecha y las clases
 * de estado viven acá, igual que en la vista Blade de respaldo: React solo dibuja.
 */
final class DashboardPanels
{
    /** Icono Bootstrap por método de pago; el resto usa el genérico. */
    private const ICONOS_PAGO = [
        'EFECTIVO' => 'bi-cash',
        'DEBITO' => 'bi-credit-card',
        'CREDITO' => 'bi-credit-card-2-front',
        'TRANSFERENCIA' => 'bi-bank',
        'QR' => 'bi-qr-code',
        'MERCADOPAGO' => 'bi-wallet2',
    ];

    /** Estado en palabras simples, igual que en el listado de pedidos. */
    public static function estadoTexto(string $estado): string
    {
        return match ($estado) {
            'ABIERTO', 'ENVIADO', 'EN_PREPARACION' => 'En curso',
            'LISTO' => 'Listo para entregar',
            'ENTREGADO' => 'Entregado',
            'CERRADO' => 'Cerrado',
            'CANCELADO' => 'Cancelado',
            default => ucfirst(strtolower(str_replace('_', ' ', $estado))),
        };
    }

    public static function props(
        iterable $recentOrders,
        iterable $topProducts,
        iterable $salesByWaiter,
        iterable $incomeByMethod,
        iterable $activeTables,
        iterable $outOfStock,
        iterable $lowStock,
        int $restaurantId,
    ): array {
        return [
            'urls' => [
                'pedidos' => route('orders.index'),
                'mesas' => route('tables.index'),
            ],
            'pedidos' => collect($recentOrders)->map(fn ($o) => [
                'numero' => $o->number,
                'url' => $o->table_id === null
                    ? route('orders.quick.show', $o)
                    : route('orders.show', $o),
                'mesa' => $o->table ? 'Mesa '.$o->table->number : null,
                'cliente' => $o->table ? null : ($o->customer_name ?: null),
                'mozo' => $o->user->name,
                'estado' => $o->status,
                'estadoTexto' => self::estadoTexto((string) $o->status),
                'estadoClase' => match ($o->status) {
                    'CERRADO' => 'bg-gray',
                    'LISTO' => 'bg-blue',
                    'ENTREGADO' => 'bg-green',
                    default => 'bg-amber',
                },
                'total' => number_format((float) $o->total, 0, ',', '.'),
                'fecha' => $o->created_at->format('d/m/Y H:i'),
                'hora' => $o->created_at->format('H:i'),
            ])->values()->all(),

            'topProductos' => collect($topProducts)->values()->map(fn ($p, $i) => [
                'nombre' => $p->name,
                'cantidad' => $p->total_quantity,
                'puesto' => $i + 1,
                'clase' => $i === 1 ? 'r2' : ($i === 2 ? 'r3' : ''),
            ])->all(),

            'mozos' => collect($salesByWaiter)->values()->map(fn ($w) => [
                'nombre' => $w->name,
                'pagos' => $w->payment_count,
                'total' => number_format((float) $w->total_sales, 0, ',', '.'),
            ])->all(),

            'metodos' => collect($incomeByMethod)->values()->map(fn ($m) => [
                'metodo' => $m->payment_method,
                'icono' => self::ICONOS_PAGO[$m->payment_method] ?? 'bi-wallet2',
                'total' => number_format((float) $m->total, 0, ',', '.'),
            ])->all(),

            'mesasActivas' => collect($activeTables)->values()->map(fn ($t) => [
                'numero' => $t->number,
                'mozo' => $t->currentSession?->waiter?->name,
                'sector' => $t->sector?->name,
                'inicio' => $t->currentSession?->started_at?->format('H:i'),
            ])->all(),

            'sinStock' => collect($outOfStock)->values()->map(fn ($p) => [
                'nombre' => $p->name,
                'categoria' => $p->category->name ?? 'Sin categoría',
            ])->all(),

            'stockBajo' => collect($lowStock)->values()->map(fn ($p) => [
                'nombre' => $p->name,
                'stock' => $p->getCurrentStock($restaurantId),
                'minimo' => $p->stock_minimum,
            ])->all(),
        ];
    }
}
