<?php

namespace App\Support;

use Illuminate\Support\Collection;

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
                'estadoClase' => $o->status === 'CERRADO'
                    ? 'bg-gray'
                    : ($o->status === 'LISTO' ? 'bg-blue' : 'bg-amber'),
                'total' => number_format($o->total, 2),
                'fecha' => $o->created_at->format('d/m/Y H:i'),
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
                'total' => number_format($w->total_sales, 2),
            ])->all(),

            'metodos' => collect($incomeByMethod)->values()->map(fn ($m) => [
                'metodo' => $m->payment_method,
                'icono' => self::ICONOS_PAGO[$m->payment_method] ?? 'bi-wallet2',
                'total' => number_format($m->total, 2),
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
