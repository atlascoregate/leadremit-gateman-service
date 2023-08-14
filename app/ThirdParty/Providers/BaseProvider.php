<?php
namespace App\ThirdParty\Providers;

use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Utilities\AesEncryption;
use App\Traits\HttpResponseTrait;
use Illuminate\Support\Facades\Log;
use App\Http\Resources\ChargeResponseResource;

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

    protected function isOkHttpCode($statusCode) {

        $statusFirstChar = substr($statusCode, 0, 1);

        return $statusFirstChar === "2";

    }

    // /**
    //  * Encrypt and store pin from the request in the transaction local_metadata
    //  * This function assumes that cvv2 and pan are already stored in the local_metadata
    //  * 
    //  * @param Transaction $transaction
    //  * 
    //  * @return Transaction
    //  */
    // protected function storeEncryptedPin(Transaction $transaction): Transaction
    // {
    //     $aes = new AesEncryption();

    //     $local_metadata = json_decode($transaction->local_metadata);
    //     $local_metadata->pin = $aes->encrypt(request()->pin); 
    //     $transaction->local_metadata = json_encode($local_metadata);
    //     $transaction->save();

    //     return $transaction;
    // }



}