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
                return 'INITIATED';
                break;
            case self::PROCESSING:
                return 'PROCESSING';
                break;
            case self::SUCCESS:
                return 'SUCCESS';
                break;
            case self::FAILED:
                return 'FAILED';
                break;
            case self::ABANDONED:
                return 'ABANDONED';
                break;

            default:
                throw new CustomException("Invalid transaction status \"{$status}\"", 500);
                break;
        }
    }
}
