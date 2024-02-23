<?php

namespace App\ThirdParty\Providers\Uba;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Enums\ResponseStatus;
use App\Enums\ResponseMessage;
use App\Enums\TransactionStatus;
use App\Traits\HttpResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Events\TransactionUpdateEvent;
use App\Interface\DcrGatewayInterface;
use App\ThirdParty\Providers\BaseProvider;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\ChargeResponseResource;

class UbaGateway extends BaseProvider implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait, HttpResponseTrait;

    protected UbaService $service;

    /**
     * The MCC code is used by banks and financial institutions to monitor
     * and analyze the types of transactions that their customers are making,
     * as well as to track fraud and other suspicious activities.
     * @var String
     */
    protected $merchant_category_code = "5133";

    public function __construct()
    {
        $this->service = new UbaService();
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::UBA;
    }

    /**
     * Get transaction reference for UBA
     * @return string
     */
    public function makeReference(): string
    {
        return $this->genUniqRef();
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
     * Initiates a new transaction process
     *
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function initiate(Transaction $transaction): JsonResponse
    {

        $chargeResp = $this->service->charge($this->getChargePayload($transaction));

        $chargeRespData = json_decode($chargeResp->body());

        Log::debug(sprintf("[%s]::Transaction with UUID %s charge response: \n %s", $transaction->provider, $transaction->uuid, json_encode($chargeRespData)));

        if (!$this->isOkHttpCode($chargeResp->status()) || isset($chargeRespData->error)) {

            return $this->transactionHasFailed($transaction, $chargeRespData);
        }

        // Requires OTP to continue
        if ($chargeRespData->response->response_code === UbaConstants::SEND_OTP) {

            return $this->transactionRequiresOtp($transaction, $chargeRespData);
        }

        // Transaction is successful
        if ($chargeRespData->response->response_code === UbaConstants::SUCCESS) {

            return $this->transactionIsSuccessful($transaction, $chargeRespData);
        }

        return $this->transactionHasFailed($transaction, $chargeRespData);
    }
    /**
     * Initiates a new transaction process
     *
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitOtp(Transaction $transaction, string $otp): JsonResponse
    {
        $local_metadata = json_decode($transaction->local_metadata);

        $payload = [
            "transaction_number" => $local_metadata->transaction_number,
            "OTP"                => $otp,
        ];

        $submitOtpResp = $this->service->submitOtp($payload);

        $submitOtpRespData = json_decode($submitOtpResp->body());

        if (!$this->isOkHttpCode($submitOtpResp->status()) || isset($submitOtpRespData->error)) {

            return $this->transactionHasFailed($transaction, $submitOtpRespData);
        }

        if ($submitOtpRespData->response->response_code === UbaConstants::SUCCESS) {

            return $this->transactionIsSuccessful($transaction, $submitOtpRespData);
        }

        return $this->transactionHasFailed($transaction, $submitOtpRespData);
    }

    private function formatMetaData($metadata)
    {
        return strlen($metadata) < 4 ?
            (object) json_decode($metadata) : json_decode($metadata);
    }

    private function getChargePayload(Transaction $transaction): array
    {
        $request = request();

        return [
            "currency"      => CurrencyType::NIGERIA,
            "amount"        => $this->toSmallestUnit(CurrencyType::NIGERIA, $transaction->amount),
            "reference"     => $transaction->reference,
            "narration"     => $request->narration ?? "UBA card Charge attempt",
            "mcc"           => $this->merchant_category_code,
            "metadata"      => $this->formatMetaData($request->metadata),
            "card"          => [
                "number"    => $request->pan,
                "expiry"    => [
                    "month" => $request->expiry_month,
                    "year"  =>  $request->expiry_year
                ],
                "cvc"       => $request->cvv
            ]
        ];
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresOtp(Transaction $transaction, $httpResp): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s requires OTP to proceed.", $transaction->provider, $transaction->uuid));

        $localMetaData = [
            "transaction_number" => $httpResp->response->transaction_number
        ];

        $transaction->update([
            "expecting"      => ExpectingType::SEND_OTP,
            "status"         => TransactionStatus::PROCESSING,
            "local_metadata" => json_encode($localMetaData)
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::SEND_OTP
        ]));
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @param object|array $httpRespData
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionHasFailed(Transaction $transaction, object|array $httpRespData): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s has failed.", $transaction->provider, $transaction->uuid));

        $message = $httpRespData->response->response_message ?? null;

        if (is_null($message) || isset($httpRespData->error->messages)) {

            $message = $httpRespData->error->messages[0] ?? null;
        }

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::FAILED,
            "expecting"       => null,
            "gateway_message" => $message
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::FAILED
        ]));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpRespData
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionIsSuccessful(Transaction $transaction, object $httpRespData): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s is successful.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::SUCCESS,
            "gateway_message" => $httpRespData->response->response_message ?? null,
            "expecting"       => null,
            "retrieval_reference_number" => $httpRespData->response->retrieval_reference_number
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
    }
}
