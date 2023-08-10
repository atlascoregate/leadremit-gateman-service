<?php

namespace Tests\Feature\Base;

use Tests\TestCase;
use App\Enums\ErrorCode;
use App\Models\Merchant;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Enums\ExpectingType;
use Tests\TestHelperTrait;
use App\Models\Transaction;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class SubmitPinControllerBaseTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->merchantSetup();
    }


    public function test_invalid_request_payload()
    {
        $valid_request_payload = [
            "reference"     => md5(uniqid() . time()),
            "pin"        => 1000,
        ];

        $payload_mappings = [

            "reference" => [
                ["", "The reference field is required."]
            ],
            "pin" => [
                ["", "The pin field is required."],
            ],

        ];

        foreach ($payload_mappings as $key => $value) {
            foreach ($value as $item) {
                $payload = $valid_request_payload;
                $payload[$key] = $item[0];
                $this->assertInvalidRequestPayload($payload, $item[1], $this->headers);
            }
        }
    }

    private function assertInvalidRequestPayload(array $payload, string $message, $headers): void
    {
        $response = $this->postJson('/api/submit-pin', $payload, $headers);

        $response->assertStatus(422)
            ->assertExactJson([
                'status'  => false,
                'message' => $message,
            ]);
    }

    public function test_transaction_must_be_in_a_processing_state()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::SUCCESS,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'expecting'          => ExpectingType::SEND_PIN
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "0000",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(400)
            ->assertJson([
                "status" => false,
                "message" => 'Transaction status has changed. Initiate a new transaction.',
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(ExpectingType::SEND_PIN, $transaction->expecting);
    }

    public function test_transaction_must_be_expecting_pin()
    {
        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'expecting'          => NULL
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "0000",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(400)
            ->assertJson([
                "status" => false,
                "message" => 'Unable to process transaction.',
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals(null, $transaction->expecting);
    }
}
