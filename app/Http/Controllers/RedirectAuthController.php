<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Enums\ExpectingType;
use Illuminate\Http\Request;
use App\Traits\DcrHelperTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\RedirectAuthVerificationRequest;

class RedirectAuthController extends Controller
{
    use DcrHelperTrait;

    private $providerFactory;

    public function __construct($providerFactory)
    {
        $this->providerFactory = $providerFactory;
    }

    /**
     * Submit OTP to proceed with transaction 
     * 
     * @param ChargeCardRequest $request
     * 
     * @return JsonResponse
     */
    public function __invoke(RedirectAuthVerificationRequest $request): JsonResponse
    {
        Log::debug(sprintf("Recieved 3ds transaction verification request for reference  %s.", $request->reference));

        $transaction = Transaction::getMerchantTransaction($request->merchant_id, $request->reference);

        $this->ensureTransactionProcessing($transaction);

        $this->ensureExpectingRequireAuth($transaction);

        $providerClass = $this->providerFactory->resolveFromProvider($transaction->provider);

        Log::debug(sprintf("[%s]::Confirming redirect auth continue transaction with UUID %s.", $transaction->provider, $transaction->uuid));

        return $providerClass->redirectAuth($transaction);
    }

    public function ensureExpectingRequireAuth(Transaction $transaction)
    {
        $transaction->expecting !== ExpectingType::REDIRECT_AUTH && __error($this->expectingResponse($transaction->expecting), 400);
    }
}
