<?php

namespace Database\Factories;

use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashRegisterSession>
 */
class CashRegisterSessionFactory extends Factory
{
    protected $model = CashRegisterSession::class;

    public function definition(): array
    {
        $restaurant = Restaurant::factory();

        return [
            'restaurant_id' => $restaurant,
            'cash_register_id' => CashRegister::factory()->state(fn (array $attrs) => ['restaurant_id' => $attrs['restaurant_id']]),
            'user_id' => User::factory()->state(fn (array $attrs) => ['restaurant_id' => $attrs['restaurant_id']]),
            'initial_amount' => 0,
            'status' => 'ABIERTA',
            'opened_at' => now(),
        ];
    }
}
