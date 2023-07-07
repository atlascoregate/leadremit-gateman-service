<?php

namespace Tests\Feature;

use App\Enums\ErrorCode;
use Tests\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestHelperTrait;

class AvailabilityControllerTest extends TestCase
{
    use TestHelperTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->merchantSetup();
    }

    public function test_bin_is_provided(): void
    {
        $payload = [];

        $response = $this->postJson('/api/check', $payload, $this->headers);

        $response->assertStatus(422)
            ->assertExactJson([
                "status"  => false,
                "code"    => ErrorCode::INPUT_VALIDATION,
                "message" => "The bin field is required."
            ]);
    }

    public function test_bin_is_numeric(): void
    {
        $payload = [
            "bin" => "notnumeric"
        ];

        $response = $this->postJson('/api/check', $payload, $this->headers);

        $response->assertStatus(422)
            ->assertExactJson([
                "status"  => false,
                "code"    => ErrorCode::INPUT_VALIDATION,
                "message" => "The bin field must be a number.",
            ]);
    }

    public function test_implementation_available(): void
    {

        $mock_bin = fake()->numberBetween(10000, 99999);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response([
                "country" => "NIGERIA",
                "country-code" => "NG",
                "card-brand" => "MASTERCARD",
                "issuer" => "FIRST CITY MONUMENT BANK PLC",
                "valid" => true,
                "card-type" => "DEBIT",
            ], 200, [])
        ]);

        $payload = [
            "bin" => $mock_bin
        ];

        $response = $this->postJson('/api/check', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertExactJson([
                "status" => true,
                "message" => "Request successful",
                "data" => [
                    "available" => true
                ]
            ]);
    }

    public function test_implementation_unavailable(): void
    {

        $mock_bin = fake()->numberBetween(10000, 99999);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response([
                "country" => "",
                "country-code" => "",
                "card-brand" => "",
                "issuer" => "",
                "valid" => false,
                "card-type" => "",
            ], 200, [])
        ]);

        $payload = [
            "bin" => $mock_bin
        ];

        $response = $this->postJson('/api/check', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertExactJson([
                "status" => true,
                "message" => "Request successful",
                "data" => [
                    "available" => false
                ]
            ]);
    }
}
