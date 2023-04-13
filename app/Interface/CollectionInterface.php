<?php

namespace App\Interface;

use App\Http\Requests\ChargeCardRequest;
use App\Models\Transaction;

interface CollectionInterface
{

    /**
     * Organize the request payload to match the request parameters required by the provider
     * 
     * @param ChargeCardRequest $request
     * 
     * @return array
     */
    public function chargePayload(ChargeCardRequest $request): array;

    /**
     * Save the transaction customized to current provider
     * 
     * @param ChargeCardRequest $request
     * 
     * @return Transaction
     */
    public function saveTransaction(ChargeCardRequest $request): Transaction;

    /**
     * Charge the provider
     * 
     * @param array $charge_payload
     * @param Transaction $transaction
     * 
     * @return array
     */
    public function charge(array $charge_payload, Transaction $transaction): array;

    /**
     * Confirm transactions that require an extra layer of validation
     * 
     * @param string|int $token
     * @param Transaction $transaction
     * 
     * @return array
     */
    public function confirm(mixed $token, Transaction $transaction): array;
}
