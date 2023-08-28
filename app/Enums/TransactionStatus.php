<?php

namespace App\Enums;

use App\Exceptions\CustomException;

class TransactionStatus
{
    const INITIATED    = 1; // Before request is sent to the server
    const PROCESSING   = 2; // After response and requires other steps to proceed
    const SUCCESS      = 3; // Final status of request
    const FAILED       = 4; // Final status of request
    const ABANDONED    = 5; // Final status of request
    const PENDING      = 6; // Transaction awaits requering and verification

    /**
     * Returns the text representation of constants
     * @param int $status
     * 
     * @return String|throw CustomException
     */
    public static function getTextValue(int $status): String
    {
        switch ($status) {
            case self::INITIATED:
                return  'initiated';
                break;
            case self::PROCESSING:
                return 'processing';
                break;
            case self::SUCCESS:
                return 'success';
                break;
            case self::FAILED:
                return 'failed';
                break;
            case self::ABANDONED:
                return 'abandoned';
                break;

            default:
                throw new CustomException("Invalid transaction status \"{$status}\"", 500);
                break;
        }
    }
}
