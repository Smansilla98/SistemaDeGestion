<?php

use App\Models\FixedExpense;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN', 'username' => 'admin_gastos', 'password' => Hash::make('password123')]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'admin_gastos', 'password' => 'password123'])->json('data.access_token');
});

function gasto(object $t, string $method, string $uri, array $body = [])
{
    return $t->withHeaders(['Authorization' => 'Bearer '.$t->token])->json($method, "/api/{$uri}", $body);
}

it('crea un gasto fijo con una categoría válida', function () {
    gasto($this, 'POST', 'fixed-expenses', [
        'name' => 'Alquiler', 'type' => 'GASTO', 'category' => 'ALQUILER', 'amount' => 250000.5,
        'frequency' => 'MENSUAL', 'due_day' => 10, 'start_date' => '2026-01-01',
    ])->assertCreated()->assertJsonPath('data.category', 'ALQUILER');
});

it('rechaza con 422 (no 500) una categoría fuera de la lista', function () {
    gasto($this, 'POST', 'fixed-expenses', [
        'name' => 'X', 'type' => 'GASTO', 'category' => 'GENERAL', 'amount' => 1,
        'frequency' => 'MENSUAL', 'start_date' => '2026-01-01',
    ])->assertStatus(422)->assertJsonValidationErrors('category');

    $row = FixedExpense::create(['restaurant_id' => $this->restaurant->id, 'name' => 'Luz', 'type' => 'GASTO', 'category' => 'SERVICIOS', 'amount' => 10, 'frequency' => 'MENSUAL', 'start_date' => '2026-01-01', 'is_active' => true]);
    gasto($this, 'PUT', "fixed-expenses/{$row->id}", ['category' => 'CUALQUIERA'])->assertStatus(422);
    gasto($this, 'PUT', "fixed-expenses/{$row->id}", ['category' => 'OTROS'])->assertOk()->assertJsonPath('data.category', 'OTROS');
});
