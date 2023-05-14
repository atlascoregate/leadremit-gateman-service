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

class ConfirmControllerBaseTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }


    public function test_invalid_request_payload()
    {
        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $valid_request_payload = [
            "merchant_uuid" => fake()->uuid(),
            "reference"     => md5(uniqid() . time()),
            "token"         => "123456"
        ];

        $payload_mappings = [
            "merchant_uuid" => [
                ["", "The merchant uuid field is required."],
                ["notvalid", "The merchant uuid field must be a valid UUID."]
            ],
            "reference" => [
                ["", "The reference field is required."]
            ],
            "token" => [
                ["", "The token field is required."]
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
        $response = $this->postJson('/api/confirm', $payload);

        $response->assertStatus(422)
            ->assertExactJson([
                'status'  => false,
                'message' => $message,
                'code'    => ErrorCode::INPUT_VALIDATION
            ]);
    }
}
