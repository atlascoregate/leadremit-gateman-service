<?php

namespace App\Http\Controllers;

use App\Enums\ErrorCode;
use App\Models\Transaction;
use App\Enums\ResponseStatus;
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

        $this->ensureTransactionProcessing($transaction->status);

        $factory = new ProviderFactory;

        $providerClass = isProductionInstance() ? $factory->resolveFromProvider($transaction->provider) : $factory->resolveFromProviderMock();

        $providerName = $providerClass->getProviderName();

        $response = $providerClass->confirm($request->token, $transaction,  function ($data) use ($providerName) {

            return (array_key_exists('status', $data) &&
                array_key_exists('message', $data) &&
                array_key_exists('gateway_message', $data)) ?
                $data :
                __error("Invalid {$providerName} Gateway confirmation response", ErrorCode::IMPEMEMTATION_ERROR, 500);
        });

        if (!$response['status']) {

            $client_response = [
                'status'                => ResponseStatus::ERROR,
                'reference'             => $transaction->merchant_reference,
                'message'               => $response['message'],
                'gateway_message'       => $response['gateway_message']
            ];
        } else {

            $client_response = [
                'status'                => ResponseStatus::SUCCESS,
                'reference'             => $transaction->merchant_reference,
                'message'               => $response['message'],
                'gateway_message'       => $response['gateway_message']
            ];
        }

        return $this->ok('Charge Confirmation', $client_response);
    }

    private function ensureTransactionProcessing($status)
    {
        TransactionStatus::PROCESSING === $status ?
            true : __error("Unable to confirm transaction", ErrorCode::TRANSACTION_STATUS_CHANGED, 400);
    }
}
