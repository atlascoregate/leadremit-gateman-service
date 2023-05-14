<?php

namespace App\ThirdParty\Banks\Gtb;


use App\Events\RpcCall;
use Illuminate\Support\Facades\Http;
use App\Interface\DcrRepositoryInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;


class GtbRepository implements DcrRepositoryInterface
{

    const CHARGE = '/charge';

    const VALIDATE = '/validate';

    const QUERY = '/query/:reference';

    const REFUND = '/refund';

    public function charge($payload)
    {
        dd($payload);
        
        return $this->postRequest(self::CHARGE, $payload);
    }



    public function postRequest($url, $data)
    {
        $response = Http::uba()->post($url, $data);

        $body = $response->body();

        event(new RpcCall(get_class($this), $url, 'POST', $response->json(), $data));

        return json_decode($body);
    }

    public function getRequest($url)
    {
        $response = Http::uba()->retry(3, 100, function (\Exception $exception, PendingRequest $request) {
            return $exception instanceof ConnectionException;
        })->get($url);

        $body = $response->body();

        event(new RpcCall(get_class($this), $url, 'GET', $response->json(), []));

        return json_decode($body);
    }
}
