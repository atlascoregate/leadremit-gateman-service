<?php

namespace Tests\Feature;

use App\Enums\ChannelStatus;
use App\Enums\CurrencyType;
use App\Enums\DcrProvider;
use App\Enums\ExpectingType;
use App\Enums\ResponseMessage;
use App\Enums\ResponseStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Channel;
use App\Models\Transaction;
use App\Traits\HashTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\TestHelperTrait;

class UbaTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    protected $pan =  "5311651000000002";

    protected $bin = "531165";

    protected $last4 = "0002";

    protected $amount = "500";

    protected $resolved_card = [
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

        Channel::firstOrCreate([
            "name"       => DcrProvider::UBA,
            "currency"   => CurrencyType::NIGERIA,
            "status"     => ChannelStatus::ACTIVE,
            "is_default" => false
        ]);

        $this->merchantSetup();
    }

    // TODO
    public function test_initiation_works_without_otp_requirement()
    {

        $merchant_reference  = $this->genUniqRef();

        $provider_identifier = Str::random(10);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "response"                       => [
                    "response_code"              => "00",
                    "response_message"           => "Press the white button on your UBA token and type the transaction code generated",
                    "reference"                  => $merchant_reference,
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => $provider_identifier,
                    "amount"                     => $this->amount * 100,
                    "metadata"                   => "",
                    "card_token"                 => null
                ]
            ], 200, [])

        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => strval($merchant_reference)
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
        $this->assertEquals(DcrProvider::UBA, $transaction->provider);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
    }


    public function test_initiation_works_with_otp_requirement()
    {

        $merchant_reference  = $this->genUniqRef();

        $provider_identifier = Str::random(10);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "response"                       => [
                    "response_code"              => "V0",
                    "response_message"           => "Press the white button on your UBA token and type the transaction code generated",
                    "reference"                  => $merchant_reference,
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => $provider_identifier,
                    "amount"                     => $this->amount * 100,
                    "metadata"                   => "",
                    "card_token"                 => null
                ]
            ], 200, [])

        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::SEND_OTP,
                    "reference" => strval($merchant_reference)
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(ExpectingType::SEND_OTP, $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
        $this->assertEquals(DcrProvider::UBA, $transaction->provider);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
    }

    public function test_transaction_initiation_fails_for_non_2XX_response()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/charge' => Http::response([], 400, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => strval($merchant_reference)
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
    }

    public function test_will_fail_when_non_success_initiation_response_revieved()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "response"                       => [
                    "response_code"              => "X0",
                    "response_message"           => "Unrecorgnized response code",
                ]
            ], 200, [])

        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => strval($merchant_reference)
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals("Unrecorgnized response code", $transaction->gateway_message);
        $this->assertEquals(null, $transaction->expecting);
    }


    public function test_transaction_initiation_can_handle_uba_error_message()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/charge' => Http::response([
                "error" => [
                    "cause"    => "CONFLICT",
                    "messages" => ["Reference: custom_reference conflicts with an existing transaction"]
                ]
            ], 200, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => strval($merchant_reference)
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Reference: custom_reference conflicts with an existing transaction", $transaction->gateway_message);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
    }



    public function test_can_continue_with_received_otp()
    {

        $merchant_reference  = $this->genUniqRef();
        $reference           = $this->genUniqRef();

        $provider_identifier = Str::random(10);

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_OTP,
            'provider'           => DcrProvider::UBA,
            'local_metadata'     => json_encode(['transaction_number' => '123455']),
            'bin'                => $this->bin,
            'last4'              => $this->last4,
            'expiry_month'       => "05",
            'expiry_year'        => "30"
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/validate' => Http::response([
                "response"                       => [
                    "response_code"              => "00",
                    "response_message"           => "Approved",
                    "reference"                  => $merchant_reference,
                    "retrieval_reference_number" => "000351678373",
                    "transaction_number"         => $provider_identifier,
                    "amount"                     => $this->amount * 100,
                    "metadata"                   => [
                        "hello"                  => "world",
                    ],
                    "card_token"                 => $provider_identifier
                ]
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
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $merchant_reference,
                    "amount" => $this->amount,
                    "channel" => DcrProvider::UBA,
                    "gateway_message" => "Approved",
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
                    "environment" => "live",
                    "retrieval_reference_number" => "000351678373",
                    "stan" => null
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertNull($transaction->local_metadata);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Approved", $transaction->gateway_message);
    }

    public function test_will_fail_if_otp_validation_returns_non_2XX_response()
    {

        $merchant_reference  = $this->genUniqRef();
        $reference           = $this->genUniqRef();

        $provider_identifier = Str::random(10);

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_OTP,
            'provider'           => DcrProvider::UBA,
            'local_metadata'     => json_encode(['transaction_number' => '123455']),
            'bin'                => $this->bin,
            'last4'              => $this->last4,
            'expiry_month'       => "05",
            'expiry_year'        => "30"
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/validate' => Http::response([
                "response"                       => [
                    "response_code"              => "XX",
                    "response_message"           => "Possible error message",
                ]
            ], 500, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "otp"        => "0000",
        ];

        $response = $this->postJson('/api/submit-otp', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertNull($transaction->local_metadata);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Possible error message", $transaction->gateway_message);
    }


    public function test_will_fail_when_non_success_validate_response_revieved()
    {
        $merchant_reference  = $this->genUniqRef();
        $reference           = $this->genUniqRef();

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_OTP,
            'provider'           => DcrProvider::UBA,
            'local_metadata'     => json_encode(['transaction_number' => '123455']),
            'bin'                => $this->bin,
            'last4'              => $this->last4,
            'expiry_month'       => "05",
            'expiry_year'        => "30"
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'onuscards.ubagroup.com/api/validate' => Http::response([
                "response"                       => [
                    "response_code"              => "XXX",
                    "response_message"           => "Possible error message",
                ]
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
                "message" => ResponseMessage::CHARGE_ATTEMPT,
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertNull($transaction->local_metadata);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Possible error message", $transaction->gateway_message);
    }
}
