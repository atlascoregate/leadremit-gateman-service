<?php

namespace App\ThirdParty\Providers\Gtb;

use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\DcrProvider;
use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Interface\DcrGatewayInterface;
use App\Utilities\AesEncryption;
use App\Utilities\Utility;
use Illuminate\Support\Facades\Log;

class GtbGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    protected $service;

    public function __construct()
    {
        $this->service = new GtbService();
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::GTB;
    }

    public function initiate(Transaction $transaction, callable $callback): array
    {
        Log::debug(sprintf("Attempting charge for transaction UUID %s with %s", $transaction->uuid, $this->getProviderName()));

        // Set default values
        $status = false;
        $response_message = "Unable to send GTB token at this time.";
        $requires_otp_confirmation = false;

        $token_payload = $this->getTokenPayload();

        $resp = $this->service->getToken($token_payload);

        if (!isset($resp->responsecode) || !in_array($resp->responsecode, GtbConstants::SUCCESSFUL)) {

            Log::error("Unable to send GTB token. \n: Response: " . json_encode($resp));

            $transaction->error_message = $response_message;
            $transaction->status = TransactionStatus::FAILED;
            $transaction->save();

            return $callback([
                'status'                    => $status,
                'message'                   => $response_message,
                "gateway_message"           => null,
                'requires_otp_confirmation' => $requires_otp_confirmation,
                'requires_pin'              => false
            ]);
        }

        $aes = new AesEncryption();

        $local_metadata = [
            'pan' => $aes->encrypt(request()->pan),
            'cvv' => $aes->encrypt(request()->cvv)
        ];

        $transaction->local_metadata = json_encode($local_metadata);
        $transaction->status = TransactionStatus::PROCESSING;
        $transaction->requires_otp_confirmation = true;
        $transaction->save();

        return $callback([
            'status'                    => true,
            'message'                   => "Enter OTP sent to your phone",
            "gateway_message"           => null,
            'requires_otp_confirmation' => true,
            'requires_pin'              => false
        ]);
    }

    public function confirm(mixed $token, Transaction $transaction, $callback): array
    {

        $local_metadata = json_decode($transaction->local_metadata);

        $aes = new AesEncryption();

        $pan    = $aes->decrypt($local_metadata->pan);
        $cvv    = $aes->decrypt($local_metadata->cvv);
        $expiry = $transaction->expiry_month . $transaction->expiry_year;
        $amount = $this->formatAmount($transaction->amount);

        $payload = array_merge($this->getConfirmPayload(), [
            "pan"            => $pan,
            "cvv"            => $cvv,
            "amount"         => $amount,
            "cardexpirydate" => strval($expiry),
        ]);

        $resp = $this->service->validate($payload);

        if (!in_array($resp->responsecode, GtbConstants::SUCCESSFUL)) {

            $transaction->status = TransactionStatus::FAILED;
            $transaction->error_message = $resp->responsemessage;
            $transaction->save();

            return $callback([
                'status' => false,
                'message' => 'failed',
                'gateway_message' => $resp->responsemessage
            ]);
        }


        $transaction->status = TransactionStatus::SUCCESS;
        $transaction->save();

        return $callback([
            'status' => true,
            'message' => 'successful',
            'gateway_message' => $resp->responsemessage
        ]);
    }

    public function formatAmount($amount)
    {
        return $amount;  // TODO: fix this
    }

    public function refund(Transaction $transaction, $context): array
    {
        return [];
    }

    private function formatMetaData($metadata)
    {
        return strlen($metadata) < 4 ?
            (object) json_decode($metadata) : json_decode($metadata);
    }


    private function getTokenPayload(): array
    {

        $config = config('dcr.gtb');

        $terminal_id   = Utility::throwFalsey($config['terminal_id']);
        $merchant_id   = Utility::throwFalsey($config['merchant_id']);
        $merchant_name = Utility::throwFalsey($config['merchant_name']);

        return [
            "transactionid" => $this->genUniqRef(),
            "terminalid" => $terminal_id,
            "merchantid" => $merchant_id,
            "merchantname" => $merchant_name,
            "pan" => request()->pan,
            "tokentype" => "1"
        ];
    }

    private function getConfirmPayload(): array
    {

        $config = config('dcr.gtb');

        $terminalId   = Utility::throwFalsey($config['terminal_id']);
        $merchantId   = Utility::throwFalsey($config['merchant_id']);
        $merchantName = Utility::throwFalsey($config['merchant_name']);

        return [
            "otp"            => request()->token,
            "datetime"       => time(),
            "merchantid"     => $merchantId,
            "terminalid"     => $terminalId,
            "merchantname"   => $merchantName,
            "transactionid"  => $this->genUniqRef()
        ];
    }
}
