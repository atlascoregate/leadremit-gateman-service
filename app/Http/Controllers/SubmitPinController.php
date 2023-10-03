<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Traits\DcrHelperTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\SubmitPinRequest;

class SubmitPinController extends Controller
{
    use DcrHelperTrait;

    private $providerFactory;

    public function __construct($providerFactory)
    {
        $this->providerFactory = $providerFactory;
    }

    /**
     * Submit PIN to proceed with transaction 
     * 
     * @param ChargeCardRequest $request
     * 
     * @return JsonResponse
     */
    public function __invoke(SubmitPinRequest $request): JsonResponse
    {
        Log::debug("Continuing transaction with Pin");

        $transaction = Transaction::getMerchantTransaction($request->merchant_id, $request->reference);

        $this->ensureTransactionProcessing($transaction);

        $this->ensureExpectingPin($transaction);

        $providerClass = $this->providerFactory->resolveFromProvider($transaction->provider);

        $this->validateTransactionHandler($transaction, $providerClass->getProviderName());


        Log::debug(sprintf("[%s]::Submitting pin to continue transaction with UUID %s.", $transaction->provider, $transaction->uuid));

        return $providerClass->submitPin($transaction);
    }


    public function ensureExpectingPin(Transaction $transaction)
    {
        if (is_null($transaction->expecting) || ($transaction->expecting !== ExpectingType::SEND_PIN)) {

            __error($this->expectingResponse($transaction->expecting), 400);
        }
        
    }
}
