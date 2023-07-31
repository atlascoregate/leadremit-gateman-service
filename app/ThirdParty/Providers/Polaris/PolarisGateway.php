<?php

namespace App\ThirdParty\Providers\Polaris;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Models\Transaction;
use App\Interface\DcrGatewayInterface;

class PolarisGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    protected $service;

    public function __construct()
    {
        $this->service = new PolarisService();
    }

    /**
     * Return the name of the current provider
     * 
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::POLARIS;
    }

    public function charge(Transaction $transaction, $callback): array
    {


        return [];
    }

    public function confirm(mixed $token, Transaction $transaction, $callback): array
    {
        // Declare default error when response case is unhandled
        $status = false;
        $response_message = "An error occured while confirming card charge";

        return [
            'status' => $status,
            'response_message' => $response_message,
        ];
    }

    public function refund(Transaction $transaction, $callback): array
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
        return [];
    }

    private function getChargePayload(): array
    {
        return [];
    }
}
