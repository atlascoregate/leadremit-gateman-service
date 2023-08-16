<?php

namespace App\ThirdParty\Providers\Paystack;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Enums\ResponseMessage;
use App\Enums\TransactionStatus;
use App\Traits\HttpResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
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

    public function makeReference(): string
    {
        return $this->genUniqRef();
    }

    public function initiate(Transaction $transaction): JsonResponse
    {

        // Attempt to charge the card data
        $chargeResponse = $this->service->charge($this->getChargePayload($transaction));

        $chargeData = json_decode($chargeResponse->body());

        $responseMessage = isset($chargeData->data->message) ? $chargeData->data->message : $chargeData->message;

        // Handle failed charge attempt
        if (!$chargeData->status) {
            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Response:\n%s", $transaction->uuid, json_encode($chargeData)));

            $transaction->update([
                'status' => TransactionStatus::FAILED,
                'gateway_message' => $responseMessage,
            ]);

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status' => "failed"
            ]));
        }

        // Handle transactions requiring redirect authorization
        if ($chargeData->data->status === PaystackConstants::OPEN_URL) {
            Log::debug(sprintf("Transaction with UUID %s requires redirect auth to proceed", $transaction->uuid));

            $transaction->update([
                'status' => TransactionStatus::PROCESSING,
                'gateway_message' => $responseMessage,
                'expecting' => ExpectingType::REDIRECT_AUTH,
            ]);

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status' => ExpectingType::REDIRECT_AUTH,
                'require_auth' => [
                    "url" => $chargeData->data->url,
                ]
            ]));
        }

        // Handle transactions requiring PIN
        if ($chargeData->data->status === PaystackConstants::SEND_PIN) {
            Log::debug(sprintf("Transaction with UUID %s requires PIN to proceed", $transaction->uuid));

            $transaction->update([
                'status'          => TransactionStatus::PROCESSING,
                'gateway_message' => $responseMessage,
                'expecting'       => ExpectingType::SEND_PIN,
            ]);

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status' => ExpectingType::SEND_PIN
            ]));
        }

        // Handle successful charge
        if ($chargeData->data->status === PaystackConstants::SUCCESS) {
            Log::debug(sprintf("Transaction with UUID %s charge attempt successful.", $transaction->uuid));

            $transaction->update([
                'status' => TransactionStatus::SUCCESS,
                'gateway_message' => $chargeData->data->gateway_response,
                'expecting' => null,
            ]);

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
        }

        // Handle unhandled statuses
        return $this->unhandledStatusError($transaction, $chargeData->data->status);


    }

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

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Reason: \n %s", $transaction->uuid, $responseMessage));

            $transaction->update([
                'status'          => TransactionStatus::FAILED,
                'gateway_message' => $responseMessage,
                'expecting'       => null
            ]);

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $responseMessage
            ]));
        }

        Log::debug(sprintf("Transaction with UUID %s verified PIN successfully", $transaction->uuid));


        // Requires OTP to continue
        if ($submitResp->data->status === PaystackConstants::SEND_OTP) {

            Log::debug(sprintf("Transaction with UUID %s requires OTP to proceed.", $transaction->uuid));

            $transaction->expecting  = ExpectingType::SEND_OTP;
            $transaction->save();

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ExpectingType::SEND_OTP,
                'message'   => ResponseMessage::SEND_OTP
            ]));
        }


        // Successful
        if ($submitResp->data->status === PaystackConstants::SUCCESS) {

            Log::debug(sprintf("Transaction with UUID %s is successful.", $transaction->uuid));

            $transaction->update([
                'status' => TransactionStatus::SUCCESS,
                'gateway_message' => $submitResp->data->gateway_response,
                'expecting' => null
            ]);

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
        }

        return $this->unhandledStatusError($transaction, $submitResp->data->status);
    }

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

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Reason: \n %s", $transaction->uuid, $errorMessage));

            $transaction->status          = TransactionStatus::FAILED;
            $transaction->gateway_message = $errorMessage;
            $transaction->expecting       = null;
            $transaction->save();

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $errorMessage
            ]));
        }

        Log::debug(sprintf("Transaction with UUID %s verified OTP successfully", $transaction->uuid));

        if ($submitResp->data->status === PaystackConstants::SUCCESS) {

            Log::debug(sprintf("Transaction with UUID %s is successful.", $transaction->uuid));

            $transaction->status          = TransactionStatus::SUCCESS;
            $transaction->gateway_message = $submitResp->data->gateway_response;
            $transaction->expecting       = null;
            $transaction->save();

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
        }

        // Yup critical error
        return $this->unhandledStatusError($transaction, $submitResp->data->status);
    }

    public function submitPhone(Transaction $transaction, string $phone): JsonResponse
    {
        Log::debug(sprintf("Attempting to submit Phone to continue transaction with UUID %s.", $transaction->uuid));

        $payload = [
            "reference" => $transaction->reference,
            "phone"       => $phone,
        ];

        $submitResp = $this->service->submitPhone($payload);

        $submitResp = json_decode($submitResp->body());

        if (!$submitResp->status) {

            $errorMessage = isset($submitResp->data->message) ? $submitResp->data->message : $submitResp->message;

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Reason: \n %s", $transaction->uuid, $errorMessage));

            $transaction->status          = TransactionStatus::FAILED;
            $transaction->gateway_message = $errorMessage;
            $transaction->expecting       = null;
            $transaction->save();

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $errorMessage
            ]));
        }

        Log::debug(sprintf("Transaction with UUID %s verified Phone successfully", $transaction->uuid));


        if ($submitResp->data->status === PaystackConstants::SEND_OTP) {

            Log::debug(sprintf("Transaction with UUID %s requires OTP to proceed.", $transaction->uuid));

            $transaction->expecting  = ExpectingType::SEND_OTP;
            $transaction->save();

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ExpectingType::SEND_OTP,
                'message'   => "An Otp will be sent to you."
            ]));
        }

        if ($submitResp->data->status === PaystackConstants::SUCCESS) {

            Log::debug(sprintf("Transaction with UUID %s is successful.", $transaction->uuid));

            $transaction->status          = TransactionStatus::SUCCESS;
            $transaction->gateway_message = $submitResp->data->gateway_response;
            $transaction->expecting       = null;
            $transaction->save();

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
        }

        return $this->unhandledStatusError($transaction, $submitResp->data->status);
    }

    public function redirectAuth(Transaction $transaction): JsonResponse
    {

        $verifyResp = $this->service->verify($transaction->reference);

        $verifyResp = json_decode($verifyResp->body());

        $errorMessage = isset($verifyResp->data->message) ? $verifyResp->data->message : $verifyResp->message;

        if (!$verifyResp->status) {

            Log::debug(sprintf("Transaction with UUID %s redirect auth verification failed. Reason: \n %s", $transaction->uuid, $errorMessage));

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $errorMessage
            ]));
        }

        if ($verifyResp->data->status !== PaystackConstants::SUCCESS) {

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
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
