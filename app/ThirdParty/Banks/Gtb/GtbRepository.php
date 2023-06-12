<?php

namespace App\ThirdParty\Banks\Gtb;


use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use App\Interface\DcrRepositoryInterface;

class GtbRepository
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

    #This function is not used because of GTB method of integration.
    #It is added here to comply with App\Interface\DcrRepositoryInterface
    public function charge($payload)
    {
        return;
    }

    /**
     * Sends token to user associated with PAN
     */
    public function getToken(array $payload)
    {
        return $this->postRequest(self::GET_TOKEN, $payload);
    }

    public function validate($payload)
    {

        // Yes charge comes last after getting token. Read  GTB note.txt to have more context why this was done this way.
        return $this->postRequest(self::CHARGE, $payload);
    }

}
