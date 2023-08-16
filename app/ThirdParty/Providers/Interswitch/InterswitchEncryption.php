<?php

namespace App\ThirdParty\Providers\Interswitch;

use App\Utilities\Utility;


class InterswitchEncryption
{
    protected string $modulus;

    protected string $exponent;

    public function __construct()
    {
        $config = config('dcr.interswitch');

        $this->modulus = Utility::throwFalsey($config['modulus']);

        $this->exponent = Utility::throwFalsey($config['exponent']);
        
    }


    public function encrypt(string $pan, string $expiryDate, string $cvv2, string $pin): string
    {
        return interswitchAuthData($pan, $expiryDate, $cvv2, $pin, $this->modulus, $this->exponent);
    }

}
