<?php

namespace App\Enums;

/**
 * Direct card routing providers
 */
class DcrProvider
{
    // Directly to banks
    const UBA         = "UBA";
    const GTB         = "GTB";
    const ECO         = "ECO";
    const FCMB        = "FCMB";
    const POLARIS     = "POLARIS";


    // Default providers
    const PAYSTACK    = "PAYSTACK";
    const INTERSWITCH = "INTERSWITCH";
}
