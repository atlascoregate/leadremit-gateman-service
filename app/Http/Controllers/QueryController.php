<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Illuminate\Http\Request;
use App\Enums\ResponseStatus;
use Illuminate\Http\JsonResponse;
use App\Http\Resources\TransactionResource;

class QueryController extends Controller
{
    public function __construct()
    {
        $this->middleware('api.header');
    }

    /**
     * Queries a transaction
     * 
     * @param String $merchant_tranx_reference
     * @param Uuid $merchant_uuid
     * @return JsonResponse  
     */
    public function __invoke(Request $request, $reference): JsonResponse
    {
        $merchant_uuid = $request->header('x-merchant-uuid');
        
        $transaction = Transaction::getMerchantTransaction($merchant_uuid, $reference);

        return $this->ok(ResponseStatus::SUCCESS, new TransactionResource($transaction));
    }
}
