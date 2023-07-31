<?php

namespace App\Traits;

use App\Models\Channel;
use App\Enums\ErrorCode;
use App\Enums\DcrProvider;
use Illuminate\Support\Facades\Log;
use App\ThirdParty\Providers\Gtb\GtbGateway;
use App\ThirdParty\Providers\Uba\UbaGateway;
use App\ThirdParty\Providers\Fcmb\FcmbGateway;
use App\ThirdParty\Providers\Polaris\PolarisGateway;
use App\ThirdParty\Providers\Paystack\PaystackGateway;

trait ProvidersTrait
{
    /**
     * Dynamically creates a new class to process transaction
     * 
     * @param string $bankName accronym
     * 
     * @return mixed The payment gateway provider instance | error.
     */
    public function resolveFromProvider($bankName)
    {
        return match ($bankName) {
            DcrProvider::UBA      => new UbaGateway(),
            DcrProvider::GTB      => new GtbGateway(),
            DcrProvider::FCMB     => new FcmbGateway(),
            DcrProvider::POLARIS  => new PolarisGateway(),
            DcrProvider::PAYSTACK => new PaystackGateway(),

                # Map more providers here ...


            default => $this->noImplementation($bankName)
        };
    }



    /**
     * Map the resolved bank format recieved by Neutrino to saved provider
     * @param string $issuer | Card issuer resolved by Neurtino service
     * 
     * @return bool/string | Bool if no implenention is found
     */
    public function mapToSupportedIssuerFormat($issuer): bool|string
    {
        return match ($issuer) {
            "ECOBANK (NIGERIA)"            => DcrProvider::ECO,
            "GUARANTY TRUST BANK PLC"      => DcrProvider::GTB,
            "UNITED BANK FOR AFRICA PLC"   => DcrProvider::UBA,
            "FIRST CITY MONUMENT BANK PLC" => DcrProvider::FCMB,
            "POLARIS BANK, LTD."           => DcrProvider::POLARIS,

                # Register new mappings here ... 


            default => false
        };
    }


    /**
     * Fetches the default service to be used when no other provider is setup to handle the transaction
     */
    // private function getDefaultChannel()
    // {
    //     Log::error(sprintf("Using default provider for transaction"));

    //     $channel = Channel::whereIsDefault(true)->first();

    //     return $channel ? $channel->name : __error("No default provider to handle transaction!", ErrorCode::NO_IMPLEMENTATION, 500);
    // }

    private function noAssociatedMapping($issuer)
    {
        Log::error(sprintf("No associated mapping for issuer %s", $issuer));

        return  __error("No associated mapping for resolved BIN", ErrorCode::NO_IMPLEMENTATION, 500);
    }

    private function noImplementation($bankName)
    {
        Log::error(sprintf("No implementation mapping for bank %s", $bankName));

        return __error("No implementation for service", ErrorCode::NO_IMPLEMENTATION, 500);
    }
}
