<?php

namespace App\Traits;

use App\Events\RpcCall;

trait HttpRequestHelperTrait
{

    /**
     * Make a post request - handles encryption and logging
     * 
     * @param string $url
     * @param 
     */
    protected function postRequest($url, array $data, bool $useEncryption = true)
    {

        if (isset($this->encryptionClass) && $useEncryption) {

            $encryptionClass = resolve($this->encryptionClass);

            $data = $encryptionClass->encrypt($data);

        }

        $response = $this->clientInstance->post($url, $data);

        if (isset($encryptionClass)) {

            $response = $encryptionClass->decrypt($response);

            return json_decode($response);
        }

        // event(new RpcCall(get_class($this), $url, 'POST', $response->json(), $data));

        return json_decode($response->body());
    }

    protected function getRequest($url)
    {
        $response = $this->clientInstance->post($url);

        // event(new RpcCall(get_class($this), $url, 'GET', $response->json(), []));

        return json_decode($response->body());
    }
}
