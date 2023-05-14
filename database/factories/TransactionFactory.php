<?php

namespace Database\Factories;

use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionChannel;
use App\Enums\TransactionProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'merchant_uuid' => fake()->uuid(),
            'status' => TransactionStatus::INITIATED,
            'amount' => fake()->numberBetween(100000, 1000000),
            'reference' => md5(uniqid() . time()),
            'identifier_ref' => md5(uniqid() . time()),
            'merchant_reference' => md5(uniqid() . time()),
            'bin' => fake()->numberBetween(100000, 999999),
            'last4' => fake()->numberBetween(1000, 9999),
            'expiry_month' => fake()->numberBetween(1, 12),
            'expiry_year' => fake()->numberBetween(30, 99),
            'metadata' => json_encode([]),
            'local_metadata' => json_encode([]),
            'provider' => TransactionProvider::UBA,
            'provider_cbn_code' => fake()->numberBetween(100, 999),
            'type' => TransactionType::COLLECTION,
            'channel' => TransactionChannel::CARD,
            'requires_confirmation' => false,
            'error_message' => ''
        ];
    }
}
