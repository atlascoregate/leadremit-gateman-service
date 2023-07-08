<?php

namespace Tests\Feature\Uba;

use Tests\TestCase;
use App\Traits\HashTrait;
use Tests\TestHelperTrait;
use App\Models\Transaction;
use Illuminate\Support\Str;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UbaChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    protected $uba_pan =  "5311651000000002";

    protected $resolved_bin = [
        "country" => "NIGERIA",
        "country-code" => "NG",
        "card-brand" => "MASTERCARD",
        "issuer" => "UNITED BANK FOR AFRICA PLC",
        "valid" => true,
        "card-type" => "DEBIT",
    ];

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->merchantSetup();
    }

    public function test_charge_endpoint_ok()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;
        $provider_identifier = Str::random(10);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_bin, 200, []),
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

        $response = $this->postJson('/api/charge', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "message" => "Charge request successful",
                    "gateway_message" => "Press the white button on your UBA token and type the transaction code generated",
                    "requires_otp_confirmation" => true
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->uuid, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertEquals("531165", $transaction->bin);
        $this->assertEquals("0002", $transaction->last4);

        $this->assertNotNull($transaction->identifier_ref);
        $this->assertNull($transaction->error_message);
    }

    public function test_uba_bad_request_response()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_bin, 200, []),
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

        $response = $this->postJson('/api/charge', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "failed",
                    "reference" => $merchant_reference,
                    "message" => "An error occured while attempting charge",
                    "gateway_message" => "Reference: \"custom_reference\" conflicts with an existing transaction",
                    "requires_otp_confirmation" => false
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

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;

        $gateway_failure_message = "Error occured while processing your request";

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_bin, 200, []),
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

        $response = $this->postJson('/api/charge', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "failed",
                    "reference" => $merchant_reference,
                    "message" => "Unable to complete charge",
                    "gateway_message" => $gateway_failure_message,
                    "requires_otp_confirmation" => false
                ]
            ]);

        $transaction = Transaction::where('merchant_reference', $merchant_reference)->first();

        $this->assertEquals($gateway_failure_message, $transaction->error_message);
        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
    }
}
