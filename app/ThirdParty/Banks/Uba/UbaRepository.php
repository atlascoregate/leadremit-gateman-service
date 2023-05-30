<?php

namespace App\ThirdParty\Banks\Uba;


use App\Events\RpcCall;
use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use App\Interface\DcrRepositoryInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;


class UbaRepository implements DcrRepositoryInterface
{
    use HttpRequestHelperTrait;

    const CHARGE = '/api/charge';

    const VALIDATE = '/api/validate';

    const QUERY = '/api/query/:reference';

    const REFUND = '/api/refund';

    private $clientInstance;

    public function __construct()
    {

        $uba_config = config('dcr.uba');

        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "application/json",
            "cache-control" => "no-cache"
        ])->withToken(Utility::throwFalsey($uba_config['api_key']))
            ->baseUrl(Utility::throwFalsey($uba_config['base_url']));
    }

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
}
