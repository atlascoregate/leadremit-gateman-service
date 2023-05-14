<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Refund>
 */
class RefundFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid'                  => fake()->uuid(),
            'merchant_uuid'         => fake()->uuid(),
            'transaction_reference' => fake()->uuid(),
            'amount'                => 10000 // NGN100
        ];
    }
}
