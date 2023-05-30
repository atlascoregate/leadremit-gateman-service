<?php

namespace App\ThirdParty\Banks\Gtb;

use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\DcrProvider;
use App\Models\Transaction;
use App\Interface\DcrGatewayInterface;
use App\ThirdParty\Banks\Gtb\GtbRepository;
use App\Utilities\Utility;

class GtbGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    public function __construct(
        protected GtbRepository $repository
    ) {
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::GTB;
    }

    public function charge(Transaction $transaction): array
    {
        $token_payload = $this->getTokenPayload();

        $tokenResp = $this->repository->getToken($token_payload);

        dd($this->getChargePayload());






        return [];
    }

    public function confirm(mixed $token, Transaction $transaction): array
    {
        // Declare default error when response case is unhandled
        $status = false;
        $response_message = "An error occured while confirming card charge";

        return [
            'status' => $status,
            'response_message' => $response_message,
        ];
    }

    public function refund(Transaction $transaction): array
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

        $terminalId   = Utility::throwFalsey($config['terminal_id']);
        $merchantId   = Utility::throwFalsey($config['merchant_id']);
        $merchantName = Utility::throwFalsey($config['merchant_name']);

        return [
            "transactionid" => $this->genUniqRef(),
            "terminalid" => $terminalId,
            "merchantid" => $merchantId,
            "merchantname" => $merchantName,
            "pan" => request()->pan,
            "tokentype" => "1"
        ];
    }


    private function getChargePayload(): array
    {

        $config = config('dcr.gtb');

        $terminalId   = Utility::throwFalsey($config['terminal_id']);
        $merchantId   = Utility::throwFalsey($config['merchant_id']);
        $merchantName = Utility::throwFalsey($config['merchant_name']);

        $request = request();

        return [
            "pan"            => $request->pan,
            "cvv"            => $request->cvv,
            "otp"            => $request->otp ?? "1111",
            "amount"         => $request->amount,
            "datetime"       => time(),
            "merchantid"     => $merchantId,
            "terminalid"     => $terminalId,
            "merchantname"   => $merchantName,
            "transactionid"  => $this->genUniqRef(),
            "cardexpirydate" => $request->expiry_month . $request->expiry_year
        ];
    }
}
