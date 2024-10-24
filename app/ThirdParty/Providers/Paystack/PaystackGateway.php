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

    protected Transaction $transaction;

    protected object $requestResponse;

    protected PaystackService $service;

    protected bool $isPendingState  = false;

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
     * Checks if client requires device information
     * @return string
     */
    public function requireDeviceInformation(): bool
    {
        return false;
    }

    /**
     * Get request message
     * @return string
     */
    public function getResponseMessage(): string
    {
        return isset($this->requestResponse->data->message) ?
            $this->requestResponse->data->message :
            $this->requestResponse->message;
    }

    /**
     * Initiates a new transaction process
     *
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function initiate(Transaction $transaction): JsonResponse
    {
        $this->transaction = $transaction;

        // Attempt to charge the card data
        $chargeResponse = $this->service->charge($this->getChargePayload());

        $this->requestResponse = json_decode($chargeResponse->body());

        // Handle failed charge attempt
        if (!$this->requestResponse->status) {
            return $this->transactionHasFailed();
        }

        return $this->handleProviderResponse();
    }

    /**
     * Submit pin
     *
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitPin(Transaction $transaction): JsonResponse
    {
        $this->transaction = $transaction;

        $payload = [
            "reference" => $this->transaction->reference,
            "pin"       => request()->pin,
        ];

        $submitResp = $this->service->submitPin($payload);

        $this->requestResponse  = json_decode($submitResp->body());

        // Handle failed charge attempt
        if (!$this->requestResponse->status) {
            return $this->transactionHasFailed();
        }

        return $this->handleProviderResponse();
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
        $this->transaction = $transaction;

        $payload = [
            "reference" => $this->transaction->reference,
            "otp"       => $otp,
        ];

        $submitResp = $this->service->submitOtp($payload);

        $this->requestResponse = json_decode($submitResp->body());

        // Handle failed charge attempt
        if (!$this->requestResponse->status) {
            return $this->transactionHasFailed();
        }

        return $this->handleProviderResponse();

    }


    /**
     * Verify redirect auth
     *
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function redirectAuth(Transaction $transaction): JsonResponse
    {
        $this->transaction = $transaction;

        $verifyResp = $this->service->verify($transaction->reference);

        $this->requestResponse = json_decode($verifyResp->body());

        // Handle failed charge attempt
        if (!$this->requestResponse->status) {
            return $this->transactionHasFailed();
        }

        return $this->handleProviderResponse();
    }

    private function handleProviderResponse(): JsonResponse
    {

        return match ($this->requestResponse->data->status) {
            PaystackConstants::SEND_PIN => $this->transactionRequiresPin(),
            PaystackConstants::SEND_OTP => $this->transactionRequiresOtp(),
            PaystackConstants::OPEN_URL => $this->transactionRequiresOpenUrl(),
            PaystackConstants::SUCCESS  => $this->transactionIsSuccessful(),
            PaystackConstants::PENDING  => $this->transactionIsPending(),
            PaystackConstants::TIMEOUT  => $this->transactionHasFailed(),
            PaystackConstants::FAILED  => $this->transactionHasFailed(),
            default => $this->unrecorgnizedStatus()
        };

    }

    private function unrecorgnizedStatus() {

        return $this->unhandledStatusError($this->transaction, $this->requestResponse->data->status);
    }


    /**
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionHasFailed($reason = null): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s has failed.", $this->transaction->provider, $this->transaction->uuid));

        $errorMessage = $this->getResponseMessage();

        $this->transaction->update([
            'status'          => TransactionStatus::FAILED,
            'gateway_message' => $errorMessage,
            'expecting'       => null
        ]);

        event(new TransactionUpdateEvent($this->transaction));

        if ($reason == null) {
            $verifyResponse = $this->service->verify($this->transaction->reference);
            $resp = json_decode($verifyResponse->body());
            $reason = $resp->data->gateway_response;
        }

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $this->transaction->merchant_reference,
            'status'    => ResponseStatus::FAILED,
            'message'   => $errorMessage,
            "failure_reason" => $reason ?? ""
        ]));
    }


    /**
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresOtp(): JsonResponse
    {

        Log::debug(sprintf("[%s]::Transaction with UUID %s requires OTP to proceed.", $this->transaction->provider, $this->transaction->uuid));

        $this->transaction->update([
            'expecting' => ResponseStatus::SEND_OTP,
            'status'    => TransactionStatus::PROCESSING
        ]);

        $this->transactionUpdated();

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $this->transaction->merchant_reference,
            'status'    => ResponseStatus::SEND_OTP
        ]));
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresPin(): JsonResponse
    {

        Log::debug(sprintf("[%s]::Transaction with UUID %s requires PIN to proceed.", $this->transaction->provider, $this->transaction->uuid));

        $this->transaction->update([
            'status'          => TransactionStatus::PROCESSING,
            'gateway_message' => $this->getResponseMessage(),
            'expecting'       => ExpectingType::SEND_PIN,
        ]);

        $this->transactionUpdated();

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $this->transaction->merchant_reference,
            'status'    => ResponseStatus::SEND_PIN
        ]));
    }

    private function transactionRequiresOpenUrl()
    {

        Log::debug(sprintf("[%s]::Transaction with UUID %s requires Redirect Auth to proceed", $this->transaction->provider, $this->transaction->uuid));

        $this->transaction->update([
            'status'          => TransactionStatus::PROCESSING,
            'gateway_message' => $this->getResponseMessage(),
            'expecting'       => ExpectingType::REDIRECT_AUTH,
        ]);

        $this->transactionUpdated();

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference'    => $this->transaction->merchant_reference,
            'status'       => ResponseStatus::SECURE_3DS,
            'require_auth' => [
                "url" => $this->requestResponse->data->url."&whitelabel=1",
            ]
        ]));
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionIsSuccessful(): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s is successful.", $this->transaction->provider, $this->transaction->uuid));

        $this->transaction->update([
            'status'          => TransactionStatus::SUCCESS,
            'gateway_message' => $this->requestResponse->data->gateway_response,
            'expecting'       => null,
            'local_metadata'  => null
        ]);

        $this->transactionUpdated();

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($this->transaction));
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionIsPending(): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s is pending. sleeping for 10secs...", $this->transaction->provider, $this->transaction->uuid));

        if ($this->isPendingState) {

            $this->transaction->update([
                'status'          => TransactionStatus::PENDING,
                'gateway_message' => $this->requestResponse->data->gateway_response,
                'expecting'       => null,
                'local_metadata'  => null
            ]);

            $this->transactionUpdated();

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($this->transaction));

        }


        // wait for 10 secs
        sleep(10);

        $this->isPendingState = true;

        $queryChargeResp = $this->service->query($this->transaction->reference);

        $this->requestResponse = json_decode($queryChargeResp->body());

        // Handle failed charge attempt
        if (!$this->requestResponse->status) {
            return $this->transactionHasFailed();
        }

        return $this->handleProviderResponse();

    }

    private function transactionUpdated() {

        event(new TransactionUpdateEvent($this->transaction));
    }

    /**
     * Gets charge payload
     *
     * @return array
     */
    private function getChargePayload(): array
    {
        $request        = request();
        $gateman_config = $request->email ?? "hello+".$this->generateRandomNumber()."@sarepay.com";

        return [
            "email"        => $gateman_config,
            "amount"       =>  $this->toSmallestUnit(CurrencyType::NIGERIA, $this->transaction->amount),
            "reference"    => $this->transaction->reference,
            "card" => [
                "cvv"          => $request->cvv,
                "number"       => $request->pan,
                "expiry_month" => $request->expiry_month,
                "expiry_year"  => $request->expiry_year
            ],

        ];
    }

    private function generateRandomNumber($min = 1, $max = 100000000) {
        return random_int($min, $max);
    }
}
