<?php

use App\Core\ApiResponse;
use App\Models\Category;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\MensajeError;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Altas por la API (repositorios PDO): la fecha usa la hora de la app, igual que la web.
 * Errores: los de base de datos no llegan al cliente; los de negocio sí.
 */
beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    $this->category = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);
    User::factory()->create([
        'restaurant_id' => $this->restaurant->id, 'username' => 'hora_admin',
        'password' => bcrypt('password123'), 'role' => 'ADMIN', 'is_active' => true,
    ]);
});

it('el producto creado por la API guarda la hora de la aplicación', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(21, 15, 0));
    $token = $this->postJson('/api/auth/login', ['username' => 'hora_admin', 'password' => 'password123'])->json('data.access_token');

    $id = $this->withHeaders(['Authorization' => 'Bearer '.$token])->postJson('/api/products', [
        'name' => 'Fernet con coca', 'type' => 'PRODUCT', 'category_id' => $this->category->id,
        'price' => 5000, 'has_stock' => false, 'is_active' => true,
    ])->assertCreated()->json('data.id');

    $creado = DB::table('products')->where('id', $id)->first(['created_at', 'updated_at']);
    expect(substr((string) $creado->created_at, 0, 16))->toBe('2026-12-20 21:15')
        ->and(substr((string) $creado->updated_at, 0, 16))->toBe('2026-12-20 21:15');
});

it('no muestra el detalle de un error de base de datos, pero sí el de una regla de negocio', function () {
    $sql = new QueryException('mysql', 'insert into products ...', [], new PDOException('SQLSTATE[23000]: tabla products'));

    expect(MensajeError::seguro($sql))->toBe(MensajeError::GENERICO)
        ->and(MensajeError::seguro(new InvalidArgumentException('Stock insuficiente')))->toBe('Stock insuficiente');

    $resp = ApiResponse::fromException($sql, 422, 'CREATE_ERROR');
    expect($resp->getStatusCode())->toBe(500)
        ->and($resp->getData(true)['message'])->not->toContain('SQLSTATE');
    expect(ApiResponse::fromException(new RuntimeException('Caja cerrada'), 422, 'X')->getData(true)['message'])->toBe('Caja cerrada');
});
