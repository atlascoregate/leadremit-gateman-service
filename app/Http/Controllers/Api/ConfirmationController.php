<?php

namespace App\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Models\Transaction;
use App\Enums\ResponseStatus;
use App\Enums\TransactionStatus;
use App\Factory\ProviderFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmChargeRequest;

class ConfirmationController extends Controller
{
    public function __invoke(ConfirmChargeRequest $request)
    {
        $transaction = Transaction::getMerchantTransaction($request->merchant_uuid, $request->reference);

        $this->ensureTransactionProcessing($transaction->status);

        $providerClass = ProviderFactory::createProvider($transaction->provider);

        $confirmed = $providerClass->confirm($request->token, $transaction);

        dd($confirmed);

        return $this->ok(ResponseStatus::SUCCESS, "Successful my ass");
    }

    private function ensureTransactionProcessing($status)
    {
        TransactionStatus::PROCESSING === $status ?
            true : __error("Cannot confirm transaction", ErrorCode::TRANSACTION_STATUS_CHANGED, 400);
    }
}
