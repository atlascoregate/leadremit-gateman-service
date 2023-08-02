<?php

namespace Tests;

use App\Models\Merchant;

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

        $api_key = md5(time() . uniqid());

        $this->merchant = $merchant =  Merchant::factory()->create([
            'api_key' => bcrypt($api_key)
        ]);

        $this->headers = [
            'x-api-key'     => $api_key,
            'x-merchant-id' => $merchant->merchant_id
        ];
    }
}
