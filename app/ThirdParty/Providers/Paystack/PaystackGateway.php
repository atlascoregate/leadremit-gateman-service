<?php

namespace App\ThirdParty\Providers\Paystack;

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
use App\ThirdParty\Providers\Paystack\PaystackService;

class PaystackGateway  extends BaseProvider implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait, HttpResponseTrait;

    protected PaystackService $service;

    public function __construct()
    {
        $this->service = new PaystackService();
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::PAYSTACK;
    }

    /**
     * Get transaction reference for paystack
     * @return string
     */
    public function makeReference(): string
    {
        return $this->genUniqRef();
    }

    /**
     * Initiates a new transaction process
     * 
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function initiate(Transaction $transaction): JsonResponse
    {

        // Attempt to charge the card data
        $chargeResponse = $this->service->charge($this->getChargePayload($transaction));

        $chargeData = json_decode($chargeResponse->body());

        $responseMessage = isset($chargeData->data->message) ? $chargeData->data->message : $chargeData->message;

        // Handle failed charge attempt
        if (!$chargeData->status) {
            return $this->transactionHasFailed($transaction, $responseMessage);
        }

        // Handle transactions requiring redirect authorization
        if ($chargeData->data->status === PaystackConstants::OPEN_URL) {
            Log::debug(sprintf("Transaction with UUID %s requires redirect auth to proceed", $transaction->uuid));

            $transaction->update([
                'status' => TransactionStatus::PROCESSING,
                'gateway_message' => $responseMessage,
                'expecting' => ExpectingType::REDIRECT_AUTH,
            ]);

            event(new TransactionUpdateEvent($transaction));

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status' => ResponseStatus::SECURE_3DS,
                'require_auth' => [
                    "url" => $chargeData->data->url,
                ]
            ]));
        }

        // Handle transactions requiring PIN
        if ($chargeData->data->status === PaystackConstants::SEND_PIN) {

            return $this->transactionRequiresPin($transaction, $responseMessage);
        }

        // Handle successful charge
        if ($chargeData->data->status === PaystackConstants::SUCCESS) {
            return $this->transactionIsSuccessful($transaction, $chargeData);
        }

        // Handle unhandled statuses
        return $this->unhandledStatusError($transaction, $chargeData->data->status);
    }

    /**
     * Submit pin
     * 
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitPin(Transaction $transaction): JsonResponse
    {

        $payload = [
            "reference" => $transaction->reference,
            "pin"       => request()->pin,
        ];

        $submitResp = $this->service->submitPin($payload);

        $submitResp = json_decode($submitResp->body());

        $responseMessage = isset($submitResp->data->message) ? $submitResp->data->message : $submitResp->message;

        if (!$submitResp->status) {

            return $this->transactionHasFailed($transaction, $responseMessage);
        }

        Log::debug(sprintf("Transaction with UUID %s verified PIN successfully", $transaction->uuid));


        // Requires OTP to continue
        if ($submitResp->data->status === PaystackConstants::SEND_OTP) {

            return $this->transactionRequiresOtp($transaction, $submitResp);
        }

        // Successful
        if ($submitResp->data->status === PaystackConstants::SUCCESS) {

            return $this->transactionIsSuccessful($transaction, $submitResp);
        }

        return $this->unhandledStatusError($transaction, $submitResp->data->status);
    }

    /**
     * Submit OTP
     * 
     * @param \App\Models\Transaction $transaction
     * @param string $otp
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitOtp(Transaction $transaction, string $otp): JsonResponse
    {
        Log::debug(sprintf("Attempting to submit OTP to continue transaction with UUID %s.", $transaction->uuid));

        $payload = [
            "reference" => $transaction->reference,
            "otp"       => $otp,
        ];

        $submitResp = $this->service->submitOtp($payload);

        $submitResp = json_decode($submitResp->body());

        if (!$submitResp->status) {

            $errorMessage = isset($submitResp->data->message) ? $submitResp->data->message : $submitResp->message;

            return $this->transactionHasFailed($transaction, $errorMessage);
        }

        Log::debug(sprintf("Transaction with UUID %s verified OTP successfully", $transaction->uuid));

        if ($submitResp->data->status === PaystackConstants::SUCCESS) {

            return $this->transactionIsSuccessful($transaction, $submitResp);
        }

        // Yup critical error
        return $this->unhandledStatusError($transaction, $submitResp->data->status);
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @param string $httpRespData
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionHasFailed(Transaction $transaction, string $errorMessage = ''): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s has failed.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            'status'          => TransactionStatus::FAILED,
            'gateway_message' => $errorMessage,
            'expecting'       => null
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::FAILED,
            'message'   => $errorMessage
        ]));
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresOtp(Transaction $transaction, $httpResp): JsonResponse
    {

        Log::debug(sprintf("[%s]::Transaction with UUID %s requires OTP to proceed.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            'expecting' => ResponseStatus::SEND_OTP,
            'status'    => TransactionStatus::PROCESSING
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::SEND_OTP
        ]));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param string $message
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresPin(Transaction $transaction, $message): JsonResponse
    {

        Log::debug(sprintf("[%s]::Transaction with UUID %s requires PIN to proceed.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            'status'          => TransactionStatus::PROCESSING,
            'gateway_message' => $message,
            'expecting'       => ExpectingType::SEND_PIN,
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status' => ResponseStatus::SEND_PIN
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
            'status' => TransactionStatus::SUCCESS,
            'gateway_message' => $httpRespData->data->gateway_response,
            'expecting' => null
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
    }

    /**
     * Verify redirect auth
     * 
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function redirectAuth(Transaction $transaction): JsonResponse
    {
        $verifyResp = $this->service->verify($transaction->reference);

        $verifyResp = json_decode($verifyResp->body());

        $errorMessage = isset($verifyResp->data->message) ? $verifyResp->data->message : $verifyResp->message;

        if (!$verifyResp->status) {

            Log::debug(sprintf("Transaction with UUID %s redirect auth verification failed. Reason: \n %s", $transaction->uuid, $errorMessage));

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ResponseStatus::FAILED,
                'message'   => $errorMessage
            ]));
        }

        if ($verifyResp->data->status !== PaystackConstants::SUCCESS) {

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ResponseStatus::FAILED,
                'message'   => $errorMessage
            ]));
        }

        Log::debug(sprintf("Transaction with UUID %s is successful.", $transaction->uuid));

        $transaction->status          = TransactionStatus::SUCCESS;
        $transaction->gateway_message = $verifyResp->data->gateway_response;
        $transaction->expecting       = null;
        $transaction->local_metadata  = null;
        $transaction->save();

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
    }

    /**
     * Gets charge payload
     * 
     * @param \App\Models\Transaction $transaction
     * @return array
     */
    private function getChargePayload(Transaction $transaction): array
    {
        $request        = request();
        $gateman_config = config("gateman.payment_email");

        return [
            "email"     => $gateman_config,
            "amount"    =>  $this->toSmallestUnit(CurrencyType::NIGERIA, $transaction->amount),
            "reference" => $transaction->reference,
            "card" => [
                "cvv"          => $request->cvv,
                "number"       => $request->pan,
                "expiry_month" => $request->expiry_month,
                "expiry_year"  => $request->expiry_year
            ],

        ];
    }
}
