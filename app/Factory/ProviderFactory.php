<?php

namespace App\Factory;

use App\Enums\ErrorCode;
use App\Enums\DcrProviderBankMap;
use App\ThirdParty\Banks\Gtb\GtbGateway;
use App\ThirdParty\Banks\Uba\UbaGateway;
use App\ThirdParty\Banks\Gtb\GtbRepository;
use App\ThirdParty\Banks\Uba\UbaRepository;

class ProviderFactory
{
    /**
     * Dynamically creates a new class
     * 
     * @param string $cbnCode CBN bank code
     * 
     * @return PaymentGateway The payment gateway provider instance.
     * @throws CustomException If an un implementented bank CBN code is provided.
     */
    public static function createProvider($cbnCode)
    {
        return match ($cbnCode) {
            DcrProviderBankMap::UBA => new UbaGateway(new UbaRepository),
            DcrProviderBankMap::GTB => new GtbGateway(new GtbRepository),
                ## Register more providers here
            default => __error("No implementation for service", ErrorCode::NO_IMPLEMENTATION, 400)
        };
    }
}
