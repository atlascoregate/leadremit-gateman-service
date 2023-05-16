<?php

namespace App\ThirdParty\Banks\Gtb;


use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\DcrProvider;
use App\Models\Transaction;
use App\Enums\TransactionStatus;
use App\Interface\DcrGatewayInterface;
use App\Http\Requests\ChargeCardRequest;
use App\ThirdParty\Banks\Gtb\GtbRepository;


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
        $payload = [
            "transactionid" => "000000000001",
            "terminalid" => "30570001",
            "merchantid" => "305700000000001",
            "merchantname" => "Test Merchant",
            "pan" => "5399410000000001",
            "tokentype" => "1"
        ];

        $token = $this->repository->getToken($payload);

        dd($token);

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
}
