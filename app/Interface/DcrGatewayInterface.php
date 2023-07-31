<?php

namespace App\Interface;

use App\Http\Requests\ChargeCardRequest;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;

interface DcrGatewayInterface
{

    /**
     * Charge the provider
     * @param Transaction $transaction
     * 
     * @return array
     */
    public function charge(Transaction $transaction): JsonResponse;

    /**
     * Return the name of the current gateway
     * @return string
     */
    public function getProviderName(): string;
}
