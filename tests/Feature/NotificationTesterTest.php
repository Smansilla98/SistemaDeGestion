<?php

use App\Jobs\SendExpoPushNotification;
use App\Models\Category;
use App\Models\DeviceToken;
use App\Models\NotificationPreference;
use App\Models\Order;
use App\Models\Product;
use App\Models\Table;
use App\Services\NotificationSamples;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    Queue::fake([SendExpoPushNotification::class]);
    $this->org = communityOrg();
    $this->admin = orgUser($this->org);
});

it('genera todas las notificaciones configurables y las de la barra', function () {
    $table = Table::factory()->create(['restaurant_id' => $this->org->id]);
    Order::factory()->create(['restaurant_id' => $this->org->id, 'table_id' => $table->id, 'user_id' => $this->admin->id]);
    Product::factory()->create(['restaurant_id' => $this->org->id, 'category_id' => Category::factory()->create(['restaurant_id' => $this->org->id])->id]);
    DeviceToken::query()->create(['user_id' => $this->admin->id, 'restaurant_id' => $this->org->id, 'token' => 'ExponentPushToken[prueba]', 'platform' => 'android']);

    $this->actingAs($this->admin)->get(route('notifications.test'))->assertOk()->assertSee('Probar notificaciones');

    $keys = app(NotificationSamples::class)->allKeys();
    $this->actingAs($this->admin)->post(route('notifications.test.send'), ['user_id' => $this->admin->id, 'keys' => $keys, 'ignore_preferences' => 1])
        ->assertRedirect(route('notifications.test'))->assertSessionHas('success');

    $types = $this->admin->fresh()->notifications()->get()->pluck('data.type');
    foreach (array_keys(Notifier::CATEGORIES) as $category) {
        expect($types)->toContain($category);
    }
    expect($types)->toContain('order_created', 'order_dispatched', 'low_stock');

    // Un push por cada categoría configurable + el de pedido listo.
    Queue::assertPushed(SendExpoPushNotification::class, count(Notifier::CATEGORIES) + 1);
    Queue::assertPushed(SendExpoPushNotification::class, fn ($job) => ($job->data['type'] ?? null) === 'order_ready');

    $titles = $this->admin->fresh()->notifications()->get()->pluck('data.title')->filter();
    expect($titles->every(fn ($t) => str_starts_with($t, 'Prueba · ')))->toBeTrue();
});

it('respeta las preferencias si no se fuerza, y lo informa', function () {
    NotificationPreference::query()->create(['user_id' => $this->admin->id, 'category' => 'difusion', 'in_app' => false, 'email' => false]);

    $r = app(NotificationSamples::class)->send($this->admin, $this->org->id, ['difusion', 'agenda']);

    expect($r[0]['skipped'])->toContain('apagado')->and($r[1]['in_app'])->toBeTrue();

    $forced = app(NotificationSamples::class)->send($this->admin, $this->org->id, ['difusion'], ignorePreferences: true);
    expect($forced[0]['in_app'])->toBeTrue();
});

it('sin pedidos ni productos lo avisa en vez de fallar', function () {
    $r = collect(app(NotificationSamples::class)->send($this->admin, $this->org->id, array_keys(NotificationSamples::OPERATIVE)));

    expect($r->pluck('skipped')->filter())->toHaveCount(4);
});

it('solo administración o gerencia lo usa, y solo para gente de su organización', function () {
    $mozo = orgUser($this->org, 'MOZO');
    $this->actingAs($mozo)->get(route('notifications.test'))->assertForbidden();

    $ajeno = orgUser(communityOrg());
    $this->actingAs($this->admin)->post(route('notifications.test.send'), ['user_id' => $ajeno->id, 'keys' => ['agenda']])
        ->assertSessionHasErrors('user_id');
    expect($ajeno->fresh()->notifications()->count())->toBe(0);
});

it('el comando genera todas para una cuenta', function () {
    $this->artisan('notificaciones:probar', ['usuario' => (string) $this->admin->id, '--forzar' => true])->assertSuccessful();

    expect($this->admin->fresh()->notifications()->count())->toBe(count(Notifier::CATEGORIES));
});
