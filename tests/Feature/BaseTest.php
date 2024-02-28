<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Traits\HashTrait;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestHelperTrait;

class BaseTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->merchantSetup();
    }

    public function test_merchant_reference_is_unique()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;

        Transaction::factory()->create([
            'merchant_reference' => $merchant_reference,
            'merchant_id'        => $this->merchant->id
        ]);

        $payload = [
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "currency"      => "NGN",
            "pan"           => "5178681000000002",
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => [
                "hello"     => "world"
            ],
            "device_information" => json_encode([
                "hello" => "world"
            ]),
        ];

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"  => false,
                "message" => sprintf("Reference %s is not unique.", $merchant_reference)
            ]);
    }

    public function test_invalid_request_payload()
    {
        $valid_request_payload = [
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
            "device_information" => [],
            "currency"      => "NGN"
        ];

        $payload_mappings = [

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
            "currency" => [
                ["", "The currency field is required."]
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
        $response = $this->postJson('/api/initiate', $payload, $headers);

        $response->assertStatus(422)
            ->assertExactJson([
                'status'  => false,
                'message' => $message,
            ]);
    }
}
