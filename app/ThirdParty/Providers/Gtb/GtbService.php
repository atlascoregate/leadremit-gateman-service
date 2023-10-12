<?php

namespace App\ThirdParty\Providers\Gtb;

use App\Events\RpcCall;
use App\Utilities\Utility;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class GtbService
{

    const SEND_TOKEN = '/ajipaycardwebpayment/generatetokens';

    const CHARGE = '/ajipaycardwebpayment/processpayments';

    const QUERY = '/ajipaycardwebpayment/transactionstatusquery';

    const REFUND = '/ajipaycardwebpayment/processreveral';

    protected $baseUrl;

    protected $sender;

    // Requests for GTB will not be handled with global request handler because it is different
    public function __construct()
    {

        $gtb_config = config('dcr.gtb');

        $this->sender  = Utility::throwFalsey($gtb_config['sender']);
        $this->baseUrl = Utility::throwFalsey($gtb_config['base_url']);
    }

    /**
     * Sends an OTP to user for transaction
     * @param string $payload
     * @return object
     */
    public function sendToken(string $payload): object
    {
        return $this->encryptedPostRequest($payload, self::SEND_TOKEN);
    }

    /**
     * Charge a card
     * 
     * @param string $payload
     * @return object
     */
    public function charge($payload): object
    {
        return $this->encryptedPostRequest($payload, self::CHARGE);
    }

    /**
     * @param array $payload
     * @param string $endpoint
     * 
     * @return object
     */
    private function encryptRequestDecryptResponse(array $payload, string $endpoint)
    {
        $encryptionClass = new GtbEncryption();

        $encrypted = $encryptionClass->encrypt($payload);

        $encryptedResponse = Http::withOptions([
            'verify' => false
        ])->withBody($encrypted, 'text/plain')
            ->withHeaders([
                'Sender' => $this->sender,
            ])
            ->baseUrl($this->baseUrl)
            ->post($endpoint);

        $decryptedResponse = $encryptionClass->decrypt($encryptedResponse->body());

        // Log here because we've decrypted the response
        event(new RpcCall(get_class($this), $endpoint, 'POST', $decryptedResponse, $encryptedResponse->status(), $payload));

        return $decryptedResponse;
    }


    /**
     * @param string $payload
     * @param string $endpoint
     * 
     * @return object
     */
    private function encryptedPostRequest(string $payload, string $endpoint)
    {

        $response = Http::withOptions([
            'verify' => false
        ])->withBody($payload, 'text/plain')
        ->withHeaders([
            'Sender' => $this->sender,
        ])
            ->baseUrl($this->baseUrl)
            ->post($endpoint);

        event(new RpcCall(get_class($this), $endpoint, 'POST', $response->body(), $response->status(), $payload));

        return $response;
    }
}
