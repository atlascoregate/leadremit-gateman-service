<?php

namespace App\ThirdParty\Providers\Paystack;

use App\Models\Refund;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Traits\HttpResponseTrait;
use Illuminate\Support\Facades\Log;
use App\Interface\DcrGatewayInterface;
use App\Http\Resources\ChargeResponseResource;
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

        if (!$charge->status) {

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Response: \n %s", $transaction->uuid, json_encode($charge)));

            $transaction->status          = TransactionStatus::FAILED;
            $transaction->gateway_message = $charge->data->message;
            $transaction->save();

            return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $charge->data->message
            ]));
        }


        if ($charge->data->status === PaystackConstants::SEND_PIN) {

            Log::debug(sprintf("Transaction with UUID %s requires PIN to proceed", $transaction->uuid));

            $transaction->status          = TransactionStatus::PROCESSING;
            $transaction->gateway_message = $charge->message;
            $transaction->save();

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "send_pin",
                'message'   => "Successful"
            ]));
        }

        if ($charge->data->status === PaystackConstants::SUCCESS) {

            Log::debug(sprintf("Transaction with UUID %s charge attempt successful.", $transaction->uuid));

            $transaction->status          = TransactionStatus::SUCCESS;
            $transaction->gateway_message = $charge->data->gateway_response;
            $transaction->save();

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "success",
                'message'   => "Successful"
            ]));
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

            $errorMessage = isset($submitResp->data) ? $submitResp->data->message : $submitResp->message;

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Reason: \n %s", $transaction->uuid, $errorMessage));

            return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => $errorMessage
            ]));

        }

        Log::debug(sprintf("Transaction with UUID %s verified PIN successfully", $transaction->uuid));

        if ($submitResp->data->status === PaystackConstants::SEND_OTP) {

            Log::debug(sprintf("Transaction with UUID %s requires OTP to proceed.", $transaction->uuid));

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "send_otp"
            ]));
        }

        if ($submitResp->data->status === PaystackConstants::SUCCESS) {

            Log::debug(sprintf("Transaction with UUID %s is successful.", $transaction->uuid));

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "success"
            ]));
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

            $errorMessage = isset($submitResp->data) ? $submitResp->data->message : $submitResp->message;

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Reason: \n %s", $transaction->uuid, $errorMessage));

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
            $transaction->save();

            return $this->ok("Charge Attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "success"
            ]));
        }

        // Yup critical error
       return $this->unhandledStatusError($transaction, $submitResp->data->status);

    }

    protected function unhandledStatusError($transaction, $status) {

        Log::error(sprintf("Transaction with UUID %s has an unlandled status: %s.", $transaction->uuid, $status));

        return $this->nokTransaction("Charge Attempted", new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => "failed",
            'message'   => "Unable to proceed with request"
        ]));

    }

    public function refund(Transaction $transaction, $callback)
    {
        $request = request();

        Log::debug(sprintf("Attempting refund of %s for transaction  %s using %s", $request->amount, $transaction->uuid, $this->getProviderName()));

        $amount   = $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount);
        $metadata = $request->metadata;

        # create refund transaction
        $refund_transaction =  Transaction::create([
            'amount'             => -$amount, // Note negative amount
            'reference'          => $this->genUniqRef(),
            'merchant_uuid'      => $transaction->merchant_uuid,
            'merchant_reference' => "", // Todo
            'bin'                => null,
            'last4'              => null,
            'metadata'           => $metadata,
            'expiry_month'       => null,
            'expiry_year'        => null,
            'provider'           => DcrProvider::UBA,
            'type'               => TransactionType::REFUND,
            'status'             => TransactionStatus::INITIATED,
            'narration'          => null
        ]);

        $payload = [
            "transaction_number" => (int) $transaction->identifier_ref,
            "amount"             => $amount,
            "reference"          => $refund_transaction->reference,
            "metadata"           => json_decode($metadata)
        ];

        $refund =  $this->service->refund($payload);

        $refund = json_decode($refund->body());

        Log::debug(sprintf("Transaction with UUID %s refund response: \n %s", $transaction->uuid, json_encode($refund)));

        return $callback($this->handleRefundResponse($refund, $refund_transaction));
    }

    private function handleSuccessfulRefund($refundResponse, Transaction $transaction): void
    {
        #create new refund for tracking refund transactions for since multiple refunds is possible.
        Refund::create([
            'merchant_uuid'         => $transaction->merchant_uuid,
            'transaction_reference' => $transaction->merchant_reference,
            'amount'                => abs($transaction->amount) // Positive number only
        ]);

        #update identifier number 
        $transaction->status = TransactionStatus::SUCCESS;
        $transaction->identifier_ref = $refundResponse->transaction_number;
        $transaction->save();
    }

    /**
     * When confirmation is required
     * 
     * @param object $charge_response
     * @param Transaction $transaction
     * 
     * @return void
     */
    private function handleConfirmationRequiredCase($charge_response, Transaction $transaction): void
    {
        $transaction->identifier_ref = $charge_response->transaction_number;
        $transaction->status = TransactionStatus::PROCESSING;
        $transaction->requires_otp_confirmation = true;
        $transaction->save();
    }


    /**
     * 
     * When response is successful
     * 
     * @param $gateway_response
     * @param Transaction $transaction
     * 
     * @return void
     */
    private function handleSuccessfulChargeCase($gateway_response, Transaction $transaction): void
    {

        if (isset($gateway_response->response->card_token)) {

            $transaction->authorization_token = $gateway_response->response->card_token;
        }

        $transaction->status = TransactionStatus::SUCCESS;
        $transaction->save();
    }

    /**
     * When there is a failure
     * 
     * @param string $error_message
     * @param Transaction $transaction
     * 
     * @return void
     */
    private function handleTransactionFailure($error_message, Transaction $transaction): void
    {
        $transaction->status = TransactionStatus::FAILED;
        $transaction->gateway_message = $error_message;
        $transaction->save();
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
            "email" => $request->email,
            "amount" =>  $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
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
