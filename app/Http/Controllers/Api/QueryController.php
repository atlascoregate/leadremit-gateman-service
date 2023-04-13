<?php

namespace App\Http\Controllers\Api;

use App\Enums\ResponseStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;

class QueryController extends Controller
{
    /**
     * Queries a transaction
     * 
     * @param String $merchant_tranx_reference
     * @param Uuid $merchant_uuid
     * @return JsonResponse  
     */
    public function __invoke($merchant_tranx_reference, $merchant_uuid): JsonResponse
    {
        $transaction = Transaction::getMerchantTransaction($merchant_uuid, $merchant_tranx_reference);

        return $this->ok(ResponseStatus::SUCCESS, "Transaction query", new TransactionResource($transaction));
    }
}
