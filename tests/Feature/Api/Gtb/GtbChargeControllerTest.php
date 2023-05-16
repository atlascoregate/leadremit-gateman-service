<?php

namespace Tests\Feature\Api\Gtb;

use App\Enums\ErrorCode;
use App\Enums\TransactionProvider;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use Tests\TestCase;
use App\Traits\HashTrait;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\ChargeInterface;

class GtbChargeControllerTest extends TestCase
{
    use RefreshDatabase, HashTrait;

    public function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_can_get_token_successfully()
    {
        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $merchant_reference  = $this->genUniqRef();
        $amount_base         = 1000;
        $amount_unit         = 100000;
        $merchant_uuid       = fake()->uuid();
        $provider_identifier = Str::random(10);

        Http::fake([
            '10.83.1.10:10011/ajipaycardwebpayment/' => Http::response([
                "transactionid" => "000000000001",
                "terminalid" => "30570001",
                "merchantid" => "305700000000001",
                "merchantname" => "Test Merchant",
                "pan" => "",
                "token_type" => "1",
                "responsecode" => "00",
                "responsemessage" => "Successful"
            ], 200, [])
        ]);


    }
}
