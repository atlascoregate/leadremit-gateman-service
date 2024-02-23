<?php

namespace App\ThirdParty\Providers\Interswitch;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Enums\ResponseStatus;
use App\Enums\ResponseMessage;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use App\Traits\HttpResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Events\TransactionUpdateEvent;
use App\Interface\DcrGatewayInterface;
use App\ThirdParty\Providers\BaseProvider;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\ChargeResponseResource;

class InterswitchGateway extends BaseProvider implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait, HttpResponseTrait;

    protected InterswitchService $service;

    public function __construct()
    {
        $this->service = new InterswitchService();
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::INTERSWITCH;
    }

    /**
     * Generates reference specific to provider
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
    public function requireDeviceInformation(): bool {
        return true;
    }

    /**
     * Initiates transaction with provider
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function initiate(Transaction $transaction): JsonResponse
    {
        // attempt to charge card
        $chargeResp = $this->service->charge($this->getChargePayload($transaction));

        // Pin is required
        if ($chargeResp->status() === 400) {

            $errorData = $chargeResp->json('errors');

            if (isset($errorData[0]["code"]) && $errorData[0]["code"] === InterswitchConstants::REQUIRE_PIN_ERROR_CODE) {

                return $this->transactionRequiresPin($transaction, $errorData[0]["message"] ?? "Kindly enter the OTP sent");
            }

            Log::debug(sprintf("[%s]::Transaction with UUID %s did not handle 400 error as expected for pin requirement.", $transaction->provider, $transaction->uuid));

            return $this->transactionHasFailed($transaction, $chargeResp);
        }


        // Response code is non 2xx
        if (!$this->isOkHttpCode($chargeResp->status())) {

            return $this->transactionHasFailed($transaction, $chargeResp);
        }

        $chargeResp = json_decode($chargeResp->body());

        if ($chargeResp->responseCode === InterswitchConstants::SEND_OTP) {

            return $this->transactionRequiresOtp($transaction, $chargeResp);
        }

        // Transaction requires 3DS
        if ($chargeResp->responseCode === InterswitchConstants::SECURE_3DS) {

            return $this->transactionRequires3ds($transaction, $chargeResp);
        }

        // Transaction is successful
        if ($chargeResp->responseCode === InterswitchConstants::SUCCESS) {

            return $this->transactionIsSuccessful($transaction, $chargeResp);
        }
    }


    /**
     * Submits pin to provider
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitPin(Transaction $transaction): JsonResponse
    {

        $chargeResp = $this->service->charge($this->getChargePayload($transaction));

        // Bad status code
        if (!$this->isOkHttpCode($chargeResp->status())) {

            Log::debug(sprintf("[%s]::Transaction with UUID %s charge attempt failed. Response: \n %s", $transaction->provider, $transaction->uuid, json_encode($chargeResp)));

            $transaction->update([
                'local_metadata'  => null,
                'status'          => TransactionStatus::FAILED,
                'expecting'       => null,
                'gateway_message' => $this->extractInterswitchErrorMessage($chargeResp)
            ]);

            event(new TransactionUpdateEvent($transaction));

            return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ResponseStatus::FAILED
            ]));
        }

        $chargeResp = json_decode($chargeResp->body());

        // Transaction requires OTP
        if ($chargeResp->responseCode === InterswitchConstants::SEND_OTP) {

            return $this->transactionRequiresOtp($transaction, $chargeResp);
        }

        // Transaction requires 3DS
        if ($chargeResp->responseCode === InterswitchConstants::SECURE_3DS) {

            return $this->transactionRequires3ds($transaction, $chargeResp);
        }

        // Transaction is Successful
        if ($chargeResp->responseCode === InterswitchConstants::SUCCESS) {

            return $this->transactionIsSuccessful($transaction, $chargeResp);
        }

        return $this->unhandledStatusError($transaction, $chargeResp->responseCode);
    }

    /**
     * Submits OTP to provider
     * @param \App\Models\Transaction $transaction
     * @param string $otp
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitOtp(Transaction $transaction, string $otp): JsonResponse
    {

        $submitOtpResp = $this->service->authorizeTransaction($this->getSubmitOtpPayload($transaction, $otp));

        // Http request returns non 2xx response
        if (!$this->isOkHttpCode($submitOtpResp->status())) {

            return $this->transactionHasFailed($transaction, $submitOtpResp);
        }

        $submitOtpResp = json_decode($submitOtpResp->body());

        // Transaction is successful
        if ($submitOtpResp->responseCode === InterswitchConstants::SUCCESS) {

            return $this->transactionIsSuccessful($transaction, $submitOtpResp);
        }

        return $this->unhandledStatusError($transaction, $submitOtpResp->responseCode);
    }


    /**
     * Verifies 3DS transaction
     * @param \App\Models\Transaction $transaction
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function redirectAuth(Transaction $transaction): JsonResponse
    {
        $payload = $this->getRedirectAuthVerificationPayload($transaction);

        $verifyResp = $this->service->authorizeTransaction($payload);

        // Bad HTTPCode
        if (!$this->isOkHttpCode($verifyResp->status())) {

            return $this->transactionHasFailed($transaction, $verifyResp);
        }

        $verifyResp = json_decode($verifyResp->body());

        // Transaction is successful
        if (isset($verifyResp->transactionIdentifier) && isset($verifyResp->amount)) {

            return $this->transactionIsSuccessful($transaction, $verifyResp);
        }

        Log::error(sprintf("[%s]::Transaction %s contains unactionable response ", $transaction->provider, $transaction->uuid));

        return $this->transactionHasFailed($transaction, $verifyResp);
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresPin(Transaction $transaction, string $gatewayMessage): JsonResponse
    {
        $transaction->update([
            "status"     => TransactionStatus::PROCESSING,
            "expecting"  => ExpectingType::SEND_PIN,
            "reference"  => $this->makeReference(), // regenerate reference when transaction requires pin
            "gateway_message" => $gatewayMessage
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference'  => $transaction->merchant_reference,
            'status'     => ExpectingType::SEND_PIN,
        ]));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionRequiresOtp(Transaction $transaction, object $httpResp): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s requires OTP to proceed.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            "status"         => TransactionStatus::PROCESSING,
            "expecting"      => ExpectingType::SEND_OTP,
            "identifier_ref" => $httpResp->paymentId,
            "gateway_message" => $httpResp->message ?? "",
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
            "gateway_message" => $httpResp->message ?? null,
            "expecting"       => null,
            "retrieval_reference_number" => $httpResp->retrievalReferenceNumber ?? null,
            "stan" => $httpResp->stan ?? null
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new TransactionResource($transaction));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param object $httpResp
     * @return \Illuminate\Http\JsonResponse
     */
    private function transactionHasFailed(Transaction $transaction, object $httpResp): JsonResponse
    {
        Log::debug(sprintf("[%s]::Transaction with UUID %s has failed.", $transaction->provider, $transaction->uuid));

        $transaction->update([
            "local_metadata"  => null,
            "status"          => TransactionStatus::FAILED,
            "expecting"       => null,
            "gateway_message" => $this->extractInterswitchErrorMessage($httpResp)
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
    private function transactionRequires3ds(Transaction $transaction, $httpResp): JsonResponse
    {

        Log::debug(sprintf("[%s]::Transaction with UUID %s requires redirect Auth to proceed.", $transaction->provider, $transaction->uuid));

        $newLocalMetaData = [
            "paymentId"     => $httpResp->paymentId,
            "transactionId" => $httpResp->transactionId,
            "eciFlag"       => $httpResp->eciFlag
        ];

        $transaction->update([
            'status'         => TransactionStatus::PROCESSING,
            'expecting'      => ExpectingType::REDIRECT_AUTH,
            'local_metadata' => json_encode($newLocalMetaData)
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ResponseStatus::SECURE_3DS,
            'message'   => ResponseMessage::SECURE_3DS,
            'require_auth' => [
                "url"   => $httpResp->ACSUrl,
                "token" => $httpResp->jwt,
                "md"    => $httpResp->MD
            ]
        ]));
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @return array
     */
    private function getChargePayload(Transaction $transaction): array
    {
        $sarepayEmail = config("gateman.payment_email");

        $devInfo = json_decode($transaction->device_information);

        return [
            "customerId"         => $sarepayEmail,
            "amount"             => $transaction->amount,
            "transactionRef"     => $transaction->reference,
            "currency"           => CurrencyType::NIGERIA,
            "authData"           => $this->generateAuthData($transaction),
            "callbackUrl"        => $transaction->callback_url ?? sprintf("%s/api/redirect-auth/callback", config('gateman.public_gateway')),
            "deviceInformation"  => [
                "httpBrowserLanguage"          => $devInfo->http_browser_language,
                "httpBrowserJavaEnabled"       => $devInfo->http_browser_java_enabled,
                "httpBrowserJavaScriptEnabled" => $devInfo->http_browser_javascript_enabled,
                "httpBrowserColorDepth"        => $devInfo->http_browser_color_depth,
                "httpBrowserScreenHeight"      => $devInfo->http_browser_screen_height,
                "httpBrowserScreenWidth"       => $devInfo->http_browser_screen_width,
                "httpBrowserTimeDifference"    => $devInfo->http_browser_time_difference,
                "userAgentBrowserValue"        => $devInfo->user_agent_browser_value,
                "deviceChannel"                => $devInfo->device_channel
            ]
        ];
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @return array
     */
    private function getRedirectAuthVerificationPayload(Transaction $transaction): array
    {

        $localMetaData = json_decode($transaction->local_metadata);

        if (!isset($localMetaData->paymentId) || !isset($localMetaData->transactionId) || !isset($localMetaData->eciFlag)) {

            Log::error(sprintf("[%s]::Missing 3DS parameter.", $transaction->provider));

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }

        return [
            "paymentId"     => $localMetaData->paymentId,
            "transactionId" => $localMetaData->transactionId,
            "eciFlag"       => $localMetaData->eciFlag
        ];
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @param string $otp
     * @return array
     */
    private function getSubmitOtpPayload(Transaction $transaction, string $otp): array
    {
        if (!$transaction->identifier_ref) {
            Log::error(sprintf("[%s]::Missing transaction identifier reference: %s", $transaction->provider, $transaction->uuid));

            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }

        return [
            "otp"       => $otp,
            "paymentId" => $transaction->identifier_ref
        ];
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @return string
     */
    private function generateAuthData(Transaction $transaction): string
    {

        $expiryDate = $this->craftExpiryDate($transaction);

        $aes = new AesEncryption();

        $local_metadata = json_decode($transaction->local_metadata);

        if (!$local_metadata->pan || !$local_metadata->cvv) {
            __error(ErrorMessage::PROCESSING_ERROR, 500);
        }

        $pan = $aes->decrypt($local_metadata->pan);
        $cvv = $aes->decrypt($local_metadata->cvv);

        $pin = request()->pin ?? "";

        return (new InterswitchEncryption())->encrypt($pan, $expiryDate, $cvv, $pin);
    }

    /**
     * @param \App\Models\Transaction $transaction
     * @return string
     */
    private function craftExpiryDate(Transaction $transaction): string
    {
        return sprintf("%s%s", $transaction->expiry_year,  $transaction->expiry_month);
    }


    /**
     * @param \App\Models\Transaction $transaction
     * @return string
     */
    private function extractInterswitchErrorMessage(object $httpResponse)
    {

        $data = $httpResponse->json();

        if (isset($data['message'])) {
            return $data['message'];
        }

        if (isset($data['errors']) && count($data['errors']) > 0) {
            return $data['errors'][0]['message'];
        }

        return null;
    }
}
