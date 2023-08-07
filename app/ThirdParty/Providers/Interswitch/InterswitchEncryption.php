<?php

namespace App\ThirdParty\Providers\Interswitch;

use Illuminate\Support\Facades\Http;
use App\Exceptions\EncryptionException;

class InterswitchEncryption
{

    public function encrypt(string $pan, string $expDate, string $cvv, string $pin,): string
    {
        return "";
    }

}
