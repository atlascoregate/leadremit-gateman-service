<?php
namespace App\Traits;

trait HashTrait
{

    /**
     * Generates a unique token (reference)
     */
    function genUniqRef($prefix = ""): string
    {
        return $prefix . md5(uniqid() . time());
    }

    function generateDigits($count): string
    {
        $randomNumber = random_int(100000000000, 999999999999);

        return strval($randomNumber);
    }
}
