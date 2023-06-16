<?php

namespace App\Enums;

/**
 * Direct card routing providers
 */
class HeaderType
{
    const CONNECTION  = "x-api-connection";
    const API_MODE    = 'x-api-mode';

    const TEST_CONNECTION = "sqlite";
    const LIVE_CONNECTION = "pgsql";

}
