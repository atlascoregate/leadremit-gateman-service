<?php

namespace Tests\Feature\Fcmb;

use Tests\TestCase;
use App\Models\Merchant;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Models\Transaction;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;

class FcmbConfirmControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_confirm_transaction_ok()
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
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);
        $bin                 = "467875";
        $last4               = "2321";
        $pan                 = "4678751000000002";
        $cvv                 = encrypt("123");

        $tr = Transaction::factory()->create([
            'merchant_reference'    => $merchant_reference,
            'merchant_uuid'         => $merchant->uuid,
            'identifier_ref'        => $provider_identifier,
            'status'                => TransactionStatus::PROCESSING,
            'bin'                   => $bin,
            'last4'                 => $last4,
            'amount'                => $amount_unit,
            'provider'              => DcrProvider::FCMB,
            'local_metadata'        => json_encode(['pan' => $pan, 'cvv' => $cvv]),
            'requires_confirmation' => true
        ]);


        Http::fake([

            'devapi.fcmb.com/CardonWeb-clone/CardOnWeb/v1/b2cCardPaymentConfirmation' => Http::response([
                "data" => [
                   
                ],
                "description" => "Operation was successful",
                "code" => "00"
            ], 200, [])

        ]);

        $payload = [
            "merchant_uuid" => $merchant_uuid,
            "reference"     => $merchant_reference,
            "token"         => "123456"
        ];

        $response = $this->postJson('/api/confirm', $payload, $headers);

        $response->assertStatus(200)
            ->assertJson([
                "status" => true,
                "message" => "Charge Confirmation",
                "data" => [
                    "status" => "success",
                    "reference" => $merchant_reference,
                    "message" => "successful",
                    "gateway_message" => "Successful"
                ]
            ]);

        $transaction = Transaction::getMerchantTransaction($merchant->uuid, $merchant_reference);

        $this->assertEquals(TransactionStatus::SUCCESS, $transaction->status);
        $this->assertNotNull($transaction->identifier_ref);
        $this->assertNull($transaction->error_message);
    }
}
