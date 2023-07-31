<?php

namespace App\Enums;

class ErrorMessage
{

    const MISSING_API_KEY            = "Missing x-api-key header";
    const MISSING_MERCHANT_ID        = "Missing x-merchant-id header";
    const INVALID_API_KEY            = "The api_key used is invalid.";
    const INVALID_MERCHANT_ID        = "The merchant id used is invalid.";
    const TRANSACTION_FAILED         = "Trasaction failed";
    const EXPECTING_OTP              = "Transaction expects OTP confirmation";
    const EXPECTING_PIN              = "Transaction expects PIN confirmation";
    const PROCESSING_ERROR           = "Unable to process transaction.";
    const TRANSACTION_NOT_FOUND      = "Transaction not found";
    const TRANSACTION_STATUS_CHANGED = "Transaction status has changed";
    const MERCHANT_NOT_FOUND         = "Merchant not found";
    const NON_UNIQUE_REFERENCE        = "Reference %s is not unique";
}
