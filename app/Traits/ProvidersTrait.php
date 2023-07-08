<?php
namespace App\Traits;

use App\Enums\ErrorCode;
use App\Enums\DcrProvider;
use Illuminate\Support\Facades\Log;
use App\ThirdParty\Banks\Gtb\GtbGateway;
use App\ThirdParty\Banks\Uba\UbaGateway;
use App\ThirdParty\Banks\Fcmb\FcmbGateway;
use App\ThirdParty\Banks\Polaris\PolarisGateway;

trait ProvidersTrait
{
    /**
     * Dynamically creates a new class to process transaction
     * 
     * @param string $bankName accronym
     * @param bool $bool_error | Returns a boolean response if no service implementation
     * 
     * @return mixed The payment gateway provider instance | error.
     */
    public function resolveFromProvider($bankName, $bool_error = false)
    {
        return match ($bankName) {
            DcrProvider::UBA     => new UbaGateway(),
            DcrProvider::GTB     => new GtbGateway(),
            DcrProvider::FCMB    => new FcmbGateway(),
            DcrProvider::POLARIS => new PolarisGateway(),

                # Map more providers here ...




            default => $this->noImplementation($bankName, $bool_error)
        };
    }


    public function mapToSupportedIssuerFormat($issuer, $bool_error = false): string
    {
        return match ($issuer) {
            "ECOBANK (NIGERIA)"            => DcrProvider::ECO,
            "GUARANTY TRUST BANK PLC"      => DcrProvider::GTB,
            "UNITED BANK FOR AFRICA PLC"   => DcrProvider::UBA,
            "FIRST CITY MONUMENT BANK PLC" => DcrProvider::FCMB,
            "POLARIS BANK, LTD."           => DcrProvider::POLARIS,
            

                # Register new mappings here ... 




            default => $this->noAssociatedMapping($issuer, $bool_error)
        };
    }

    private function noImplementation($bankName, $bool_error)
    {
        Log::error(sprintf("No implementation mapping for bank %s", $bankName));

        return $bool_error ? false : __error("No implementation for service", ErrorCode::NO_IMPLEMENTATION, 500);
    }

    private function noAssociatedMapping($issuer, $bool_error)
    {
        Log::error(sprintf("No associated mapping for issuer %s", $issuer));

        return $bool_error ? false :  __error("No associated mapping for resolved BIN", ErrorCode::NO_IMPLEMENTATION, 500);
    }
}
