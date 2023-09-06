<?php

namespace App\Traits;

use App\Events\RpcCall;
use App\Enums\ErrorMessage;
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
     * @throws \App\Exceptions\CustomException
     */
    protected function postRequest($url, array $data, $log = true)
    {
        try {

            $response = $this->clientInstance->post($url, $data);

            $log && event(new RpcCall(get_class($this), $url, 'POST', $response->body(), $response->status(), $data));

            return $response;
        } catch (ConnectionException $th) {

            Log::error(sprintf("Unable to establish connection with %s", get_class($this)));

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }
    }

    /**
     * Make a get request
     * 
     * @param string $url
     * @param bool $log | true to log the request data
     * @throws \App\Exceptions\CustomException
     */
    protected function getRequest($url, $log = false)
    {
        try {

            $response = $this->clientInstance->get($url);

            $log && event(new RpcCall(get_class($this), $url, 'GET', $response->json(), $response->status(), []));

            return $response;
            
        } catch (ConnectionException $th) {

            Log::error(sprintf("Unable to establish connection with %s", get_class($this)));

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }

    }
}
