<?php

use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\Table;
use App\Models\User;
use App\Services\PrintBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->otro = Restaurant::factory()->create(['is_active' => true]);

    $this->mozo = User::factory()->create([
        'restaurant_id' => $this->restaurant->id, 'role' => 'MOZO', 'username' => 'mozo_print', 'password' => Hash::make('password123'),
    ]);
    $this->cajaWeb = User::factory()->create([
        'restaurant_id' => $this->restaurant->id, 'role' => 'CAJERO',
    ]);
    $this->ajeno = User::factory()->create(['restaurant_id' => $this->otro->id, 'role' => 'CAJERO']);

    $this->mesa = Table::factory()->create(['restaurant_id' => $this->restaurant->id]);
    $this->pedido = Order::factory()->create(['restaurant_id' => $this->restaurant->id, 'table_id' => $this->mesa->id]);
    $this->token = $this->postJson('/api/auth/login', ['username' => 'mozo_print', 'password' => 'password123'])->json('data.access_token');
});

function webComo(object $test, User $usuario)
{
    return $test->actingAs($usuario)->withSession(['entry_mode' => 'demo', ResolveActiveRestaurant::SESSION_KEY => $usuario->restaurant_id]);
}

it('la app pide comanda y cuenta: quedan pendientes del restaurante', function () {
    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->postJson("/api/orders/{$this->pedido->id}/print/kitchen")->assertStatus(202);
    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->postJson("/api/tables/{$this->mesa->id}/print/cuenta")->assertStatus(202);

    expect(DB::table('print_jobs')->where('status', 'PENDING')->where('restaurant_id', $this->restaurant->id)->count())->toBe(2);
});

it('no se puede pedir impresión de un pedido o mesa de otro restaurante', function () {
    $ajenoPedido = Order::factory()->create(['restaurant_id' => $this->otro->id, 'table_id' => Table::factory()->create(['restaurant_id' => $this->otro->id])->id]);

    $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
        ->postJson("/api/orders/{$ajenoPedido->id}/print/kitchen")->assertStatus(404);

    expect(DB::table('print_jobs')->count())->toBe(0);
});

it('la web del equipo toma el trabajo una sola vez y lo marca impreso', function () {
    $jobId = app(PrintBridge::class)->solicitar($this->restaurant->id, PrintBridge::COCINA, $this->pedido->id, null, null, $this->mozo->id);

    $pendientes = webComo($this, $this->cajaWeb)->getJson('/print-jobs/pending')->assertOk()->json('jobs');
    expect($pendientes)->toHaveCount(1)
        ->and($pendientes[0]['url'])->toContain('/print/kitchen/auto');

    $primero = webComo($this, $this->cajaWeb)->postJson("/print-jobs/{$jobId}/claim")->assertOk()->json();
    expect($primero['url'])->toContain('/print/kitchen/auto');

    webComo($this, $this->cajaWeb)->postJson("/print-jobs/{$jobId}/claim")->assertStatus(409);
    webComo($this, $this->cajaWeb)->postJson("/print-jobs/{$jobId}/printed")->assertOk();

    expect(DB::table('print_jobs')->where('id', $jobId)->value('status'))->toBe('PRINTED')
        ->and(webComo($this, $this->cajaWeb)->getJson('/print-jobs/pending')->json('jobs'))->toBe([]);
});

it('un usuario de otro restaurante no puede tomar ni ver trabajos ajenos', function () {
    $jobId = app(PrintBridge::class)->solicitar($this->restaurant->id, PrintBridge::CUENTA, null, null, $this->mesa->id, $this->mozo->id);

    expect(webComo($this, $this->ajeno)->getJson('/print-jobs/pending')->json('jobs'))->toBe([])
        ->and(webComo($this, $this->ajeno)->postJson("/print-jobs/{$jobId}/claim")->status())->toBe(409);
});

it('un equipo que tomó el trabajo y se cerró: el trabajo se libera tras el tiempo de reclamo', function () {
    $jobId = app(PrintBridge::class)->solicitar($this->restaurant->id, PrintBridge::CUENTA, null, null, $this->mesa->id, $this->mozo->id);
    DB::table('print_jobs')->where('id', $jobId)->update(['status' => 'CLAIMED', 'claimed_at' => now()->subMinutes(5)]);

    webComo($this, $this->cajaWeb)->postJson("/print-jobs/{$jobId}/claim")->assertOk();
});
