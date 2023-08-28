<?php

namespace App\Enums;

use App\Exceptions\CustomException;

class TransactionStatus
{
    const INITIATED    = "initiated"; // Before request is sent to the server
    const PROCESSING   = "processing"; // After response and requires other steps to proceed
    const SUCCESS      = "success"; // Final status of request
    const FAILED       = "failed"; // Final status of request
    const ABANDONED    = "abandoned"; // Final status of request
    const PENDING      = "pending"; // Transaction awaits requering and verification
}
