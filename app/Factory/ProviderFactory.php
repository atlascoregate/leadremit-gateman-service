<?php

namespace App\Factory;

use App\Models\Channel;
use App\Enums\ErrorCode;
use App\Mock\ServiceMocker;
use App\Traits\DcrHelperTrait;
use App\Traits\ProvidersTrait;
use Illuminate\Support\Facades\Log;

class ProviderFactory
{
    use DcrHelperTrait, ProvidersTrait;

    public function resolveFromBin($bin): mixed
    {
        Log::debug(sprintf("Attempting to resolve card issuer bank for BIN %s", $bin));

        $panData = $this->fetchBinData($bin);

        is_null($panData) && __error("Unable to resolve card BIN", ErrorCode::CANNOT_RESOLVE_BIN, 500);

        $maybeBankName = $this->mapToSupportedIssuerFormat($panData['card_issuer']);

        $bankName = $this->validateProviderOrDefault($maybeBankName);

        Log::debug(sprintf("Using %s to handle transaction for BIN %s", $bankName, $bin));

        return [$this->resolveFromProvider($bankName), $panData];
    }


    /**
     * returns the resolved provider if it's active, use default provider otherwise.
     * @param Mixed $value bool | string 
     * 
     * @return String
     */
    protected function validateProviderOrDefault(bool|string $value): string
    {

        if (is_bool($value)) {
            return $this->getDefaultProvider();
        }

        $isActive = Channel::isActive($value);

        return $isActive ? $value : $this->getDefaultProvider();
    }

    /**
     * Returns the default provider set my the administrator
     */
    protected function getDefaultProvider(): string
    {
        return Channel::getDefaultProvider();
    }

    /**
     * *************
     * MOCK SECTION
     * *************
     */

    public function resolveFromBinMock()
    {
        return [new ServiceMocker(), [
            "card_type" => "DEBIT",
            "card_brand" => "MASTERCARD",
            "card_issuer" => "TEST",
            "card_country_code" => "NG"
        ]];
    }

    public function resolveFromMockProvider()
    {
        return new ServiceMocker();
    }
}
