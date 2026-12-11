<?php

use App\Models\Product;
use App\Models\Restaurant;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN', 'username' => 'admin_conteo', 'password' => Hash::make('password123')]);
    User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'MOZO', 'username' => 'mozo_conteo', 'password' => Hash::make('password123')]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'admin_conteo', 'password' => 'password123'])->json('data.access_token');
    $this->mozo = $this->postJson('/api/auth/login', ['username' => 'mozo_conteo', 'password' => 'password123'])->json('data.access_token');
    $this->fernet = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Fernet', 'type' => 'PRODUCT', 'has_stock' => true, 'is_active' => true]);
    Stock::create(['restaurant_id' => $this->restaurant->id, 'product_id' => $this->fernet->id, 'quantity' => 10]);
});

it('lista el stock controlado y aplica el conteo sólo con diferencias', function () {
    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])->getJson('/api/stock/conteo')
        ->assertOk()->assertJsonPath('data.rows.0.actual', 10);

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->postJson('/api/stock/conteo', ['contados' => [(string) $this->fernet->id => 7], 'nota' => 'Cierre'])
        ->assertOk()->assertJsonPath('data.ajustados', 1);

    expect(Stock::where('product_id', $this->fernet->id)->value('quantity'))->toBe(7);
});

it('un mozo no puede hacer el conteo', function () {
    $this->withHeaders(['Authorization' => 'Bearer '.$this->mozo])->getJson('/api/stock/conteo')->assertForbidden();
});
