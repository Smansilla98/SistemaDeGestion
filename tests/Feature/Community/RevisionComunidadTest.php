<?php

use App\Models\Contact;
use App\Models\CycleOrder;
use App\Models\DistributionPayout;
use App\Models\DistributionRule;
use App\Models\Entrepreneur;
use App\Models\Event;
use App\Models\MarketProduct;
use App\Models\OrderCycle;
use App\Models\Tarea;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopEnrollment;
use App\Models\WorkshopSchedule;
use App\Models\WorkshopSession;
use App\Services\Community\WorkshopService;
use App\Services\Finance\ActivityFinanceService;
use App\Services\Market\ConsignmentService;
use App\Services\Market\MarketStockService;
use App\Support\NavegacionPatuka;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config(['app.demo_entry' => false]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
    $this->actingAs($this->admin);
});

function tallerDe($org, array $attrs = []): Workshop
{
    return Workshop::query()->create($attrs + ['restaurant_id' => $org->id, 'name' => 'Cerámica', 'status' => 'ABIERTO', 'fee_cents' => 0]);
}

function eventoDe($org): Event
{
    return Event::query()->create(['restaurant_id' => $org->id, 'created_by' => orgUser($org)->id, 'name' => 'Peña', 'date' => today(), 'status' => Event::STATUS_PROGRAMADO]);
}

function anotar(Workshop $w, string $nombre): WorkshopEnrollment
{
    $c = Contact::query()->create(['restaurant_id' => $w->restaurant_id, 'kind' => 'ALUMNO', 'name' => $nombre]);

    return app(WorkshopService::class)->enroll($w, $c, notifyStaff: false);
}

function reglaDe($org, string $a, string $b): DistributionRule
{
    return DistributionRule::query()->create(['restaurant_id' => $org->id, 'name' => "$a/$b", 'base' => 'BRUTO',
        'parties' => [['label' => $a, 'percent' => 50], ['label' => $b, 'percent' => 50]]]);
}

// ── Lista de espera ──────────────────────────────────────────────────────────

it('al ampliar el cupo entran los que esperaban, por orden', function () {
    $w = tallerDe($this->org, ['capacity' => 1]);
    anotar($w, 'Ana');
    $beto = anotar($w, 'Beto');
    $caro = anotar($w, 'Caro');
    $dani = anotar($w, 'Dani');

    $this->put(route('workshops.update', $w), ['name' => $w->name, 'status' => 'ABIERTO', 'capacity' => 3])->assertRedirect();

    expect($beto->fresh()->status)->toBe('ACTIVA')->and($caro->fresh()->status)->toBe('ACTIVA')
        ->and($dani->fresh()->status)->toBe('EN_ESPERA');
});

it('borrar una inscripción mal cargada le da el lugar a quien esperaba', function () {
    $w = tallerDe($this->org, ['capacity' => 1]);
    $ana = anotar($w, 'Ana');
    $beto = anotar($w, 'Beto');

    $this->delete(route('workshops.enrollments.destroy', [$w, $ana]))->assertRedirect()->assertSessionHas('success');

    expect($beto->fresh()->status)->toBe('ACTIVA');
});

it('quien se anota ahora no pasa por delante de la lista de espera', function () {
    $w = tallerDe($this->org, ['capacity' => 1]);
    anotar($w, 'Ana');
    $beto = anotar($w, 'Beto');
    $w->update(['capacity' => 2]);

    $caro = anotar($w->fresh(), 'Caro');

    expect($beto->fresh()->status)->toBe('ACTIVA')->and($caro->status)->toBe('EN_ESPERA');
});

// ── Clases ───────────────────────────────────────────────────────────────────

it('cerrar o acortar el taller quita las clases que sobran y deja las que tienen asistencia o cambios', function () {
    $w = tallerDe($this->org);
    WorkshopSchedule::query()->create(['workshop_id' => $w->id, 'weekday' => today()->addDay()->dayOfWeekIso, 'start_time' => '18:00:00', 'end_time' => '20:00:00']);
    $svc = app(WorkshopService::class);
    $svc->syncUpcomingSessions($w);
    $total = $w->sessions()->count();
    expect($total)->toBeGreaterThan(3);

    $w->update(['ends_on' => today()->addDays(8)]);
    $svc->syncUpcomingSessions($w->fresh());
    expect($w->sessions()->count())->toBe(2);

    $suspendida = $w->sessions()->first();
    $svc->cancelSession($suspendida, null);
    $w->update(['status' => 'CERRADO']);
    $svc->syncUpcomingSessions($w->fresh());
    expect($w->sessions()->pluck('id')->all())->toBe([$suspendida->id]);
});

it('una clase suspendida se puede volver a programar', function () {
    $w = tallerDe($this->org);
    $s = WorkshopSession::query()->create(['workshop_id' => $w->id, 'date' => today()->addDays(3), 'start_time' => '18:00:00', 'end_time' => '19:00:00', 'status' => 'CANCELADA']);

    $this->get(route('workshops.show', $w))->assertOk()->assertSee('Volver a programar');
    $this->post(route('workshops.sessions.update', [$w, $s]), ['action' => 'reactivate'])->assertRedirect();

    expect($s->fresh()->status)->toBe('PROGRAMADA');
});

it('no recuerda clases de un taller cerrado', function () {
    $alumno = orgUser($this->org, 'ALUMNO');
    $w = tallerDe($this->org);
    anotar($w, 'Ana')->contact()->first()->forceFill(['user_id' => $alumno->id])->save();
    WorkshopSession::query()->create(['workshop_id' => $w->id, 'date' => today()->addDay(), 'start_time' => '18:00:00', 'end_time' => '19:00:00', 'status' => 'REPROGRAMADA']);
    $w->update(['status' => 'CERRADO']);

    $this->artisan('community:reminders')->assertSuccessful();
    expect(notificationsTitled($alumno, 'Mañana tenés clase'))->toBe(0);
});

// ── Finanzas ─────────────────────────────────────────────────────────────────

it('no deja cambiar la regla con pagos hechos, y anular el pago lo vuelve a dejar pendiente', function () {
    $w = tallerDe($this->org, ['distribution_rule_id' => reglaDe($this->org, 'Profe', 'Espacio')->id]);
    $otra = reglaDe($this->org, 'Docente', 'Casa');
    $fin = app(ActivityFinanceService::class);
    $fin->record($w, 'INGRESO', 'Cuota', 100000, today()->toDateString(), $this->admin);
    $pago = $fin->payout($w, 'Profe', 50000, today()->toDateString(), $this->admin);

    $this->post(route('finance.activity.rule', ['workshop', $w->id]), ['distribution_rule_id' => $otra->id])->assertSessionHasErrors('distribution_rule_id');
    expect((int) $w->fresh()->distribution_rule_id)->not->toBe($otra->id);

    $this->post(route('finance.payouts.void', $pago))->assertSessionHas('success');
    expect($fin->settlement($w->fresh())['parties'][0]['pending_cents'])->toBe(50000);
    $this->post(route('finance.payouts.void', $pago))->assertSessionHasErrors('payout');
    $this->get(route('finance.activity', ['workshop', $w->id]))->assertOk()->assertSee('Anulado');

    $this->post(route('finance.activity.rule', ['workshop', $w->id]), ['distribution_rule_id' => $otra->id])->assertSessionHasNoErrors();
    expect((int) $w->fresh()->distribution_rule_id)->toBe($otra->id);
});

it('no anula pagos de otra organización ni sin permiso', function () {
    $w = tallerDe($this->org);
    $pago = DistributionPayout::query()->create(['restaurant_id' => $this->org->id, 'payoutable_type' => $w->getMorphClass(), 'payoutable_id' => $w->id,
        'party' => 'Profe', 'amount_cents' => 100, 'paid_on' => today()]);

    $this->actingAs(orgUser(communityOrg()))->post(route('finance.payouts.void', $pago))->assertNotFound();
    $this->actingAs(orgUser($this->org, 'ALUMNO'))->post(route('finance.payouts.void', $pago))->assertForbidden();
    expect($pago->fresh()->voided_at)->toBeNull();
});

it('un evento con movimientos de dinero no se borra', function () {
    $e = eventoDe($this->org);
    app(ActivityFinanceService::class)->record($e, 'INGRESO', 'Entradas', 5000, today()->toDateString(), $this->admin);

    $this->delete(route('events.destroy', $e))->assertSessionHas('error');
    expect(Event::query()->find($e->id))->not->toBeNull();
});

it('rechaza importes negativos', function () {
    $this->post(route('workshops.store'), ['name' => 'Tango', 'status' => 'ABIERTO', 'fee' => '-500'])->assertSessionHasErrors('amount');
    expect(Workshop::query()->where('name', 'Tango')->exists())->toBeFalse();
});

// ── Feria ────────────────────────────────────────────────────────────────────

it('el emprendedor ve lo que le pidieron a él, no los pedidos ni los datos del nodo', function () {
    $user = orgUser($this->org, 'EMPRENDEDOR');
    $mio = Entrepreneur::query()->create(['restaurant_id' => $this->org->id, 'business_name' => 'Panes Mios', 'user_id' => $user->id]);
    $otro = Entrepreneur::query()->create(['restaurant_id' => $this->org->id, 'business_name' => 'Quesos Ajenos']);
    $cycle = OrderCycle::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Nodo', 'status' => 'ABIERTO',
        'opens_at' => now()->subDay(), 'closes_at' => now()->addDay(), 'delivery_on' => today()->addDays(3)]);
    $vecina = Contact::query()->create(['restaurant_id' => $this->org->id, 'kind' => 'CLIENTE', 'name' => 'Vecina Reservada']);
    $order = CycleOrder::query()->create(['order_cycle_id' => $cycle->id, 'contact_id' => $vecina->id, 'status' => 'PENDIENTE', 'total_cents' => 300]);
    foreach ([[$mio, 'Pan de campo'], [$otro, 'Queso sardo']] as [$e, $nombre]) {
        $p = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'entrepreneur_id' => $e->id, 'name' => $nombre, 'unit' => 'u', 'price_cents' => 100, 'is_active' => true]);
        $cycle->offer()->create(['market_product_id' => $p->id, 'price_cents' => 100]);
        $order->items()->create(['market_product_id' => $p->id, 'quantity' => 1, 'unit_price_cents' => 100, 'line_cents' => 100]);
    }

    $this->actingAs($user)->get(route('market.cycles.show', $cycle))->assertOk()
        ->assertSee('Pan de campo')->assertDontSee('Queso sardo')->assertDontSee('Vecina Reservada');
    $this->get(route('market.products.index'))->assertOk()->assertDontSee('Quesos Ajenos')->assertDontSee('Editar</a>', false);
    $this->actingAs($this->admin)->get(route('market.cycles.show', $cycle))->assertOk()
        ->assertSee('Queso sardo')->assertSee('Vecina Reservada');
});

it('la mercadería consignada no se baja con un ajuste, y no se cierra una consignación pagada de más', function () {
    $e = Entrepreneur::query()->create(['restaurant_id' => $this->org->id, 'business_name' => 'Panes']);
    $p = MarketProduct::query()->create(['restaurant_id' => $this->org->id, 'entrepreneur_id' => $e->id, 'name' => 'Pan', 'unit' => 'u', 'price_cents' => 1000, 'is_active' => true]);
    $svc = app(ConsignmentService::class);
    $stock = app(MarketStockService::class);
    $c = $svc->receive($e, today()->toDateString(), 0, [['market_product_id' => $p->id, 'quantity' => 2]], $this->admin);

    $this->post(route('market.products.move', $p), ['type' => 'AJUSTE_MENOS', 'quantity' => 1])->assertSessionHasErrors('quantity');
    $stock->move($p->fresh(), 'INGRESO', 1, $this->admin);
    $this->post(route('market.products.move', $p), ['type' => 'AJUSTE_MENOS', 'quantity' => 1])->assertSessionHasNoErrors();
    expect((float) $p->fresh()->stock_quantity)->toBe(2.0);

    $item = $c->items()->first();
    $stock->sellFromItem($item, 1, $this->admin);
    $svc->settle($c, today()->toDateString(), null, null, $this->admin);
    $stock->sellFromItem($item->fresh(), -1, $this->admin);
    $stock->returnToEntrepreneur($item->fresh(), 2, $this->admin);

    expect($svc->closeIfDone($c->fresh()))->toBeFalse()->and($c->fresh()->status)->toBe('ABIERTA');
    $this->get(route('market.consignments.show', $c))->assertOk()->assertSee('Se le pagó de más');
});

// ── Agenda, tareas y menú ────────────────────────────────────────────────────

it('una fecha inválida en la agenda o en tareas muestra hoy, y mirar otro día no crea tareas', function () {
    $this->get('/agenda?desde=cualquiera')->assertOk();
    $this->get(route('tareas.index', ['fecha' => 'cualquiera']))->assertOk();
    $this->get(route('tareas.index', ['fecha' => today()->subDays(10)->toDateString()]))->assertOk();
    expect(Tarea::query()->whereDate('fecha', '<', today())->count())->toBe(0);
});

it('el menú, el mapa y la agenda no llevan a pantallas sin permiso', function (string $rol) {
    $user = orgUser($this->org, $rol);
    $w = tallerDe($this->org);
    WorkshopSession::query()->create(['workshop_id' => $w->id, 'date' => today(), 'start_time' => '18:00:00', 'end_time' => '19:00:00', 'status' => 'PROGRAMADA']);
    eventoDe($this->org);
    OrderCycle::query()->create(['restaurant_id' => $this->org->id, 'name' => 'Nodo', 'status' => 'ABIERTO',
        'opens_at' => now()->subDay(), 'closes_at' => now(), 'delivery_on' => today()]);
    $this->actingAs($user);

    $mapa = $this->get(route('mapa.index'))->assertOk()->getContent();
    preg_match('/<nav class="sb-nav">(.*?)<\/nav>/s', $mapa, $nav);
    $html = $nav[1].substr($mapa, (int) strpos($mapa, 'Cómo encontrar lo que necesitás'));
    if (NavegacionPatuka::puedeAbrir($user, 'agenda.index')) {
        $agenda = $this->get(route('agenda.index'))->assertOk()->getContent();
        preg_match_all('#href="([^"]+/(?:talleres|eventos|events|mercado/ciclos)/\d+)"#', $agenda, $deAgenda);
        $html .= implode(' ', array_map(fn ($u) => "href=\"$u\"", $deAgenda[1]));
    }
    preg_match_all('#href="('.preg_quote(url('/'), '#').'[^"\#]*)"#', $html, $m);

    $cerradas = collect($m[1])->unique()->reject(fn ($u) => str_contains($u, '/build/') || str_contains($u, 'logout'))
        ->filter(fn ($u) => $this->get(html_entity_decode($u))->status() >= 400)->map(fn ($u) => $u.' '.$this->get(html_entity_decode($u))->status())->values()->all();
    expect($m[1])->not->toBeEmpty()->and($cerradas)->toBe([]);
})->with([User::ROLE_SUPERADMIN, 'ADMIN', 'GERENTE', 'ENCARGADO', 'SUPERVISOR', 'CAJERO', 'MOZO', 'COCINA', 'COORDINADOR', 'PROFESOR', 'ALUMNO', 'EMPRENDEDOR', 'ARTISTA', 'MARKETING', 'INVENTARIO']);
