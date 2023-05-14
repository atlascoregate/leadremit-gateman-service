<?php

namespace App\Http\Controllers\Api\Dcr;

use App\Enums\ErrorCode;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\TransactionStatus;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Exceptions\CustomException;
use App\Http\Controllers\Controller;
use App\Http\Requests\RefundChargeRequest;
use App\Models\Refund;

class RefundController extends Controller
{
    use MoneyTrait;
    /**
     * Refunds a transaction
     * 
     * @param String $merchant_tranx_reference
     * @param Uuid $merchant_uuid
     * @return JsonResponse  
     */
    public function __invoke(RefundChargeRequest $request): JsonResponse
    {
        $transaction = Transaction::getMerchantTransaction($request->merchant_uuid, $request->reference);

        $this->ensureTransactionWasSuccessful($transaction);

        $this->validateRefundAmount($transaction);

        $providerClass = ProviderFactory::createProvider($transaction->provider_cbn_code);

        $refunded = $providerClass->refund($transaction);

        dd($refunded);

    }


    private function ensureTransactionWasSuccessful(Transaction $transaction): void
    {
        ($transaction->status !== TransactionStatus::SUCCESS)
            && __error("Unable to process refund", ErrorCode::REFUND_ERROR, 400);
    }

    /**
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
