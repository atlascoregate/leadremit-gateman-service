<?php
namespace App\ThirdParty\Providers;

use App\Models\Transaction;
use App\Enums\ResponseMessage;
use App\Enums\TransactionStatus;
use App\Traits\HttpResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Events\TransactionUpdateEvent;
use App\Http\Resources\ChargeResponseResource;

class BaseProvider {

    use HttpResponseTrait;

    /**
     * Handles a case where we cannot match any transaction status
     * @param \App\Models\Transaction $transaction
     * @param string $status
     * 
     * @return  Illuminate\Http\JsonResponse
     */
    protected function unhandledStatusError(Transaction $transaction, string $status): JsonResponse
    {
        //TODO: To be requeried and given status after a minute.

        Log::error(sprintf("[%s]::Transaction with UUID %s has an unhandled status: %s.", $transaction->provider, $transaction->uuid, $status));

        $transaction->update([
            'status' => TransactionStatus::PENDING
        ]);

        event(new TransactionUpdateEvent($transaction));

        return $this->ok(ResponseMessage::CHARGE_ATTEMPT, new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => "pending"
        ]));
    }

    /**
     * Checks of http status code it 2XX
     * 
     * @param string $statusCode
     * @return bool
     */
    protected function isOkHttpCode( string $statusCode): bool {

        $statusFirstChar = substr($statusCode, 0, 1);

        return $statusFirstChar === "2";

    }


}