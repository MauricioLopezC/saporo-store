<?php

namespace Database\Factories\Inventory;

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\StockMovement;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    protected $model = StockMovement::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $previousStock = fake()->numberBetween(50, 500);
        $quantity = fake()->numberBetween(1, 50);
        /** @var StockMovementType $type */
        $type = fake()->randomElement([
            StockMovementType::In,
            StockMovementType::Out,
            StockMovementType::Adjustment,
        ]);
        $delta = $type->isNegative() ? -$quantity : $quantity;
        $currentStock = $previousStock + $delta;

        return [
            'product_id' => Product::factory(),
            'branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'type' => $type,
            'quantity' => $quantity,
            'delta' => $delta,
            'previous_stock' => $previousStock,
            'current_stock' => $currentStock,
            'reason' => fake()->optional()->sentence(),
            'reason_code' => StockMovementReason::Other,
            'reference_type' => null,
            'reference_id' => null,
        ];
    }
}
