<?php

namespace App\ThirdParty\Providers\Polaris;


use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;

class PolarisService
{
    use HttpRequestHelperTrait;

    private $clientInstance;

    public function __construct()
    {
        $polaris_config = config('dcr.polaris');

        $this->clientInstance = Http::withHeaders([
            "Content-Type"  => "application/json",
            "cache-control" => "no-cache",
            "Authorization" =>  "",
            "Signature"     =>  $this->computePolarisSignature()
        ])->baseUrl(Utility::throwFalsey($polaris_config['base_url']));
    }

    private function computePolarisSignature() {

    }


}
