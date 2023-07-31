<?php

namespace App\Http\Controllers;

use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Enums\ExpectingType;
use App\Enums\EnvironmentType;
use App\Traits\DcrHelperTrait;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\SubmitPinRequest;

class SubmitPinController extends Controller
{
    use DcrHelperTrait;
    /**
     * Submit PIN to proceed with transaction 
     * 
     * @param ChargeCardRequest $request
     * 
     * @return JsonResponse
     */
    public function __invoke(SubmitPinRequest $request): JsonResponse
    {
        $transaction = Transaction::getMerchantTransaction($request->merchant_id, $request->reference);

        $this->ensureTransactionProcessing($transaction);

        $factory = new ProviderFactory;

        $providerClass = $transaction->environment === EnvironmentType::LIVE ?
            $factory->resolveFromProvider($transaction->provider) :
            $factory->resolveFromMockProvider($transaction->provider);

        return $providerClass->submitPin($transaction, $request->pin);
    }


    public function ensureExpectingPin(Transaction $transaction)
    {

        $transaction->expecting !== ExpectingType::SEND_PIN && __error(ErrorMessage::EXPECTING_OTP, 400);
    }
}
