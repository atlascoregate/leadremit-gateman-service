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

    protected $encryptionClass;

    protected $referenceLength = 12;

    public function __construct()
    {
        $this->service = new GtbService();

        $this->encryptionClass = new GtbEncryption();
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

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }

        $ref =  $this->generateDigits($this->referenceLength);

        // Ensure uniqueness
        if (Transaction::whereReference($ref)->exists()) {
            return $this->makeReference($maxAttempts - 1);
        }

        return $ref;
    }

    /**
     * Checks if client requires device information
     * @return string
     */
    public function requireDeviceInformation(): bool
    {
        return false;
    }

    /**
     * Initiates transaction with provider
     *
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function initiate(Transaction $transaction): JsonResponse
    {

        $payload = $this->encryptionClass->encrypt($this->getTokenPayload());

        $sendTokenResp = $this->service->sendToken($payload);

        $decryptedResponse = $this->encryptionClass->decrypt($sendTokenResp->body());

        if (empty($decryptedResponse)) {

            Log::debug(sprintf("[%s]::Transaction with UUID %s failed decrypting HTTP response.", $transaction->provider, $transaction->uuid));

            return $this->transactionHasFailed($transaction);
        }

        $decryptedData = json_decode($decryptedResponse);

        if (!$this->isOkHttpCode($sendTokenResp->status()) || !isset($decryptedData->responsecode)) {

            return $this->transactionHasFailed($transaction, $decryptedData);
        }

        // Transaction is sucessful
        if (in_array($decryptedData->responsecode, GtbConstants::SUCCESSFUL)) {

            return $this->transactionRequiresOtp($transaction, $decryptedData);
        }

        // Transaction is not successful
        return $this->unhandledGtbStatusError($transaction, $decryptedData);
    }

    /**
     * Validates submitted OTP (charge)
     *
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitOtp(Transaction $transaction, string $otp): JsonResponse
    {

        $chargePayload = $this->encryptionClass->encrypt($this->getChargePayload($transaction, $otp));

        $chargeResp = $this->service->charge($chargePayload);

        $decryptedResponse = $this->encryptionClass->decrypt($chargeResp->body());

        if (empty($decryptedResponse)) {

            Log::debug(sprintf("[%s]::Transaction with UUID %s failed decrypting HTTP response.", $transaction->provider, $transaction->uuid));

            return $this->transactionHasFailed($transaction);
        }

        $decryptedData = json_decode($decryptedResponse);

        if (!$this->isOkHttpCode($chargeResp->status()) || !isset($decryptedData->responsecode)) {

            return $this->transactionHasFailed($transaction, $decryptedData);
        }

        // Transaction is successful
        if (in_array($decryptedData->responsecode, GtbConstants::SUCCESSFUL)) {

            return $this->transactionIsSuccessful($transaction, $decryptedData);
        }

        // Transaction is not successful
        return $this->unhandledGtbStatusError($transaction, $decryptedData);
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

        $localEncryption = new AesEncryption();

        $pan    = $localEncryption->decrypt($local_metadata->pan);
        $cvv    = $localEncryption->decrypt($local_metadata->cvv);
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
     * @param object $decryptedData
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresOtp(Transaction $transaction, object $decryptedData): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s requires OTP to proceed.", $transaction->provider, $transaction->uuid));

        $message = $decryptedData->responsemessage ?? null;

        $localEncryption = new AesEncryption();

        $local_metadata = [
            'pan' => $localEncryption->encrypt(request()->pan),
            'cvv' => $localEncryption->encrypt(request()->cvv)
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
            "expecting"       => null,
            "retrieval_reference_number" => $httpResp->transactionid ?? null,
            "stan" => $this->extractStan($httpResp->transactionid)
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $decryptedData
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionHasFailed(Transaction $transaction, $decryptedData = null): JsonResponse
    {

        $errorMessage = isset($decryptedData->responsemessage) ?  $decryptedData->responsemessage : "";

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::FAILED,
            "expecting"       => null,
            "gateway_message" => $errorMessage
        ]);

        Log::debug(sprintf("[%s]::Transaction with UUID %s has failed.", $transaction->provider, $transaction->uuid));

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::FAILED
        ]));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $decryptedData
     * @return \Illuminate\Http\JsonResponse
     */
    protected function unhandledGtbStatusError(Transaction $transaction, object $decryptedData): JsonResponse
    {

        Log::error(sprintf("[%s]::Transaction with UUID %s has an unhandled response code: %s.", $transaction->provider, $transaction->uuid, $decryptedData->responsecode));

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::FAILED,
            "gateway_message" => $decryptedData->responsemessage ?? null,
            "expecting"       => null
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::FAILED
        ]));
    }

    private function extractStan(string $transactionid)
    {
        try {
            return substr($transactionid, 0, 6);
        } catch(\Throwable $ex) {
            report($ex);
            return null;
        }
    }
}
