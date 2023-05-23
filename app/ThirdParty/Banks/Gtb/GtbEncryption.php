<?php

namespace App\ThirdParty\Banks\Gtb;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Interface\EncryptionInterface;
use App\Exceptions\EncryptionException;

class GtbEncryption implements EncryptionInterface
{

    const ENCRYPT = "/uniswitch/encrypt";

    const DECRYPT = "/uniswitch/decrypt";


    public function encrypt($data): String
    {
        return $this->run(self::ENCRYPT, json_encode($data));
    }

    public function decrypt(string $strToDecrypt): String
    {
        return $this->run(self::DECRYPT, $strToDecrypt);

    }

    private function run($url, $payload): string
    {

        $payload = [
            'payload' => $payload
        ];

        $response = Http::withHeaders([
            'Content-Type' => 'application/json'
        ])->baseUrl(Utility::throwFalsey(config('dcr.gtb.encryption_base_url')))
            ->post($url, $payload);

        return $response['message'];
    }
}
