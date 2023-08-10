<?php

namespace App\ThirdParty\Providers\Interswitch;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Traits\EncryptionTrait;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use App\Traits\HttpResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Interface\DcrGatewayInterface;
use App\ThirdParty\Providers\BaseProvider;
use App\Http\Resources\TransactionResource;
use App\Http\Resources\ChargeResponseResource;

class InterswitchGateway extends BaseProvider implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait, HttpResponseTrait, EncryptionTrait;

    protected $service;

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

    public function initiate(Transaction $transaction): JsonResponse
    {

        $transaction->local_metadata = $this->encryptSensitivePayloadData();
        $transaction->status         = TransactionStatus::PROCESSING;
        $transaction->expecting      = ExpectingType::SEND_PIN;
        $transaction->save();

        return $this->ok("Charge attempted", new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ExpectingType::SEND_PIN,
            'message'   => "Successful"
        ]));
    }

    public function submitPin(Transaction $transaction): JsonResponse
    {

        $chargeResp = $this->service->charge($this->getChargePayload($transaction));

        if (!$this->isOkHttp($chargeResp->status())) {

            Log::debug(sprintf("[%s]::Transaction with UUID %s charge attempt failed. Response: \n %s", $transaction->provider, $transaction->uuid, json_encode($chargeResp)));

            $transaction->local_metadata  = null;
            $transaction->status          = TransactionStatus::FAILED;
            $transaction->expecting       = null;
            $transaction->gateway_message = null;
            $transaction->save();

            return $this->nokTransaction("Charge attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => "failed",
                'message'   => ErrorMessage::PROCESSING_ERROR
            ]));
        }

        $chargeResp = json_decode($chargeResp->body());

        if ($chargeResp->responseCode === InterswitchConstants::SEND_OTP) {

            Log::debug(sprintf("[%s]::Transaction with UUID %s requires OTP to proceed.", $transaction->provider, $transaction->uuid));

            $transaction->expecting      = ExpectingType::SEND_OTP;
            $transaction->identifier_ref = $chargeResp->paymentId;
            $transaction->save();

            return $this->ok("Charge attempted", new ChargeResponseResource((object)[
                'reference' => $transaction->merchant_reference,
                'status'    => ExpectingType::SEND_OTP,
                'message'   => "An Otp will be sent to you."
            ]));
        }


        return $this->unhandledStatusError($transaction, $chargeResp->responseCode);
    }

    public function submitOtp(Transaction $transaction, string $otp): JsonResponse
    {
        Log::debug(sprintf("[%s]::Attempting to submit OTP to continue transaction with UUID %s.", $transaction->provider, $transaction->uuid));

        $payload = [
            "reference" => $transaction->reference,
            "otp"       => $otp,
        ];

        $submitResp = $this->service->submitOtp($payload);

        $submitResp = json_decode($submitResp->body());

        dd($submitResp);
    }


    private function getChargePayload(Transaction $transaction): array
    {
        $sarepayEmail = config("gateman.payment_email");

        return [
            "customerId"     => $sarepayEmail,
            "amount"         => $transaction->amount,
            "transactionRef" => $transaction->reference,
            "currency"       => CurrencyType::NIGERIA,
            "authData"       => $this->generateAuthData($transaction)
        ];
    }

    private function generateAuthData(Transaction $transaction): string
    {

        $expiryDate = $this->craftExpiryDate($transaction);

        $aes = new AesEncryption();

        $local_metadata = json_decode($transaction->local_metadata);

        $pan = $aes->decrypt($local_metadata->pan);
        $cvv = $aes->decrypt($local_metadata->cvv);

        return (new InterswitchEncryption())->encrypt($pan, $expiryDate, $cvv,  request()->pin);
    }

    private function craftExpiryDate(Transaction $transaction): string
    {
        return sprintf("%s%s", $transaction->expiry_month, $transaction->expiry_year);
    }
}
