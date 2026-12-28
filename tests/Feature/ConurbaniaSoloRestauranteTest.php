<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveActiveRestaurant;
use App\Models\Event;
use App\Models\User;
use App\Models\Workshop;
use App\Services\ModuleLicenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Conurbania es un restaurante: talleres, agenda, contactos, mercado y documentos no aparecen
 * en el menú ni en el inicio (tampoco al superadmin). Sólo están en el Monitor de módulos,
 * donde el superadmin puede prenderlos para un local.
 */
class ConurbaniaSoloRestauranteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.demo_entry' => false]);
    }

    public function test_el_superadmin_ve_en_el_menu_todos_los_modulos_incluidos_los_de_comunidad(): void
    {
        // Pedido explícito: el superadmin tiene visibles todas las rutas, también las de comunidad.
        $superadmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        Workshop::query()->create(['restaurant_id' => $superadmin->restaurant_id, 'name' => 'Percusión inicial (ejemplo)', 'status' => 'ABIERTO']);

        $this->actingAs($superadmin)->get(route('dashboard'))->assertOk()
            ->assertSee('>Agenda<', false)
            ->assertSee('>Talleres<', false)
            ->assertSee('>Contactos<', false)
            ->assertSee('Eventos')
            ->assertSee('Actividades Recurrentes');
    }

    public function test_el_superadmin_entra_a_las_rutas_de_comunidad_y_eventos(): void
    {
        $superadmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        // El superadmin ve varias sucursales: como en la web, elige una antes de entrar.
        $ruta = fn (string $name) => $this->actingAs($superadmin)
            ->withSession([ResolveActiveRestaurant::SESSION_KEY => $superadmin->restaurant_id])
            ->get(route($name));

        $ruta('workshops.index')->assertOk();
        $ruta('agenda.index')->assertOk();
        $ruta('contacts.index')->assertOk();
        // El calendario de eventos lo reemplaza la agenda (clic en un día crea un evento).
        $ruta('events.index')->assertRedirectContains('/agenda');
    }

    public function test_el_superadmin_los_ve_en_el_monitor_y_los_prende_para_un_local(): void
    {
        $superadmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $licenses = app(ModuleLicenseService::class);

        $this->actingAs($superadmin)->get(route('module-usage.index', ['restaurant_id' => $superadmin->restaurant_id]))->assertOk()
            ->assertSee('Talleres y agenda')->assertSee('Contactos y difusión');
        // El mapa guardado del local sigue apagado; el superadmin igual ve el módulo (ver todas las rutas).
        $this->assertFalse($licenses->mapFor($superadmin->restaurant_id)['workshops']);
        $this->assertTrue($licenses->enabledForUser($superadmin, 'workshops'));

        $licenses->save($superadmin->restaurant()->firstOrFail(), array_fill_keys(array_keys($licenses->catalog()), true));

        $this->assertTrue($licenses->enabledForUser($superadmin, 'workshops'));
        $this->actingAs($superadmin)->get(route('dashboard'))->assertOk()->assertSee('>Agenda<', false);
    }

    public function test_la_migracion_borra_el_evento_de_ejemplo_que_cargaba_la_demo(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $ejemplo = Event::query()->create(['restaurant_id' => $admin->restaurant_id, 'created_by' => $admin->id, 'name' => 'Peña de primavera (ejemplo)',
            'date' => today()->addWeek(), 'time' => '20:00', 'status' => Event::STATUS_PROGRAMADO]);
        $ejemplo->stages()->create(['name' => 'Sonido', 'position' => 0, 'status' => 'PENDIENTE']);
        $real = Event::query()->create(['restaurant_id' => $admin->restaurant_id, 'created_by' => $admin->id, 'name' => 'Cumpleaños de Juan',
            'date' => today()->addWeek(), 'time' => '21:00', 'status' => Event::STATUS_PROGRAMADO]);

        $migration = require database_path('migrations/2026_11_06_000001_remove_demo_example_event.php');
        $migration->up();

        $this->assertDatabaseMissing('events', ['id' => $ejemplo->id]);
        $this->assertDatabaseMissing('event_stages', ['event_id' => $ejemplo->id]);
        $this->assertDatabaseHas('events', ['id' => $real->id]);
    }
}
