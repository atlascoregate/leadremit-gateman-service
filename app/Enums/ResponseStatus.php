<?php

namespace App\Enums;

class ResponseStatus
{
    const SUCCESS    = "success";
    const FAILED     = "failed";
    const SEND_PIN   = "send_pin";
    const SEND_OTP   = "send_otp";
    const PENDING    = "pending";
    const SECURE_3DS = "redirect_auth";
}
