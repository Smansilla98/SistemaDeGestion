<?php

use App\Models\Sector;
use App\Models\Table;

function mesaEnPlano(string $numero, ?int $x, ?int $y, int $sector = 1): Table
{
    $mesa = new Table(['number' => $numero, 'status' => Table::STATUS_LIBRE, 'capacity' => 4]);
    $mesa->sector_id = $sector;
    $mesa->position_x = $x;
    $mesa->position_y = $y;

    return $mesa;
}

function sectorConPlano(int $id, ?array $escenario, array $barras = []): array
{
    $sector = new Sector;
    $sector->id = $id;
    $sector->type = Sector::TYPE_SECTOR;
    $sector->parent_id = null;
    $sector->is_active = true;
    $sector->layout_config = $escenario ? ['fixtures' => ['stage' => ['x' => $escenario[0], 'y' => $escenario[1]]]] : [];

    $todos = [$sector];
    foreach ($barras as $i => [$bx, $by]) {
        $barra = new Sector;
        $barra->id = 100 + $i;
        $barra->type = Sector::TYPE_SUBSECTOR;
        $barra->parent_id = $id;
        $barra->is_active = true;
        $barra->layout_config = ['x' => $bx, 'y' => $by];
        $todos[] = $barra;
    }

    return $todos;
}

it('más cerca del escenario: primero la mesa pegada al escenario', function () {
    $referencias = Table::referenciasPorSector(sectorConPlano(1, [300, 100]));
    $mesas = collect([mesaEnPlano('1', 100, 100), mesaEnPlano('2', 500, 500), mesaEnPlano('3', 300, 140)]);

    $orden = Table::sortCollection($mesas, Table::SORT_STAGE, $referencias)->pluck('number')->all();

    expect($orden)->toBe(['3', '1', '2']);
});

it('más cerca de la barra: la mesa junto a la barra va primero, sin importar el escenario', function () {
    $referencias = Table::referenciasPorSector(sectorConPlano(1, [300, 100], [[900, 120]]));
    $mesas = collect([mesaEnPlano('1', 100, 100), mesaEnPlano('2', 850, 150), mesaEnPlano('3', 500, 500)]);

    $orden = Table::sortCollection($mesas, Table::SORT_BAR, $referencias)->pluck('number')->all();

    expect($orden)->toBe(['2', '3', '1']);
});

it('recorrido del plano: de arriba hacia abajo y de izquierda a derecha en cada franja', function () {
    $mesas = collect([mesaEnPlano('1', 300, 120), mesaEnPlano('2', 100, 130), mesaEnPlano('3', 50, 420)]);

    $orden = Table::sortCollection($mesas, Table::SORT_ROW)->pluck('number')->all();

    expect($orden)->toBe(['2', '1', '3']);
});

it('las mesas sin posición van al final, por número, en cualquier criterio de plano', function () {
    $referencias = Table::referenciasPorSector(sectorConPlano(1, [300, 100]));
    $mesas = collect([mesaEnPlano('2', null, null), mesaEnPlano('1', 500, 500), mesaEnPlano('3', null, null)]);

    expect(Table::sortCollection($mesas, Table::SORT_STAGE, $referencias)->pluck('number')->all())->toBe(['1', '2', '3'])
        ->and(Table::sortCollection($mesas, Table::SORT_ROW)->pluck('number')->all())->toBe(['1', '2', '3']);
});

it('sin escenario cargado, el criterio de escenario cae al número de mesa', function () {
    $referencias = Table::referenciasPorSector(sectorConPlano(1, null));
    $mesas = collect([mesaEnPlano('2', 10, 10), mesaEnPlano('1', 900, 900)]);

    expect(Table::sortCollection($mesas, Table::SORT_STAGE, $referencias)->pluck('number')->all())->toBe(['1', '2']);
});

it('las mesas toman el escenario y las barras de su propio sector', function () {
    $todos = array_merge(
        sectorConPlano(1, [300, 100]),
        sectorConPlano(2, [1000, 1000], [[2000, 2000]]),
    );
    $referencias = Table::referenciasPorSector($todos);

    expect($referencias[1]['escenario'])->toBe([300, 100])
        ->and($referencias[1]['barras'])->toBe([])
        ->and($referencias[2]['escenario'])->toBe([1000, 1000])
        ->and($referencias[2]['barras'])->toBe([[2000, 2000]]);
});

it('los criterios de plano aparecen en las opciones del orden', function () {
    expect(array_keys(Table::sortOptions()))->toContain('stage', 'bar', 'row')
        ->and(Table::normalizeSort('bar'))->toBe(Table::SORT_BAR);
});
