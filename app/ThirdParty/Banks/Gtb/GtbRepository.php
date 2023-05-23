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

    private $encryptionService;

    public function __construct()
    {

        $gtb_config = config('dcr.gtb');

        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "text/plain",
            "cache-control" => "no-cache",
            "Sender" =>  Utility::throwFalsey($gtb_config['sender'])
        ])->withOptions([
            'verify' => false,
        ])->baseUrl(Utility::throwFalsey($gtb_config['base_url']));

        $this->encryptionService = new GtbEncryption();
    }



    public function charge($payload)
    {
        return $this->postRequest(self::CHARGE, $payload);
    }

    public function getToken(array $payload)
    {
        $encrypted_payload = $this->encryptionService->encrypt($payload);

        return $this->postRequest(self::GET_TOKEN, $encrypted_payload);
    }
}
