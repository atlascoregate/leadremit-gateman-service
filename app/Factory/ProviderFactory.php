<?php

namespace App\Factory;

use App\Enums\ErrorCode;
use App\Enums\DcrProvider;
use App\Mock\ServiceMocker;
use Spatie\Valuestore\Valuestore;
use Illuminate\Support\Facades\Log;
use App\ThirdParty\Banks\Gtb\GtbGateway;
use App\ThirdParty\Banks\Uba\UbaGateway;
use App\ThirdParty\Banks\Fcmb\FcmbGateway;
use App\ThirdParty\Banks\Gtb\GtbRepository;
use App\ThirdParty\Banks\Uba\UbaRepository;
use App\ThirdParty\Banks\Fcmb\FcmbRepository;

class ProviderFactory
{

    public static function resolveFromBin($bin)
    {
        Log::debug(sprintf("Attempting to resolve card issuer bank for BIN %s", $bin));

        $prefix = 'x';

        $prefixedBin = $prefix . $bin;

        $valuestore = Valuestore::make(storage_path('app/bin_database.json'));

        $bankName = $valuestore->get($prefixedBin);

        if ($bankName) {

            Log::debug(sprintf("Resolved %s as %s in local BIN database", $bin, $bankName));

            return self::createProvider($bankName);
        }

        Log::debug(sprintf("BIN %s not found from local database, resolving from thirdparty...", $bin));


        // Attempt to resolve from thirdparty API service

        // $valuestore->put($prefixedBin, "GTB");

        Log::error(sprintf("Failed to resolve BIN %s ", $bin));

        dd("No class");
    }

    /**
     * Dynamically creates a new class
     * 
     * @param string $bankName accronym
     * 
     * @return PaymentGateway The payment gateway provider instance.
     * @throws CustomException If an un implementented bank CBN code is provided.
     */
    public static function createProvider($bankName)
    {
        return match ($bankName) {
            DcrProvider::UBA  => new UbaGateway(new UbaRepository),
            DcrProvider::GTB  => new GtbGateway(new GtbRepository),
            DcrProvider::FCMB => new FcmbGateway(new FcmbRepository),

                # Register more providers here ...

            default => __error("No implementation for service", ErrorCode::NO_IMPLEMENTATION, 500)
        };
    }

    public static function ApiMockService() {

        return new ServiceMocker;

    }
}
