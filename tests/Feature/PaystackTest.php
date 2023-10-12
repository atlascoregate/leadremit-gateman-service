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
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class PaystackTest extends TestCase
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
        "issuer" => "TEST DEMO BANK PLC",
        "valid" => true,
        "card-type" => "DEBIT",
    ];

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        Channel::firstOrCreate([
            "name"       => DcrProvider::PAYSTACK,
            "currency"   => CurrencyType::NIGERIA,
            "status"     => ChannelStatus::ACTIVE,
            "is_default" => true
        ]);

        $this->merchantSetup();
    }

    public function test_paystack_charge_initiation_works()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $merchant_reference,
                    "amount" => $this->amount,
                    "message" => null,
                    "gateway_response" => "Successful",
                ]
            ], 200, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => strval($merchant_reference),
                    "amount" => $this->amount,
                    "channel" => "PAYSTACK",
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
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
        $this->assertEquals(DcrProvider::PAYSTACK, $transaction->provider);
        $this->assertEquals("Successful", $transaction->gateway_message);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
        $this->assertEquals($this->resolved_card['issuer'], $transaction->card_issuer);
        $this->assertEquals($this->resolved_card['card-brand'], $transaction->card_brand);
        $this->assertEquals($this->resolved_card['card-type'], $transaction->card_type);
    }

    public function test_paystack_charge_without_verification_fails_if_paystack_returns_false()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => false,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => $merchant_reference,
                    "message" => "Expired card",
                ]
            ], 200, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => $merchant_reference
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals("Expired card", $transaction->gateway_message);
        $this->assertEquals(null, $transaction->expecting);
    }

    public function test_transaction_can_require_redirect_auth()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        $url                 = "https://standard.paystack.co/charge/auth/6cf4552bbsahj8a5e4a?lang=en";

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "open_url",
                    "url" => $url,
                    "reference" => $reference
                ]
            ], 200, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);

        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "redirect_auth",
                    "reference" => $merchant_reference,
                    "redirect_auth_data" => [
                        "url" => $url,
                        "token" => null,
                        "md" => null
                    ],
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals(null, $transaction->identifier_ref);
        $this->assertEquals(ExpectingType::REDIRECT_AUTH, $transaction->expecting);
    }

    public function test_transaction_can_require_for_pin()
    {

        $merchant_reference  = $this->genUniqRef();

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "send_pin",
                    "reference" => $merchant_reference,
                ]
            ], 200, [])
        ]);

        $payload = $this->initiatePayload($merchant_reference);



        $response = $this->postJson('/api/initiate', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => "send_pin",
                    "reference" => $merchant_reference,
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals("Charge Attempted", $transaction->gateway_message);
        $this->assertEquals("send_pin", $transaction->expecting);
    }

    public function test_transaction_can_continue_from_pin()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_PIN,
            'provider'           => DcrProvider::PAYSTACK,
            'expiry_month'       => "05",
            'expiry_year'        => "30",
            'last4'              => $this->last4,
            'bin'                => $this->bin
        ]);


        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge/submit_pin' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $reference,
                    "amount" => $this->amount,
                    "message" => null,
                    "gateway_response" => "Successful",
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "1234",

        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $merchant_reference,
                    "amount" => floatval($this->amount),
                    "channel" => DcrProvider::PAYSTACK,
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
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
        $this->assertEquals(DcrProvider::PAYSTACK, $transaction->provider);
        $this->assertEquals("Successful", $transaction->gateway_message);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
    }

    public function test_merchant_can_require_otp_validation_after_successful_pin_validation()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_PIN,
            'provider'           => DcrProvider::PAYSTACK,
            'expiry_month'       => "05",
            'expiry_year'        => "30",
            'last4'              => $this->last4,
            'bin'                => $this->bin
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge/submit_pin' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "reference" => "0t4gwo2ft6q0n9h",
                    "status" => "send_otp",
                    "display_text" => "Please send OTP"
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "1234",

        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ExpectingType::SEND_OTP,
                    "reference" => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals(ExpectingType::SEND_OTP, $transaction->expecting);
    }

    public function test_transaction_can_continue_from_otp()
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
            'provider'           => DcrProvider::PAYSTACK,
            'expiry_month'       => "05",
            'expiry_year'        => "30",
            'last4'              => $this->last4,
            'bin'                => $this->bin
        ]);


        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge/submit_otp' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $reference,
                    "amount" => $this->amount,
                    "message" => null,
                    "gateway_response" => "Successful",
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "otp"        => "1234",

        ];

        $response = $this->postJson('/api/submit-otp', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $merchant_reference,
                    "amount" => floatval($this->amount),
                    "channel" => DcrProvider::PAYSTACK,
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
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals("Successful", $transaction->gateway_message);
    }


    public function test_transaction_can_continue_from_require_auth()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = "helloreference";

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
            'expecting'          => ExpectingType::REDIRECT_AUTH,
            'provider'           => DcrProvider::PAYSTACK,
            'local_metadata'     => json_encode($local_metadata),
            'expiry_month'       => "05",
            'expiry_year'        => "30",
            'last4'              => $this->last4,
            'bin'                => $this->bin
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/transaction/verify/helloreference' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status"    => ResponseStatus::SUCCESS,
                    "reference" => $reference,
                    "amount"    => $this->amount,
                    "message"   => null,
                    "gateway_response" => "Successful",
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
        ];

        $response = $this->postJson('/api/redirect-auth-callback', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $merchant_reference,
                    "amount" => $this->amount,
                    "channel" => "PAYSTACK",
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
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals(null, $transaction->identifier_ref);
        $this->assertEquals(null, $transaction->expecting);
    }

    public function test_transaction_fails_when_require_auth_validation_returns_failed_response_status()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = "helloreference";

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
            'expecting'          => ExpectingType::REDIRECT_AUTH,
            'provider'           => DcrProvider::PAYSTACK,
            'local_metadata'     => json_encode($local_metadata),
            'expiry_month'       => "05",
            'expiry_year'        => "30",
            'last4'              => $this->last4,
            'bin'                => $this->bin
        ]);

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/transaction/verify/helloreference' => Http::response([
                "status" => false,
                "message" => "Charge Attempted"
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
        ];

        $response = $this->postJson('/api/redirect-auth-callback', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals(null, $transaction->identifier_ref);
        $this->assertEquals(null, $transaction->expecting);
    }

    public function test_paystack_handles_pending_transaction()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_PIN,
            'provider'           => DcrProvider::PAYSTACK,
            'expiry_month'       => "05",
            'expiry_year'        => "30",
            'last4'              => $this->last4,
            'bin'                => $this->bin
        ]);


        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge/submit_pin' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::PENDING,
                    "reference" => $reference,
                ]
            ], 200, []),
            sprintf("api.paystack.co/charge/%s", $reference) => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $reference,
                    "gateway_response" => "Payment authorized.",
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "1234",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::SUCCESS,
                    "reference" => $merchant_reference,
                    "amount" => floatval($this->amount),
                    "channel" => DcrProvider::PAYSTACK,
                    "gateway_message" => "Payment authorized.",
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
        $this->assertEquals(floatval($this->amount), $transaction->amount);
        $this->assertEquals(null, $transaction->expecting);
        $this->assertEquals(TransactionType::COLLECTION, $transaction->type);
        $this->assertEquals(DcrProvider::PAYSTACK, $transaction->provider);
        $this->assertEquals($this->bin, $transaction->bin);
        $this->assertEquals($this->last4, $transaction->last4);
    }

    public function test_paystack_will_fail_pending_transaction()
    {

        $merchant_reference  = $this->genUniqRef();

        $reference           = $this->genUniqRef();

        Transaction::factory()->create([
            'merchant_id'        => $this->merchant->id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $this->amount,
            'expecting'          => ExpectingType::SEND_PIN,
            'provider'           => DcrProvider::PAYSTACK,
            'expiry_month'       => "05",
            'expiry_year'        => "30",
            'last4'              => $this->last4,
            'bin'                => $this->bin
        ]);


        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge/submit_pin' => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::PENDING,
                    "reference" => $reference,
                ]
            ], 200, []),
            sprintf("api.paystack.co/charge/%s", $reference) => Http::response([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => $reference,
                    "message" => "The transaction was not completed",
                ]
            ], 200, [])
        ]);

        $payload = [
            "reference"  => $merchant_reference,
            "pin"        => "1234",
        ];

        $response = $this->postJson('/api/submit-pin', $payload, $this->headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Attempted",
                "data" => [
                    "status" => ResponseStatus::FAILED,
                    "reference" => $merchant_reference,
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);

    }

 
}
