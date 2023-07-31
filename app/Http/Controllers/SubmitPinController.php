<?php

namespace App\Http\Controllers;

use App\Enums\EnvironmentType;
use App\Enums\ErrorCode;
use App\Models\Transaction;
use Illuminate\Http\Request;
use App\Enums\TransactionStatus;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\SubmitPinRequest;

class SubmitPinController extends Controller
{
    /**
     * Submit PIN to proceed with transaction 
     * 
     * @param ChargeCardRequest $request
     * 
     * @return JsonResponse
     */
    public function __invoke(SubmitPinRequest $request): JsonResponse
    {
        $transaction = Transaction::getMerchantTransaction($request->merchant_id, $request->reference);

        $this->enforceProcessingTransaction($transaction);

        $factory = new ProviderFactory;

        $providerClass = $transaction->environment === EnvironmentType::LIVE ?
            $factory->resolveFromProvider($transaction->provider) :
            $factory->resolveFromMockProvider($transaction->provider);

        return $providerClass->submitPin($transaction, $request->pin);
    }

    protected function enforceProcessingTransaction(Transaction $transaction): void
    {

        if ($transaction->status !== TransactionStatus::PROCESSING) {

            __error("Transaction status has changed", ErrorCode::TRANSACTION_STATUS_CHANGED, 400);
        }
    }
}
