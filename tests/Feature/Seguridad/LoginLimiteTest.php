<?php

declare(strict_types=1);

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('el login web corta los intentos repetidos contra una misma cuenta', function () {
    config(['app.demo_entry' => false]);
    $org = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create(['restaurant_id' => $org->id, 'role' => 'ADMIN', 'username' => 'victima', 'is_active' => true, 'password' => Hash::make('clave-real-123')]);

    for ($i = 1; $i <= 5; $i++) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.$i])
            ->post('/login', ['username' => 'victima', 'password' => 'incorrecta'])
            ->assertStatus(302);
    }

    // Sexto intento contra la misma cuenta desde otra IP: bloqueado.
    $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.99'])
        ->post('/login', ['username' => 'victima', 'password' => 'clave-real-123'])
        ->assertStatus(429);
});
