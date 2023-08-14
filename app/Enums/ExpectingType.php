<?php

namespace App\Enums;

class ExpectingType
{
    const SEND_PIN   = "send_pin";
    const SEND_OTP   = "send_otp";
    const SEND_PHONE = "send_phone";
    const SECURE_3DS = "3d_secure";
}
