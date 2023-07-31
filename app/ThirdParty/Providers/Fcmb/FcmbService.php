<?php

namespace App\ThirdParty\Providers\Fcmb;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;

class FcmbService
{

    use HttpRequestHelperTrait;

    const CARD_VERIFICATION = '/b2cCardVerification';

    const PAYMENT_CONFIRMATION = '/b2cCardPaymentConfirmation';

    private $clientInstance;

    public function __construct()
    {

        $fcmb_config = config('dcr.fcmb');

        $cred = $this->generateCustomHeaders();

        $this->clientInstance = Http::withHeaders([
            "client_id"                 => $cred->client_id,
            "x-token"                   => $cred->x_token,
            "UTCTimestamp"              => $cred->timestamp,
            "product_id"                => Utility::throwFalsey($fcmb_config['product_id']),
            "Ocp-Apim-Subscription-Key" => Utility::throwFalsey($fcmb_config['subscription_key']),
            "Content-Type"              => "application/json",
            "cache-control"             => "no-cache"
        ])->baseUrl(Utility::throwFalsey($fcmb_config['base_url']));
    }


    public function cardVerification($payload)
    {
        return $this->postRequest(self::CARD_VERIFICATION, $payload);
    }

    public function paymentConfirmation($payload)
    {
        return $this->postRequest(self::PAYMENT_CONFIRMATION, $payload);
    }

    private function generateCustomHeaders(): object
    {
        $fcmb_config = config('dcr.fcmb');

        $utcdate   = new \DateTime('now', new \DateTimeZone('UTC'));
        $client_id = Utility::throwFalsey($fcmb_config['client_id']);
        $password  = Utility::throwFalsey($fcmb_config['client_password']);

        return (object) [
            'x_token'   => $this->generateXTokenHeader($utcdate, $client_id, $password),
            'client_id' => $client_id,
            'timestamp' => $utcdate->format("Y-m-d\TH:i:s.v")
        ];
    }


    private function generateXTokenHeader($utcdate, $client_id, $password): string
    {
        $date = $utcdate->format("Y-m-dHis");

        $data = $date . $client_id . $password;

        $bytes = mb_convert_encoding($data, 'UTF-8');

        $hashed_string = '';

        foreach (str_split(hash("sha512", $bytes, true)) as $byte) {
            $hashed_string .= sprintf("%02x", ord($byte));
        }

        return $hashed_string;
    }
}
