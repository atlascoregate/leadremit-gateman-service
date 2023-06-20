<?php

namespace Tests\Feature\Api\Gtb;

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

class GtbConfirmControllerTest extends TestCase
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

        $merchant_reference  = $merchant->uuid;
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);
        $card_token          = "TK_" . Str::random(20);
        $bin                 = "542321";
        $last4               = "2321";
        $pan                 = encrypt("5178681000000002");
        $cvv                 = encrypt("123");

        $tr = Transaction::factory()->create([
            'merchant_reference'    => $merchant_reference,
            'merchant_uuid'         => $merchant_uuid,
            'identifier_ref'        => $provider_identifier,
            'status'                => TransactionStatus::PROCESSING,
            'bin'                   => $bin,
            'last4'                 => $last4,
            'amount'                => $amount_unit,
            'provider'              => DcrProvider::GTB,
            'local_metadata'        => json_encode(['pan' => $pan, 'cvv' => $cvv]),
            'requires_confirmation' => true
        ]);


        Http::fake([

            'dcr-java.gtb-encryption-1:8080/uniswitch/encrypt' => Http::response([
                "message" => "<mock hash here>", // Not required for mock test
            ], 200, []),

            '10.83.1.10:10011/ajipaycardwebpayment/processpayments' => Http::response([], 200, []),

            'dcr-java.gtb-encryption-1:8080/uniswitch/decrypt' => Http::response([
                "message" => json_encode([
                    "datetime"        => "230524121601",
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
            "merchant_uuid" => $merchant_uuid,
            "reference"     => $merchant_reference,
            "token"         => "123456"
        ];

        $response = $this->postJson('/api/confirm', $payload, $headers);

        dd($response->content());

        $response->assertStatus(200)
            ->assertExactJson([
                "status"  => true,
                "message" => "Confirmation successful"
            ]);

        $this->assertDatabaseHas('transactions', [
            'merchant_reference'  => $merchant_reference,
            'status'              => TransactionStatus::SUCCESS,
            'identifier_ref'      => $provider_identifier,
            'amount'              => $amount_unit,
            'bin'                 => $bin,
            'last4'               => $last4,
            'authorization_token' => $card_token
        ]);
    }

    public function test_can_handle_failure_scenerio_gracefully()
    {

        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );
        #handle
    }
}
