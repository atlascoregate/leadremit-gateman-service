<?php

namespace App\Mock;

use App\Models\Transaction;
use Illuminate\Support\Str;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;

class ServiceMocker
{

    public function getProviderName()
    {
        return "Test";
    }

    public function charge(Transaction $transaction, $callback)
    {
        return $callback($this->simulateSuccessCharge($transaction));
    }

    public function confirm($token, Transaction $transaction, $callback)
    {
        return $callback($this->simulateSuccessConfirmation($token, $transaction));
    }

    private function simulateSuccessConfirmation($token, Transaction $transaction): array
    {

        return [
            'status' => true,
            'message' => "successful",
            'gateway_message' => ""
        ];
    }

    private function simulateSuccessCharge(Transaction $transaction): array
    {
        $request_reference = Str::random(30);

        $aes = new AesEncryption();

        $local_metadata = [
            'pan'   => $aes->encrypt(request()->pan),
            'cvv'   => $aes->encrypt(request()->cvv)
        ];

        $transaction->local_metadata = json_encode($local_metadata);
        $transaction->status = TransactionStatus::PROCESSING;
        $transaction->requires_otp_confirmation = true;
        $transaction->identifier_ref = $request_reference;
        $transaction->save();

        return [
            'status'                => true,
            'message'               => "Enter OTP sent to your phone/email",
            'gateway_message'       => "An otp has been sent to you",
            'requires_otp_confirmation' => true
        ];
    }
}
