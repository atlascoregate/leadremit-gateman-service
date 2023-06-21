<?php

namespace Tests\Feature\Api\Base;

use Tests\TestCase;
use App\Enums\ErrorCode;
use App\Models\Merchant;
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

        $valid_request_payload = [
            "reference"     => md5(uniqid() . time()),
            "token"         => "123456"
        ];

        $payload_mappings = [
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
                $this->assertInvalidRequestPayload($payload, $item[1], $headers);
            }
        }
    }

    private function assertInvalidRequestPayload(array $payload, string $message, array $headers): void
    {
        $response = $this->postJson('/api/confirm', $payload, $headers);

        $response->assertStatus(422)
            ->assertExactJson([
                'status'  => false,
                'message' => $message,
                'code'    => ErrorCode::INPUT_VALIDATION
            ]);
    }
}
