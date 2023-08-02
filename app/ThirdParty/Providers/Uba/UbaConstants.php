<?php

namespace App\ThirdParty\Providers\Uba;

class UbaConstants
{

    const SUCCESSFUL = "00";

    const REQUIRES_OTP_CONFIRMATION = "V0";

    public static function charge_success_response_codes(): array
    {
        return [
            self::SUCCESSFUL, self::REQUIRES_OTP_CONFIRMATION
        ];
    }
}
