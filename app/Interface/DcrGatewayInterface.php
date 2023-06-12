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
     * @param callable $callback Ensures expected response
     * @return array
     */
    public function charge(Transaction $transaction, callable $callback): array;

    /**
     * Confirm transactions that require an extra layer of validation
     * 
     * @param string|int $token
     * @param Transaction $transaction
     * 
     * @return array
     */
    public function confirm(mixed $token, Transaction $transaction): array;

    /**
     * Refund a successfully charged amount
     * @param Transaction $transaction The transaction to be refunded
     */
    public function refund(Transaction $transaction);

    /**
     * Return the name of the current gateway
     * @return string
     */
    public function getProviderName(): string;
}
