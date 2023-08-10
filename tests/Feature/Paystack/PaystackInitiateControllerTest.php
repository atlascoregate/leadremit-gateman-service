<?php

namespace Tests\Feature\Paystack;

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
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class PaystackInitiateControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    protected $pan =  "5311651000000002";

    protected $bin = "531165";

    protected $last4 = "0002";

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
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "amount" => $amount_unit,
                    "message" => null,
                    "gateway_response" => "Successful",
                ]
            ], 200, [])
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
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "amount" => $amount_base,
                    "channel" => "PAYSTACK",
                    "gateway_message" => "Successful",
                    "expecting" => null,
                    "merchant" => [
                        "id" => $this->merchant->merchant_id,
                        "name" => $this->merchant->name
                    ],
                    "card" => [
                        "bin" => $this->bin,
                        "last4" => $this->last4,
                        "expiry_month" => "05",
                        "expiry_year" => "30"
                    ],
                    "refund" => [],
                    "metadata" => [
                        "hello" => "world"
                    ],
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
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
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => false,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "failed",
                    "reference" => $merchant_reference,
                    "message" => "Expired card",
                ]
            ], 200, [])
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
                "status" => false,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "failed",
                    "reference" => $merchant_reference,
                    "message" => "Expired card"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::FAILED, $transaction->status);
        $this->assertEquals("Expired card", $transaction->gateway_message);
        $this->assertEquals(null, $transaction->expecting);
    }

    public function test_paystack_charge_will_prompt_for_pin_if_required()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;

        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "send_pin",
                    "reference" => $merchant_reference,
                ]
            ], 200, [])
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

        $this->assertEquals(TransactionStatus::PROCESSING, $transaction->status);
        $this->assertEquals("Charge attempted", $transaction->gateway_message);
        $this->assertEquals("send_pin", $transaction->expecting);
    }

    public function test_merchant_can_continue_from_pin()
    {

        $merchant_reference  = $this->genUniqRef();
        $reference           = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;

        $tranx = Transaction::factory()->create([
            'merchant_id'        => $this->merchant->merchant_id,
            'status'             => TransactionStatus::PROCESSING,
            'merchant_reference' => $merchant_reference,
            'reference'          => $reference,
            'amount'             => $amount_unit,
            'expecting'          => "send_pin",
            'provider'           => DcrProvider::PAYSTACK
        ]);


        Http::fake([
            'neutrinoapi.net/bin-lookup' => Http::response($this->resolved_card, 200, []),
            'api.paystack.co/charge' => Http::response([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $reference,
                    "amount" => $amount_unit,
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

        // dd($response->content());

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge attempted",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "amount" => $amount_base,
                    "channel" => "PAYSTACK",
                    "gateway_message" => "Successful",
                    "expecting" => null,
                    "merchant" => [
                        "id" => $this->merchant->merchant_id,
                        "name" => $this->merchant->name
                    ],
                    "card" => [
                        "bin" => $this->bin,
                        "last4" => $this->last4,
                        "expiry_month" => "05",
                        "expiry_year" => "30"
                    ],
                    "refund" => [],
                    "metadata" => [
                        "hello" => "world"
                    ],
                    "environment" => "live"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($this->merchant->id, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertEquals($amount_unit, $transaction->amount);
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
}
