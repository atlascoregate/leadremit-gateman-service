<?php

namespace Tests\Feature\Api\Uba;

use App\Enums\ErrorCode;
use App\Enums\TransactionProvider;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use Tests\TestCase;
use App\Traits\HashTrait;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\ChargeInterface;

class ChargeControllerTest extends TestCase implements ChargeInterface
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_can_charge_card_successfully()
    {
        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);
        

        Http::fake([
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "response"                       => [
                    "response_code"              => "V0",
                    "response_message"           => "Press the white button on your UBA token and type the transaction code generated",
                    "reference"                  => $merchant_reference,
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => $provider_identifier,
                    "amount"                     => $amount_unit,
                    "metadata"                   => [
                        "hello"                  => "world",
                    ],
                    "card_token"                 => null
                ]
            ], 200, [])
        ]);

        $payload = [
            "merchant_uuid" => $merchant_uuid,
            "cbn_code"      => "033",
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => "5178681000000002",
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => [],
            "hello"         => "world"
        ];

        $response = $this->postJson('/api/charge', $payload);

        $response->assertStatus(200)
            ->assertExactJson([
                "status"                    => true,
                "message"                   => "Charge Attempted",
                "data"                      => [
                    "status"                => "success",
                    "requires_confirmation" => true,
                    "message"               => "Press the white button on your UBA token and type the transaction code generated",
                    "reference"             => $merchant_reference,
                    "provider"              => TransactionProvider::UBA
                ]
            ]);

        $this->assertDatabaseHas('transactions', [
            'merchant_reference' => $merchant_reference,
            'status'             => TransactionStatus::PROCESSING,
            'identifier_ref'     => $provider_identifier,
            'amount'             => $amount_unit,
            'bin'                => '517868',
            'last4'              => '0002'
        ]);
    }

    public function test_can_handle_failure_scenerio_gracefully()
    {

        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $merchant_uuid       = fake()->uuid();

        $gateway_failure_message = "Error occured while processing your request";

        Http::fake([
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "response"                       => [
                    "response_code"              => "XX",
                    "response_message"           => $gateway_failure_message,
                    "reference"                  => "458a0a71c9b9c2b9ead914694c7db7e0",
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => 48465,
                    "amount"                     => 60000,
                    "metadata"                   => [],
                    "card_token"                 => null
                ]

            ], 200, [])
        ]);

        $payload = [
            "merchant_uuid" => $merchant_uuid,
            "cbn_code"      => "033",
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => "5178681000000002",
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => [],
            "hello"         => "world"
        ];

        $response = $this->postJson('/api/charge', $payload);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"                    => false,
                "message"                   => $gateway_failure_message,
                "code"                      => ErrorCode::CHARGE_ERROR
            ]);

        $transaction = Transaction::where('merchant_reference', $merchant_reference)->first();

        $this->assertEquals($gateway_failure_message, $transaction->error_message);
        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
    }
}
