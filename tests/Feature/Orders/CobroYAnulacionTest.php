<?php

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\Restaurant;
use App\Models\Sector;
use App\Models\Stock;
use App\Models\Table;
use App\Models\User;
use App\Services\OrderService;
use App\Support\AgruparItems;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Plata y stock de un pedido: no se cobra dos veces, no se cobra lo ya pagado y anular repone.
 */
beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->cajero = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'CAJERO']);
    $this->mozo = User::factory()->create(['restaurant_id' => $this->r->id, 'role' => 'MOZO']);
    $this->caja = CashRegisterSession::create([
        'restaurant_id' => $this->r->id, 'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $this->r->id])->id,
        'user_id' => $this->cajero->id, 'initial_amount' => 0, 'status' => 'ABIERTA', 'opened_at' => now(),
    ]);
    $this->producto = Product::factory()->create(['restaurant_id' => $this->r->id, 'price' => 500, 'has_stock' => false, 'is_active' => true]);
    $this->pedido = fn (array $extra = [], int $cantidad = 2, ?Product $p = null) => app(OrderService::class)->createOrder($extra + [
        'restaurant_id' => $this->r->id, 'user_id' => $this->mozo->id, 'customer_name' => 'Ana',
        'items' => [['product_id' => ($p ?? $this->producto)->id, 'quantity' => $cantidad]],
    ]);
    $this->pagoPrevio = fn (Order $o, int $monto) => Payment::create([
        'restaurant_id' => $this->r->id, 'order_id' => $o->id, 'cash_register_session_id' => $this->caja->id,
        'user_id' => $this->cajero->id, 'payment_method' => 'EFECTIVO', 'amount' => $monto,
    ]);
    $this->token = function (User $u) {
        $u->forceFill(['password' => bcrypt('clave12345')])->save();
        $t = $this->postJson('/api/auth/login', ['username' => $u->username, 'password' => 'clave12345'])->json('data.access_token');
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$t];
    };
});

it('un pedido rápido con pago parcial cobra sólo el saldo y no se cobra dos veces', function () {
    $o = ($this->pedido)();
    ($this->pagoPrevio)($o, 400);
    $url = route('orders.quick.process-payment', $o);
    $this->actingAs($this->cajero);

    $this->get(route('orders.quick.close', $o))->assertOk()->assertSee('Ya pagado');
    $this->postJson($url, ['payments' => [['payment_method' => 'DEBITO', 'amount' => 1000]]])->assertStatus(422);
    $this->postJson($url, ['payments' => [['payment_method' => 'DEBITO', 'amount' => 600]]])->assertOk()->assertJson(['total' => 600]);
    $this->postJson($url, ['payments' => [['payment_method' => 'DEBITO', 'amount' => 600]]])->assertForbidden();

    expect((float) Payment::sum('amount'))->toBe(1000.0)->and($o->fresh()->status)->toBe('CERRADO');
});

it('repetir el mismo cobro con la misma clave devuelve la respuesta anterior', function () {
    $o = ($this->pedido)();
    $cobrar = fn () => $this->actingAs($this->cajero)->postJson(route('orders.quick.process-payment', $o),
        ['payments' => [['payment_method' => 'EFECTIVO', 'amount' => 1200]]], ['Idempotency-Key' => 'cobro-1']);

    $cobrar()->assertOk()->assertJson(['change' => 200]);
    $cobrar()->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect((float) Payment::sum('amount'))->toBe(1000.0);
});

it('la mesa descuenta los pagos parciales y muestra la cantidad completa', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->r->id, 'status' => 'LIBRE',
        'sector_id' => Sector::factory()->create(['restaurant_id' => $this->r->id])->id]);
    $o = ($this->pedido)(['table_id' => $mesa->id]);
    app(OrderService::class)->addItem($o, ['product_id' => $this->producto->id, 'quantity' => 1]);
    ($this->pagoPrevio)($o, 400);
    $this->actingAs($this->cajero);

    $vista = $this->get(route('tables.close', $mesa))->assertOk()->assertSee('Ya pagado');
    expect($vista->viewData('allItems'))->toHaveCount(1)->and($vista->viewData('allItems')[0]['quantity'])->toBe(3);

    $this->postJson(route('tables.process-payment', $mesa), ['payments' => [['payment_method' => 'DEBITO', 'amount' => 1100]]])->assertOk();
    expect((float) Payment::sum('amount'))->toBe(1500.0)->and($mesa->fresh()->status)->toBe('LIBRE');
});

it('una mesa con cuenta abierta no se libera', function () {
    $mesa = Table::factory()->create(['restaurant_id' => $this->r->id, 'status' => 'LIBRE',
        'sector_id' => Sector::factory()->create(['restaurant_id' => $this->r->id])->id]);
    ($this->pedido)(['table_id' => $mesa->id]);

    $this->actingAs($this->mozo)->put(route('tables.update-status', $mesa), ['status' => 'LIBRE'])->assertSessionHas('error');
    expect($mesa->fresh()->status)->toBe('OCUPADA');
});

it('anular repone el stock una sola vez, por la web y por la app', function () {
    $lata = Product::factory()->create(['restaurant_id' => $this->r->id, 'price' => 100, 'has_stock' => true, 'is_active' => true]);
    Stock::create(['restaurant_id' => $this->r->id, 'product_id' => $lata->id, 'quantity' => 10]);
    $queda = fn () => (float) Stock::where('product_id', $lata->id)->value('quantity');

    $this->actingAs($this->mozo);
    $web = ($this->pedido)([], 3, $lata);
    expect($queda())->toBe(7.0);
    $this->actingAs($this->mozo)->put(route('orders.update-status', $web), ['status' => 'CANCELADO'])->assertSessionHas('success');
    expect($queda())->toBe(10.0)->and($web->fresh()->status)->toBe('CANCELADO');
    app(OrderService::class)->deleteOrder($web->fresh());
    expect($queda())->toBe(10.0);

    $app = ($this->pedido)([], 4, $lata);
    $this->postJson("/api/orders/{$app->id}/cancel", [], ($this->token)($this->mozo))->assertOk();
    expect($queda())->toBe(10.0);

    $this->actingAs($this->mozo);
    $borrado = ($this->pedido)([], 2, $lata);
    $this->deleteJson("/api/orders/{$borrado->id}", [], ($this->token)($this->mozo))->assertOk();
    expect($queda())->toBe(10.0);
});

it('un pedido con pagos no se anula', function () {
    $o = ($this->pedido)();
    ($this->pagoPrevio)($o, 100);
    $this->actingAs($this->mozo)->put(route('orders.update-status', $o), ['status' => 'CANCELADO'])->assertSessionHas('error');
    expect($o->fresh()->status)->toBe('ABIERTO');
});

it('la app no puede cambiar el total ni el estado editando el pedido', function () {
    $o = ($this->pedido)();
    $this->patchJson("/api/orders/{$o->id}", ['total' => 0, 'status' => 'CERRADO', 'observations' => 'sin sal'], ($this->token)($this->mozo))->assertOk();
    expect((float) $o->fresh()->total)->toBe(1000.0)->and($o->fresh()->status)->toBe('ABIERTO')->and($o->fresh()->observations)->toBe('sin sal');
});

it('cajero y gerente toman pedidos; cocina no; supervisor los ve', function () {
    $con = fn (string $rol) => User::factory()->create(['restaurant_id' => $this->r->id, 'role' => $rol]);
    foreach (['CAJERO' => 201, 'GERENTE' => 201, 'COCINA' => 403] as $rol => $esperado) {
        $this->postJson('/api/orders', ['customer_name' => 'Eva', 'items' => [['product_id' => $this->producto->id, 'quantity' => 1]]], ($this->token)($con($rol)))
            ->assertStatus($esperado);
    }
    $this->getJson('/api/orders', ($this->token)($con('SUPERVISOR')))->assertOk();
});

it('sumar una ronda no devuelve a cocina lo que ya estaba listo', function () {
    $o = ($this->pedido)();
    $listo = $o->items()->first();
    $servicio = app(OrderService::class);
    $this->actingAs($this->mozo);
    $servicio->sendToKitchen($o->fresh());
    $listo->update(['status' => 'LISTO']);
    $servicio->addItem($o->fresh(), ['product_id' => $this->producto->id, 'quantity' => 1]);
    $servicio->sendToKitchen($o->fresh());

    expect($listo->fresh()->status)->toBe('LISTO')->and(OrderItem::where('status', 'EN_PREPARACION')->count())->toBe(1);
});

it('dos sabores del mismo producto son dos renglones en cocina', function () {
    foreach (['Jamón', 'Rúcula'] as $sabor) {
        $sabores[] = ProductModifier::create(['product_id' => $this->producto->id, 'name' => $sabor, 'kind' => ProductModifier::KIND_VARIANT, 'price' => 500, 'price_modifier' => 0, 'is_active' => true]);
    }
    $o = app(OrderService::class)->createOrder(['restaurant_id' => $this->r->id, 'user_id' => $this->mozo->id, 'items' => [
        ['product_id' => $this->producto->id, 'variant_id' => $sabores[0]->id, 'quantity' => 1],
        ['product_id' => $this->producto->id, 'variant_id' => $sabores[1]->id, 'quantity' => 2],
        ['product_id' => $this->producto->id, 'variant_id' => $sabores[0]->id, 'quantity' => 1, 'observations' => 'bien cocida'],
    ]]);
    $lineas = AgruparItems::agrupar($o->items()->with(['product', 'modifiers'])->get());

    expect($lineas)->toHaveCount(2)
        ->and($lineas->pluck('quantity')->all())->toBe([2, 2])
        ->and($lineas[0]['product_name'])->toContain('Jamón')->and($lineas[0]['observations'])->toBe('bien cocida');
    $this->actingAs($this->mozo)->get(route('orders.print.kitchen.auto', $o))->assertOk()->assertSee('Jamón')->assertSee('Rúcula');
});

it('quien se registra solo no ve pedidos ni mesas', function (string $rol) {
    $o = ($this->pedido)();
    $this->actingAs(User::factory()->create(['restaurant_id' => $this->r->id, 'role' => $rol]));
    foreach ([route('orders.index'), route('orders.print.ticket', $o), route('orders.print.comanda', $o), route('tables.index')] as $url) {
        $this->get($url)->assertForbidden();
    }
})->with(['ALUMNO', 'ARTISTA', 'EMPRENDEDOR']);

it('no se abre la caja de otra sucursal ni dos veces la misma', function () {
    $ajena = CashRegister::factory()->create(['restaurant_id' => Restaurant::factory()->create()->id]);
    $this->actingAs($this->cajero);
    foreach ([$ajena->id, $this->caja->cash_register_id] as $id) {
        $this->post(route('cash-register.open-session'), ['cash_register_id' => $id, 'initial_amount' => 0])->assertSessionHas('error');
    }
    expect(CashRegisterSession::withoutGlobalScopes()->count())->toBe(1);
});

it('una clave de cobro que quedó trabada se libera a los dos minutos', function () {
    $o = ($this->pedido)();
    DB::table('idempotency_keys')->insert(['restaurant_id' => $this->r->id, 'user_id' => $this->cajero->id, 'key' => 'trabada',
        'route' => 'POST orders/quick/{order}/process-payment', 'status' => 'processing', 'created_at' => now()->subMinute(), 'updated_at' => now()]);
    $cobrar = fn () => $this->actingAs($this->cajero)->postJson(route('orders.quick.process-payment', $o),
        ['payments' => [['payment_method' => 'DEBITO', 'amount' => 1000]]], ['Idempotency-Key' => 'trabada']);
    $cobrar()->assertStatus(409);
    $this->travel(2)->minutes();
    $cobrar()->assertOk();
});
