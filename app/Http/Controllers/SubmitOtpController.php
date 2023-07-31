<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Enums\ExpectingType;
use Illuminate\Http\Request;
use App\Enums\EnvironmentType;
use App\Enums\ErrorMessage;
use App\Traits\DcrHelperTrait;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\SubmitOtpRequest;

class SubmitOtpController extends Controller
{
    use DcrHelperTrait;

    /**
     * Submit PIN to proceed with transaction 
     * 
     * @param ChargeCardRequest $request
     * 
     * @return JsonResponse
     */
    public function __invoke(SubmitOtpRequest $request): JsonResponse
    {
        $transaction = Transaction::getMerchantTransaction($request->merchant_id, $request->reference);

        $this->ensureTransactionProcessing($transaction);

        $this->ensureExpectingOtp($transaction);

        $factory = new ProviderFactory;

        $providerClass = $transaction->environment === EnvironmentType::LIVE ?
            $factory->resolveFromProvider($transaction->provider) :
            $factory->resolveFromMockProvider($transaction->provider);

        return $providerClass->submitOtp($transaction, $request->pin);
    }

    public function ensureExpectingOtp(Transaction $transaction)
    {

        $transaction->expecting !== ExpectingType::SEND_OTP && __error(ErrorMessage::EXPECTING_OTP, 400);
    }
}
