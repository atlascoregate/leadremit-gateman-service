<?php

namespace App\Factory;

use App\Enums\ErrorCode;
use App\Enums\DcrProvider;
use App\Mock\ServiceMocker;
use Spatie\Valuestore\Valuestore;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use App\ThirdParty\Banks\Gtb\GtbGateway;
use App\ThirdParty\Banks\Uba\UbaGateway;
use App\ThirdParty\Banks\Fcmb\FcmbGateway;
use App\ThirdParty\Banks\Gtb\GtbRepository;
use App\ThirdParty\Banks\Uba\UbaRepository;
use App\ThirdParty\Banks\Fcmb\FcmbRepository;
use App\ThirdParty\Neutrino;

class ProviderFactory
{

    public function resolveFromBinMock()
    {
        return [new ServiceMocker(), [
            "card_type" => "DEBIT",
            "card_brand" => "MASTERCARD",
            "card_issuer" => "TEST",
            "card_country_code" => "NG"
        ]];
    }

    public function resolveFromProviderMock()
    {
        return new ServiceMocker();
    }

    /**
     * 
     */
    public function resolveFromBin($bin): array
    {
        Log::debug(sprintf("Attempting to resolve card issuer bank for BIN %s", $bin));

        $binDetails = app()->environment('production') ? Redis::get($bin) : null;

        if ($binDetails) {

            $binDetails = json_decode($binDetails, true);

            $bankName = $this->mapToSupportedIssuerFormat($binDetails['card_issuer']);

            Log::debug(sprintf("Resolved %s as %s from local database", $bin, $bankName));

            return [$this->resolveFromProvider($bankName), $binDetails];
        }

        Log::debug(sprintf("BIN %s not found in local database, resolving from thirdparty service", $bin));

        $binDetails = (new Neutrino())->binLookup($bin);

        if (isset($binDetails['issuer']) && $binDetails['valid']) {

            $card_data = [
                'card_type'         => $binDetails['card-type'],
                'card_brand'        => $binDetails['card-brand'],
                'card_issuer'       => $binDetails['issuer'],
                'card_country_code' => $binDetails['country-code'],
            ];

            Redis::set($bin, json_encode($card_data));

            $bankName = $this->mapToSupportedIssuerFormat($card_data['card_issuer']);

            return [$this->resolveFromProvider($bankName), $card_data];
        }

        Log::error(sprintf("Failed to resolve BIN %s ", $bin));

        __error("Unable to resolve card BIN", ErrorCode::CANNOT_RESOLVE_BIN, 500);
    }

    /**
     * Dynamically creates a new class
     * 
     * @param string $bankName accronym
     * 
     * @return PaymentGateway The payment gateway provider instance.
     * @throws CustomException If an un implementented bank CBN code is provided.
     */
    public function resolveFromProvider($bankName)
    {
        return match ($bankName) {
            DcrProvider::UBA  => new UbaGateway(new UbaRepository),
            DcrProvider::GTB  => new GtbGateway(new GtbRepository),
            DcrProvider::FCMB => new FcmbGateway(new FcmbRepository),

                # Register more providers here ...

            default => __error("No implementation for service", ErrorCode::NO_IMPLEMENTATION, 500)
        };
    }



    private function mapToSupportedIssuerFormat($issuer)
    {
        return match ($issuer) {
            "ECOBANK (NIGERIA)"            => DcrProvider::ECO,
            "GUARANTY TRUST BANK PLC"      => DcrProvider::GTB,
            "UNITED BANK FOR AFRICA PLC"   => DcrProvider::UBA,
            "FIRST CITY MONUMENT BANK PLC" => DcrProvider::FCMB,

                # Register new mappings
            default => $this->noAssociatedMapping($issuer)
        };
    }

    private function noAssociatedMapping($issuer)
    {
        Log::error(sprintf("No associated mapping for issuer %s", $issuer));

        __error("No associated mapping for resolved BIN", ErrorCode::NO_IMPLEMENTATION, 500);
    }
}
