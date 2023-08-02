<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Http\Request;
use App\Enums\ResponseStatus;
use Illuminate\Http\JsonResponse;
use App\Http\Resources\TransactionResource;

class QueryController extends Controller
{

    /**
     * Queries a transaction
     * 
     * @param String $merchant_tranx_reference
     * @param Uuid $merchant_uuid
     * @return JsonResponse  
     */
    public function __invoke(Request $request, $reference): JsonResponse
    {
        
        $transaction = Transaction::getMerchantTransaction($request->merchant_id, $reference);

        return $this->ok("Transaction query success", new TransactionResource($transaction));
    }
}
