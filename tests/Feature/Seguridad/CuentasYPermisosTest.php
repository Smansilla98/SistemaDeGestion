<?php

use App\Models\Category;
use App\Models\Contact;
use App\Models\Entrepreneur;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\Community\ContactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

require_once __DIR__.'/../Community/helpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['app.demo_entry' => false]);
    $this->r = Restaurant::factory()->create(['is_active' => true]);
    $this->con = fn (string $rol, array $x = []) => User::factory()->create($x + ['restaurant_id' => $this->r->id, 'role' => $rol, 'is_active' => true]);
    $this->token = function (User $u) {
        $u->forceFill(['password' => bcrypt('clave12345')])->save();
        $t = $this->postJson('/api/auth/login', ['username' => $u->username, 'password' => 'clave12345'])->json('data.access_token');
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$t];
    };
});

it('los nombres con comillas no ejecutan código en los botones de eliminar', function () {
    $malo = "');alert(1);//";
    $this->actingAs(($this->con)('ADMIN'));
    ($this->con)('ALUMNO', ['name' => $malo]);
    Category::create(['restaurant_id' => $this->r->id, 'name' => $malo, 'is_active' => true]);

    foreach (['users.index' => 'confirmDeleteUser', 'categories.index' => 'confirmDeleteCategory'] as $ruta => $funcion) {
        $html = $this->get(route($ruta))->assertOk()->getContent();
        preg_match_all('/onclick="'.$funcion.'\(([^"]*)\)"/', $html, $m);
        expect(implode(' ', $m[1]))->toContain('\u0027);alert(1);')->not->toContain('&#039;');
    }
});

it('gerencia no se asciende a administrador ni toca cuentas de administración', function () {
    $gerente = ($this->con)('GERENTE');
    $admin = ($this->con)('ADMIN', ['password' => Hash::make('original123')]);
    $datos = fn (User $u, array $x = []) => $x + ['name' => $u->name, 'username' => $u->username, 'role' => $u->role, 'is_active' => 1];

    $this->actingAs($gerente)->put(route('users.update', $gerente), $datos($gerente, ['role' => 'ADMIN']))->assertSessionHasErrors('role');
    $this->put(route('users.update', $admin), $datos($admin, ['role' => 'MOZO', 'password' => 'Nueva12345', 'password_confirmation' => 'Nueva12345']))->assertForbidden();
    $this->delete(route('users.destroy', $admin))->assertForbidden();

    $h = ($this->token)($gerente);
    $this->patchJson("/api/users/{$gerente->id}", ['role' => 'ADMIN'], $h)->assertStatus(422);
    $this->patchJson("/api/users/{$admin->id}", ['password' => 'Nueva12345'], $h)->assertForbidden();
    $this->deleteJson("/api/users/{$admin->id}", [], $h)->assertForbidden();

    expect($gerente->fresh()->role)->toBe('GERENTE')->and(Hash::check('original123', $admin->fresh()->password))->toBeTrue();
});

it('gerencia sigue activando y editando al resto del equipo', function () {
    $mozo = ($this->con)('MOZO', ['is_active' => false]);
    $this->actingAs(($this->con)('GERENTE'))->put(route('users.update', $mozo), ['name' => 'Leo', 'username' => $mozo->username, 'role' => 'CAJERO', 'is_active' => 1])
        ->assertSessionHasNoErrors();
    expect($mozo->fresh()->role)->toBe('CAJERO')->and((bool) $mozo->fresh()->is_active)->toBeTrue();
});

it('en la app la matriz de permisos y el alta de cajas son sólo de administración', function () {
    foreach (['GERENTE' => 403, 'CAJERO' => 403, 'ADMIN' => 201] as $rol => $esperado) {
        $h = ($this->token)(($this->con)($rol));
        $this->postJson('/api/cash/registers', ['name' => 'Caja '.$rol, 'is_active' => true], $h)->assertStatus($esperado);
        $this->postJson('/api/permissions/role', ['role' => 'MOZO', 'permissions' => ['orders.view' => true]], $h)->assertStatus($esperado === 403 ? 403 : 200);
    }
});

it('una cuenta dada de baja pierde la sesión en el acto', function () {
    $mozo = ($this->con)('MOZO');
    $this->actingAs($mozo)->get(route('orders.index'))->assertOk();
    $mozo->update(['is_active' => false]);
    $this->get(route('orders.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('el login web frena los intentos repetidos', function () {
    foreach (range(1, 10) as $i) {
        $this->post(route('login'), ['username' => 'x', 'password' => 'y'])->assertStatus(302);
    }
    $this->post(route('login'), ['username' => 'x', 'password' => 'y'])->assertStatus(429);
});

it('registrarse con el nombre de otra persona no da acceso a su ficha', function () {
    $ficha = Contact::create(['restaurant_id' => $this->r->id, 'kind' => 'EMPRENDEDOR', 'name' => 'Ana Real', 'phone' => '555']);
    $emp = Entrepreneur::create(['restaurant_id' => $this->r->id, 'contact_id' => $ficha->id, 'business_name' => 'Dulces Ana', 'is_active' => true]);

    $this->post(route('register'), ['name' => 'Ana Real', 'username' => 'otra1', 'password' => 'Password123', 'password_confirmation' => 'Password123', 'role' => 'EMPRENDEDOR'])
        ->assertSessionHasNoErrors();

    expect(User::where('username', 'otra1')->exists())->toBeTrue()
        ->and($ficha->fresh()->user_id)->toBeNull()->and($emp->fresh()->user_id)->toBeNull();
});

it('dos personas que comparten teléfono son dos contactos', function () {
    $s = app(ContactService::class);
    $sofia = $s->findOrCreate($this->r->id, 'Sofía Pérez', null, '1155', 'ALUMNO');
    expect($s->findOrCreate($this->r->id, 'Tomás Pérez', null, '1155', 'ALUMNO')->id)->not->toBe($sofia->id)
        ->and($s->findOrCreate($this->r->id, 'sofia perez', null, '1155', 'ALUMNO')->id)->toBe($sofia->id)
        ->and($s->findOrCreate($this->r->id, 'Sofía', null, '1155', 'ALUMNO')->id)->toBe($sofia->id);
});

it('el mozo no ajusta stock desde el listado unificado', function () {
    $p = Product::factory()->create(['restaurant_id' => $this->r->id, 'has_stock' => true, 'is_active' => true, 'type' => 'INSUMO']);
    $this->actingAs(($this->con)('MOZO'))->post('/stock/espacio/movimiento', ['product_id' => $p->id, 'type' => 'AJUSTE', 'quantity' => 0])
        ->assertSessionHasErrors('type');
});

it('el profe no ve la rentabilidad de los talleres', function () {
    $org = communityOrg();
    $this->actingAs(orgUser($org, 'PROFESOR'))->get(route('workshops.rentabilidad'))->assertForbidden();
    $this->actingAs(orgUser($org, 'COORDINADOR'))->get(route('workshops.rentabilidad'))->assertOk();
});
