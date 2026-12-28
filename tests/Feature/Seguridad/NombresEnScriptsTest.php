<?php

use App\Models\Category;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Los nombres cargados por usuarios terminan dentro de onclick="...". Si van entre comillas
 * simples con {{ }}, el navegador decodifica &#039; antes de ejecutar el JS y un nombre como
 * x');alert(1);(' ejecuta código. Tienen que pasar por Js::from.
 */
it('un nombre de categoría con comillas no rompe el onclick', function () {
    config(['app.demo_entry' => false]);
    $r = Restaurant::factory()->create(['is_active' => true]);
    $admin = User::factory()->create(['restaurant_id' => $r->id, 'role' => 'ADMIN']);
    Category::create(['restaurant_id' => $r->id, 'name' => "x');alert(1);('", 'is_active' => true]);

    $html = $this->actingAs($admin)->get(route('categories.index'))->assertOk()->getContent();

    preg_match('/onclick="confirmDeleteCategory\(([^"]*)\)"/', $html, $m);

    expect($m[1] ?? null)->not->toBeNull()
        ->and($m[1])->not->toContain('&#039;')
        ->and($m[1])->toContain('x\u0027);alert(1);(\u0027');
});
