<?php

use App\Jobs\PrintKitchenTicket;
use App\Jobs\SendExpoPushNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['queue.default' => 'database']);
    $this->freezeSecond();
});

it('aparta los avisos viejos sin enviarlos ni perderlos y deja salir los recientes', function () {
    Http::fake(['exp.host/*' => Http::response(['data' => []])]);
    SendExpoPushNotification::dispatch(['ExponentPushToken[a]'], 'Viejo', 'x');
    PrintKitchenTicket::dispatch(1)->onQueue('printing');
    $this->travel(3)->hours();
    SendExpoPushNotification::dispatch(['ExponentPushToken[a]'], 'Reciente', 'x');

    $this->artisan('cola:apartar-viejos --simular')->expectsOutputToContain('2 (1 viejos)')->assertSuccessful();
    expect(DB::table('jobs')->count())->toBe(3);

    $this->artisan('cola:apartar-viejos')->expectsOutputToContain('Apartados sin enviar en «default»: 1')->assertSuccessful();
    expect(DB::table('jobs')->where('queue', 'printing')->count())->toBe(1)->and(DB::table('failed_jobs')->count())->toBe(1);

    $this->artisan('queue:work --queue=default --stop-when-empty')->assertSuccessful();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r[0]['title'] === 'Reciente');

    // Nada se pierde: lo apartado se puede reenviar.
    $this->artisan('queue:retry all')->assertSuccessful();
    $this->artisan('queue:work --queue=default --stop-when-empty')->assertSuccessful();
    Http::assertSent(fn ($r) => $r[0]['title'] === 'Viejo');
});

it('con la cola vacía no hace nada', function () {
    $this->artisan('cola:apartar-viejos')->expectsOutputToContain('Cola vacía')->assertSuccessful();
});

it('el arranque revisa la cola antes de encenderla y no imprime comandas', function () {
    $sh = file_get_contents(base_path('docker/entrypoint-railway.sh'));

    expect(strpos($sh, 'cola:apartar-viejos'))->toBeLessThan(strpos($sh, 'queue:work'))
        ->and($sh)->toContain('--queue=default ')->not->toContain('--queue=printing')->toContain('SCHEDULER_ENABLED:-1');
});
