<?php

namespace Tests\Feature\Api\Uba;

use Tests\TestCase;
use App\Enums\ErrorCode;
use App\Models\Merchant;
use App\Traits\HashTrait;
use App\Models\Transaction;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use App\Enums\TransactionType;
use Laravel\Passport\Passport;
use App\Enums\TransactionStatus;
use App\Enums\TransactionProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class UbaRefundControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    protected $providerCode = "033";

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_can_refund_amount_successfully()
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
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);


        Transaction::factory()->create([
            'merchant_reference' => $merchant_reference,
            'merchant_uuid' => $merchant_uuid,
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
            'provider_cbn_code' => $this->providerCode,
            'type' => TransactionType::COLLECTION,
            'requires_confirmation' => false,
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
            "merchant_uuid" => $merchant_uuid,
            "tranx_reference" => $merchant_reference,
            "reference" => $this->genUniqRef(),
            "amount" => "200",
            "metadata" => [
                "reason" => "Out of stock"
            ]
        ];

        $response = $this->postJson('/api/refund', $payload);

        dd($response->content());

        // $response->assertStatus(200)
        //     ->assertExactJson([
        //         "status"                    => true,
        //         "message"                   => "Charge Attempted",
        //         "data"                      => [
        //             "status"                => "success",
        //             "requires_confirmation" => true,
        //             "message"               => "Press the white button on your UBA token and type the transaction code generated",
        //             "reference"             => $merchant_reference,
        //             "provider"              => TransactionProvider::UBA
        //         ]
        //     ]);

        // $this->assertDatabaseHas('transactions', [
        //     'merchant_reference' => $merchant_reference,
        //     'status'             => TransactionStatus::PROCESSING,
        //     'identifier_ref'     => $provider_identifier,
        //     'amount'             => $amount_unit,
        //     'bin'                => '517868',
        //     'last4'              => '0002'
        // ]);
    }
}
