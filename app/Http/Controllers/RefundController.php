<?php

namespace App\Http\Controllers;

use App\Models\Refund;
use App\Enums\ErrorCode;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\ResponseStatus;
use App\Traits\DcrHelperTrait;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Exceptions\CustomException;
use App\Http\Requests\RefundChargeRequest;
use Illuminate\Support\Facades\Log;

class RefundController extends Controller
{
    use MoneyTrait, DcrHelperTrait;


    public function __construct()
    {
        $this->middleware('api.header');
    }


    /**
     * Refunds a transaction
     * 
     * @param String $merchant_tranx_reference
     * @param Uuid $merchant_uuid
     * @return JsonResponse  
     */
    public function __invoke(RefundChargeRequest $request): JsonResponse
    {

        $transaction = Transaction::getMerchantTransaction($request->header('x-merchant-uuid'), $request->tranx_reference);

        $this->enforceUniqueReference();

        $this->ensureNoRefundOfRefund($transaction);

        $this->ensureTransactionWasSuccessful($transaction);

        $this->validateRefundAmount($transaction);

        $factory = new ProviderFactory;

        $providerClass = isProductionInstance() ? $factory->resolveFromProvider($transaction->provider) : $factory->resolveFromMockProvider();

        $providerName = $providerClass->getProviderName();

        $refund_transaction = $this->createRefundTransaction($transaction);

        $refundResponse = $providerClass->refund($refund_transaction, function ($data)  use ($providerName) {

            return (array_key_exists('status', $data) &&
                array_key_exists('message', $data) &&
                array_key_exists('gateway_message', $data) &&
                array_key_exists('refund_transaction', $data)) ?
                $data :
                __error("Invalid {$providerName} Gateway refund response", ErrorCode::IMPEMEMTATION_ERROR, 500);
        });

        return $this->handleRefundResponse($refundResponse, $transaction);
    }

    /**
     * Handle response from a refund
     * 
     * @param array $refundResponse The response from a refund request
     * @param Transaction $transaction The parent transaction
     * 
     * @return JsonResponse
     */
    private function handleRefundResponse(array $refundResponse, Transaction $transaction): JsonResponse
    {

        !$refundResponse['status']
            && __error($refundResponse['response_message'], ErrorCode::REFUND_ERROR, 400);

        $client_response = [
            'status'             => ResponseStatus::SUCCESS,
            'message'            => $refundResponse['response_message'],
            'reference'          => $refundResponse['refund_transaction']['merchant_reference'],
            'amount'             =>  -$this->toNgBaseAmt($refundResponse['refund_transaction']['amount']),
            'metadata'           => json_decode($refundResponse['refund_transaction']['metadata']),
            'parent_transaction' => [
                'status'         => TransactionStatus::getTextValue($transaction->status),
                'reference'      => $transaction->merchant_reference,
                'amount'         => $this->toNgBaseAmt($transaction->amount),
                'metadata'       => json_decode($transaction->metadata)
            ]
        ];

        return $this->ok('Charge Attempted', $client_response);
    }

    /**
     * Check to prevent attempting a refund on a local refund transaction
     * 
     * @param Transaction $transaction
     * 
     * @return void
     * @throws CustomException
     */
    private function ensureNoRefundOfRefund(Transaction $transaction)
    {
        ($transaction->type === TransactionType::REFUND)
            && $this->ensureNoRefundOfRefundError($transaction->uuid);
    }

    private function ensureNoRefundOfRefundError($transaction_uuid)
    {

        Log::error(sprintf("Attempt refund of refund transaction with UUID %s", $transaction_uuid));

        __error("No refund of refund", ErrorCode::REFUND_OF_REFUND, 400);
    }

    /**
     * Check to ensure parent transaction was successful before attempting a refund
     * 
     * @param Transaction $transaction
     * 
     * @return void
     * @throws CustomException
     */
    private function ensureTransactionWasSuccessful(Transaction $transaction): void
    {
        ($transaction->status !== TransactionStatus::SUCCESS)
            && $this->ensureTransactionWasSuccessfulError($transaction->uuid); 
    }

    private function ensureTransactionWasSuccessfulError($transaction_uuid) {

        Log::error(sprintf("Attempt refund on transaction with unsuccessful status. Transaction UUID: %s", $transaction_uuid));

        __error("Unable to process refund", ErrorCode::REFUND_ERROR, 400);

    }

    /**
     *   Check to validate the amount to be refunded against previous redunds
     * 
     * @param Transaction $transaction
     * 
     * @return void
     * @throws CustomException
     */
    private function validateRefundAmount(Transaction $transaction): void
    {

        $total_prevous_refund = Refund::getTotalRefund($transaction->merchant_uuid, $transaction->merchant_reference);

        $maximum_refundable = $transaction->amount - $total_prevous_refund;

        $request_amount = $this->toSmallestUnit(CurrencyType::NIGERIA, request()->amount);

        $maximum_refundable_base_unit = $this->toBaseUnit(CurrencyType::NIGERIA, $maximum_refundable);

        ($request_amount > $maximum_refundable)
            && __error("Maximum refundable amount is {$maximum_refundable_base_unit}", ErrorCode::ATTEMPTED_EXCESS, 400);
    }
}
