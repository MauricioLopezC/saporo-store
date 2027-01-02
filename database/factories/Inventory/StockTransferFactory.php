<?php

namespace Database\Factories\Inventory;

use App\Models\Branches\Branch;
use App\Models\Inventory\StockTransfer;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockTransfer>
 */
class StockTransferFactory extends Factory
{
    protected $model = StockTransfer::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transfer_number' => sprintf('TRF-%06d', fake()->unique()->numberBetween(1, 999999)),
            'from_branch_id' => Branch::factory(),
            'to_branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
