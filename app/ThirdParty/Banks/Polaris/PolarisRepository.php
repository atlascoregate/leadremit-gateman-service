<?php

namespace App\ThirdParty\Banks\Gtb;


use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;

class PolarisRepository
{
    use HttpRequestHelperTrait;

    private $clientInstance;


    public function __construct()
    {

        $gtb_config = config('dcr.gtb');

        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "text/plain",
            "cache-control" => "no-cache",
            "Sender" =>  Utility::throwFalsey($gtb_config['sender'])
        ])->withOptions([
            'verify' => false,
        ])->baseUrl(Utility::throwFalsey($gtb_config['base_url']));
    }


}
