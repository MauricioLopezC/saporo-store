<?php

namespace Database\Factories\Catalog;

use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceChange>
 */
class PriceChangeFactory extends Factory
{
    protected $model = PriceChange::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $previousPrice = fake()->randomFloat(2, 10, 5000);
        $percentage = fake()->randomFloat(2, -20, 30);
        $newPrice = max(0, round($previousPrice * (1 + ($percentage / 100)), 2));

        return [
            'product_id' => Product::factory(),
            'user_id' => User::factory(),
            'previous_price' => $previousPrice,
            'new_price' => $newPrice,
            'previous_cost' => null,
            'new_cost' => null,
            'percentage' => $percentage,
            'reason' => fake()->optional()->sentence(4),
            'batch_id' => fake()->optional()->uuid(),
        ];
    }
}
