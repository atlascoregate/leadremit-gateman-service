<?php

namespace App\ThirdParty\Providers\Gtb;


use App\Models\ApiLog;
use App\Events\RpcCall;
use App\Utilities\Utility;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use Illuminate\Http\Client\PendingRequest;

class GtbService
{
    use HttpRequestHelperTrait;

    const SEND_TOKEN = '/ajipaycardwebpayment/generatetokens';

    const CHARGE = '/ajipaycardwebpayment/processpayments';

    const QUERY = '/ajipaycardwebpayment/transactionstatusquery';

    const REFUND = '/ajipaycardwebpayment/processreveral';

    private PendingRequest $clientInstance;


    public function __construct()
    {

        $gtb_config = config('dcr.gtb');

        $sender  = Utility::throwFalsey($gtb_config['sender']);
        $baseUrl = Utility::throwFalsey($gtb_config['base_url']);

        Log::debug($baseUrl);

        $this->clientInstance = Http::withHeaders([
            "Content-Type"  => "text/plain",
            "cache-control" => "no-cache",
            "Sender"        => $sender 
        ])->withOptions([
            'verify' => false,
        ])->baseUrl($baseUrl);
    }

    /**
     * Sends an OTP to user for transaction
     * @param array $payload
     * @return object
     */
    public function sendToken(array $payload): object
    {
        return $this->encryptRequestDecryptResponse($payload, self::SEND_TOKEN);
    }

    /**
     * Charge a card
     * 
     * @param array $payload
     * @return object
     */
    public function charge($payload): object
    {
        return $this->encryptRequestDecryptResponse($payload, self::CHARGE);
    }

    /**
     * @param array $payload
     * @param string $endpoint
     * 
     * @return object
     */
    private function encryptRequestDecryptResponse(array $payload, string $endpoint): object
    {
        $encryptionClass = new GtbEncryption();

        $encrypted = $encryptionClass->encrypt($payload);

        Log::debug($encrypted);

        // Don't log at this point becuase the payload is encrypted, hence the false flag.
        $encryptedResponse = $this->postRequest($endpoint, ["data" => $encrypted], false);

        Log::info($encryptedResponse);

        Log::debug($encryptedResponse->body());

        $decryptedResponse = $encryptionClass->decrypt($encryptedResponse->body());

        // Log here because we've decrypted the response
        event(new RpcCall(get_class($this), $endpoint, 'POST', $decryptedResponse, $encryptedResponse->status(), $payload));

        return json_decode($decryptedResponse);
    }
}
