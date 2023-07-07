<?php

namespace Tests\Feature\Uba;

use Tests\TestCase;
use App\Traits\HashTrait;
use App\Models\Transaction;
use Illuminate\Support\Str;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestHelperTrait;

class UbaConfirmControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->merchantSetup();
    }

    public function test_confirm_transaction_ok()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);
        $card_token          = "TK_" . Str::random(20);
        $bin                 = "542321";
        $last4               = "2321";

        Transaction::factory()->create([
            'merchant_reference' => $merchant_reference,
            'merchant_uuid'      => $this->merchant->uuid,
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

        $response = $this->postJson('/api/confirm', $payload, $this->headers);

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

        $transaction = Transaction::getMerchantTransaction($this->merchant->uuid, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertNotNull($transaction->identifier_ref);
        $this->assertNull($transaction->error_message);
    }
  
}
