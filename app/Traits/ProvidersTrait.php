<?php

namespace App\Traits;

use App\Enums\DcrProvider;
use App\Enums\ErrorMessage;
use Illuminate\Support\Facades\Log;
use App\ThirdParty\Providers\Gtb\GtbGateway;
use App\ThirdParty\Providers\Uba\UbaGateway;
use App\ThirdParty\Providers\Fcmb\FcmbGateway;
use App\ThirdParty\Providers\Interswitch\InterswitchGateway;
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
    public function resolveFromProvider(string $providerName)
    {
        return match ($providerName) {
            DcrProvider::UBA         => new UbaGateway(),
            DcrProvider::GTB         => new GtbGateway(),
            DcrProvider::FCMB        => new FcmbGateway(),
            DcrProvider::POLARIS     => new PolarisGateway(),
            DcrProvider::PAYSTACK    => new PaystackGateway(),
            DcrProvider::INTERSWITCH => new InterswitchGateway(),

                # Map more providers here ...


            default => $this->noImplementation($providerName)
        };
    }


    /**
     * Map the resolved bank format recieved by Neutrino to saved provider
     * @param string $issuer | Card issuer resolved by Neurtino service
     * 
     * @return bool/string | Bool if no implenention is found
     */
    public function mapToSupportedIssuerFormat(string $issuer): bool|string
    {
        Log::debug(sprintf("Mapping resolved card to supported Issuer: %s", $issuer));
        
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


    private function noAssociatedMapping($issuer)
    {
        Log::error(sprintf("No associated mapping for issuer %s", $issuer));

        return  __error(ErrorMessage::PROCESSING_ERROR, 500);
    }

    private function noImplementation($bankName)
    {
        Log::error(sprintf("No implementation mapping for provider %s", $bankName));

        return __error(ErrorMessage::PROCESSING_ERROR, 500);
    }
}
