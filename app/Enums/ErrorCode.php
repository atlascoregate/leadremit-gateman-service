<?php

namespace App\Enums;

class ErrorCode
{

    // System Related
    const IMPEMEMTATION_ERROR        = "IMPEMEMTATION_ERROR";
    const NO_IMPLEMENTATION          = "NO_IMPLEMENTATION";

    // User related
    const MERCHANT_NOT_FOUND         = "MERCHANT_NOT_FOUND";
    const INPUT_VALIDATION           = "INPUT_VALIDATION_ERROR";
    const NON_UNIQUE_REFERENCE       = "REFERENCE_NOT_UNIQUE_ERROR";
    const UNDOCUMENTED_ERROR         = "UNDOCUMENTED_ERROR";
    const TRANSACTION_NOT_FOUND      = "TRANSACTION_NOT_FOUND";
    const TRANSACTION_STATUS_CHANGED = "TRANSACTION_STATUS_CHANGED";
    const CHARGE_ERROR               = "CHARGE_ERROR";
    // const SEND_TOKEN_ERROR           = "SEND_TOKEN_ERROR"; 
    const CHARGE_CONFIRMATION_ERROR  = "CHARGE_CONFIRMATION_ERROR";
    const ATTEMPTED_EXCESS           = "ATTEMPTED_EXCESS_REFUND";
    const REFUND_ERROR               = "REFUND_ERROR";
    const REFUND_OF_REFUND           = "REFUND_OF_REFUND";
}
