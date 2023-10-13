<?php

namespace App\Interface;

use App\Http\Requests\ChargeCardRequest;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;

interface DcrGatewayInterface
{

    /**
     * Begin the process
     * @param Transaction $transaction
     * 
     * @return array
     */
    public function initiate(Transaction $transaction): JsonResponse;

    /**
     * Return the name of the current gateway
     * @return string
     */
    public function getProviderName(): string;

    /**
     * Craft reference code accepted provider format
     * @return string
     */
    public function makeReference(): string;

    /**
     * Checks if provider requires clients device information
     * @return string
     */
    public function requireDeviceInformation(): bool;
}
