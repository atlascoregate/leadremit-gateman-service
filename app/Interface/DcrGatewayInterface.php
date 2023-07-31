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
     * Submit pin to proceed with transaction
     * 
     * @param Transaction $transaction
     * @param string $pin
     * 
     * @return JsonResponse
     */
    public function submitPin(Transaction $transaction, string $pin): JsonResponse;

    /**
     * Refund a successfully charged amount
     * @param Transaction $transaction The transaction to be refunded
     * @param callable $callback Enforces expected response
     */
    public function refund(Transaction $transaction, callable $callback);

    /**
     * Return the name of the current gateway
     * @return string
     */
    public function getProviderName(): string;
}
