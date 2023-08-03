<?php

namespace App\ThirdParty\Providers\Interswitch;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;


class InterswitchService
{
    use HttpRequestHelperTrait;

    const OAUTH_TOKEN = "/passport/oauth/token";

    const CHARGE       = '/charge';

    const SUBMIT_PIN   = '/charge/submit_pin';

    const SUBMIT_OTP   = '/charge/submit_otp';

    const SUBMIT_PHONE = '/charge/submit_phone';

    const QUERY        = '/api/query/:reference';

    const REFUND       = '/api/refund';

    private $clientInstance;

    public function __construct()
    {
        $config = config('dcr.interswitch');

        $client_id     = Utility::throwFalsey($config['client_id']);
        $base_url      = Utility::throwFalsey($config['base_url']);
        $client_secret = Utility::throwFalsey($config['client_secret']);

        $authorization = base64_encode(sprintf("%s:%s", $client_id, $client_secret));

        $response = Http::withHeaders([
            'Authorization' => sprintf("Basic %s", $authorization),
            'Content-Type' => 'application/x-www-form-urlencoded',
        ])
            ->baseUrl($base_url)
            ->post(SELF::OAUTH_TOKEN, [
                'grant_type' => 'client_credentials',
            ]);

        dd($response->body());


        // $config = config('dcr.interswitch');

        // $this->clientInstance = Http::withHeaders([
        //     "Content-Type" => "application/json",
        //     "cache-control" => "no-cache"
        // ])->withToken(Utility::throwFalsey($config['api_key']))
        //     ->baseUrl(Utility::throwFalsey($config['base_url']));
    }

    private function getToken()
    {
    }

    public function charge($payload)
    {
        return $this->postRequest(self::CHARGE, $payload);
    }

    public function submitPin($payload)
    {

        return $this->postRequest(self::SUBMIT_PIN, $payload);
    }

    public function submitOtp($payload)
    {

        return $this->postRequest(self::SUBMIT_OTP, $payload);
    }

    public function submitPhone($payload)
    {

        return $this->postRequest(self::SUBMIT_PHONE, $payload);
    }

    public function query($reference)
    {
        return $this->getRequest(str_replace(':reference', $reference, self::QUERY));
    }

    public function refund($payload)
    {
        return $this->postRequest(self::REFUND, $payload);
    }
}
