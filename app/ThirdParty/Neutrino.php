<?php

namespace App\ThirdParty;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;

class Neutrino
{
    use HttpRequestHelperTrait;

    const BIN_LOOKUP = "/bin-lookup";

    private $clientInstance;

    public function __construct()
    {

        $config = config('services.neutrino');

        $this->clientInstance = Http::withHeaders([
            "User-ID" => Utility::throwFalsey($config['user_id']),
            "API-Key" => Utility::throwFalsey($config['api_key']),
            "Content-Type" => "application/json",
            "cache-control" => "no-cache"
        ])->baseUrl(Utility::throwFalsey($config['base_url']));
    }


    public function binLookup($bin)
    {
        return $this->postRequest(self::BIN_LOOKUP, [
            'bin-number' => $bin,
            'customer-ip' => '',
        ])->json();
    }
}
