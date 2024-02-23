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
use App\Enums\ResponseStatus;
use App\Enums\ResponseMessage;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class GtbTest extends TestCase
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
        "issuer" => "GUARANTY TRUST BANK PLC",
        "valid" => true,
        "card-type" => "DEBIT",
    ];

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        Channel::firstOrCreate([
            "name"       => DcrProvider::GTB,
            "currency"   => CurrencyType::NIGERIA,
            "status"     => ChannelStatus::ACTIVE,
            "is_default" => false
        ]);

        $this->merchantSetup();
    }

    public function test_initiation_works()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU...", // Not required for mock test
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
        $this->assertEquals(DcrProvider::GTB, $transaction->provider);
        $this->assertEquals("Successful", $transaction->gateway_message);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
    }

    public function test_initiate_invalid_get_token_response_fails()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU...", // Not required for mock test
            ], 200, []),
            '10.83.1.10:10011/ajipaycardwebpayment/generatetokens' => Http::response([], 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
                "message" => json_encode([
                    "terminalid"      => "30570001",
                    "responsemessage" => "Failed"
                ])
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
        $this->assertEquals(null, $transaction->expecting);
    }

    public function test_initiate_fails_if_unable_to_decrypt_response()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU...", // Not required for mock test
            ], 200, []),
            '10.83.1.10:10011/ajipaycardwebpayment/generatetokens' => Http::response([], 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
                "message" => ""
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
        $this->assertEquals(null, $transaction->expecting);
    }

    public function test_initiate_non_success_get_token_response_fails()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU...", // Not required for mock test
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
                    "responsecode"    => "86",
                    "responsemessage" => "Token validation failed"
                ])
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
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Token validation failed", $transaction->gateway_message);
    }

    public function test_can_continue_with_received_otp()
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
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_OTP,
            'provider'           => DcrProvider::GTB,
            'local_metadata'     => json_encode($local_metadata),
            'bin'                => $this->bin,
            'last4'              => $this->last4,
            'expiry_month'       => "05",
            'expiry_year'        => "30"
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU...", // Not required for mock test
            ], 200, []),
            '10.83.1.10:10011/ajipaycardwebpayment/processpayments' => Http::response([], 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
                "message" => json_encode([
                    "terminalid"      => "30570001",
                    "transactionid"   => "000351678373",
                    "merchantid"      => "307500000000001",
                    "merchantname"    => "Test Merchant",
                    "pan"             => $this->pan,
                    "cvv"             => "123",
                    "tokentype"       => "1",
                    "responsecode"    => "00",
                    "responsemessage" => "Successful"
                ])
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
                    "amount" => floatval($this->amount),
                    "channel" => DcrProvider::GTB,
                    "gateway_message" => "Successful",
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
                    "stan" => "000351"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertNull($transaction->local_metadata);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Successful", $transaction->gateway_message);
    }

    public function test_otp_confirmation_invalid_response_fails()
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
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_OTP,
            'provider'           => DcrProvider::GTB,
            'local_metadata'     => json_encode($local_metadata),
            'bin'                => $this->bin,
            'last4'              => $this->last4,
            'expiry_month'       => "05",
            'expiry_year'        => "30"
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU...", // Not required for mock test
            ], 200, []),
            '10.83.1.10:10011/ajipaycardwebpayment/processpayments' => Http::response([], 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
                "message" => json_encode([
                    "terminalid"      => "30570001",
                    "transactionid"   => "000000000001",
                ])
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
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertNull($transaction->local_metadata);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
    }

    public function test_otp_confirmation_non_success_response_fails()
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
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_OTP,
            'provider'           => DcrProvider::GTB,
            'local_metadata'     => json_encode($local_metadata),
            'bin'                => $this->bin,
            'last4'              => $this->last4,
            'expiry_month'       => "05",
            'expiry_year'        => "30"
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "MG2wSGf1a/qnCGqSX8Zvcr0h8WrzNDc2U8pCT9X7uG5/NLTzo7kI7QSU...", // Not required for mock test
            ], 200, []),
            '10.83.1.10:10011/ajipaycardwebpayment/processpayments' => Http::response([], 200, []),
            'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
                "message" => json_encode([
                    "terminalid"      => "30570001",
                    "transactionid"   => "000000000001",
                    "merchantid"      => "307500000000001",
                    "merchantname"    => "Test Merchant",
                    "pan"             => $this->pan,
                    "cvv"             => "123",
                    "tokentype"       => "1",
                    "responsecode"    => "86",
                    "responsemessage" => "Token validation failed"
                ])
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
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertNull($transaction->local_metadata);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Token validation failed", $transaction->gateway_message);
    }
}
