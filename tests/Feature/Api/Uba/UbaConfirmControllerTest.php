<?php

namespace Tests\Feature\Api\Uba;

use Tests\TestCase;
use App\Models\Merchant;
use App\Traits\HashTrait;
use App\Models\Transaction;
use Illuminate\Support\Str;
use Tests\ConfirmInterface;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UbaConfirmControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_confirm_transaction_ok()
    {

        putenv('API_ENVIRONMENT=production');

        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant = Merchant::factory()->create();

        $headers = [
            'x-api-key'       => $merchant->live_key,
            'x-merchant-uuid' => $merchant->uuid
        ];


        $merchant_reference  = $this->genUniqRef();
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);
        $card_token          = "TK_" . Str::random(20);
        $bin                 = "542321";
        $last4               = "2321";

        Transaction::factory()->create([
            'merchant_reference' => $merchant_reference,
            'merchant_uuid'      => $merchant->uuid,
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

        $response = $this->postJson('/api/confirm', $payload, $headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Confirmation",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "message" => "successful",
                    "gateway_message" => "Approved"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($merchant->uuid, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertNotNull($transaction->identifier_ref);
        $this->assertNull($transaction->error_message);
    }

  
}
