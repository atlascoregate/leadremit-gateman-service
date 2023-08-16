<?php

namespace App\Enums;

class ResponseMessage
{

    const SEND_OTP       = "An OTP has been sent to you.";
    const SECURE_3DS     = "3DS authentication required";
    const CHARGE_ATTEMPT = "Charge Attempted";

}
