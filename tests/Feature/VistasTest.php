<?php

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/Community/helpers.php';

uses(RefreshDatabase::class);

it('la caja muestra los importes en pesos y las notas de pago como texto', function () {
    $org = communityOrg();
    $admin = orgUser($org, 'ADMIN');
    $sesion = CashRegisterSession::create([
        'restaurant_id' => $org->id,
        'cash_register_id' => CashRegister::factory()->create(['restaurant_id' => $org->id])->id,
        'user_id' => $admin->id,
        'initial_amount' => 0,
        'status' => CashRegisterSession::STATUS_ABIERTA,
        'opened_at' => now(),
    ]);
    Payment::create([
        'restaurant_id' => $org->id,
        'cash_register_session_id' => $sesion->id,
        'order_id' => Order::factory()->create(['restaurant_id' => $org->id, 'user_id' => $admin->id])->id,
        'user_id' => $admin->id,
        'payment_method' => 'EFECTIVO',
        'amount' => 1234.5,
        'notes' => '<script>robar()</script>',
    ]);

    $this->actingAs($admin)->get(route('cash-register.session', $sesion))->assertOk()
        ->assertDontSee('<script>robar()</script>', false)
        ->assertSee('$1.234,50');
});

it('Inicio no ofrece tarjetas que la cuenta no puede abrir', function () {
    $cocina = orgUser(communityOrg(), 'COCINA');

    $html = $this->actingAs($cocina)->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->not->toContain('href="'.route('cash-register.index').'"')
        ->and(html_entity_decode($html))->toContain('"caja":null');
});
