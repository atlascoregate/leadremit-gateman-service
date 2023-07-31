<?php

namespace Tests\Feature\Paystack;

use Tests\TestCase;
use App\Traits\HashTrait;
use Tests\TestHelperTrait;
use App\Models\Transaction;
use Illuminate\Support\Str;
use App\Enums\TransactionStatus;
use Database\Seeders\ChannelSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class PaystackChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    protected $paystack_pan =  "5311651000000002";

    protected $resolved_bin = [
        "country" => "NIGERIA",
        "country-code" => "NG",
        "card-brand" => "MASTERCARD",
        "issuer" => "TEST DEMO BANK PLC",
        "valid" => true,
        "card-type" => "DEBIT",
    ];

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->seed(ChannelSeeder::class);

        $this->merchantSetup();
    }

    public function test_charge_endpoint_ok()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_bin, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "id" => 2990775525,
                    "domain" => "test",
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "receipt_number" => null,
                    "amount" => 50000,
                    "message" => null,
                    "gateway_response" => "Successful",
                    "paid_at" => "2023-07-31T12:23:34.000Z",
                    "created_at" => "2023-07-31T12:23:33.000Z",
                    "channel" => "card",
                    "currency" => "NGN",
                    "ip_address" => "172.31.68.211",
                    "metadata" => "",
                    "log" => null,
                    "fees" => 600,
                    "fees_split" => null,
                    "authorization" => [
                        "authorization_code" => "AUTH_vfc2a6h08y",
                        "bin" => "408408",
                        "last4" => "4081",
                        "exp_month" => "07",
                        "exp_year" => "2024",
                        "channel" => "card",
                        "card_type" => "visa ",
                        "bank" => "TEST BANK",
                        "country_code" => "NG",
                        "brand" => "visa",
                        "reusable" => true,
                        "signature" => "SIG_mBpaJYbmKFFsEDkkorPq",
                        "account_name" => null
                    ],
                    "customer" => [
                        "id" => 114579502,
                        "first_name" => null,
                        "last_name" => null,
                        "email" => "majirieyowel@gmail.com",
                        "customer_code" => "CUS_uhujjg8ylpj7q0x",
                        "phone" => null,
                        "metadata" => null,
                        "risk_action" => "default",
                        "international_format_phone" => null
                    ],
                    "plan" => null,
                    "split" => [],
                    "order_id" => null,
                    "paidAt" => "2023-07-31T12:23:34.000Z",
                    "createdAt" => "2023-07-31T12:23:33.000Z",
                    "requested_amount" => 50000,
                    "pos_transaction_data" => null,
                    "source" => null,
                    "fees_breakdown" => null,
                    "transaction_date" => "2023-07-31T12:23:33.000Z",
                    "plan_object" => [],
                    "subaccount" => []
                ]
            ], 200, [])
        ]);

        $payload = [
            "email"         => fake()->safeEmail(),
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->paystack_pan,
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
                "status"  => true,
                "message" => "Charge Attempted",
                "data"    => [
                    "status"      => "success",
                    "reference"   => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertEquals("531165", $transaction->bin);
        $this->assertEquals("0002", $transaction->last4);

        // $this->assertNotNull($transaction->identifier_ref);
    }

    public function test_charge_endpoint_requires_pin()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_bin, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "reference" => $merchant_reference,
                    "status" => "send_pin"
                ]
            ], 200, [])
        ]);

        $payload = [
            "email"         => fake()->safeEmail(),
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->paystack_pan,
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => [
                "hello"     => "world"
            ],
        ];

        $response = $this->postJson('/api/charge', $payload, $this->headers);

        dd($response->content());

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->uuid, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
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
            "pan"           => $this->paystack_pan,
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
            "pan"           => $this->paystack_pan,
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
