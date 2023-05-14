<?php 
namespace App\ThirdParty\Banks\Gtb;

use App\Interface\EncryptionInterface;
use App\Exceptions\EncryptionException;

class GtbEncryption implements EncryptionInterface {

    /**
     * Encryption algorithin
     */
    private $ALGORITHM = "aes-128-ecb";

    private $secretKey;

    private $key;

    /**
     * Secret key provided by bank
     * 
     * 
     */
    private $secret;

    public function __construct()
    {
        $secret = config('dcr.gtb.encryption_secret');

        if (!$secret) {
            throw new EncryptionException("Missing encryption keys for" . get_class($this));
        }
        $this->secret = $secret;
    }

    public function encrypt($strToEncrypt): String
    {
        try {
            $this->setKey($this->secret);
            $cipher = openssl_encrypt($strToEncrypt, $this->ALGORITHM, $this->secretKey, OPENSSL_RAW_DATA);
            return base64_encode($cipher);
        } catch (\Exception $e) {
            throw new EncryptionException("Error encrypting payload: " . $e->getMessage());
        }
    }

    public function decrypt($strToDecrypt): String
    {
        try {
            $this->setKey($this->secret);
            $cipher = base64_decode($strToDecrypt);
            return openssl_decrypt($cipher, $this->ALGORITHM, $this->secretKey, OPENSSL_RAW_DATA);
        } catch (\Exception $e) {
            throw new EncryptionException("Error decrypting payload: " . $e->getMessage());
        }
    }

    private function setKey($myKey)
    {
        try {
            $this->key = $myKey;
            $this->key = substr(hash('sha256', $this->key, true), 0, 32);
            $this->secretKey = $this->key;
        } catch (\Exception $e) {
            throw new EncryptionException("Error while setting key: " . $e->getMessage());
        }
    }
}