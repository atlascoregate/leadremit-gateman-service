<?php

namespace Tests\Feature\Api\Uba;

use Tests\TestCase;
use App\Enums\ErrorCode;
use App\Traits\HashTrait;
use App\Models\Transaction;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use App\Enums\TransactionStatus;
use App\Enums\TransactionProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\ConfirmInterface;

class ConfirmControllerTest extends TestCase implements ConfirmInterface
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_can_confirm_transaction_successfully()
    {

        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);
        $card_token          = "TK_" . Str::random(20);
        $bin                 = "542321";
        $last4               = "2321";

        Transaction::factory()->create([
            'merchant_reference' => $merchant_reference,
            'merchant_uuid'      => $merchant_uuid,
            'identifier_ref'     => $provider_identifier,
            'status'             => TransactionStatus::PROCESSING,
            'bin'                => $bin,
            'last4'              => $last4,
            'amount'             => $amount_unit
        ]);

        Http::fake([
            'onuscards.ubagroup.com/api/validate' => Http::response([
                "response"                       => [
                    "response_code"              => "00",
                    "response_message"           => "Approved",
                    "reference"                  => $merchant_reference,
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => $provider_identifier,
                    "amount"                     => $amount_unit,
                    "metadata"                   => [
                        "hello"                  => "world",
                    ],
                    "card_token"                 => $card_token
                ]
            ], 200, [])
        ]);

        $payload = [
            "merchant_uuid" => $merchant_uuid,
            "reference"     => $merchant_reference,
            "token"         => "123456"
        ];

        $response = $this->postJson('/api/confirm', $payload);

        $response->assertStatus(200)
            ->assertExactJson([
                "status"  => true,
                "message" => "Confirmation successful"
            ]);

        $this->assertDatabaseHas('transactions', [
            'merchant_reference'  => $merchant_reference,
            'status'              => TransactionStatus::SUCCESS,
            'identifier_ref'      => $provider_identifier,
            'amount'              => $amount_unit,
            'bin'                 => $bin,
            'last4'               => $last4,
            'authorization_token' => $card_token
        ]);
    }

    public function test_can_handle_failure_scenerio_gracefully()
    {

        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );
        #handle
    }

    // public function test_can_handle_failure_scenerio_gracefully()
    // {



    //     Passport::actingAsClient(
    //         Client::factory()->create(),
    //         ['api_only']
    //     );

    //     $merchant_reference  = $this->genUniqRef();
    //     $amount_base         = 1000;
    //     $merchant_uuid       = fake()->uuid();

    //     $gateway_failure_message = "Error occured while processing your request";

    //     Http::fake([
    //         'onuscards.ubagroup.com/*' => Http::response([
    //             "response"                       => [
    //                 "response_code"              => "XX",
    //                 "response_message"           => $gateway_failure_message,
    //                 "reference"                  => "458a0a71c9b9c2b9ead914694c7db7e0",
    //                 "retrieval_reference_number" => "UNAVAILABLE.",
    //                 "transaction_number"         => 48465,
    //                 "amount"                     => 60000,
    //                 "metadata"                   => [],
    //                 "card_token"                 => null
    //             ]

    //         ], 200, [])
    //     ]);

    //     $payload = [
    //         "merchant_uuid" => $merchant_uuid,
    //         "reference"     => $merchant_reference,
    //         "amount"        => $amount_base,
    //         "pan"           => "5178681000000002",
    //         "narration"     => fake()->sentence(),
    //         "cvv"           => "000",
    //         "expiry_month"  => "05",
    //         "expiry_year"   => "30",
    //         "metadata"      => [],
    //         "hello"         => "world"
    //     ];

    //     $response = $this->postJson('/api/charge', $payload);

    //     $response->assertStatus(400)
    //         ->assertExactJson([
    //             "status"                    => false,
    //             "message"                   => $gateway_failure_message,
    //             "code"                      => ErrorCode::CHARGE_ERROR
    //         ]);

    //     $transaction = Transaction::where('merchant_reference', $merchant_reference)->first();

    //     $this->assertEquals($gateway_failure_message, $transaction->error_message);
    //     $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
    // }
}
