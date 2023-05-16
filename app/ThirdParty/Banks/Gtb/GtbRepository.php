<?php

namespace App\ThirdParty\Banks\Gtb;


use App\Events\RpcCall;
use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use App\Interface\DcrRepositoryInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;


class GtbRepository implements DcrRepositoryInterface
{
    use HttpRequestHelperTrait;

    const GET_TOKEN = '/generatetokens';

    const CHARGE = '/processpayments';

    const QUERY = '/transactionstatusquery';

    const REFUND = '/processreveral';

    private $clientInstance;

    private $encryptionKey;

    public function __construct()
    {

        $gtb_config = config('dcr.gtb');

        $this->encryptionKey = Utility::throwFalsey($gtb_config['encryption_secret']);

        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "application/json",
            "cache-control" => "no-cache"
        ])->baseUrl(Utility::throwFalsey($gtb_config['base_url']));
    }

    public function getToken(array $payload)
    {
        return $this->postRequest(self::GET_TOKEN, $payload);
    }

    public function charge($payload)
    {
        return $this->postRequest(self::CHARGE, $payload);
    }
}
