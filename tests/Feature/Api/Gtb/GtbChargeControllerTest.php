<?php

namespace Tests\Feature\Api\Gtb;

use Tests\TestCase;
use App\Traits\HashTrait;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class GtbChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_can_charge_card_successfully()
    {
        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $merchant_uuid       = fake()->uuid();

        Http::fake([
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "<mock hash here>",
            ], 200, []),
            '10.83.1.10:10011/ajipaycardwebpayment/generatetokens' => Http::response([], 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
                "message" => json_encode([
                    "terminalid"      => "30570001",
                    "transactionid"   => "000000000001",
                    "merchantid"      => "307500000000001",
                    "merchantname"    => "Test Merchant",
                    "pan"             => "5399410000000001",
                    "tokentype"       => "1",
                    "responsecode"    => "000",
                    "responsemessage" => "Successful"
                ])
            ], 200, [])
        ]);

        $payload = [
            "merchant_uuid" => $merchant_uuid,
            "cbn_code"      => "050",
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

        dd($response->content());
    }

    public function test_can_get_token_successfully()
    {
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
            '10.83.1.10:10011/ajipaycardwebpayment/' => Http::response([
                "transactionid" => "000000000001",
                "terminalid" => "30570001",
                "merchantid" => "305700000000001",
                "merchantname" => "Test Merchant",
                "pan" => "",
                "token_type" => "1",
                "responsecode" => "00",
                "responsemessage" => "Successful"
            ], 200, [])
        ]);
    }
}
