<?php

namespace App\ThirdParty\Providers\Fcmb;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Utilities\Utility;
use App\Models\Transaction;
use Illuminate\Support\Str;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use Illuminate\Support\Facades\Log;
use App\Interface\DcrGatewayInterface;

class FcmbGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    protected $service;

    public function __construct()
    {
        $this->service = new FcmbService();
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::FCMB;
    }

    public function charge(Transaction $transaction, callable $callback): array
    {
        Log::debug(sprintf("Handling transaction with UUID %s using %s", $transaction->uuid, $this->getProviderName()));

        $request_reference = "USH" . Str::random(13);

        // $request_reference = "NIX62c6deabec8bf";

        $payload = $this->getCardVerificationPayload($request_reference);

        $response = $this->service->cardVerification($payload);

        $response_body = json_decode($response->body());

        if (!isset($response_body->code) || ($response_body->code !== FcmbConstants::SUCCESSFUL)) {

            $error_msg = sprintf("Unable to send %s token to customer with UUID %s", $this->getProviderName(), $transaction->uuid);

            Log::error($error_msg, ['Gateway Response' => json_encode($response_body)]);

            $message = "Unable send token to card owner";

            $transaction->error_message  = $message;
            $transaction->status         = TransactionStatus::FAILED;
            $transaction->identifier_ref = $request_reference;
            $transaction->save();

            return $callback([
                'status'                    => false,
                'message'                   => $message,
                'gateway_message'           => $transaction->error_message,
                'requires_otp_confirmation' => false,
                'requires_pin'              => false
            ]);
        }

        Log::debug(sprintf("Operation was successful for %s", $transaction->uuid));

        $aes = new AesEncryption();

        $local_metadata = [
            'pan'   => $aes->encrypt(request()->pan),
            'cvv'   => $aes->encrypt(request()->cvv),
            'token' => $response_body->data->token
        ];

        $transaction->local_metadata = json_encode($local_metadata);
        $transaction->status = TransactionStatus::PROCESSING;
        $transaction->requires_otp_confirmation = true;
        $transaction->identifier_ref = $request_reference;
        $transaction->save();

        return $callback([
            'status'                    => true,
            'message'                   => "Enter OTP sent to your phone/email",
            'gateway_message'           => $response_body->description,
            'requires_otp_confirmation' => true,
            'requires_pin'              => false
        ]);
    }

    public function confirm(mixed $token, Transaction $transaction, $callback): array
    {

        // Declare default error when response case is unhandled
        $status = false;
        $message = "An error occured while confirming card charge";

        return $callback([
            'status' => $status,
            'message' => $message,
        ]);
    }

    public function refund(Transaction $transaction, $callback): array
    {
        return [];
    }

    private function getCardVerificationPayload($reference): array
    {
        return [
            "cardAcceptorName" => config('app.company_name'),
            "maskedPan"        => Utility::maskCardPAN(request()->pan),
            "terminalId"       => Utility::throwFalsey(config('dcr.fcmb.terminal_id')),
            "encryptedRequest" => $this->encryptSensitiveChargeData($reference),
            "requestId"        => $reference
        ];
    }

    private function encryptSensitiveChargeData(string $request_id): string
    {
        //TODO: Write this function before going live
        return "FJvi3BZPxcPHb3nVXqjuzpMHmMNJOBMhu7Ro6wEwBMs3IzNgEZMgByVoSTBjk6usedrQ2BI6CdnuMwS5gJXSTHvqlJl54y3A5v8VPTu4pu7hm/y2M1WhHVkGi8Qf8/tw52XdRHy4urlpg39ylUM3yw==";
    }
}
