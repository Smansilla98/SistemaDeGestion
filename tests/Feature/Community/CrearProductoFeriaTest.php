<?php

use App\Models\MarketProduct;
use App\Models\User;

require_once __DIR__.'/helpers.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg(true, 'NODO_AGROECOLOGICO');
    $this->admin = orgUser($this->org);
});

it('el admin crea un producto de feria desde el formulario de Productos', function () {
    $respuesta = $this->actingAs($this->admin)->post(route('market.products.store'), [
        'name' => 'Miel',
        'category' => 'Almacén',
        'unit' => 'frasco',
        'price' => '5000',
        'entrepreneur_price' => '',
        'min_stock' => '2',
        'entrepreneur_id' => '',
    ]);

    $respuesta->assertSessionHasNoErrors();
    expect(MarketProduct::query()->where('name', 'Miel')->exists())->toBeTrue();
});
