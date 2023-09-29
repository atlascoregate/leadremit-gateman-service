<?php

namespace App\ThirdParty\Providers\Gtb;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Utilities\Utility;
use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Enums\ResponseStatus;
use App\Enums\ResponseMessage;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use Illuminate\Http\JsonResponse;
use App\Exceptions\CustomException;
use Illuminate\Support\Facades\Log;
use App\Events\TransactionUpdateEvent;
use App\Interface\DcrGatewayInterface;

use App\ThirdParty\Providers\BaseProvider;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\ChargeResponseResource;

class GtbGateway extends BaseProvider  implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    protected GtbService $service;

    protected $referenceLength = 12;

    public function __construct()
    {
        $this->service = new GtbService();
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::GTB;
    }

    /**
     * Generates reference specific to provider
     * @return string
     * @throws CustomException
     */
    public function makeReference($maxAttempts = 10): string
    {
        if ($maxAttempts <= 0) {

            Log::error("Maximum attempts reached while generating GTB reference");

            __error(ErrorMessage::PROCESSING_ERROR, 500); // Handle error when maximum attempts are reached
        }

        $ref =  $this->generateDigits($this->referenceLength);

        // Ensure uniqueness
        if (Transaction::whereReference($ref)->exists()) {
            return $this->makeReference($maxAttempts - 1); // Decrease attempts remaining
        }

        return $ref;
    }

    /**
     * Initiates transaction with provider
     * 
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function initiate(Transaction $transaction): JsonResponse
    {

        $getTokenResp = $this->service->sendToken($this->getTokenPayload());

        // Invalid response code
        if (!isset($getTokenResp->responsecode)) {

            return $this->transactionHasFailed($transaction, $getTokenResp);
        }

        // Transaction is sucessful
        if (in_array($getTokenResp->responsecode, GtbConstants::SUCCESSFUL)) {

            return $this->transactionRequiresOtp($transaction, $getTokenResp);
        }

        // Transaction is not successful
        return $this->unhandledGtbStatusError($transaction, $getTokenResp);
    }

    /**
     * Validates submitted OTP (charge)
     * 
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitOtp(Transaction $transaction, string $otp): JsonResponse
    {
        $chargePayload = $this->getChargePayload($transaction, $otp);

        $chargeResp = $this->service->charge($chargePayload);

        // Invalid response code
        if (!isset($chargeResp->responsecode)) {

            return $this->transactionHasFailed($transaction, $chargeResp);
        }

        // Transaction is sucessful
        if (in_array($chargeResp->responsecode, GtbConstants::SUCCESSFUL)) {

            return $this->transactionIsSuccessful($transaction, $chargeResp);
        }

        // Transaction is not successful
        return $this->unhandledGtbStatusError($transaction, $chargeResp);
    }


    private function getTokenPayload(): array
    {

        $config = config('dcr.gtb');

        $terminal_id   = Utility::throwFalsey($config['terminal_id']);
        $merchant_id   = Utility::throwFalsey($config['merchant_id']);
        $merchant_name = Utility::throwFalsey($config['merchant_name']);

        return [
            "transactionid" => $this->makeReference(),
            "terminalid" => $terminal_id,
            "merchantid" => $merchant_id,
            "merchantname" => $merchant_name,
            "pan" => request()->pan,
            "tokentype" => "1"
        ];
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param string $otp
     * @return array
     */
    private function getChargePayload(Transaction $transaction, $otp): array
    {
        $config = config('dcr.gtb');

        $terminalId   = Utility::throwFalsey($config['terminal_id']);
        $merchantId   = Utility::throwFalsey($config['merchant_id']);
        $merchantName = Utility::throwFalsey($config['merchant_name']);

        $local_metadata = json_decode($transaction->local_metadata);

        $aes = new AesEncryption();

        $pan    = $aes->decrypt($local_metadata->pan);
        $cvv    = $aes->decrypt($local_metadata->cvv);
        $expiry = sprintf("%s%s", $transaction->expiry_year, $transaction->expiry_month);
        $amount = $transaction->amount;

        return [
            "otp"            => $otp,
            "amount"         => $amount,
            "pan"            => $pan,
            "cvv"            => $cvv,
            "cardexpirydate" => $expiry,
            "datetime"       => time(),
            "merchantid"     => $merchantId,
            "terminalid"     => $terminalId,
            "merchantname"   => $merchantName,
            "transactionid"  => $this->makeReference()
        ];
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresOtp(Transaction $transaction, object $httpResp): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s requires OTP to proceed.", $transaction->provider, $transaction->uuid));

        $message = $httpResp->responsemessage ?? null;

        $aes = new AesEncryption();

        $local_metadata = [
            'pan' => $aes->encrypt(request()->pan),
            'cvv' => $aes->encrypt(request()->cvv)
        ];

        $transaction->update([
            "status"          => TransactionStatus::PROCESSING,
            "expecting"       => ExpectingType::SEND_OTP,
            "local_metadata"  => $local_metadata,
            "gateway_message" => $message
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::SEND_OTP
        ]));
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionIsSuccessful(Transaction $transaction, object $httpResp): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s is successful.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::SUCCESS,
            "gateway_message" => $httpResp->responsemessage ?? null,
            "expecting"       => null
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionHasFailed(Transaction $transaction, $httpResp): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s has failed.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::FAILED,
            "expecting"       => null,
            "gateway_message" => ""
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::FAILED
        ]));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    protected function unhandledGtbStatusError(Transaction $transaction, object $httpResp): JsonResponse
    {

        Log::error(sprintf("[%s]::Transaction with UUID %s has an unhandled status: %s.", $transaction->provider, $transaction->uuid, $httpResp->responsecode));

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::FAILED,
            "gateway_message" => $httpResp->responsemessage ?? null,
            "expecting"       => null
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::FAILED
        ]));
    }
}
