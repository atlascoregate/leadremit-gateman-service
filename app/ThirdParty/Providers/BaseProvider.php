<?php
namespace App\ThirdParty\Providers;

use App\Enums\ErrorMessage;
use Illuminate\Support\Facades\Log;
use App\Http\Resources\ChargeResponseResource;
use App\Traits\HttpResponseTrait;

class BaseProvider {

    use HttpResponseTrait;

    protected function unhandledStatusError($transaction, $status)
    {

        Log::error(sprintf("[%s]::Transaction with UUID %s has an unhandled status: %s.", $transaction->provider, $transaction->uuid, $status));

        return $this->nokTransaction("Charge attempted", new ChargeResponseResource((object)[
            'reference' => $transaction->merchant_reference,
            'status'    => "failed",
            'message'   => ErrorMessage::PROCESSING_ERROR
        ]));
    }

    protected function isOkHttp($statusCode) {

        $statusFirstChar = substr($statusCode, 0, 1);

        return $statusFirstChar === "2";

    }



}