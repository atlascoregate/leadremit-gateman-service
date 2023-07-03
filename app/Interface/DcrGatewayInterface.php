<?php

namespace App\Interface;

use App\Http\Requests\ChargeCardRequest;
use App\Models\Transaction;

interface DcrGatewayInterface
{


    /**
     * Charge the provider
     * 
     * @param Transaction $transaction
     * @param callable $callback Enforces expected response
     * @return array
     */
    public function charge(Transaction $transaction, callable $callback): array;

    /**
     * Confirm transactions that require an extra layer of validation
     * 
     * @param string|int $token
     * @param Transaction $transaction
     * @param callable $callback Enforces expected response
     * 
     * @return array
     */
    public function confirm(mixed $token, Transaction $transaction, callable $callback): array;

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
