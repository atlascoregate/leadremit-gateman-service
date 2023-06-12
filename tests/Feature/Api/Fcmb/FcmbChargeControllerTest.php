<?php

namespace Tests\Feature\Api\Fcmb;

use App\Enums\DcrProvider;
use App\Enums\ErrorCode;
use App\Enums\TransactionProvider;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use Tests\TestCase;
use App\Traits\HashTrait;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class FcmbChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_charge_endpoint_ok()
    {
        // TODO: check store token 
        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);


        Http::fake([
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
            "merchant_uuid" => $merchant_uuid,
            "cbn_code"      => "214",
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => "5178681000000002",
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => []
        ];

        $response = $this->postJson('/api/charge', $payload);

        // dd($response->content());

        $response->assertStatus(200)
            ->assertExactJson([
                "status"                    => true,
                "message"                   => "Charge Attempted",
                "data"                      => [
                    "status"                => "success",
                    "requires_confirmation" => true,
                    "message"               => "Enter OTP sent to your phone/email",
                    "gateway_message"       => "Operation was successful",
                    "reference"             => $merchant_reference,
                    "provider"              => DcrProvider::FCMB
                ]
            ]);

        $resp_content = json_decode($response->content());

        $transaction = Transaction::whereMerchantReference($resp_content->data->reference)->first();

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertEquals("517868", $transaction->bin);
        $this->assertEquals("0002", $transaction->last4);

        $this->assertNotNull($transaction->identifier_ref);

    }

    public function test_can_handle_failure_scenerio_gracefully()
    {

        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $merchant_uuid       = fake()->uuid();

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
            "merchant_uuid" => $merchant_uuid,
            "cbn_code"      => "033",
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => "5178681000000002",
            "narration"     => fake()->sentence(),
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => [],
            "hello"         => "world"
        ];

        $response = $this->postJson('/api/charge', $payload);

        $response->assertStatus(400)
            ->assertExactJson([
                "status"  => false,
                "message" => $gateway_failure_message,
                "code"    => ErrorCode::CHARGE_ERROR
            ]);

        $transaction = Transaction::where('merchant_reference', $merchant_reference)->first();

        $this->assertEquals($gateway_failure_message, $transaction->error_message);
        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
    }
}
