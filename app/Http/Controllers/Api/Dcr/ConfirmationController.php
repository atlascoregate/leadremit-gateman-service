<?php

namespace App\Http\Controllers\Api\Dcr;

use App\Enums\ErrorCode;
use App\Models\Transaction;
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

        $providerClass = ProviderFactory::createProvider($transaction->provider_cbn_code);

        $confirmed = $providerClass->confirm($request->token, $transaction);

        !$confirmed['status'] &&
            __error($confirmed['response_message'], ErrorCode::CHARGE_CONFIRMATION_ERROR, 400);

        return $this->ok($confirmed['response_message']);
    }

    private function ensureTransactionProcessing($status)
    {
        TransactionStatus::PROCESSING === $status ?
            true : __error("Unable to confirm transaction", ErrorCode::TRANSACTION_STATUS_CHANGED, 400);
    }
}
