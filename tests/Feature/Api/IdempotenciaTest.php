<?php

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create([
        'restaurant_id' => $this->restaurant->id,
        'role' => 'ADMIN',
        'username' => 'idem_admin',
        'password' => Hash::make('password123'),
    ]);

    $this->contador = 0;
    Route::middleware(['jwt.auth', 'idempotent'])->post('/api/_test/cobro', function () {
        $this->contador++;
    });
});

function tokenIdem(object $test): string
{
    return $test->postJson('/api/auth/login', ['username' => 'idem_admin', 'password' => 'password123'])->json('data.access_token');
}

it('con la misma Idempotency-Key ejecuta una sola vez y devuelve la respuesta guardada', function () {
    $headers = ['Authorization' => 'Bearer '.tokenIdem($this), 'Idempotency-Key' => 'pay-abc-123'];

    $primera = $this->withHeaders($headers)->postJson('/api/_test/cobro', ['monto' => 100]);
    $segunda = $this->withHeaders($headers)->postJson('/api/_test/cobro', ['monto' => 100]);

    expect($primera->status())->toBe(200)
        ->and($segunda->status())->toBe(200)
        ->and($segunda->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and(DB::table('idempotency_keys')->where('status', 'done')->count())->toBe(1);
});

it('una clave distinta ejecuta otra vez', function () {
    $token = tokenIdem($this);

    $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'pay-1'])->postJson('/api/_test/cobro');
    $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'pay-2'])->postJson('/api/_test/cobro');

    expect(DB::table('idempotency_keys')->where('status', 'done')->count())->toBe(2);
});

it('sin header se comporta como antes (no guarda nada)', function () {
    $token = tokenIdem($this);

    $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/api/_test/cobro')->assertOk();
    $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/api/_test/cobro')->assertOk();

    expect(DB::table('idempotency_keys')->count())->toBe(0);
});

it('una respuesta de error no queda guardada: se puede reintentar la misma clave', function () {
    Route::middleware(['jwt.auth', 'idempotent'])->post('/api/_test/falla', fn () => response()->json(['success' => false, 'message' => 'x'], 422));
    $headers = ['Authorization' => 'Bearer '.tokenIdem($this), 'Idempotency-Key' => 'pay-err'];

    $this->withHeaders($headers)->postJson('/api/_test/falla')->assertStatus(422);

    expect(DB::table('idempotency_keys')->count())->toBe(0);
});
