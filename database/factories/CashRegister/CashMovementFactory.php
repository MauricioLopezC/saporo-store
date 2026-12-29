<?php

namespace Database\Factories\CashRegister;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Models\CashRegister\CashMovement;
use App\Models\CashRegister\CashRegister;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashMovement>
 */
class CashMovementFactory extends Factory
{
    protected $model = CashMovement::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cash_register_id' => CashRegister::factory(),
            'user_id' => User::factory(),
            'type' => CashMovementType::Income,
            'payment_method' => PaymentMethod::Cash,
            'amount' => fake()->randomFloat(2, 10, 500),
            'sale_id' => null,
            'description' => fake()->sentence(4),
        ];
    }
}
