<?php

namespace App\ThirdParty\Providers\Paystack;

use App\Models\Refund;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\ErrorMessage;
use App\Enums\ExpectingType;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Traits\HttpResponseTrait;
use Illuminate\Support\Facades\Log;
use App\Interface\DcrGatewayInterface;
use App\Http\Resources\ChargeResponseResource;
use App\Http\Resources\TransactionResource;
use App\ThirdParty\Providers\Uba\UbaConstants;
use App\ThirdParty\Providers\Paystack\PaystackService;
use Illuminate\Http\JsonResponse;

class PaystackGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait, HttpResponseTrait;

    protected $service;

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

    public function charge(Transaction $transaction): JsonResponse
    {
        Log::debug(sprintf("Attempting charge for transaction UUID %s with %s", $transaction->uuid, $this->getProviderName()));

        $charge = $this->service->charge($this->getChargePayload($transaction));

        $charge = json_decode($charge->body());

        $message = isset($charge->data->message) ? $charge->data->message : $charge->message;

        if (!$charge->status) {

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Response: \n %s", $transaction->uuid, json_encode($charge)));

            $transaction->status          = TransactionStatus::FAILED;
            $transaction->gateway_message = $message;
            $transaction->save();

            return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $message
            ]));
        }


        if ($charge->data->status === PaystackConstants::SEND_PIN) {

            Log::debug(sprintf("Transaction with UUID %s requires PIN to proceed", $transaction->uuid));

            $transaction->status          = TransactionStatus::PROCESSING;
            $transaction->gateway_message = $message;
            $transaction->expecting       = ExpectingType::SEND_PIN;
            $transaction->save();

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ExpectingType::SEND_PIN,
                'message'   => "Successful"
            ]));
        }

        if ($charge->data->status === PaystackConstants::SUCCESS) {

            Log::debug(sprintf("Transaction with UUID %s charge attempt successful.", $transaction->uuid));

            $transaction->status          = TransactionStatus::SUCCESS;
            $transaction->gateway_message = $charge->data->gateway_response;
            $transaction->save();

            return $this->ok("Charge Attempted", new TransactionResource($transaction));
        }

        return $this->unhandledStatusError($transaction, $charge->data->status);
    }

    public function submitPin(Transaction $transaction, string $pin): JsonResponse
    {
        Log::debug(sprintf("Attempting to submit PIN to continue transaction with UUID %s.", $transaction->uuid));

        $payload = [
            "reference" => $transaction->reference,
            "pin"       => $pin,
        ];

        $submitResp = $this->service->submitPin($payload);

        $submitResp = json_decode($submitResp->body());

        if (!$submitResp->status) {

            $errorMessage = isset($submitResp->data->message) ? $submitResp->data->message : $submitResp->message;

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Reason: \n %s", $transaction->uuid, $errorMessage));

            $transaction->status          = TransactionStatus::FAILED;
            $transaction->gateway_message = $errorMessage;
            $transaction->expecting       = null;
            $transaction->save();

            return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $errorMessage
            ]));
        }

        Log::debug(sprintf("Transaction with UUID %s verified PIN successfully", $transaction->uuid));

        if ($submitResp->data->status === PaystackConstants::SEND_OTP) {

            Log::debug(sprintf("Transaction with UUID %s requires OTP to proceed.", $transaction->uuid));

            $transaction->expecting  = ExpectingType::SEND_OTP;
            $transaction->save();

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ExpectingType::SEND_OTP,
                'message'   => "An Otp will be sent to you."
            ]));
        }

        if ($submitResp->data->status === PaystackConstants::SEND_PHONE) {

            Log::debug(sprintf("Transaction with UUID %s requires PHONE to proceed.", $transaction->uuid));

            $transaction->expecting  = ExpectingType::SEND_PHONE;
            $transaction->save();

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ExpectingType::SEND_PHONE,
                'message'   => "Enter 10 digits of your phone number"
            ]));
        }

        if ($submitResp->data->status === PaystackConstants::SUCCESS) {

            Log::debug(sprintf("Transaction with UUID %s is successful.", $transaction->uuid));

            $transaction->status          = TransactionStatus::SUCCESS;
            $transaction->gateway_message = $submitResp->data->gateway_response;
            $transaction->expecting       = null;
            $transaction->save();

            return $this->ok("Charge Attempted", new TransactionResource($transaction));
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

            return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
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

            return $this->ok("Charge Attempted", new TransactionResource($transaction));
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

            return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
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

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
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

            return $this->ok("Charge Attempted", new TransactionResource($transaction));
        }

        // Yup critical error
        return $this->unhandledStatusError($transaction, $submitResp->data->status);
    }

    protected function unhandledStatusError($transaction, $status)
    {

        Log::error(sprintf("Transaction with UUID %s has an unhandled status: %s.", $transaction->uuid, $status));

        return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => "failed",
            'message'   => ErrorMessage::PROCESSING_ERROR
        ]));
    }

    private function getChargePayload(Transaction $transaction): array
    {
        $request = request();

        return [
            "email"     => $request->email,
            "amount"    =>  $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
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
