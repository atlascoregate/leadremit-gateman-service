<?php

namespace Tests;

use App\Models\Merchant;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Http;

trait TestHelperTrait
{

    public $merchant;

    public $headers;

    public function merchantSetup()
    {
        putenv('API_ENVIRONMENT=production');

        $this->doSetup();
    }

    public function merchantSetupMock()
    {
        putenv('API_ENVIRONMENT=sandbox');

        $this->doSetup();
    }

    private function doSetup()
    {

        Passport::actingAsClient(
            Client::factory()->create(),
            ['api_only']
        );

        $this->merchant = $merchant =  Merchant::factory()->create();

        $this->headers = [
            'x-api-key'       => $merchant->live_key,
            'x-merchant-uuid' => $merchant->uuid
        ];
    }
}
