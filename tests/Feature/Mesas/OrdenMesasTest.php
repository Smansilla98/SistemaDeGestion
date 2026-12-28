<?php

use App\Models\Table;
use App\Models\TableSession;
use Carbon\CarbonInterface;

function mesa(string $numero, string $estado = Table::STATUS_LIBRE, int $capacidad = 2): Table
{
    return new Table(['number' => $numero, 'status' => $estado, 'capacity' => $capacidad]);
}

function ocupadaDesde(Table $mesa, CarbonInterface $desde): Table
{
    $sesion = new TableSession;
    $sesion->started_at = $desde;
    $mesa->setRelation('currentSession', $sesion);

    return $mesa;
}

it('ordena por nombre A-Z con números naturales dentro de cada nombre', function () {
    $mesas = collect([mesa('10'), mesa('2'), mesa('Barra 1'), mesa('1')]);

    $orden = Table::sortCollection($mesas, Table::SORT_NAME)->pluck('number')->all();

    expect($orden)->toBe(['Barra 1', '1', '2', '10']);
});

it('más tiempo ocupada: las ocupadas primero, la más antigua arriba, las libres al final', function () {
    $libre = mesa('1');
    $libre->setRelation('currentSession', null);

    $reciente = ocupadaDesde(mesa('3'), now()->subMinutes(30));
    $antigua = ocupadaDesde(mesa('2'), now()->subHours(2));

    $orden = Table::sortCollection(collect([$libre, $reciente, $antigua]), Table::SORT_OLDEST)->pluck('number')->all();

    expect($orden)->toBe(['2', '3', '1']);
});

it('capacidad: mayor primero y desempate por número', function () {
    $mesas = collect([mesa('1', capacidad: 2), mesa('2', capacidad: 8), mesa('3', capacidad: 8)]);

    $orden = Table::sortCollection($mesas, Table::SORT_CAPACITY)->pluck('number')->all();

    expect($orden)->toBe(['2', '3', '1']);
});

it('un criterio desconocido vuelve al número de mesa', function () {
    expect(Table::normalizeSort('inventado'))->toBe(Table::SORT_NUMBER)
        ->and(Table::normalizeSort(Table::SORT_OLDEST))->toBe(Table::SORT_OLDEST)
        ->and(array_keys(Table::sortOptions()))->toContain('name', 'oldest', 'status', 'capacity', 'number');
});
