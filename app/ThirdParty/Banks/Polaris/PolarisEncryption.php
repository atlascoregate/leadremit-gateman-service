<?php

namespace App\ThirdParty\Banks\Polaris;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Interface\EncryptionInterface;
use App\Exceptions\EncryptionException;

class PolarisEncryption implements EncryptionInterface
{


    public function encrypt(array|string $data): string
    {
        return "";
    }

    public function decrypt(string $strToDecrypt): string
    {
        return "";
    }
}
