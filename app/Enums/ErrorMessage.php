<?php

namespace App\Enums;

class ErrorMessage
{

    const MISSING_API_KEY     = "Missing x-api-key header";
    const MISSING_MERCHANT_ID = "Missing x-merchant-id header";
    const INVALID_API_KEY     = "The api_key used is invalid.";
    const INVALID_MERCHANT_ID = "The merchant id used is invalid.";
    const TRANSACTION_FAILED  = "Trasaction failed";
}
