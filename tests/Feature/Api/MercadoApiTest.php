<?php

use App\Models\Consignment;
use App\Models\ConsignmentSettlement;
use App\Models\Contact;
use App\Models\CycleOrder;
use App\Models\Entrepreneur;
use App\Models\EntrepreneurGroup;
use App\Models\MarketProduct;
use App\Models\MarketStockMovement;
use App\Models\OrderCycle;
use App\Services\Market\ConsignmentService;
use App\Services\Market\MarketStockService;
use App\Services\ModuleLicenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg(true, 'NODO_AGROECOLOGICO');
    $this->admin = orgUser($this->org, 'ADMIN', ['username' => 'admin_mk']);
    orgUser($this->org, 'INVENTARIO', ['username' => 'inv_mk']);
    orgUser($this->org, 'COORDINADOR', ['username' => 'coord_mk']);
    orgUser($this->org, 'PROFESOR', ['username' => 'profe_mk']);
    $this->emprUser = orgUser($this->org, 'EMPRENDEDOR', ['username' => 'empr_mk']);

    $this->huerta = Entrepreneur::query()->create(['restaurant_id' => $this->org->id, 'business_name' => 'La Huerta', 'user_id' => $this->emprUser->id]);
    $this->panaderia = Entrepreneur::query()->create(['restaurant_id' => $this->org->id, 'business_name' => 'Panadería']);
    $this->miel = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'entrepreneur_id' => $this->huerta->id, 'name' => 'Miel',
        'unit' => 'frasco', 'price_cents' => 500000, 'min_stock' => 1, 'is_active' => true]);
    $this->pan = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'entrepreneur_id' => $this->panaderia->id, 'name' => 'Pan',
        'unit' => 'kg', 'price_cents' => 200000, 'is_active' => true]);

    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'ADMIN', ['username' => 'admin_otra_mk']);
    $this->ajeno = Entrepreneur::query()->create(['restaurant_id' => $this->otraOrg->id, 'business_name' => 'Ajeno']);
    $this->productoAjeno = MarketProduct::query()->create(['restaurant_id' => $this->otraOrg->id, 'entrepreneur_id' => $this->ajeno->id,
        'name' => 'Ajeno', 'unit' => 'u', 'price_cents' => 100, 'is_active' => true]);
});

/** Token JWT del usuario (los nombres de función son globales: no reusar los de otros tests). */
function tokenMercadoApi(string $username): array
{
    $token = test()->postJson('/api/auth/login', ['username' => $username, 'password' => 'password123'])->assertOk()->json('data.access_token');

    return ['Authorization' => 'Bearer '.$token];
}

it('sin token responde 401 en todo el módulo', function () {
    $this->getJson('/api/market/entrepreneurs')->assertUnauthorized();
    $this->getJson('/api/market/products')->assertUnauthorized();
    $this->postJson('/api/market/consignments/1/settle')->assertUnauthorized();
    $this->getJson('/api/market/cycles')->assertUnauthorized();
});

it('sin la capacidad del mercado responde 403', function () {
    $h = tokenMercadoApi('profe_mk');
    $this->withHeaders($h)->getJson('/api/market/entrepreneurs')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    $this->withHeaders($h)->getJson('/api/market/cycles')->assertForbidden();

    // Coordinación ve pero no crea ni mueve stock; inventario mueve pero no liquida.
    $coord = tokenMercadoApi('coord_mk');
    $this->withHeaders($coord)->getJson('/api/market/products')->assertOk();
    $this->withHeaders($coord)->postJson('/api/market/products', ['name' => 'X', 'unit' => 'u', 'price' => '10'])->assertForbidden();
    $this->withHeaders($coord)->postJson("/api/market/products/{$this->miel->id}/movements", ['type' => 'INGRESO', 'quantity' => 1])->assertForbidden();
    $c = app(ConsignmentService::class)->receive($this->huerta, today()->toDateString(), 10, [['market_product_id' => $this->miel->id, 'quantity' => 2]], $this->admin);
    $this->withHeaders(tokenMercadoApi('inv_mk'))->postJson("/api/market/consignments/{$c->id}/settle", ['paid_on' => today()->toDateString()])
        ->assertForbidden();
});

it('sin licencia del módulo mercado responde 403 MODULE_DISABLED', function () {
    $licencias = app(ModuleLicenseService::class);
    $licencias->save($this->org, array_merge(array_fill_keys(array_keys($licencias->catalog()), true), ['market' => false]));

    $this->withHeaders(tokenMercadoApi('admin_mk'))->getJson('/api/market/products')
        ->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
});

it('crea, lista, muestra y edita emprendedores con su contacto y grupos', function () {
    $grupo = EntrepreneurGroup::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Feria']);
    $h = tokenMercadoApi('admin_mk');

    $id = $this->withHeaders($h)->postJson('/api/market/entrepreneurs', [
        'business_name' => 'Cerveza Sur', 'payment_alias' => 'sur.mp', 'brand_colors' => 'ff0000, #00FF00, malo', 'group_ids' => [$grupo->id],
    ])->assertCreated()
        ->assertJsonPath('data.business_name', 'Cerveza Sur')
        ->assertJsonPath('data.brand.colors', ['#ff0000', '#00FF00'])
        ->assertJsonPath('data.groups.0.name', 'Feria')
        ->json('data.id');
    // Sin contacto elegido se crea uno de tipo EMPRENDEDOR, igual que la web.
    expect(Contact::query()->where('restaurant_id', $this->org->id)->where('kind', 'EMPRENDEDOR')->where('name', 'Cerveza Sur')->exists())->toBeTrue();

    $this->withHeaders($h)->getJson('/api/market/entrepreneurs')->assertOk()->assertJsonCount(3, 'data.entrepreneurs');
    $this->withHeaders($h)->putJson("/api/market/entrepreneurs/{$id}", ['business_name' => 'Cerveza del Sur', 'is_active' => false])
        ->assertOk()->assertJsonPath('data.business_name', 'Cerveza del Sur')->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.groups', []);
    $this->withHeaders($h)->getJson("/api/market/entrepreneurs/{$this->huerta->id}")->assertOk()
        ->assertJsonPath('data.products.0.name', 'Miel');
});

it('valida los datos del emprendedor y del producto (422)', function () {
    $h = tokenMercadoApi('admin_mk');
    $this->withHeaders($h)->postJson('/api/market/entrepreneurs', [])->assertUnprocessable()->assertJsonValidationErrors('business_name');
    // Un contacto de otra organización no es válido.
    $ajeno = Contact::query()->create(['restaurant_id' => $this->otraOrg->id, 'kind' => 'EMPRENDEDOR', 'name' => 'X']);
    $this->withHeaders($h)->postJson('/api/market/entrepreneurs', ['business_name' => 'X', 'contact_id' => $ajeno->id])
        ->assertUnprocessable()->assertJsonValidationErrors('contact_id');
    $this->withHeaders($h)->postJson('/api/market/products', ['name' => 'Y', 'unit' => 'u', 'price' => '1', 'entrepreneur_id' => $this->ajeno->id])
        ->assertUnprocessable()->assertJsonValidationErrors('entrepreneur_id');
    $this->withHeaders($h)->postJson("/api/market/products/{$this->miel->id}/movements", ['type' => 'ROBO', 'quantity' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('type');
});

it('aísla por organización: lo ajeno responde 404', function () {
    $h = tokenMercadoApi('admin_mk');
    $this->withHeaders($h)->getJson("/api/market/entrepreneurs/{$this->ajeno->id}")->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    $this->withHeaders($h)->putJson("/api/market/entrepreneurs/{$this->ajeno->id}", ['business_name' => 'Hack'])->assertNotFound();
    $this->withHeaders($h)->getJson("/api/market/products/{$this->productoAjeno->id}")->assertNotFound();
    $this->withHeaders($h)->postJson("/api/market/products/{$this->productoAjeno->id}/movements", ['type' => 'INGRESO', 'quantity' => 5])->assertNotFound();
    expect($this->productoAjeno->fresh()->stock_quantity)->toBe(0.0);

    $ids = collect($this->withHeaders($h)->getJson('/api/market/products')->assertOk()->json('data'))->pluck('id');
    expect($ids)->toContain($this->miel->id)->not->toContain($this->productoAjeno->id);
});

it('el emprendedor sólo ve su ficha, sus productos y sus consignaciones', function () {
    $svc = app(ConsignmentService::class);
    $mia = $svc->receive($this->huerta, today()->toDateString(), 10, [['market_product_id' => $this->miel->id, 'quantity' => 3]], $this->admin);
    $otra = $svc->receive($this->panaderia, today()->toDateString(), 10, [['market_product_id' => $this->pan->id, 'quantity' => 3]], $this->admin);
    $h = tokenMercadoApi('empr_mk');

    $this->withHeaders($h)->getJson('/api/market/entrepreneurs')->assertOk()
        ->assertJsonCount(1, 'data.entrepreneurs')->assertJsonPath('data.entrepreneurs.0.id', $this->huerta->id)
        ->assertJsonPath('data.can.create', false);
    $this->withHeaders($h)->getJson("/api/market/entrepreneurs/{$this->huerta->id}")->assertOk();
    $this->withHeaders($h)->getJson("/api/market/entrepreneurs/{$this->panaderia->id}")->assertNotFound();

    $this->withHeaders($h)->getJson('/api/market/products')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Miel');
    $this->withHeaders($h)->getJson("/api/market/products/{$this->pan->id}")->assertNotFound();

    $this->withHeaders($h)->getJson('/api/market/consignments')->assertOk()
        ->assertJsonCount(1, 'data.consignments')->assertJsonPath('data.consignments.0.id', $mia->id);
    $this->withHeaders($h)->getJson("/api/market/consignments/{$otra->id}")->assertNotFound();

    // Sin permisos de escritura.
    $this->withHeaders($h)->putJson("/api/market/entrepreneurs/{$this->huerta->id}", ['business_name' => 'X'])->assertForbidden();
    $this->withHeaders($h)->postJson("/api/market/consignments/{$mia->id}/settle", ['paid_on' => today()->toDateString()])->assertForbidden();
});

it('productos: alta, edición y movimientos con el mismo servicio de stock', function () {
    $h = tokenMercadoApi('inv_mk');
    $id = $this->withHeaders($h)->postJson('/api/market/products', ['name' => 'Dulce', 'unit' => 'frasco', 'price' => '1.500,50',
        'entrepreneur_id' => $this->huerta->id, 'min_stock' => 2])
        ->assertCreated()->assertJsonPath('data.price_cents', 150050)->assertJsonPath('data.stock_quantity', 0)->json('data.id');

    $this->withHeaders($h)->postJson("/api/market/products/{$id}/movements", ['type' => 'INGRESO', 'quantity' => 5])
        ->assertCreated()->assertJsonPath('data.stock_quantity', 5);
    $this->withHeaders($h)->postJson("/api/market/products/{$id}/movements", ['type' => 'AJUSTE_MENOS', 'quantity' => 4, 'note' => 'rotura'])
        ->assertCreated()->assertJsonPath('data.stock_quantity', 1)->assertJsonPath('data.is_low', true);
    // Nunca deja stock negativo: 422 y no hay movimiento.
    $this->withHeaders($h)->postJson("/api/market/products/{$id}/movements", ['type' => 'VENTA', 'quantity' => 3])
        ->assertUnprocessable()->assertJsonValidationErrors('quantity');
    expect(MarketStockMovement::query()->where('market_product_id', $id)->count())->toBe(2);

    $this->withHeaders($h)->getJson("/api/market/products/{$id}")->assertOk()
        ->assertJsonCount(2, 'data.movements')->assertJsonPath('data.movements.0.type', 'AJUSTE');
    $this->withHeaders($h)->putJson("/api/market/products/{$id}", ['name' => 'Dulce de leche', 'unit' => 'frasco', 'price' => '2000', 'is_active' => true])
        ->assertOk()->assertJsonPath('data.name', 'Dulce de leche')->assertJsonPath('data.price_cents', 200000);
});

it('un movimiento repetido con la misma Idempotency-Key se aplica una sola vez', function () {
    $h = tokenMercadoApi('inv_mk') + ['Idempotency-Key' => 'mk-mov-1'];
    $this->withHeaders($h)->postJson("/api/market/products/{$this->miel->id}/movements", ['type' => 'INGRESO', 'quantity' => 2])->assertCreated();
    $this->withHeaders($h)->postJson("/api/market/products/{$this->miel->id}/movements", ['type' => 'INGRESO', 'quantity' => 2])
        ->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($this->miel->fresh()->stock_quantity)->toBe(2.0);
});

it('consignación: alta, devolución y liquidación sin doble pago', function () {
    $h = tokenMercadoApi('admin_mk');
    $id = $this->withHeaders($h)->postJson('/api/market/consignments', [
        'entrepreneur_id' => $this->huerta->id, 'received_on' => today()->toDateString(), 'commission_percent' => 20,
        'items' => [['market_product_id' => $this->miel->id, 'quantity' => 5, 'price' => '6000']],
    ])->assertCreated()->assertJsonPath('data.balance.delivered', 5)->assertJsonPath('data.items.0.unit_price_cents', 600000)->json('data.id');
    expect($this->miel->fresh()->stock_quantity)->toBe(5.0);

    $item = Consignment::query()->find($id)->items()->first();
    app(MarketStockService::class)->sell($this->miel, 2, $this->admin);
    $this->withHeaders($h)->postJson("/api/market/consignments/{$id}/items/{$item->id}/return", ['quantity' => 9])
        ->assertUnprocessable()->assertJsonValidationErrors('quantity');
    $this->withHeaders($h)->postJson("/api/market/consignments/{$id}/items/{$item->id}/return", ['quantity' => 3])
        ->assertOk()->assertJsonPath('data.balance.pending_qty', 0);

    // 2 vendidos a $6000 = $12000; comisión 20% = $2400; se paga $9600.
    $this->withHeaders($h)->postJson("/api/market/consignments/{$id}/settle", ['paid_on' => today()->toDateString(), 'method' => 'transferencia'])
        ->assertCreated()->assertJsonPath('data.settlement.paid_cents', 960000)
        ->assertJsonPath('data.consignment.status', 'CERRADA')->assertJsonPath('data.consignment.balance.owed_cents', 0);

    // Segundo envío (otra clave o sin clave): no hay nada que liquidar.
    $this->withHeaders($h)->postJson("/api/market/consignments/{$id}/settle", ['paid_on' => today()->toDateString()])
        ->assertUnprocessable()->assertJsonValidationErrors('settlement');
    expect(ConsignmentSettlement::query()->where('consignment_id', $id)->count())->toBe(1);
});

it('la liquidación repetida con la misma Idempotency-Key devuelve la respuesta guardada sin pagar dos veces', function () {
    $c = app(ConsignmentService::class)->receive($this->huerta, today()->toDateString(), 0, [['market_product_id' => $this->miel->id, 'quantity' => 2]], $this->admin);
    app(MarketStockService::class)->sell($this->miel, 1, $this->admin);
    $h = tokenMercadoApi('admin_mk') + ['Idempotency-Key' => 'settle-mk-1'];

    $primera = $this->withHeaders($h)->postJson("/api/market/consignments/{$c->id}/settle", ['paid_on' => today()->toDateString()])->assertCreated();
    $this->withHeaders($h)->postJson("/api/market/consignments/{$c->id}/settle", ['paid_on' => today()->toDateString()])
        ->assertCreated()->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.settlement.id', $primera->json('data.settlement.id'));

    expect(ConsignmentSettlement::query()->where('consignment_id', $c->id)->sum('paid_cents'))->toEqual(500000);
});

it('consignación: valida y aísla por organización', function () {
    $ajena = app(ConsignmentService::class)->receive($this->ajeno, today()->toDateString(), 10,
        [['market_product_id' => $this->productoAjeno->id, 'quantity' => 1]], orgUser($this->otraOrg));
    $h = tokenMercadoApi('admin_mk');
    // Un producto de otro emprendedor no entra en la consignación.
    $this->withHeaders($h)->postJson('/api/market/consignments', [
        'entrepreneur_id' => $this->huerta->id, 'received_on' => today()->toDateString(), 'commission_percent' => 10,
        'items' => [['market_product_id' => $this->pan->id, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->withHeaders($h)->postJson('/api/market/consignments', [
        'entrepreneur_id' => $this->ajeno->id, 'received_on' => today()->toDateString(), 'commission_percent' => 10,
        'items' => [['market_product_id' => $this->productoAjeno->id, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('entrepreneur_id');

    $this->withHeaders($h)->getJson("/api/market/consignments/{$ajena->id}")->assertNotFound();
    $this->withHeaders($h)->postJson("/api/market/consignments/{$ajena->id}/settle", ['paid_on' => today()->toDateString()])->assertNotFound();
    $this->withHeaders($h)->postJson("/api/market/consignments/{$ajena->id}/items/1/return", ['quantity' => 1])->assertNotFound();
});

it('ciclos: alta, pedido, entrega que descuenta stock una sola vez y cancelación', function () {
    app(MarketStockService::class)->move($this->miel, 'INGRESO', 4, $this->admin);
    $h = tokenMercadoApi('inv_mk');

    $this->withHeaders(tokenMercadoApi('admin_mk'))->postJson('/api/market/cycles', ['name' => 'Semana 1'])
        ->assertUnprocessable()->assertJsonValidationErrors(['opens_at', 'closes_at', 'delivery_on']);
    $cycleId = $this->withHeaders(tokenMercadoApi('admin_mk'))->postJson('/api/market/cycles', [
        'name' => 'Semana 1', 'opens_at' => now()->subDay()->toDateTimeString(), 'closes_at' => now()->addDay()->toDateTimeString(),
        'delivery_on' => now()->addDays(2)->toDateString(),
    ])->assertCreated()->assertJsonPath('data.status', 'ABIERTO')->assertJsonPath('data.accepts_orders', true)->json('data.id');

    $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/orders", ['qty' => [$this->miel->id => 3]])
        ->assertUnprocessable()->assertJsonValidationErrors('new_name');
    $orderId = $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/orders", ['new_name' => 'Rosa', 'qty' => [$this->miel->id => 3]])
        ->assertCreated()->assertJsonPath('data.total_cents', 1500000)->assertJsonPath('data.contact.name', 'Rosa')->json('data.id');
    $otroId = $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/orders", ['new_name' => 'Juan', 'qty' => [$this->miel->id => 1]])
        ->assertCreated()->json('data.id');

    $this->withHeaders($h)->getJson("/api/market/cycles/{$cycleId}")->assertOk()
        ->assertJsonCount(2, 'data.orders')->assertJsonPath('data.consolidated.0.quantity', 4);

    $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/orders/{$orderId}/deliver", ['paid' => '15000'])
        ->assertOk()->assertJsonPath('data.status', 'ENTREGADO')->assertJsonPath('data.paid_cents', 1500000);
    // Entregar dos veces no descuenta de nuevo.
    $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/orders/{$orderId}/deliver")->assertUnprocessable();
    expect($this->miel->fresh()->stock_quantity)->toBe(1.0);

    $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/orders/{$otroId}/cancel")->assertOk()->assertJsonPath('data.status', 'CANCELADO');
    $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/orders/{$otroId}/cancel")->assertUnprocessable();
    $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/status", ['status' => 'NADA'])->assertUnprocessable();
    $this->withHeaders($h)->postJson("/api/market/cycles/{$cycleId}/status", ['status' => 'CERRADO'])->assertOk()->assertJsonPath('data.status', 'CERRADO');
    expect(CycleOrder::query()->where('order_cycle_id', $cycleId)->where('status', 'ENTREGADO')->count())->toBe(1);
});

it('ciclos: aislamiento por organización y contacto ajeno', function () {
    $ajeno = OrderCycle::query()->create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajeno', 'opens_at' => now()->subDay(),
        'closes_at' => now()->addDay(), 'delivery_on' => now()->addDays(2)->toDateString(), 'status' => 'ABIERTO']);
    $propio = OrderCycle::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Propio', 'opens_at' => now()->subDay(),
        'closes_at' => now()->addDay(), 'delivery_on' => now()->addDays(2)->toDateString(), 'status' => 'ABIERTO']);
    $contactoAjeno = Contact::query()->create(['restaurant_id' => $this->otraOrg->id, 'kind' => 'CLIENTE', 'name' => 'Ajena']);
    $h = tokenMercadoApi('admin_mk');

    $this->withHeaders($h)->getJson("/api/market/cycles/{$ajeno->id}")->assertNotFound();
    $this->withHeaders($h)->postJson("/api/market/cycles/{$ajeno->id}/status", ['status' => 'CERRADO'])->assertNotFound();
    $this->withHeaders($h)->postJson("/api/market/cycles/{$ajeno->id}/orders", ['new_name' => 'X', 'qty' => [$this->miel->id => 1]])->assertNotFound();
    $this->withHeaders($h)->postJson("/api/market/cycles/{$propio->id}/orders", ['contact_id' => $contactoAjeno->id, 'qty' => [$this->miel->id => 1]])
        ->assertUnprocessable()->assertJsonValidationErrors('contact_id');
    $this->withHeaders($h)->postJson("/api/market/cycles/{$propio->id}/orders", ['new_name' => 'X', 'qty' => [$this->productoAjeno->id => 1]])
        ->assertUnprocessable()->assertJsonValidationErrors('items');
    $ids = collect($this->withHeaders($h)->getJson('/api/market/cycles')->assertOk()->json('data'))->pluck('id');
    expect($ids)->toContain($propio->id)->not->toContain($ajeno->id);
});
