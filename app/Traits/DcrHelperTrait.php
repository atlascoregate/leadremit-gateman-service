<?php

namespace App\Traits;

use App\Enums\ErrorCode;
use App\Enums\DcrProvider;
use App\Models\Transaction;
use App\ThirdParty\Neutrino;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

trait DcrHelperTrait
{


    /**
     * Ensures that the response returned from the charge call is uniform across providers
     * 
     * @param bool $status  The request status
     * @param string $response_message  The response message from provider or default message
     * @param bool $requires_confirmation  Specifies if the transaction requires confirmation
     * 
     * @return array  ["status" => bool, "response_message" => string, "requires_confirmation" => bool]
     */
    public function chargeResponse($status, $response_message, $requires_confirmation): array
    {
        return [
            'status' => $status,
            'response_message' => $response_message,
            'requires_confirmation' => $requires_confirmation
        ];
    }

    /**
     * Extracts the first 6 characters from a PAN
     * 
     * @param String $pan the PAN to extract the first 6 characters from
     * @return  string the first 6 characters of the PAN
     */
    public function extractCardBin($pan): string
    {
        return substr($pan, 0, 6);
    }

    /**
     * Extracts the last 4 characters from a PAN
     * 
     * @param string $pan the PAN to extract the last 4 characters from
     * @return string the last 4 characters of the PAN
     */
    public function extractlast4($pan)
    {
        return substr($pan, -4);
    }


    public function fetchBinData($bin)
    {
        Log::debug(sprintf("Attempting to resolve card issuer bank for BIN %s", $bin));

        // Only use redis in production environmant so testing will always mock http requests  
        $panData = app()->environment('production') ? Redis::get($bin) : null;

        if ($panData) {

            Log::debug(sprintf("BIN %s resolved from local database", $bin));

            return json_decode($panData, true);
        }

        Log::debug(sprintf("BIN %s not found in local database, resolving from thirdparty service", $bin));

        $panData = (new Neutrino())->binLookup($bin);

        if (isset($panData['issuer']) && $panData['valid']) {

            $card_data = [
                'card_type'         => $panData['card-type'],
                'card_brand'        => $panData['card-brand'],
                'card_issuer'       => $panData['issuer'],
                'card_country_code' => $panData['country-code'],
            ];

            Redis::set($bin, json_encode($card_data));

            return $card_data;
        }

        Log::error(sprintf("Failed to resolve BIN %s ", $bin));

        return null;
    }


    /**
     * Checks if the supplied reference is unique
     * 
     * @return bool
     * @throws CustomException
     */
    private function enforceUniqueReference()
    {
        Transaction::where([
            ['merchant_reference', request()->reference],
            ['merchant_uuid', request()->header('x-merchant-uuid')]
        ])->exists() && __error("Reference is not unique", ErrorCode::NON_UNIQUE_REFERENCE, 400);
    }
}
