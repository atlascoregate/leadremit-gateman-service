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
}
