<?php

namespace App\Http\Controllers;

use App\Enums\ErrorCode;
use App\Models\Transaction;
use App\Enums\TransactionStatus;
use App\Factory\ProviderFactory;
use App\Http\Requests\ConfirmChargeRequest;

class ConfirmationController extends Controller
{
    public function __construct()
    {
        $this->middleware('api.header');
    }

    public function __invoke(ConfirmChargeRequest $request)
    {
        $transaction = Transaction::getMerchantTransaction($request->header('x-merchant-uuid'), $request->reference);

        dd($transaction);

        $this->ensureTransactionProcessing($transaction->status);

        $factory = new ProviderFactory;

        $providerClass = isProduction() ? $factory->resolveFromProvider($transaction->bin) : $factory->resolveFromProviderMock();

        dd($providerClass);

        $providerName = $providerClass->getProviderName();

        $confirmed = $providerClass->confirm($request->token, $transaction,  function ($data) use ($providerName) {

            return (isset($data['status']) &&
                isset($data['message']) &&
                isset($data['gateway_message'])) ?
                $data :
                __error("Invalid {$providerName} Gateway charge response", ErrorCode::IMPEMEMTATION_ERROR, 500);
        });

        !$confirmed['status'] &&
            __error($confirmed['message'], ErrorCode::CHARGE_CONFIRMATION_ERROR, 400);

        return $this->ok($confirmed['message']);
    }

    private function ensureTransactionProcessing($status)
    {
        TransactionStatus::PROCESSING === $status ?
            true : __error("Unable to confirm transaction", ErrorCode::TRANSACTION_STATUS_CHANGED, 400);
    }
}
