<?php

namespace Tests\Feature\Api\Fcmb;

use Tests\TestCase;
use App\Enums\ErrorCode;
use App\Models\Merchant;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Models\Transaction;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use App\Enums\TransactionStatus;
use App\Enums\TransactionProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class FcmbChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    protected $fcmb_pan = "4678750103276751";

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


        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response([
                "country" => "NIGERIA",
                "country-code" => "NG",
                "card-brand" => "MASTERCARD",
                "issuer" => "FIRST CITY MONUMENT BANK PLC",
                "valid" => true,
                "card-type" => "DEBIT",
            ], 200, []),
            'devapi.fcmb.com/CardonWeb-clone/CardOnWeb/v1/b2cCardVerification' => Http::response([
                "data" => [
                    "token" => "0D2F503D2DE64ADEBADF060BAF26F4A0",
                    "mobile" => "0803*****65",
                    "message" => "OTP sent successfully"
                ],
                "description" => "Operation was successful",
                "code" => "00"
            ], 200, [])
        ]);

        $payload = [
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->fcmb_pan,
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => []
        ];

        $response = $this->postJson('/api/charge', $payload, $headers);

        $response->assertOk()
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "message" => "Enter OTP sent to your phone/email",
                    "gateway_message" => "Operation was successful",
                    "requires_confirmation" => true,
                    "transaction" => [
                        "status" => "processing",
                        "amount" => $amount_base,
                        "reference" => $merchant_reference,
                        "requires_confirmation" => true,
                        "provider" => "FCMB",
                        "card" => [
                            "bin" => "467875",
                            "last4" => "6751",
                            "expiry_month" => "05",
                            "expiry_year" => "30"
                        ],
                        "metadata" => [],
                        "environment" => "Live"
                    ]
                ]
            ]);


        $transaction = Transaction::getMerchantTransaction($merchant->uuid, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);

        $this->assertNotNull($transaction->identifier_ref);

    }

    // public function test_can_handle_failure_scenerio_gracefully()
    // {

    //     Passport::actingAsClient(
    //         Client::factory()->create(),
    //         ['api_only']
    //     );

    //     $merchant_reference  = $this->genUniqRef();
    //     $amount_base         = 1000;
    //     $merchant_uuid       = fake()->uuid();

    //     $gateway_failure_message = "Error occured while processing your request";

    //     Http::fake([
    //         'onuscards.ubagroup.com/api/charge' => Http::response([
    //             "response"                       => [
    //                 "response_code"              => "XX",
    //                 "response_message"           => $gateway_failure_message,
    //                 "reference"                  => "458a0a71c9b9c2b9ead914694c7db7e0",
    //                 "retrieval_reference_number" => "UNAVAILABLE.",
    //                 "transaction_number"         => 48465,
    //                 "amount"                     => 60000,
    //                 "metadata"                   => [],
    //                 "card_token"                 => null
    //             ]

    //         ], 200, [])
    //     ]);

    //     $payload = [
    //         "merchant_uuid" => $merchant_uuid,
    //         "cbn_code"      => "033",
    //         "reference"     => $merchant_reference,
    //         "amount"        => $amount_base,
    //         "pan"           => "5178681000000002",
    //         "narration"     => fake()->sentence(),
    //         "cvv"           => "000",
    //         "expiry_month"  => "05",
    //         "expiry_year"   => "30",
    //         "metadata"      => [],
    //         "hello"         => "world"
    //     ];

    //     $response = $this->postJson('/api/charge', $payload);

    //     $response->assertStatus(400)
    //         ->assertExactJson([
    //             "status"  => false,
    //             "message" => $gateway_failure_message,
    //             "code"    => ErrorCode::CHARGE_ERROR
    //         ]);

    //     $transaction = Transaction::where('merchant_reference', $merchant_reference)->first();

    //     $this->assertEquals($gateway_failure_message, $transaction->error_message);
    //     $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
    // }
}
