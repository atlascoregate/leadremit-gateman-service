<?php

namespace App\Enums;

class ResponseStatus
{
    const SUCCESS  = "success";
    const ERROR    = "failed";
    const SEND_PIN = "send_pin";
    const SEND_OTP = "send_otp";
}
