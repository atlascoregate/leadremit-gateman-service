<?php

namespace Tests\Feature\Api\Uba;

use App\Enums\TransactionStatus;
use App\Models\Merchant;
use App\Models\Transaction;
use Tests\TestCase;
use App\Traits\HashTrait;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UbaChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    protected $uba_pan =  "5311651000000002";

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_charge_endpoint_ok()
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
        $amount_base         = 1000;
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);

        Http::fake(['neutrinoapi.net/bin-lookup' => Http::response([
                "country" => "NIGERIA",
                "country-code" => "NG",
                "card-brand" => "MASTERCARD",
                "issuer" => "UNITED BANK FOR AFRICA PLC",
                "valid" => true,
                "card-type" => "DEBIT",
            ], 200, []),
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "response"                       => [
                    "response_code"              => "V0",
                    "response_message"           => "Press the white button on your UBA token and type the transaction code generated",
                    "reference"                  => $merchant_reference,
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => $provider_identifier,
                    "amount"                     => $amount_unit,
                    "metadata"                   => [
                        "hello"                  => "world",
                    ],
                    "card_token"                 => null
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->uba_pan,
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => [
                "hello"     => "world"
            ],

        ];

        $response = $this->postJson('/api/charge', $payload, $headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "message" => "Charge request successful",
                    "gateway_message" => "Press the white button on your UBA token and type the transaction code generated",
                    "requires_confirmation" => true,
                    "transaction" => [
                        "status" => "processing",
                        "amount" => $amount_base,
                        "reference" => $merchant_reference,
                        "requires_confirmation" => true,
                        "provider" => "UBA",
                        "card" => [
                            "bin" => "531165",
                            "last4" => "0002",
                            "expiry_month" => "05",
                            "expiry_year" => "30"
                        ],
                        "metadata" => ["hello" => "world"],
                        "environment" => "Live"
                    ]
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($merchant->uuid, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertEquals("531165", $transaction->bin);
        $this->assertEquals("0002", $transaction->last4);

        $this->assertNotNull($transaction->identifier_ref);
        $this->assertNull($transaction->error_message);
    }

    public function test_uba_bad_request_response()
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
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "error" => [
                    "cause"    => "CONFLICT",
                    "messages" => ["Reference: \"custom_reference\" conflicts with an existing transaction"]
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->uba_pan,
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => []
        ];

        $response = $this->postJson('/api/charge', $payload, $headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "failed",
                    "reference" => $merchant_reference,
                    "message" => "An error occured while attempting charge",
                    "gateway_message" => "Reference: \"custom_reference\" conflicts with an existing transaction",
                    "requires_confirmation" => false,
                    "transaction" => [
                        "status" => "failed",
                        "amount" => $amount_base,
                        "reference" => $merchant_reference,
                        "requires_confirmation" => false,
                        "provider" => "UBA",
                        "card" => [
                            "bin" => "531165",
                            "last4" => "0002",
                            "expiry_month" => "05",
                            "expiry_year" => "30"
                        ],
                        "metadata" => [],
                        "environment" => "Live"
                    ]
                ]
            ]);

        $resp_content = json_decode($response->content());

        $transaction = Transaction::whereMerchantReference($resp_content->data->reference)->first();

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertEquals("Reference: \"custom_reference\" conflicts with an existing transaction", $transaction->error_message);

        $this->assertNull($transaction->identifier_ref);
    }

    public function test_uba_returns_non_success_response()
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
        $amount_base         = 1000;
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);

        $gateway_failure_message = "Error occured while processing your request";

        Http::fake([
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "response"                       => [
                    "response_code"              => "XX",
                    "response_message"           => $gateway_failure_message,
                    "reference"                  => "458a0a71c9b9c2b9ead914694c7db7e0",
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => 48465,
                    "amount"                     => 60000,
                    "metadata"                   => [],
                    "card_token"                 => null
                ]

            ], 200, [])
        ]);

        $payload = [
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->uba_pan,
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => []
        ];

        $response = $this->postJson('/api/charge', $payload, $headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "failed",
                    "reference" => $merchant_reference,
                    "message" => "Unable to complete charge",
                    "gateway_message" => $gateway_failure_message,
                    "requires_confirmation" => false,
                    "transaction" => [
                        "status" => "failed",
                        "amount" => $amount_base,
                        "reference" => $merchant_reference,
                        "requires_confirmation" => false,
                        "provider" => "UBA",
                        "card" => [
                            "bin" => "531165",
                            "last4" => "0002",
                            "expiry_month" => "05",
                            "expiry_year" => "30"
                        ],
                        "metadata" => [],
                        "environment" => "Live"
                    ]
                ]
            ]);

        $transaction = Transaction::where('merchant_reference', $merchant_reference)->first();

        $this->assertEquals($gateway_failure_message, $transaction->error_message);
        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
    }
}
