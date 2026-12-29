<?php

namespace Database\Factories\CashRegister;

use App\Enums\CashRegisterStatus;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashRegister;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashRegister>
 */
class CashRegisterFactory extends Factory
{
    protected $model = CashRegister::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'opened_by_user_id' => User::factory(),
            'closed_by_user_id' => null,
            'status' => CashRegisterStatus::Open,
            'opening_amount' => 1000.00,
            'expected_closing_amount' => null,
            'actual_closing_amount' => null,
            'difference' => null,
            'opened_at' => now(),
            'closed_at' => null,
            'notes' => null,
        ];
    }

    public function closed(float $expected = 1000.00, float $actual = 1000.00): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CashRegisterStatus::Closed,
            'closed_by_user_id' => User::factory(),
            'expected_closing_amount' => $expected,
            'actual_closing_amount' => $actual,
            'difference' => round($actual - $expected, 2),
            'closed_at' => now(),
        ]);
    }
}
