<?php

namespace Tests\Feature\Api\Base;

use App\Enums\ErrorCode;
use Tests\TestCase;
use App\Traits\HashTrait;
use App\Models\Transaction;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ChargeControllerBaseTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_merchant_reference_is_unique()
    {
        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();;
        $amount_base         = 1000;
        $merchant_uuid       = fake()->uuid();

        Transaction::factory()->create([
            'merchant_reference' => $merchant_reference,
            'merchant_uuid'      => $merchant_uuid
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
            "metadata"      => [
                "hello"     => "world"
            ],

        ];

        $response = $this->postJson('/api/charge', $payload);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"  => false,
                "code"    => ErrorCode::NON_UNIQUE_REFERENCE,
                "message" => "Reference is not unique"
            ]);
    }

    public function test_invalid_request_payload()
    {
        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $valid_request_payload = [
                "merchant_uuid" => fake()->uuid(),
                "cbn_code"      => "033",
                "reference"     => md5(uniqid() . time()),
                "amount"        => 1000,
                "pan"           => "5178681000000002",
                "narration"     => fake()->sentence(),
                "cvv"           => "000",
                "expiry_month"  => "05",
                "expiry_year"   => "30",
                "metadata"      => [
                    "hello"     => "world"
                ],
            ];

        $payload_mappings = [
                "merchant_uuid" => [
                    ["", "The merchant uuid field is required."],
                    ["notvalid", "The merchant uuid field must be a valid UUID."]
                ],
                "reference" => [
                    ["", "The reference field is required."]
                ],
                "amount" => [
                    ["", "The amount field is required."],
                    ["invalid", "The amount field must be a number."],
                    ["-1", "The amount field must be greater than 0."]
                ],
                "pan" => [
                    ["", "The pan field is required."]
                ],
                "narration" => [
                    ["", "The narration field is required."]
                ],
                "cvv" => [
                    ["", "The cvv field is required."],
                    ["invalid", "The cvv field must be a number."]
                ],
                "expiry_month" => [
                    ["", "The expiry month field is required."]
                ],
                "expiry_year" => [
                    ["", "The expiry year field is required."]
                ]
            ];

        foreach ($payload_mappings as $key => $value) {
            foreach ($value as $item) {
                $payload = $valid_request_payload;
                $payload[$key] = $item[0];
                $this->assertInvalidRequestPayload($payload, $item[1]);
            }
        }
    }

    private function assertInvalidRequestPayload(array $payload, string $message): void
    {
        $response = $this->postJson('/api/charge', $payload);

        $response->assertStatus(422)
        ->assertExactJson([
            'status'  => false,
            'message' => $message,
            'code'    => ErrorCode::INPUT_VALIDATION
        ]);
    }


}
