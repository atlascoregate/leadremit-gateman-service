<?php

use App\Exceptions\CustomException;

if (!function_exists('__error')) {

    function __error(string $message, string $error_code, int $http_status_code): CustomException
    {
        throw new CustomException($message . '||' . $error_code,  $http_status_code);
    }
}

if (!function_exists('isProductionInstance')) {

    function isProductionInstance(): bool
    {
        return strtolower(config('gateman.api_instance'))  === "production";
    }
}

if (!function_exists('currentEnvironment')) {

    function currentEnvironment(): string
    {
        return isProductionInstance() ? "live" : "sandbox";
    }
}
