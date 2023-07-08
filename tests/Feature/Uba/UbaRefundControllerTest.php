<?php

namespace Tests\Feature\Uba;

use Tests\TestCase;
use App\Traits\HashTrait;
use App\Models\Transaction;
use Illuminate\Support\Str;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestHelperTrait;

class UbaRefundControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait, TestHelperTrait;

    protected $providerCode = "033";

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->merchantSetup();
    }

    public function test_refund_endpoint_ok()
    {

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;
        $provider_identifier = Str::random(10);


        Transaction::factory()->create([
            'merchant_reference' => $merchant_reference,
            'merchant_uuid' => $this->merchant->uuid,
            'status' => TransactionStatus::SUCCESS,
            'amount' => $amount_unit,
            'reference' => md5(uniqid() . time()),
            'identifier_ref' => $provider_identifier,
            'merchant_reference' => $merchant_reference,
            'bin' => null,
            'last4' => null,
            'expiry_month' => null,
            'expiry_year' => null,
            'metadata' => json_encode([]),
            'local_metadata' => json_encode([]),
            'provider' => TransactionProvider::UBA,
            'type' => TransactionType::COLLECTION,
            'requires_otp_confirmation' => false,
            'error_message' => ''
        ]);

        Http::fake([
            'onuscards.ubagroup.com/api/refund' => Http::response([
                "response"                       => [
                    "response_code"              => "00",
                    "response_message"           => "Approved",
                    "reference"                  => $merchant_reference,
                    "retrieval_reference_number" => "UNAVAILABLE.",
                    "transaction_number"         => $provider_identifier,
                    "amount"                     => -$amount_unit,
                    "metadata"                   => [
                        "hello"                  => "world",
                    ],
                    "card_token"                     => "TK_3pj75v44na0ms1jsdxcg2wv67dw",
                    "refunding"                      => [
                        "response_code"              => "00",
                        "response_message"           => "Approved",
                        "reference"                  => "4686c965ddb117044f690305381c0468",
                        "retrieval_reference_number" => "UNAVAILABLE.",
                        "transaction_number"         => 49757,
                        "amount"                     => 40000,
                        "metadata"                   => [
                            "card_token"             => "TK_3pj75v44na0ms1jsdxcg2wv67dw"
                        ]
                    ]
                ]
            ], 200, [])
        ]);

        $payload = [
            "tranx_reference" => $merchant_reference,
            "reference" => $this->genUniqRef(),
            "amount" => "200",
            "metadata" => [
                "reason" => "Out of stock"
            ]
        ];

        $response = $this->postJson('/api/refund', $payload, $this->headers);

        dd($response->content());
    }
}
