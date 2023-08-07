<?php

namespace App\ThirdParty\Providers\Interswitch;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\ErrorMessage;
use App\Enums\ExpectingType;
use App\Models\Transaction;
use App\Enums\TransactionStatus;
use App\Traits\HttpResponseTrait;
use Illuminate\Support\Facades\Log;
use App\Interface\DcrGatewayInterface;
use App\Http\Resources\ChargeResponseResource;
use App\Http\Resources\TransactionResource;
use Illuminate\Http\JsonResponse;

class InterswitchGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait, HttpResponseTrait;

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
        $transaction->status    = TransactionStatus::PROCESSING;
        $transaction->expecting = ExpectingType::SEND_PIN;
        $transaction->save();

        return $this->ok("Charge attempted", new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => ExpectingType::SEND_PIN,
            'message'   => "Successful"
        ]));
    }

    public function submitPin(Transaction $transaction, string $pin): JsonResponse
    {
        return $this->ok();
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

        dd($submitResp);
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
        $request      = request();
        $sarepayEmail = config("gateman.payment_email");

        return [
            "customerId"     => $sarepayEmail,
            "amount"         => $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
            "transactionRef" => $transaction->reference,
            "currency"       => CurrencyType::NIGERIA,
            "authData"       => $this->generateAuthData($transaction)
        ];
    }

    private function generateAuthData(Transaction $transaction): string
    {

        $expiryDate = $this->craftExpiryDate();

        // return InterswitchEncryption::encrypt($transaction->pan, $expiryDate, $transaction->cvv,  )

        // $authDataParams = [
        //     "cvv"          => $request->cvv,
        //     "number"       => $request->pan,
        //     "expiry_month" => $request->expiry_month,
        //     "expiry_year"  => $request->expiry_year
        // ];

        return "";
    }

    private function craftExpiryDate(): string
    {
        return "";
    }
}
