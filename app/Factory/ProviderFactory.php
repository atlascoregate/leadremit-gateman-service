<?php 
namespace App\Factory;

use App\ThirdParty\Collection\Uba\UbaGateway;
use App\ThirdParty\Collection\Uba\UbaRepository;

class ProviderFactory
{
    public static function createProvider($providerName = null)
    {
        return new UbaGateway(new UbaRepository);

        
        // switch ($gatewayName) {
        //     case Integration::PAYSTACK:
        //         return new PaystackGateway();
        //     case Integration::FLUTTERWAVE:
        //         return new FlutterwaveGateway();
        //     default:
        //         throw new InvalidArgumentException("Invalid gateway name: $gatewayName");
        // }
    }
}