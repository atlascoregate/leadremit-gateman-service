<?php

namespace Tests\Feature\Base;

use Tests\TestCase;
use App\Enums\ErrorCode;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Traits\HashTrait;
use Tests\TestHelperTrait;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class RefundControllerBaseTest extends TestCase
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
            "tranx_reference" => fake()->uuid(),
            "reference"       => md5(uniqid() . time()),
            "amount"          => "123456",
            "metadata"        => json_encode([
                "reason" => "Changed my mind! deal with it"
            ])
        ];



        $payload_mappings = [
            "tranx_reference" => [
                ["", "The tranx reference field is required."]
            ],
            "reference" => [
                ["", "The reference field is required."]
            ],
            "amount" => [
                ["", "The amount field is required."],
                ["invalid", "The amount field must be a number."],
                ["-1", "The amount field must be greater than 0."],
                [0, "The amount field must be greater than 0."]
            ]
        ];


        foreach ($payload_mappings as $key => $value) {
            foreach ($value as $item) {
                $payload = $valid_request_payload;
                $payload[$key] = $item[0];
                $this->assertInvalidRequestPayload($payload, $item[1], $this->headers);
            }
        }
    }

    private function assertInvalidRequestPayload(array $payload, string $message, array $headers): void
    {
        $response = $this->postJson('/api/refund', $payload, $headers);

        $response->assertStatus(422)
            ->assertExactJson([
                'status'  => false,
                'message' => $message,
                'code'    => ErrorCode::INPUT_VALIDATION
            ]);
    }

    public function test_merchant_reference_is_unique()
    {

        $transaction = Transaction::factory()->create([
            'merchant_reference' => $this->genUniqRef(),
            'merchant_uuid'      => $this->merchant->uuid
        ]);

        $payload = [
            "tranx_reference" => $transaction->merchant_reference,
            "reference"       => $transaction->merchant_reference,
            "amount"          => "50000",
            "metadata"        => json_encode([
                "reason" => "Changed my mind! deal with it"
            ])

        ];

        $response = $this->postJson('/api/refund', $payload, $this->headers);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"  => false,
                "code"    => ErrorCode::NON_UNIQUE_REFERENCE,
                "message" => sprintf("Reference %s is not unique", $transaction->merchant_reference)
            ]);
    }

    public function test_no_refund_of_refund()
    {
        $transaction = Transaction::factory()->create([
            'merchant_reference' => $this->genUniqRef(),
            'merchant_uuid'      => $this->merchant->uuid,
            'type' => TransactionType::REFUND
        ]);

        $payload = [
            "tranx_reference" => $transaction->merchant_reference,
            "reference"       => $this->genUniqRef(),
            "amount"          => "50000",
            "metadata"        => json_encode([
                "reason" => "Changed my mind! deal with it"
            ])
        ];

        $response = $this->postJson('/api/refund', $payload, $this->headers);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"  => false,
                "code"    => ErrorCode::REFUND_OF_REFUND,
                "message" => "No refund of refund"
            ]);
    }

    public function test_transaction_was_successful_before_refund() {

        $transaction = Transaction::factory()->create([
            'merchant_reference' => $this->genUniqRef(),
            'merchant_uuid'      => $this->merchant->uuid,
            'status'             => TransactionStatus::PROCESSING
        ]);

        $payload = [
            "tranx_reference" => $transaction->merchant_reference,
            "reference"       => $this->genUniqRef(),
            "amount"          => "50000",
            "metadata"        => json_encode([
                "reason" => "Changed my mind! deal with it"
            ])
        ];

        $response = $this->postJson('/api/refund', $payload, $this->headers);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"  => false,
                "code"    => ErrorCode::REFUND_ERROR,
                "message" => "Unable to process refund"
            ]);
    }

    public function test_refundAmountIsValidated() {

        $transaction = Transaction::factory()->create([
            'merchant_reference' => $this->genUniqRef(),
            'merchant_uuid'      => $this->merchant->uuid,
            'status'             => TransactionStatus::SUCCESS
        ]);

        Transaction::factory()->create([
            'merchant_reference' => $this->genUniqRef(),
            'merchant_uuid'      => $this->merchant->uuid,
            'type'               => TransactionType::REFUND
        ]);


        $payload = [
            "tranx_reference" => $transaction->merchant_reference,
            "reference"       => $this->genUniqRef(),
            "amount"          => "50000",
            "metadata"        => json_encode([
                "reason" => "Changed my mind! deal with it"
            ])
        ];

        $response = $this->postJson('/api/refund', $payload, $this->headers);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"  => false,
                "code"    => ErrorCode::REFUND_ERROR,
                "message" => "Unable to process refund"
            ]);

    }
}
