<?php

namespace App\Utilities;

use App\Interface\EncryptionInterface;

class AesEncryption implements EncryptionInterface
{

    private $encryptionKey;

    private $iv;

    private $cipher_algo = "aes-256-cbc";

    public function __construct()
    {
        $this->encryptionKey = env('APP_ENCRYPTION', null);

        $this->iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length($this->cipher_algo));
    }

    public function encrypt($data): string
    {
        $encryptedData = openssl_encrypt($data, $this->cipher_algo, $this->encryptionKey, OPENSSL_RAW_DATA, $this->iv);
        $encryptedData = base64_encode($encryptedData);
        return $encryptedData;
    }

    public function decrypt($encryptedData): string
    {
        $encryptedData = base64_decode($encryptedData);
        $decryptedData = openssl_decrypt($encryptedData, $this->cipher_algo, $this->encryptionKey, OPENSSL_RAW_DATA, $this->iv);
        return $decryptedData;
    }
}
