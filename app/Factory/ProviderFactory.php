<?php

namespace App\Factory;

use App\Enums\ErrorCode;
use App\Enums\DcrProvider;
use App\Mock\ServiceMocker;
use App\Traits\DcrHelperTrait;
use App\Traits\ProvidersTrait;
use Illuminate\Support\Facades\Log;
use App\ThirdParty\Banks\Gtb\GtbGateway;
use App\ThirdParty\Banks\Gtb\GtbService;
use App\ThirdParty\Banks\Uba\UbaGateway;
use App\ThirdParty\Banks\Uba\UbaService;
use App\ThirdParty\Banks\Fcmb\FcmbGateway;
use App\ThirdParty\Banks\Fcmb\FcmbService;

class ProviderFactory
{
    use DcrHelperTrait, ProvidersTrait;

    public function resolveFromBin($bin): mixed
    {
        Log::debug(sprintf("Attempting to resolve card issuer bank for BIN %s", $bin));

        $panData = $this->fetchBinData($bin);

        is_null($panData) && __error("Unable to resolve card BIN", ErrorCode::CANNOT_RESOLVE_BIN, 500);

        $bankName = $this->mapToSupportedIssuerFormat($panData['card_issuer']);

        Log::debug(sprintf("Resolved %s as %s from local database", $bin, $bankName));

        return [$this->resolveFromProvider($bankName), $panData];
    }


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
}
