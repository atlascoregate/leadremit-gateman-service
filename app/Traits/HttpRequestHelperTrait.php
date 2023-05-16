<?php 
namespace App\Traits;

use App\Events\RpcCall;

trait HttpRequestHelperTrait {

    protected function postRequest($url, $data)
    {

        $response = $this->clientInstance->post($url, $data);

        event(new RpcCall(get_class($this), $url, 'POST', $response->json(), $data));

        return json_decode($response->body());
    }

    protected function getRequest($url)
    {
        $response = $this->clientInstance->post($url);

        event(new RpcCall(get_class($this), $url, 'GET', $response->json(), []));

        return json_decode($response->body());
    }

    
}