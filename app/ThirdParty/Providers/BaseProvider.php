<?php
namespace App\ThirdParty\Providers;

use App\Traits\HttpResponseTrait;
use Illuminate\Support\Facades\Log;
use App\Http\Resources\ChargeResponseResource;
use Illuminate\Http\JsonResponse;

class BaseProvider {

    use HttpResponseTrait;

    /**
     * Handles a case where we cannot match any transaction status
     * @param \App\Models\Transaction $transaction
     * @param string $status
     * 
     * @return  Illuminate\Http\JsonResponse
     */
    protected function unhandledStatusError($transaction, $status): JsonResponse
    {

        Log::error(sprintf("[%s]::Transaction with UUID %s has an unhandled status: %s.", $transaction->provider, $transaction->uuid, $status));

        return $this->ok("Charge attempted", new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => "failed"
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