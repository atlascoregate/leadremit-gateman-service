<?php

namespace Tests\Feature\Api\Gtb;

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

class GtbChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    protected $gtb_pan = "5327320103276751";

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
        $merchant_uuid       = fake()->uuid();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response([
                "country" => "NIGERIA",
                "country-code" => "NG",
                "card-brand" => "MASTERCARD",
                "issuer" => "GUARANTY TRUST BANK PLC",
                "valid" => true,
                "card-type" => "DEBIT",
            ], 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "n++MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU/i+SUh14wnhGQkhvdN9YZy9hdfibchqOUNYn4BeeVmwfYgIjxr7fZmiPOVLq+vHD1bw+WyUERTdV6XgP6myv3mwQRjRmlcqetjNapirHG5xC1cXlXLRiPPa1OF6zWxkyRl0SQvzLRp7l+jndTf6xuYCmYNLuXhkyB5LjqRUfvfOE+Qmu4CvjXsfDBvp7D0sqemGtoW7+YSLlFUrjvnpRVl7IgNg==", // Not required for mock test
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
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->gtb_pan,
            "narration"     => fake()->sentence(),
            "cvv"           => "111",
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
                    "message" => "Enter OTP sent to your phone",
                    "gateway_message" => null,
                    "requires_confirmation" => true,
                    "transaction" => [
                        "status" => "processing",
                        "amount" => $amount_base,
                        "reference" => $merchant_reference,
                        "requires_confirmation" => true,
                        "provider" => "GTB",
                        "card" => [
                            "bin" => "532732",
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

        $local_metadata = json_decode($transaction->local_metadata);

        $this->assertNotNull($local_metadata->pan);
        $this->assertNotNull($local_metadata->cvv);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals(true, $transaction->requires_confirmation);
    }

    // public function test_charge_fails_gracefully()
    // {

    //     Passport::actingAsClient(
    //         Client::factory()->create(),
    //         ['api_only']
    //     );

    //     $merchant_reference  = $this->genUniqRef();
    //     $amount_base         = 1000;
    //     $merchant_uuid       = fake()->uuid();

    //     Http::fake([
    //         'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
    //             "message" => "<mock hash here>", // Not required for mock test
    //         ], 200, []),

    //         '10.83.1.10:10011/ajipaycardwebpayment/generatetokens' => Http::response([], 200, []),

    //         'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
    //             "message" => json_encode([
    //                 "terminalid"      => "30570001",
    //                 "transactionid"   => "000000000001",
    //                 "merchantid"      => "307500000000001",
    //                 "merchantname"    => "Test Merchant",
    //                 "pan"             => "5399410000000001",
    //                 "tokentype"       => "1",
    //                 "responsecode"    => "BAD",
    //                 "responsemessage" => "An error occured"
    //             ])
    //         ], 200, [])
    //     ]);

    //     $payload = [
    //         "merchant_uuid" => $merchant_uuid,
    //         "cbn_code"      => "050",
    //         "reference"     => $merchant_reference,
    //         "amount"        => $amount_base,
    //         "pan"           => "5178681000000002",
    //         "narration"     => fake()->sentence(),
    //         "cvv"           => "000",
    //         "expiry_month"  => "05",
    //         "expiry_year"   => "30",
    //         "metadata"      => []
    //     ];

    //     $response = $this->postJson('/api/charge', $payload);

    //     $response->assertStatus(400)
    //         ->assertExactJson([
    //             "status"  => false,
    //             "message" => "Unable to send GTB token at this time.",
    //             "code"    => ErrorCode::CHARGE_ERROR
    //         ]);


    //     $transaction = Transaction::getMerchantTransaction($merchant_uuid, $merchant_reference);


    //     $this->assertEquals(TransactionStatus::FAILED, $transaction->status);

    //     $this->assertEquals("Unable to send GTB token at this time.", $transaction->error_message);
    // }

}


// [
//     "terminalid" => "20390018",
//     "merchantid" => "203900000000018",
//     "amount" => "10.00",
//     "merchantname" => "GA Pilot Terminal 18                LANG",
//     "pan" => "5327320103276751",
//     "datetime" => "230524121601",
//     "cardexpirydate" => "2306",
//     "cvv" => "111",
//     "transactionid" => "308349038711",
//     "otp" => "1111",
//     "responsecode" => "000",
//     "responsemessage" => "Successful"
// ]
