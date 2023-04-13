<?php

use App\Exceptions\CustomException;

if (!function_exists('__error')) {

    function __error(string $message, string $error_code, int $http_status_code): CustomException
    {
        throw new CustomException($message . '||' . $error_code,  $http_status_code);
    }
}
