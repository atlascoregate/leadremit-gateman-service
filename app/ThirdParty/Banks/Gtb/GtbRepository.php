<?php

namespace App\ThirdParty\Banks\Gtb;


use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use App\Interface\DcrRepositoryInterface;

class GtbRepository implements DcrRepositoryInterface
{
    use HttpRequestHelperTrait;

    const GET_TOKEN = '/ajipaycardwebpayment/generatetokens';

    const CHARGE = '/ajipaycardwebpayment/processpayments';

    const QUERY = '/ajipaycardwebpayment/transactionstatusquery';

    const REFUND = '/ajipaycardwebpayment/processreveral';

    private $clientInstance;

    protected $encryptionClass = GtbEncryption::class;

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
    }

    public function charge($payload)
    {
        return $this->postRequest(self::CHARGE, $payload);
    }

    public function getToken(array $payload)
    {

        return $this->postRequest(self::GET_TOKEN, $payload);
    }
}
