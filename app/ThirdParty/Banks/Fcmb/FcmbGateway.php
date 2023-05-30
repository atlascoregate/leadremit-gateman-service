<?php

namespace App\ThirdParty\Banks\Fcmb;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Models\Transaction;
use App\Interface\DcrGatewayInterface;

class FcmbGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    public function __construct(
        protected FcmbRepository $repository
    ) {
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::FCMB;
    }

    public function charge(Transaction $transaction): array
    {
        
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

}
