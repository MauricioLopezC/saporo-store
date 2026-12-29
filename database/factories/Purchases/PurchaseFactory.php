<?php

namespace Database\Factories\Purchases;

use App\Enums\PurchaseStatus;
use App\Models\Branches\Branch;
use App\Models\Purchases\Purchase;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    protected $model = Purchase::class;

    public function definition(): array
    {
        return [
            'purchase_number' => 'CMP-'.str_pad((string) fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'branch_id' => Branch::factory(),
            'supplier_id' => Supplier::factory(),
            'user_id' => User::factory(),
            'status' => PurchaseStatus::Draft,
            'invoice_number' => fake()->optional()->bothify('FC-A-####-########'),
            'total' => fake()->randomFloat(2, 1000, 100000),
            'notes' => fake()->optional()->sentence(),
            'received_at' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => PurchaseStatus::Draft,
            'received_at' => null,
        ]);
    }

    public function ordered(): static
    {
        return $this->state(fn () => [
            'status' => PurchaseStatus::Ordered,
            'received_at' => null,
        ]);
    }

    public function received(): static
    {
        return $this->state(fn () => [
            'status' => PurchaseStatus::Received,
            'received_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => PurchaseStatus::Cancelled,
            'received_at' => null,
        ]);
    }
}
