<?php

namespace App\ThirdParty\Providers\Interswitch;

use App\Utilities\Utility;
use App\Enums\ErrorMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;

class InterswitchService
{
    use HttpRequestHelperTrait;

    const OAUTH_TOKEN = "/passport/oauth/token";

    const CHARGE = '/api/v3/purchases';

    const REQUERY = '/collections/api/v1/gettransaction.json?merchantCode=%s&transactionReference=%s&amount=%s';

    const AUTHORIZE_TRANSACTION = '/api/v3/purchases/otps/auths';

    private PendingRequest $clientInstance;

    private function setInstanceWithAccessToken(): void
    {
        $config = config('dcr.interswitch');

        $client_id      = Utility::throwFalsey($config['client_id']);
        $token_base_url = Utility::throwFalsey($config['token_base_url']);
        $base_url       = Utility::throwFalsey($config['base_url']);
        $client_secret  = Utility::throwFalsey($config['client_secret']);

        $authorization = base64_encode(sprintf("%s:%s", $client_id, $client_secret));

        try {

            $authTokenResp = Http::withOptions([
                'verify' => false,
            ])->withHeaders([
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

            Log::debug(sprintf("[INTERSWITCH]::Token generated successfully."));


            $this->clientInstance = Http::withHeaders([
                "Content-Type"  => "application/json",
                "accept"        => "application/json",
                "cache-control" => "no-cache"
            ])
                ->withToken($accessToken)
                ->baseUrl($base_url);
        } catch (ConnectionException $th) {

            Log::error(sprintf("[INTERSWITCH]::Unable to establish connection for token generation"));

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }
    }

    /**
     * @param array $payload
     * @return Illuminate\Http\Client\Response
     */
    public function charge($payload): Response
    {
        $this->setInstanceWithAccessToken();

        return $this->postRequest(self::CHARGE, $payload);
    }

    /**
     * @param array $payload
     * @return Illuminate\Http\Client\Response
     */
    public function authorizeTransaction($payload): Response
    {
        $this->setInstanceWithAccessToken();

        return $this->postRequest(self::AUTHORIZE_TRANSACTION, $payload);
    }

    /**
     * @param string $reference
     * @return Illuminate\Http\Client\Response
     */
    public function query($reference): Response
    {
        return $this->getRequest(str_replace(':reference', $reference, self::REQUERY));
    }
}
