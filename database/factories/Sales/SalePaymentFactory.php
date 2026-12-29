<?php

namespace Database\Factories\Sales;

use App\Enums\PaymentMethod;
use App\Models\Sales\Sale;
use App\Models\Sales\SalePayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalePayment>
 */
class SalePaymentFactory extends Factory
{
    protected $model = SalePayment::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = fake()->randomFloat(2, 10, 5000);

        return [
            'sale_id' => Sale::factory(),
            'payment_method' => PaymentMethod::Cash,
            'amount' => $amount,
            'amount_tendered' => null,
            'reference' => null,
        ];
    }

    public function cash(float $amount, ?float $amountTendered = null): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_method' => PaymentMethod::Cash,
            'amount' => $amount,
            'amount_tendered' => $amountTendered,
            'reference' => null,
        ]);
    }

    public function method(PaymentMethod $method, float $amount, ?string $reference = null): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_method' => $method,
            'amount' => $amount,
            'amount_tendered' => null,
            'reference' => $reference,
        ]);
    }
}
