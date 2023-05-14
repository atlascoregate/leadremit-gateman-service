<?php

namespace App\ThirdParty\Banks\Uba;


use App\Events\RpcCall;
use Illuminate\Support\Facades\Http;
use App\Interface\DcrRepositoryInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;


class UbaRepository implements DcrRepositoryInterface
{

    const CHARGE = '/charge';

    const VALIDATE = '/validate';

    const QUERY = '/query/:reference';

    const REFUND = '/refund';

    public function charge($payload)
    {
        return $this->postRequest(self::CHARGE, $payload);
    }

    public function validate($payload)
    {

        return $this->postRequest(self::VALIDATE, $payload);
    }

    public function query($reference)
    {
        return $this->getRequest(str_replace(':reference', $reference, self::QUERY));
    }

    public function refund($payload)
    {
        return $this->postRequest(self::REFUND, $payload);

    }

    public function postRequest($url, $data)
    {
        $response = Http::uba()->post($url, $data);

        event(new RpcCall(get_class($this), $url, 'POST', $response->json(), $data));

        return json_decode($response->body());
    }

    public function getRequest($url)
    {
        $response = Http::uba()->get($url);

        event(new RpcCall(get_class($this), $url, 'GET', $response->json(), []));

        return json_decode($response->body());
    }
}
