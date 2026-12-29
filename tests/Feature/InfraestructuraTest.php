<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('el chequeo de salud falla si no hay base de datos', function () {
    $this->getJson('/api/health')->assertOk()->assertJsonPath('data.status', 'ok');

    DB::shouldReceive('select')->once()->andThrow(new RuntimeException('sin base'));
    $this->getJson('/api/health')->assertStatus(503);
});

it('el service worker no guarda pantallas, sólo archivos compilados y la página sin conexión', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->not->toContain('/dashboard')->not->toContain('/orders')->toContain("startsWith('/build/')")
        ->and(file_exists(public_path('offline.html')))->toBeTrue();
});

it('las claves de reintento viejas se borran y las recientes quedan', function () {
    $fila = fn (string $key, $fecha) => ['restaurant_id' => 1, 'key' => $key, 'route' => 'POST x', 'status' => 'done', 'created_at' => $fecha, 'updated_at' => $fecha];
    DB::table('idempotency_keys')->insert([$fila('vieja', now()->subDays(8)), $fila('nueva', now()->subDay())]);

    collect(app(Schedule::class)->events())->firstWhere('description', 'purgar-claves-de-reintento')->run(app());

    expect(DB::table('idempotency_keys')->pluck('key')->all())->toBe(['nueva']);
});

it('lee el stock de todos los productos en una sola consulta', function () {
    $org = Restaurant::factory()->create();
    $cat = Category::factory()->create(['restaurant_id' => $org->id]);
    $productos = Product::factory()->count(3)->create(['restaurant_id' => $org->id, 'category_id' => $cat->id]);
    foreach ($productos as $i => $p) {
        Stock::query()->updateOrCreate(['restaurant_id' => $org->id, 'product_id' => $p->id], ['quantity' => $i + 1, 'minimum_stock' => 0]);
    }
    DB::enableQueryLog();
    $stock = Stock::cantidades($org->id);

    expect($stock[$productos[2]->id])->toBe(3)->and(DB::getQueryLog())->toHaveCount(1);
});
