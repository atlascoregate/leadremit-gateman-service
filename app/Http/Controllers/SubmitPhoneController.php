<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Enums\EnvironmentType;
use App\Traits\DcrHelperTrait;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\SubmitPhoneRequest;

class SubmitPhoneController extends Controller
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
    public function __invoke(SubmitPhoneRequest $request): JsonResponse
    {
        $transaction = Transaction::getMerchantTransaction($request->merchant_id, $request->reference);

        $this->ensureTransactionProcessing($transaction);

        $this->ensureExpectingOtp($transaction);

        $providerClass = $transaction->environment === EnvironmentType::LIVE ?
            $this->providerFactory->resolveFromProvider($transaction->provider) :
            $this->providerFactory->resolveFromMockProvider($transaction->provider);

        return $providerClass->submitPhone($transaction, $request->phone);
    }

    public function ensureExpectingOtp(Transaction $transaction)
    {
        $transaction->expecting !== ExpectingType::SEND_PHONE && __error($this->expectingResponse($transaction->expecting), 400);
    }
}
