<?php

namespace App\ThirdParty\Providers\Interswitch;

class InterswitchConstants
{
    const SEND_OTP   = "T0"; 
    const SECURE_3DS = "S0";
    const SUCCESS    = "00";
    const REQUIRE_PIN_ERROR_CODE    = "10400";
}
