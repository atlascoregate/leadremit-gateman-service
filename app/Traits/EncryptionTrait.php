<?php

namespace App\Traits;

use App\Utilities\AesEncryption;

trait EncryptionTrait
{


    public static function encryptSensitivePayloadData(): string
    {
        $aes = new AesEncryption();

        $data = [
            'pan' => $aes->encrypt(request()->pan),
            'cvv' => $aes->encrypt(request()->cvv)
        ];

        return json_encode($data);
    }


    function decryptSensitivePayloadData($data): string
    {
        $aes = new AesEncryption();

        $data = [
            'pan' => $aes->encrypt(request()->pan),
            'cvv' => $aes->encrypt(request()->cvv)
        ];

        return json_encode($data);
    }
}
