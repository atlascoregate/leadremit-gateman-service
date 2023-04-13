<?php

namespace App\ThirdParty\Collection\Uba;


use App\Events\RpcCall;
use App\Interface\CardApiInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;


class UbaRepository implements CardApiInterface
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
        $ref = $this->getRequest(str_replace(':reference', $reference, self::QUERY));

        dd($ref);
    }

    public function refund()
    {

        $payload = [
            "transaction_number" => 48119,
            "amount" => 300000,
            "reference" => "refund_sajibade_to_derin",
            "metadata" => [
                "reason" => "Out of stock"
            ]
        ];

        $resp = $this->postRequest(self::REFUND, $payload);

        dd($resp);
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
