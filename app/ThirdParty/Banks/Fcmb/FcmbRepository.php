<?php 
namespace App\ThirdParty\Banks\Fcmb;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use App\Interface\DcrRepositoryInterface;

class FcmbRepository implements DcrRepositoryInterface {

    use HttpRequestHelperTrait;

    const CHARGE = '/processpayments';

    private $clientInstance;

    public function __construct()
    {

        $fcmb_config = config('dcr.fcmb');

        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "text/plain",
            "cache-control" => "no-cache"
        ])->baseUrl(Utility::throwFalsey($fcmb_config['base_url']));
    }

    public function charge($payload)
    {
        return $this->postRequest(self::CHARGE, $payload);
    }



}