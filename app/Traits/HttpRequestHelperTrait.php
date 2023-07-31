<?php

namespace App\Traits;

use App\Events\RpcCall;
use App\Enums\ErrorCode;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\ConnectionException;

trait HttpRequestHelperTrait
{

    /**
     * Make a post request
     * 
     * @param string $url
     * @param array $data 
     * @param bool $log | true to log the request data
     */
    protected function postRequest($url, array $data, $log = true)
    {
        try {

            $response = $this->clientInstance->post($url, $data);

            $log && event(new RpcCall(get_class($this), $url, 'POST', $response->json(), $data));

            return $response;
        } catch (ConnectionException $th) {

            Log::error(sprintf("Unable to establish connection with %s", get_class($this)));

            __error("Unable to establish connection with gateway", ErrorCode::CONNECTION_ERROR, 500);
        }
    }

    protected function getRequest($url, $log = false)
    {
        $response = $this->clientInstance->post($url);

        $log && event(new RpcCall(get_class($this), $url, 'GET', $response->json(), []));

        return json_decode($response->body());
    }
}
