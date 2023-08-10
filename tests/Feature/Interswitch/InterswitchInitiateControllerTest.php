<?php

namespace Tests\Feature\Interswitch;

use Tests\TestCase;
use App\Models\Channel;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use Tests\TestHelperTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\ChannelStatus;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Models\Merchant;
use App\Utilities\AesEncryption;
use Database\Seeders\ChannelSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class InterswitchInitiateControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    protected $pan =  "5311651000000002";

    protected $bin = "531165";

    protected $last4 = "0002";

    protected $amount_base = 1000;

    protected $amount_unit = 100000;

    protected $resolved_card = [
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

        Channel::firstOrCreate([
            "name"       => DcrProvider::INTERSWITCH,
            "currency"   => CurrencyType::NIGERIA,
            "status"     => ChannelStatus::ACTIVE,
            "is_default" => true
        ]);

        $this->merchantSetup();
    }

    public function test_interswitch_initiation_works()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, [])
        ]);

        $payload = [
            "reference"     => $merchant_reference,
            "amount"        => $amount_base,
            "pan"           => $this->pan,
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
                "message" => "Charge attempted",
                "data" => [
                    "status" => "send_pin",
                    "reference" => $merchant_reference,
                    "message" => "Successful"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $local_metatata = json_decode($transaction->local_metadata);

        $this->assertNotEmpty($local_metatata->pan);
        $this->assertNotEmpty($local_metatata->cvv);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
        $this->assertEquals("send_pin", $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
        $this->assertEquals(DcrProvider::INTERSWITCH, $transaction->provider);
        $this->assertEquals(null, $transaction->gateway_message);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
        $this->assertEquals($this->resolved_card['issuer'], $transaction->card_issuer);
        $this->assertEquals($this->resolved_card['card-brand'], $transaction->card_brand);
        $this->assertEquals($this->resolved_card['card-type'], $transaction->card_type);
    }


    public function test_transaction_can_continue_from_pin_to_otp()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        $paymentID           = "3530471";

        $aes = new AesEncryption();

        $local_metadata = [
            'pan' => $aes->encrypt($this->pan),
            'cvv' => $aes->encrypt("123")
        ];

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount_unit,
            'expecting'          => "send_pin",
            'provider'           => DcrProvider::INTERSWITCH,
            'local_metadata'     => json_encode($local_metadata)
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'sandbox.interswitchng.com/passport/oauth/token' => Http::response([
                "access_token" => "eyJhbGciOiJSUzI1NiJ9.eyJhdWQiOlsiY2Flc2FyIiwiY2FyZGxlc3Mtc2VydmljZSIsImNyZWRpdC1zY29yZS1zZXJ2aWNlIiwiZGlyZWN0LXRvLWFjY291bnQiLCJpbmNvZ25pdG8iLCJpc3ctY29sbGVjdGlvbnMiLCJpc3ctY29yZSIsImlzdy1sZW5kaW5nLXNlcnZpY2UiLCJpc3ctcGF5bWVudGdhdGV3YXkiLCJwYXNzcG9ydCIsInBheW1lbnQtc2VydmljZSIsInBheW1lbnRzZXJ2aWNlIiwicHJvamVjdC14LWNvbnN1bWVyIiwicHJvamVjdC14LW1lcmNoYW50IiwicHdtIiwidmF1bHQiLCJ2b3VjaGVyLWFwaSIsIndhbGxldCJdLCJtZXJjaGFudF9jb2RlIjoiTVgxODciLCJwcm9kdWN0aW9uX3BheW1lbnRfY29kZSI6IjAwMTY0NjM5ODU0IiwicmVxdWVzdG9yX2lkIjoiMDAxMTc2MTQ5OTIiLCJzY29wZSI6WyJwcm9maWxlIl0sImV4cCI6MTYyNzYzOTU4NywianRpIjoiYTUzNTI0NjUtMzc1Yy00YmRiLWIwZmYtMDI1NDE1NjM5YmVjIiwicGF5YWJsZV9pZCI6IjIzMjQiLCJjbGllbnRfaWQiOiJJS0lBOTYxNEI4MjA2NEQ2MzJFOUI2NDE4REYzNThBNkE0QUVBODRENzIxOCIsInBheW1lbnRfY29kZSI6IjA0MjU5NDEzMDI0NiJ9.AqYq_5BMyVN49QWEqmoc6ZN7YXAdxK3WP4cijKLlTPcEmvzeDYUhZOu2J3-eMxEr1-46OGiMbCGQ2ezyz0oAfjeURpQ42-6P6eNXdXJrhYPGoALGsoz1Gwa66s6i8Lwq81n9PEkdQN8b6B0Gm-vQqWNl7OEWM2rZ8EotjlwbQn2vbMVlQPKvIXw--38IF-fdhq0VUbP6MKm9YVWxvcyEqhU6nAZnoEtG73U1aZSSA0bfjmAs0xmUCScURg9ufGCVn47J82UEkErUBJJTJg1SQ4bZkkWKJIDrd7S0-bUA_42cWb7y7PtwJYM4FJv94Ew_0ky9kv5dpv19ecgEfHvKCQ",
                "token_type" => "bearer",
                "expires_in" => 86400,
                "scope" => "profile",
                "merchant_code" => "MX18227",
                "production_payment_code" => "00164639854",
                "requestor_id" => "0055614992",
                "payable_id" => "2324",
                "jti" => "a5352465-375c-4bdb-b0ff-025415639bec"
            ], 200, []),
            'sandbox.interswitchng.com/api/v3/purchases' => Http::response([
                "transactionRef" => "12n345mmm0km655",
                "paymentId" => $paymentID,
                "message" => "Kindly enter the OTP sent to 234805***1111",
                "amount" => $this->amount_base,
                "responseCode" => "T0",
                "plainTextSupportMessage" => "Didn't get the OTP? Dial *723*0# on your phone (MTN,Etisalat,Airtel) Glo,use *805*0#."
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "0000",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "send_otp",
                    "reference" => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals($paymentID, $transaction->identifier_ref);
        $this->assertEquals($this->amount_unit, $transaction->amount);
        $this->assertEquals("send_otp", $transaction->expecting);
        $this->assertEquals(DcrProvider::INTERSWITCH, $transaction->provider);
        //TODO: include this when response is confirmed from interswitch
        $this->assertEquals(null, $transaction->gateway_message);
    }

    public function test_transaction_will_fail_if_charge_call_returns_none_200_status_code()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        $aes = new AesEncryption();

        $local_metadata = [
            'pan' => $aes->encrypt($this->pan),
            'cvv' => $aes->encrypt("123")
        ];

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount_unit,
            'expecting'          => "send_pin",
            'provider'           => DcrProvider::INTERSWITCH,
            'local_metadata'     => json_encode($local_metadata)
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'sandbox.interswitchng.com/passport/oauth/token' => Http::response([
                "access_token" => "eyJhbGciOiJSUzI1NiJ9.eyJhdWQiOlsiY2Flc2FyIiwiY2FyZGxlc3Mtc2VydmljZSIsImNyZWRpdC1zY29yZS1zZXJ2aWNlIiwiZGlyZWN0LXRvLWFjY291bnQiLCJpbmNvZ25pdG8iLCJpc3ctY29sbGVjdGlvbnMiLCJpc3ctY29yZSIsImlzdy1sZW5kaW5nLXNlcnZpY2UiLCJpc3ctcGF5bWVudGdhdGV3YXkiLCJwYXNzcG9ydCIsInBheW1lbnQtc2VydmljZSIsInBheW1lbnRzZXJ2aWNlIiwicHJvamVjdC14LWNvbnN1bWVyIiwicHJvamVjdC14LW1lcmNoYW50IiwicHdtIiwidmF1bHQiLCJ2b3VjaGVyLWFwaSIsIndhbGxldCJdLCJtZXJjaGFudF9jb2RlIjoiTVgxODciLCJwcm9kdWN0aW9uX3BheW1lbnRfY29kZSI6IjAwMTY0NjM5ODU0IiwicmVxdWVzdG9yX2lkIjoiMDAxMTc2MTQ5OTIiLCJzY29wZSI6WyJwcm9maWxlIl0sImV4cCI6MTYyNzYzOTU4NywianRpIjoiYTUzNTI0NjUtMzc1Yy00YmRiLWIwZmYtMDI1NDE1NjM5YmVjIiwicGF5YWJsZV9pZCI6IjIzMjQiLCJjbGllbnRfaWQiOiJJS0lBOTYxNEI4MjA2NEQ2MzJFOUI2NDE4REYzNThBNkE0QUVBODRENzIxOCIsInBheW1lbnRfY29kZSI6IjA0MjU5NDEzMDI0NiJ9.AqYq_5BMyVN49QWEqmoc6ZN7YXAdxK3WP4cijKLlTPcEmvzeDYUhZOu2J3-eMxEr1-46OGiMbCGQ2ezyz0oAfjeURpQ42-6P6eNXdXJrhYPGoALGsoz1Gwa66s6i8Lwq81n9PEkdQN8b6B0Gm-vQqWNl7OEWM2rZ8EotjlwbQn2vbMVlQPKvIXw--38IF-fdhq0VUbP6MKm9YVWxvcyEqhU6nAZnoEtG73U1aZSSA0bfjmAs0xmUCScURg9ufGCVn47J82UEkErUBJJTJg1SQ4bZkkWKJIDrd7S0-bUA_42cWb7y7PtwJYM4FJv94Ew_0ky9kv5dpv19ecgEfHvKCQ",
                "token_type" => "bearer",
                "expires_in" => 86400,
                "scope" => "profile",
                "merchant_code" => "MX18227",
                "production_payment_code" => "00164639854",
                "requestor_id" => "0055614992",
                "payable_id" => "2324",
                "jti" => "a5352465-375c-4bdb-b0ff-025415639bec"
            ], 200, []),
            'sandbox.interswitchng.com/api/v3/purchases' => Http::response([], 400, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "0000",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        // dd($response->content());

        $response->assertStatus(200)
            ->assertJson([
                "status" => false,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "failed",
                    "message" => "Unable to process transaction.",
                    "reference" => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(null, $transaction->expecting);
        // //TODO: include this when response is confirmed from interswitch
        // $this->assertEquals(null, $transaction->gateway_message);
    }


    // public function test_transaction_can_continue_from_otp_state()
    // {

    //     $merchant_reference  = $this->genUniqRef();

    //     $reference           = $this->genUniqRef();

    //     $aes = new AesEncryption();

    //     $local_metadata = [
    //         'pan' => $aes->encrypt($this->pan),
    //         'cvv' => $aes->encrypt("123")
    //     ];

    //     Transaction::factory()->create([
    //         'merchant_id'        => $this->merchant->id,
    //         'status'             => TransactionStatus::PROCESSING,
    //         'merchant_reference' => $merchant_reference,
    //         'reference'          => $reference,
    //         'amount'             => $this->amount_unit,
    //         'expecting'          => "send_otp",
    //         'provider'           => DcrProvider::INTERSWITCH,
    //         'local_metadata'     => json_encode($local_metadata)
    //     ]);

    //     Http::fake([
    //         'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
    //         'sandbox.interswitchng.com/passport/oauth/token' => Http::response([
    //             "access_token" => "eyJhbGciOiJSUzI1NiJ9.eyJhdWQiOlsiY2Flc2FyIiwiY2FyZGxlc3Mtc2VydmljZSIsImNyZWRpdC1zY29yZS1zZXJ2aWNlIiwiZGlyZWN0LXRvLWFjY291bnQiLCJpbmNvZ25pdG8iLCJpc3ctY29sbGVjdGlvbnMiLCJpc3ctY29yZSIsImlzdy1sZW5kaW5nLXNlcnZpY2UiLCJpc3ctcGF5bWVudGdhdGV3YXkiLCJwYXNzcG9ydCIsInBheW1lbnQtc2VydmljZSIsInBheW1lbnRzZXJ2aWNlIiwicHJvamVjdC14LWNvbnN1bWVyIiwicHJvamVjdC14LW1lcmNoYW50IiwicHdtIiwidmF1bHQiLCJ2b3VjaGVyLWFwaSIsIndhbGxldCJdLCJtZXJjaGFudF9jb2RlIjoiTVgxODciLCJwcm9kdWN0aW9uX3BheW1lbnRfY29kZSI6IjAwMTY0NjM5ODU0IiwicmVxdWVzdG9yX2lkIjoiMDAxMTc2MTQ5OTIiLCJzY29wZSI6WyJwcm9maWxlIl0sImV4cCI6MTYyNzYzOTU4NywianRpIjoiYTUzNTI0NjUtMzc1Yy00YmRiLWIwZmYtMDI1NDE1NjM5YmVjIiwicGF5YWJsZV9pZCI6IjIzMjQiLCJjbGllbnRfaWQiOiJJS0lBOTYxNEI4MjA2NEQ2MzJFOUI2NDE4REYzNThBNkE0QUVBODRENzIxOCIsInBheW1lbnRfY29kZSI6IjA0MjU5NDEzMDI0NiJ9.AqYq_5BMyVN49QWEqmoc6ZN7YXAdxK3WP4cijKLlTPcEmvzeDYUhZOu2J3-eMxEr1-46OGiMbCGQ2ezyz0oAfjeURpQ42-6P6eNXdXJrhYPGoALGsoz1Gwa66s6i8Lwq81n9PEkdQN8b6B0Gm-vQqWNl7OEWM2rZ8EotjlwbQn2vbMVlQPKvIXw--38IF-fdhq0VUbP6MKm9YVWxvcyEqhU6nAZnoEtG73U1aZSSA0bfjmAs0xmUCScURg9ufGCVn47J82UEkErUBJJTJg1SQ4bZkkWKJIDrd7S0-bUA_42cWb7y7PtwJYM4FJv94Ew_0ky9kv5dpv19ecgEfHvKCQ",
    //             "token_type" => "bearer",
    //             "expires_in" => 86400,
    //             "scope" => "profile",
    //             "merchant_code" => "MX18227",
    //             "production_payment_code" => "00164639854",
    //             "requestor_id" => "0055614992",
    //             "payable_id" => "2324",
    //             "jti" => "a5352465-375c-4bdb-b0ff-025415639bec"
    //         ], 200, []),
    //         'sandbox.interswitchng.com/api/v3/purchases' => Http::response([
    //             "transactionRef" => "12n345mmm0km655",
    //             "paymentId" => $paymentID,
    //             "message" => "Kindly enter the OTP sent to 234805***1111",
    //             "amount" => $this->amount_base,
    //             "responseCode" => "T0",
    //             "plainTextSupportMessage" => "Didn't get the OTP? Dial *723*0# on your phone (MTN,Etisalat,Airtel) Glo,use *805*0#."
    //         ], 200, [])
    //     ]);

    //     $payload = [
    //         "reference"  => $merchant_reference,
    //         "pin"        => "0000",
    //     ];

    //     $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

    //     $response->assertStatus(200)
    //         ->assertJson([
    //             "status" => true,
    //             "message" => "Charge attempted",
    //             "data" => [
    //                 "status" => "send_otp",
    //                 "reference" => $merchant_reference,
    //                 "environment" => "live"
    //             ]
    //         ]);

    //     $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

    //     $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
    //     $this->assertEquals($paymentID, $transaction->identifier_ref);
    //     $this->assertEquals($this->amount_unit, $transaction->amount);
    //     $this->assertEquals("send_otp", $transaction->expecting);
    //     $this->assertEquals(DcrProvider::INTERSWITCH, $transaction->provider);
    //     //TODO: include this when response is confirmed from interswitch
    //     $this->assertEquals(null, $transaction->gateway_message);
    // }


    public function test_will_fail_gracefully_if_cannot_fetch_access_token()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        $aes = new AesEncryption();

        $local_metadata = [
            'pan' => $aes->encrypt($this->pan),
            'cvv' => $aes->encrypt("123")
        ];

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount_unit,
            'expecting'          => "send_pin",
            'provider'           => DcrProvider::INTERSWITCH,
            'local_metadata'     => json_encode($local_metadata)
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'sandbox.interswitchng.com/passport/oauth/token' => Http::response([
                "code" => "Unauthorized",
                "description" => "Bad credentials",
                "errors" => null
            ], 401, [])
        ]);

        $payload = [
            "reference" => $merchant_reference,
            "pin"       => "0000",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(500)
            ->assertJson([
                "status" => false,
                "message" => "Unable to process transaction."
            ]);
    }
}
