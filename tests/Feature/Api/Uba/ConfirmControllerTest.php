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
            'amount'             => $amount_unit,
            'provider_cbn_code'  => "033"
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

  
}
