<?php

namespace App\ThirdParty\Providers\Gtb;


use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use App\ThirdParty\Banks\Gtb\GtbEncryption;

class GtbService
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

    public function getToken(array $payload)
    {
        return $this->encryptAndDecrypt($payload, self::GET_TOKEN);
    }

    public function validate($payload)
    {
        return $this->encryptAndDecrypt($payload, self::CHARGE);
    }

    private function encryptAndDecrypt($payload, $endpoint)
    {
        $encryptionClass = new GtbEncryption();

        $encrypted = $encryptionClass->encrypt($payload);

        $encrypted_response = $this->postRequest($endpoint, ["data" => $encrypted]);

        return json_decode($encryptionClass->decrypt($encrypted_response));
    }
}
