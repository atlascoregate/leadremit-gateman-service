<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Channel;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use Tests\TestHelperTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\ChannelStatus;
use App\Enums\ExpectingType;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class InterswitchTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    protected $pan =  "5311651000000002";

    protected $bin = "531165";

    protected $last4 = "0002";

    protected $amount = 500;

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

    public function test_initiation_without_authentication()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'apps.qa.interswitchng.com/passport/oauth/token' => Http::response([
                "access_token" => "eyJhbGciOiJSUzI1NiJ9...",
                "token_type" => "bearer",
                "expires_in" => 86400,
                "scope" => "profile",
                "merchant_code" => "MX18227",
                "production_payment_code" => "00164639854",
                "requestor_id" => "0055614992",
                "payable_id" => "2324",
                "jti" => "a5352465-375c-4bdb-b0ff-025415639bec"
            ], 200, []),
            'qa.interswitchng.com/api/v3/purchases' => Http::response([
                "transactionRef" => "fcc228896b20bf13f37d3d53c9b5a35b",
                "message" => "Approved by Financial Institution",
                "token" => "512341105007817082",
                "tokenExpiryDate" => "5003",
                "panLast4Digits" => "7499",
                "transactionIdentifier" => "FBN|API|MX6072|13-08-2023|474519139|388626",
                "amount" => "500.00",
                "responseCode" => "00",
                "cardType" => "Verve",
                "retrievalReferenceNumber" => "000106923853",
                "stan" => "000008",
                "terminalId" => "3PXM0001",
                "bankCode" => "011"
            ], 200, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "amount" => strval($this->amount),
                    "channel" => DcrProvider::INTERSWITCH,
                    "gateway_message" => "Approved by Financial Institution",
                    "expecting" => null,
                    "merchant" => [
                        "id" => strval($this->merchant->merchant_id),
                        "name" => $this->merchant->name
                    ],
                    "card" => [
                        "bin" => $this->bin,
                        "last4" => $this->last4,
                        "expiry_month" => "05",
                        "expiry_year" => "30"
                    ],
                    "refund" => [],
                    "metadata" => [],
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertNull($transaction->local_metadata);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
        $this->assertEquals(DcrProvider::INTERSWITCH, $transaction->provider);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
        $this->assertEquals($this->resolved_card['issuer'], $transaction->card_issuer);
        $this->assertEquals($this->resolved_card['card-brand'], $transaction->card_brand);
        $this->assertEquals($this->resolved_card['card-type'], $transaction->card_type);
    }

    public function test_initiation_with_pin_authentication_required()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'apps.qa.interswitchng.com/passport/oauth/token' => Http::response([
                "access_token" => "eyJhbGciOiJSUzI1NiJ9...",
                "token_type" => "bearer",
                "expires_in" => 86400,
                "scope" => "profile",
                "merchant_code" => "MX18227",
                "production_payment_code" => "00164639854",
                "requestor_id" => "0055614992",
                "payable_id" => "2324",
                "jti" => "a5352465-375c-4bdb-b0ff-025415639bec"
            ], 200, []),
            'qa.interswitchng.com/api/v3/purchases' => Http::response([
                "transactionRef" => "kc12288fd96b20bf13f37d3d3555",
                "errors" => [
                    [
                        "code" => "10400",
                        "message" => "Correct pin not found. Pin has to be present and numeric"
                    ]
                ]
            ], 400, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "send_pin",
                    "reference" => $merchant_reference
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $local_metatata = json_decode($transaction->local_metadata);

        $this->assertNotEmpty($local_metatata->pan);
        $this->assertNotEmpty($local_metatata->cvv);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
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

    public function test_transaction_can_require_redirect_auth()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'apps.qa.interswitchng.com/passport/oauth/token' => Http::response([
                "access_token" => "eyJhbGciOiJSUzI1NiJ9...",
                "token_type" => "bearer",
                "expires_in" => 86400,
                "scope" => "profile",
                "merchant_code" => "MX18227",
                "production_payment_code" => "00164639854",
                "requestor_id" => "0055614992",
                "payable_id" => "2324",
                "jti" => "a5352465-375c-4bdb-b0ff-025415639bec"
            ], 200, []),
            'qa.interswitchng.com/api/v3/purchases' => Http::response([


                "transactionRef" => "1234vvx5mnbdghgkmW6s",
                "paymentId" => "474486206",
                "amount" => "2000.00",
                "responseCode" => "S0",
                "transactionId" => "4FVhyAVbqAtSTg7l3T21",
                "jwt" => "eyJhbGciOiJIUzI1NiJ9.eyJqdGkiOiIwZjA1MTdkNC02OWZjLTQ0NTQtOGY3ZC00MjViMDEzM2IzZTgiLCJpYXQiOjE2ODQzMzM0NTksImlzcyI6IjVmZTIwZDBkNmJiMzg0MzJlYjgzNjRiOCIsIk9yZ1VuaXRJZCI6IjU1ZWYzZjgyZjcyM2FhNDMxYzk5ZTJlNiIsIlJldHVyblVybCI6Imh0dHBzOi8vcWEuaW50ZXJzd2l0Y2huZy5jb20vY29sbGVjdGlvbnMvYXBpL3YxL3BheS9jYXJkaW5hbENhbGxCYWNrIiwiUmVmZXJlbmNlSWQiOiIxMjM0dnZ4NW1uYmRnaGdrbVc2cyIsIlBheWxvYWQiOnsiQUNTVXJsIjoiaHR0cHM6Ly8xbWVyY2hhbnRhY3NzdGFnLmNhcmRpbmFsY29tbWVyY2UuY29tL01lcmNoYW50QUNTV2ViL2NyZXEuanNwIiwiUGF5bG9hZCI6ImV5SnRaWE56WVdkbFZIbHdaU0k2SWtOU1pYRWlMQ0p0WlhOellXZGxWbVZ5YzJsdmJpSTZJakl1TWk0d0lpd2lkR2h5WldWRVUxTmxjblpsY2xSeVlXNXpTVVFpT2lKaU16STJZbVF6TXkwMU5tUTBMVFJrWlRNdFlXSTFaaTA0TWpoaFpURTNZek00WkRZaUxDSmhZM05VY21GdWMwbEVJam9pTXpZNVptSmhaRGN0WkRZeU5TMDBaV1pqTFdJNVptVXROVGN5WW1aak1HVm1aamcySWl3aVkyaGhiR3hsYm1kbFYybHVaRzkzVTJsNlpTSTZJakF5SW4wIiwiVHJhbnNhY3Rpb25JZCI6IjRGVmh5QVZicUF0U1RnN2wzVDIxIn0sIk9iamVjdGlmeVBheWxvYWQiOnRydWV9.1brfCo9uaWgzpI_QTg40ajV1mKtLLs4zeYN6S3rfjy8",
                "MD" => "474486206",
                "ACSUrl" => "https://centinelapistag.cardinalcommerce.com/V2/Cruise/StepUp",
                "TermUrl" => "https://qa.interswitchng.com/collections/api/v1/pay/cardinalCallBack",
                "eciFlag" => "07"

            ], 200, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status"    => ExpectingType::REDIRECT_AUTH,
                    "reference" => $merchant_reference,
                    "message"   => "Successful"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $local_metatata = json_decode($transaction->local_metadata);

        $this->assertNotEmpty($local_metatata->pan);
        $this->assertNotEmpty($local_metatata->cvv);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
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
            'apps.qa.interswitchng.com/passport/oauth/token' => Http::response([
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
            'qa.interswitchng.com/api/v3/purchases' => Http::response([
                "transactionRef" => "1234vvx5mnbdghgkmW6s",
                "paymentId" => "474486206",
                "amount" => "2000.00",
                "responseCode" => "S0",
                "transactionId" => "4FVhyAVbqAtSTg7l3T21",
                "jwt" => "eyJhbGciOiJIUzI1NiJ9...",
                "MD" => "474486206",
                "ACSUrl" => "https://centinelapistag.cardinalcommerce.com/V2/Cruise/StepUp",
                "TermUrl" => "https://qa.interswitchng.com/collections/api/v1/pay/cardinalCallBack",
                "eciFlag" => "07"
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
                    "status" => ExpectingType::SECURE_3DS,
                    "reference" => $merchant_reference,
                    "secure_3ds" => [
                        'url'   => 'https://centinelapistag.cardinalcommerce.com/V2/Cruise/StepUp',
                        'token' => 'eyJhbGciOiJIUzI1NiJ9...',
                        'md'    => '474486206'
                    ],
                    "environment" => "live"
                ]
            ]);

        // $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        // $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        // $this->assertEquals($paymentID, $transaction->identifier_ref);
        // $this->assertEquals($this->amount_unit, $transaction->amount);
        // $this->assertEquals("send_otp", $transaction->expecting);
        // $this->assertEquals(DcrProvider::INTERSWITCH, $transaction->provider);
        // //TODO: include this when response is confirmed from interswitch
        // $this->assertEquals(null, $transaction->gateway_message);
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
            'apps.qa.interswitchng.com/passport/oauth/token' => Http::response([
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
            'qa.interswitchng.com/api/v3/purchases' => Http::response([
                "transactionRef" => "908dc6462b4b78f4ddcbe9fb1bddcc4c",
                "errors" => [
                    [
                        "code" => "E53",
                        "message" => "either remote server cannot be reached or network connection was reset/broken"
                    ]
                ]
            ], 500, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "0000",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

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
        $this->assertEquals("either remote server cannot be reached or network connection was reset/broken", $transaction->gateway_message);
    }

    public function test_transaction_can_continue_from_otp_state()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        $aes = new AesEncryption();

        $local_metadata = [
            'pan' => $aes->encrypt($this->pan),
            'cvv' => $aes->encrypt("123"),
            'pin' => $aes->encrypt('1234')
        ];

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'identifier_ref'     => uniqid(),
            'reference'          => $reference,
            'amount'             => $this->amount_unit,
            'expecting'          => "send_otp",
            'provider'           => DcrProvider::INTERSWITCH,
            'local_metadata'     => json_encode($local_metadata),
            'bin'                => $this->bin,
            'last4'              => $this->last4,
            'expiry_month'       => '05',
            'expiry_year'        => '30'
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'apps.qa.interswitchng.com/passport/oauth/token' => Http::response([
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
            'qa.interswitchng.com/api/v3/purchases/otps/auths' => Http::response([
                "transactionRef" => "fcc228896b20bf13f37d3d53c9b5a35b",
                "message" => "Approved by Financial Institution",
                "token" => "512341105007817082",
                "tokenExpiryDate" => "5003",
                "panLast4Digits" => "7499",
                "transactionIdentifier" => "FBN|API|MX6072|13-08-2023|474519139|388626",
                "amount" => "50000.00",
                "responseCode" => "00",
                "cardType" => "Verve",
                "retrievalReferenceNumber" => "000106923853",
                "stan" => "000008",
                "terminalId" => "3PXM0001",
                "bankCode" => "011"
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "otp"        => "0000",
        ];

        $response = $this->postJson('/api/submit-otp', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "amount" => $this->amount_base,
                    "channel" => "INTERSWITCH",
                    "gateway_message" => "Approved by Financial Institution",
                    "expecting" => null,
                    "merchant" => [
                        "id" => strval($this->merchant->merchant_id),
                        "name" => $this->merchant->name
                    ],
                    "card" => [
                        "bin" => $this->bin,
                        "last4" => $this->last4,
                        "expiry_month" => "05",
                        "expiry_year" => "30"
                    ],
                    "refund" => [],
                    "metadata" => [],
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals($this->amount_unit, $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals(null, $transaction->local_metadata);
        $this->assertEquals(DcrProvider::INTERSWITCH, $transaction->provider);
        $this->assertEquals("Approved by Financial Institution", $transaction->gateway_message);
    }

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
            'apps.qa.interswitchng.com/passport/oauth/token' => Http::response([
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
