<?php

namespace Database\Factories;

use App\Enums\DcrProvider;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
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
            'uuid'                      => fake()->uuid(),
            'merchant_id'               => fake()->uuid(),
            'parent_id'                 => null,
            'reference'                 => md5(uniqid() . time()),
            'merchant_reference'        => md5(uniqid() . time()),
            'identifier_ref'            => md5(uniqid() . time()),
            'status'                    => TransactionStatus::INITIATED,
            'type'                      => TransactionType::COLLECTION,
            'amount'                    => fake()->numberBetween(100000, 1000000),
            'bin'                       => fake()->numberBetween(100000, 999999),
            'last4'                     => fake()->numberBetween(1000, 9999),
            'expiry_month'              => 0 . fake()->numberBetween(1, 9),
            'expiry_year'               => fake()->numberBetween(30, 99),
            'card_issuer'               => "",
            'card_brand'                => "",
            'card_type'                 => "",
            'card_country_code'         => "",
            'narration'                 => fake()->sentence,
            'metadata'                  => json_encode([]),
            'local_metadata'            => json_encode([]),
            'provider'                  => DcrProvider::PAYSTACK,
            'requires_otp_confirmation' => false,
            'requires_pin'              => false,
            'has_refund'                => false,
            'gateway_message'           => null,
            'environment'               => currentEnvironment(),
        ];
    }
}
