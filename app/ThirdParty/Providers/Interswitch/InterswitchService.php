<?php

namespace App\ThirdParty\Providers\Interswitch;

use App\Utilities\Utility;
use App\Enums\ErrorMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;

class InterswitchService
{
    use HttpRequestHelperTrait;

    const OAUTH_TOKEN = "/passport/oauth/token";

    const CHARGE       = '/api/v3/purchases';

    const REQUERY      = '/collections/api/v1/gettransaction.json?merchantCode=%s&transactionReference=%s&amount=%s /';

    const SUBMIT_OTP   = '/api/v3/purchases/otps/auths';

    /**
     *@var Illuminate\Support\Facades\Http $clientInstance
     */
    private $clientInstance;

    private function setInstanceWithAccessToken()
    {
        $config = config('dcr.interswitch');

        $client_id      = Utility::throwFalsey($config['client_id']);
        $token_base_url = Utility::throwFalsey($config['token_base_url']);
        $base_url       = Utility::throwFalsey($config['base_url']);
        $client_secret  = Utility::throwFalsey($config['client_secret']);

        $authorization = base64_encode(sprintf("%s:%s", $client_id, $client_secret));

        $authTokenResp = Http::withHeaders([
            'Authorization' => sprintf("Basic %s", $authorization)
        ])
            ->baseUrl($token_base_url)
            ->asForm()
            ->post(SELF::OAUTH_TOKEN, [
                'grant_type' => 'client_credentials',
            ]);

        if ($authTokenResp->status() !== 200) {

            Log::error(sprintf("Unable to get access_token for interswitch transaction. HTTP Response: %s", $authTokenResp->body()));

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }

        $authTokenResp = json_decode($authTokenResp->body());

        $accessToken = $authTokenResp->access_token;

        $this->clientInstance = Http::withHeaders([
            "Content-Type"  => "application/json",
            "accept"        => "application/json",
            "cache-control" => "no-cache"
        ])
            ->withToken($accessToken)
            ->baseUrl($base_url);
    }

    public function charge($payload)
    {
        $this->setInstanceWithAccessToken();

        return $this->postRequest(self::CHARGE, $payload);
    }

    public function submitOtp($payload)
    {
        $this->setInstanceWithAccessToken();

        return $this->postRequest(self::SUBMIT_OTP, $payload);
    }

    public function query($reference)
    {
        return $this->getRequest(str_replace(':reference', $reference, self::REQUERY));
    }

    // public function refund($payload)
    // {
    //     return $this->postRequest(self::REFUND, $payload);
    // }
}
