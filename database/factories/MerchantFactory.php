<?php

namespace Database\Factories;

use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Merchant>
 */
class MerchantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            "name"        => fake()->name(),
            "merchant_id" => random_int(1000000000, 9999999999),
            "api_key"     => bcrypt("CtlZUv5GecANhJwo524079ORpLxvkq9VVpqVA11xk2TcQPNeLM9NzGAwwRmq")
        ];
    }
}
