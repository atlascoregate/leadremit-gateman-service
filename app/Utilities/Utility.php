<?php

namespace App\Utilities;

use App\Models\State;
use Illuminate\Support\Str;
use App\Exceptions\CustomException;
use Illuminate\Support\Facades\Log;

class Utility
{
    const POSSIBLE_SECURED_KEYS = [
        "pin", "cvv", "pan"
    ];

    /**
     * Throws an exception if a value is falsey
     * e.g [], 0, null, ""
     * 
     * @param $value
     * @return mixed | Truthy value
     * @throws CustomException
     */
    public static function throwFalsey($value): mixed
    {

        if (!boolval($value)) {

            $trace = debug_backtrace();

            $caller_class = $trace[1]['class'];

            throw new CustomException("Missing environment variable in class " . $caller_class);
        }

        return $value;
    }


    /**
     * @param $accountNumber
     * @param $noOfChars
     * @param string $character
     * @return string
     */
    public static function maskAcctNumber($accountNumber, $noOfChars, string $character = '*'): string
    {
        return substr($accountNumber, 0, 3) . str_repeat($character, strlen($accountNumber) - $noOfChars) . substr($accountNumber, -3);
    }


    /**
     * @param array $data
     * @return array
     */
    public static function stripSensitiveData(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                self::stripSensitiveData($value);
            } else {
                if (in_array($key, self::POSSIBLE_SECURED_KEYS)) {
                    $data[$key] = "********";
                }
            }
        }
        return $data;
    }

    public static function redactSensitiveDataDeep(array|string $data, string $keyToHide): array|string
    {

        if (!is_array($data)) {
           return $data;
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::redactSensitiveDataDeep($value, $keyToHide);
            } else {
                if ($key === $keyToHide) {
                    $data[$key] = "********";
                }
            }
        }
        return $data;
    }


    /**
     * Returns the class name from the full classname with namespace path
     * 
     * @param string $fullClassName
     * @return string
     */
    public  static function getClassName(string $fullClassName): string
    {
        $classNameParts = explode('\\', $fullClassName);
        return end($classNameParts);
    }

    public static function  maskCardPAN($pan)
    {
        return substr($pan, 0, 6) . str_repeat("X", 9) . substr($pan, -4);
    }
}
