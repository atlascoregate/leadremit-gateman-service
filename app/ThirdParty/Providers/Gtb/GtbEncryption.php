<?php

namespace App\ThirdParty\Providers\Gtb;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Interface\EncryptionInterface;


/**
 * Until we figure out how to do the GTB encryption using php, we use a spring boot service for now.
 */
class GtbEncryption implements EncryptionInterface
{

    const ENCRYPT = "/uniswitch/encrypt";

    const DECRYPT = "/uniswitch/decrypt";

    public function encrypt(array|string $data): string
    {
        return $this->run(self::ENCRYPT, is_array($data) ? json_encode($data) : $data);
    }

    public function decrypt(string $strToDecrypt): string
    {
        return $this->run(self::DECRYPT, $strToDecrypt);
    }

    // Encryption is handled by a different docker service
    private function run(string $url, array|string $payload): string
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
