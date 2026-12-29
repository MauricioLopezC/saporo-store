<?php

namespace Database\Factories\Inventory;

use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductStock>
 */
class ProductStockFactory extends Factory
{
    protected $model = ProductStock::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'branch_id' => Branch::factory(),
            'stock' => fake()->numberBetween(0, 500),
            'min_stock' => fake()->numberBetween(0, 20),
            'location' => null,
        ];
    }
}
