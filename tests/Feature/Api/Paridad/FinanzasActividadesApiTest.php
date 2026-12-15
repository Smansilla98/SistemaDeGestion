<?php

use App\Models\ActivityEntry;
use App\Models\DistributionPayout;
use App\Models\DistributionRule;
use App\Models\Workshop;

require_once __DIR__.'/helpers.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    orgUser($this->org, 'ADMIN', ['username' => 'fin_admin']);
    orgUser($this->org, 'COORDINADOR', ['username' => 'fin_coord']); // finance.view y create, no settle
    orgUser($this->org, 'ALUMNO', ['username' => 'fin_alumno']);
    $this->regla = DistributionRule::query()->create(['restaurant_id' => $this->org->id, 'name' => '70/30', 'base' => 'BRUTO',
        'parties' => [['label' => 'Profe', 'percent' => 70], ['label' => 'Espacio', 'percent' => 30]]]);
    $this->taller = Workshop::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Percusión', 'status' => 'EN_CURSO',
        'fee_cents' => 500000, 'distribution_rule_id' => $this->regla->id]);

    $this->otraOrg = communityOrg();
    orgUser($this->otraOrg, 'ADMIN', ['username' => 'fin_ajeno']);
    $this->reglaAjena = DistributionRule::query()->create(['restaurant_id' => $this->otraOrg->id, 'name' => 'Ajena', 'base' => 'BRUTO',
        'parties' => [['label' => 'A', 'percent' => 50], ['label' => 'B', 'percent' => 50]]]);
});

it('sin token 401, sin licencia 403 y sin finance.view 403', function () {
    $this->getJson('/api/finance')->assertStatus(401);
    $org = paridadOrgSin('finance');
    orgUser($org, 'ADMIN', ['username' => 'fin_sinlic']);
    $this->withHeaders(paridadAuth('fin_sinlic'))->getJson('/api/finance')->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
    $this->withHeaders(paridadAuth('fin_alumno'))->getJson('/api/finance')->assertForbidden();
});

it('registra un ingreso y el detalle muestra el reparto 70/30', function () {
    $h = paridadAuth('fin_coord');
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/entries", ['type' => 'INGRESO', 'concept' => 'Cuota marzo',
        'amount' => '10.000', 'date' => '2027-03-05', 'method' => 'EFECTIVO'])->assertCreated()->assertJsonPath('data.amount_cents', 1000000);

    $this->withHeaders($h)->getJson("/api/finance/workshop/{$this->taller->id}")->assertOk()
        ->assertJsonPath('data.settlement.income_cents', 1000000)
        ->assertJsonPath('data.settlement.parties.0.due_cents', 700000)
        ->assertJsonPath('data.settlement.parties.1.pending_cents', 300000)
        ->assertJsonPath('data.can_settle', false);

    $this->withHeaders($h)->getJson('/api/finance')->assertOk()->assertJsonPath('data.activities.0.settlement.pending_cents', 1000000);
});

it('valida movimientos y responde 404 a tipos o actividades ajenas', function () {
    $h = paridadAuth('fin_coord');
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/entries", ['type' => 'OTRO', 'concept' => 'x', 'amount' => '1', 'date' => '2027-01-01'])
        ->assertStatus(422);
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/entries", ['type' => 'GASTO', 'concept' => 'x', 'amount' => '0', 'date' => '2027-01-01'])
        ->assertStatus(422)->assertJsonValidationErrors('amount');
    $this->withHeaders($h)->getJson("/api/finance/curso/{$this->taller->id}")->assertNotFound();
    $this->withHeaders(paridadAuth('fin_ajeno'))->getJson("/api/finance/workshop/{$this->taller->id}")->assertNotFound();
    $this->withHeaders(paridadAuth('fin_ajeno'))->postJson("/api/finance/workshop/{$this->taller->id}/entries", ['type' => 'INGRESO', 'concept' => 'x', 'amount' => '1', 'date' => '2027-01-01'])
        ->assertNotFound();
    expect(ActivityEntry::query()->count())->toBe(0);
});

it('liquidar exige finance.settle; el pago no supera lo pendiente', function () {
    app(\App\Services\Finance\ActivityFinanceService::class)->record($this->taller, 'INGRESO', 'Cuotas', 1000000, '2027-03-01', \App\Models\User::query()->where('username', 'fin_admin')->first());
    $payload = ['party' => 'Profe', 'amount' => '7000', 'paid_on' => '2027-03-31'];

    $this->withHeaders(paridadAuth('fin_coord'))->postJson("/api/finance/workshop/{$this->taller->id}/payouts", $payload)->assertForbidden();

    $h = paridadAuth('fin_admin');
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/payouts", ['amount' => '1'] + $payload)->assertCreated()
        ->assertJsonPath('data.settlement.parties.0.pending_cents', 699900);
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/payouts", $payload)->assertStatus(422)->assertJsonValidationErrors('amount');
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/payouts", ['party' => 'Nadie'] + $payload)->assertStatus(422)->assertJsonValidationErrors('party');
    expect(DistributionPayout::query()->count())->toBe(1);
});

it('el pago es idempotente: el reintento con la misma clave no paga dos veces', function () {
    app(\App\Services\Finance\ActivityFinanceService::class)->record($this->taller, 'INGRESO', 'Cuotas', 1000000, '2027-03-01', \App\Models\User::query()->where('username', 'fin_admin')->first());
    $h = paridadAuth('fin_admin') + ['Idempotency-Key' => 'payout-profe-marzo'];
    $payload = ['party' => 'Profe', 'amount' => '7000', 'paid_on' => '2027-03-31'];

    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/payouts", $payload)->assertCreated();
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/payouts", $payload)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect(DistributionPayout::query()->count())->toBe(1)
        ->and((int) DistributionPayout::query()->sum('amount_cents'))->toBe(700000);
});

it('anula un movimiento sin borrarlo; uno ajeno es 404 y anular dos veces es 422', function () {
    $entry = app(\App\Services\Finance\ActivityFinanceService::class)->record($this->taller, 'GASTO', 'Parches', 20000, '2027-03-01', \App\Models\User::query()->where('username', 'fin_admin')->first());
    $this->withHeaders(paridadAuth('fin_coord'))->postJson("/api/finance/entries/{$entry->id}/void", ['reason' => 'error'])->assertForbidden();
    $this->withHeaders(paridadAuth('fin_ajeno'))->postJson("/api/finance/entries/{$entry->id}/void", ['reason' => 'error'])->assertNotFound();

    $h = paridadAuth('fin_admin');
    $this->withHeaders($h)->postJson("/api/finance/entries/{$entry->id}/void", [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $this->withHeaders($h)->postJson("/api/finance/entries/{$entry->id}/void", ['reason' => 'Cargado dos veces'])->assertOk()->assertJsonPath('data.voided', true);
    $this->withHeaders($h)->postJson("/api/finance/entries/{$entry->id}/void", ['reason' => 'otra vez'])->assertStatus(422);
    expect(ActivityEntry::query()->whereKey($entry->id)->exists())->toBeTrue();
});

it('crea reglas, las asigna y rechaza reglas de otra organización', function () {
    $h = paridadAuth('fin_coord');
    $this->withHeaders($h)->postJson('/api/finance/rules', ['name' => 'Mitad', 'base' => 'NETO', 'parties' => [['label' => 'A', 'percent' => 60], ['label' => 'B', 'percent' => 30]]])
        ->assertStatus(422)->assertJsonValidationErrors('parties');
    $id = $this->withHeaders($h)->postJson('/api/finance/rules', ['name' => 'Mitad', 'base' => 'NETO', 'parties' => [['label' => 'A', 'percent' => 50], ['label' => 'B', 'percent' => 50]]])
        ->assertCreated()->json('data.id');

    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/rule", ['distribution_rule_id' => $id])->assertOk()->assertJsonPath('data.distribution_rule_id', $id);
    $this->withHeaders($h)->postJson("/api/finance/workshop/{$this->taller->id}/rule", ['distribution_rule_id' => $this->reglaAjena->id])->assertStatus(422);
    expect($this->taller->fresh()->distribution_rule_id)->toBe($id);
});
