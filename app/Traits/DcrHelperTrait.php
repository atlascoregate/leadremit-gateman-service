<?php

namespace App\Traits;

use App\Enums\ErrorMessage;
use App\Enums\ExpectingType;
use App\Models\Transaction;
use App\ThirdParty\Neutrino;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

trait DcrHelperTrait
{


    /**
     * Ensures that the response returned from the charge call is uniform across providers
     * 
     * @param bool $status  The request status
     * @param string $response_message  The response message from provider or default message
     * @param bool $requires_otp_confirmation  Specifies if the transaction requires confirmation
     * 
     * @return array  ["status" => bool, "response_message" => string, "requires_otp_confirmation" => bool]
     */
    public function chargeResponse($status, $response_message, $requires_otp_confirmation): array
    {
        return [
            'status' => $status,
            'response_message' => $response_message,
            'requires_otp_confirmation' => $requires_otp_confirmation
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


    /**
     * Resolves BIN from Provider
     * 
     * @param string $bin
     * 
     * @return array|null  Null if unable to resolve provider
     */
    public function fetchBinData(string $bin): array|null
    {
        Log::debug(sprintf("Attempting to resolve card issuer bank for BIN %s", $bin));

        // Only use redis in production environmant so testing will always mock http requests  
        $panData = !app()->environment('testing') ? Redis::get($bin) : null;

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



    protected function ensureTransactionProcessing(Transaction $transaction): void
    {
        if ($transaction->status !== TransactionStatus::PROCESSING) {

            Log::debug(sprintf("Cannot perform operation on transaction %s because it is not in a processing state", $transaction->uuid));

            __error(ErrorMessage::TRANSACTION_STATUS_CHANGED, 400);
        }
    }

    public function validateTransactionHandler(Transaction $transaction, string $selectedProvider)
    {
        if ($transaction->provider !== $selectedProvider) {

            Log::debug(sprintf("Transaction (%s) was initiated for %s but is attempting to be handled by %s", $transaction->uuid, $transaction->provider, $selectedProvider));

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }
    }


    /**
     * Checks if the supplied reference is unique
     * 
     * @return bool
     * @throws CustomException
     */
    private function enforceUniqueReference()
    {
        $merchant_uuid = request()->header('x-merchant-id');
        $merchant_id = request()->merchant_id;
        $reference = request()->reference;

        Transaction::where([
            ['merchant_reference', $reference],
            ['merchant_id', $merchant_id]
        ])->exists() && $this->nonUniqueReferenceError($reference, $merchant_uuid);
    }

    private function nonUniqueReferenceError($reference, $merchant_uuid)
    {

        Log::error(sprintf("Reference %s is not unique for merchant %s", $reference, $merchant_uuid));

        __error(sprintf(ErrorMessage::NON_UNIQUE_REFERENCE, $reference), 400);
    }

    protected function expectingResponse(string|null $expecting): string
    {

        return match ($expecting) {
            ExpectingType::SEND_OTP   => ErrorMessage::EXPECTING_OTP,
            ExpectingType::SEND_PIN   => ErrorMessage::EXPECTING_PIN,
            default => ErrorMessage::PROCESSING_ERROR
        };
    }
}
