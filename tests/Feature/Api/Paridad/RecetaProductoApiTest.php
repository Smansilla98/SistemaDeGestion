<?php

use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use App\Services\RecipeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    User::factory()->create(['restaurant_id' => $this->restaurant->id, 'role' => 'ADMIN', 'username' => 'receta_admin', 'password' => Hash::make('password123')]);
    $this->fernet = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Fernet', 'type' => 'PRODUCT', 'price' => 5000, 'serving_size' => 500]);
    $this->botella = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Fernet botella', 'type' => 'INSUMO', 'price' => 0, 'unit' => 'ml']);
    $this->coca = Product::factory()->create(['restaurant_id' => $this->restaurant->id, 'name' => 'Coca', 'type' => 'INSUMO', 'price' => 0, 'unit' => 'ml']);
    app(RecipeService::class)->addIngredient($this->fernet, $this->botella, null, 30.0);
    app(RecipeService::class)->addIngredient($this->fernet, $this->coca, 350);
});

it('el detalle del producto suma la receta sin romper el contrato (extras y variantes siguen)', function () {
    $token = $this->postJson('/api/auth/login', ['username' => 'receta_admin', 'password' => 'password123'])->json('data.access_token');

    $r = $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson("/api/products/{$this->fernet->id}")->assertOk()
        ->assertJsonPath('data.serving_size', 500)
        ->assertJsonStructure(['data' => ['id', 'name', 'extras', 'ingredients' => [['id', 'name', 'quantity', 'percentage', 'unit']]]]);

    $ingredients = collect($r->json('data.ingredients'))->keyBy('id');
    expect($ingredients[$this->botella->id])->toBe(['id' => $this->botella->id, 'name' => $this->botella->fresh()->name, 'quantity' => 150, 'percentage' => 30, 'unit' => 'ml'])
        ->and($ingredients[$this->coca->id]['quantity'])->toEqual(350)
        ->and($ingredients[$this->coca->id]['percentage'])->toBeNull();
});
