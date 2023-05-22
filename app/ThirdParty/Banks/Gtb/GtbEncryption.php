<?php 

namespace App\ThirdParty\Banks\Gtb;

use App\Interface\EncryptionInterface;
use App\Exceptions\EncryptionException;

class GtbEncryption implements EncryptionInterface {

    /**
     * Encryption algorithim
     */
    private $cipher_algo = "AES-256-ECB";

    public function encrypt($strToEncrypt): String
    {
        try {
            $secretKey = $this->secretKey();

            $cipher = openssl_encrypt($strToEncrypt, $this->cipher_algo, $secretKey, OPENSSL_RAW_DATA);
            return base64_encode($cipher);
        } catch (\Exception $e) {
            throw new EncryptionException("Error encrypting payload: " . $e->getMessage());
        }
    }

    public function decrypt($strToDecrypt): String
    {
        try {

            $secretKey = $this->secretKey();

            $cipher = base64_decode($strToDecrypt);
            return openssl_decrypt($cipher, $this->cipher_algo, $secretKey, OPENSSL_RAW_DATA);
        } catch (\Exception $e) {
            throw new EncryptionException("Error decrypting payload: " . $e->getMessage());
        }
    }

    private function secretKey() {

        $secret = config('dcr.gtb.encryption_secret');

        return substr(hash('sha1', $secret), 0, 32);
    }
}