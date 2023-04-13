<?php

namespace App\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Models\Transaction;
use App\Enums\ResponseStatus;
use App\Exceptions\CustomException;
use App\Factory\ProviderFactory;
use App\Traits\HttpResponseTrait;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChargeCardRequest;

class ChargeController extends Controller
{
    /**
     * Charge a card 
     * 
     * @param ChargeCardRequest $request
     * 
     * @return JsonResponse
     */
    public function __invoke(ChargeCardRequest $request): JsonResponse
    {
        $this->enforceUniqueReference();

        $providerClass = ProviderFactory::createProvider();

        // Save transaction
        $transaction = $providerClass->saveTransaction($request);

        // prepare payload for charge
        $payload = $providerClass->chargePayload($request);

        // Charge
        $response_message = $providerClass->charge($payload, $transaction);

        !$response_message['status']
            && __error($response_message['response_message'], ErrorCode::CHARGE_ERROR, 400);

        $client_response = [
            'status'                => ResponseStatus::SUCCESS,
            'requires_confirmation' => $response_message['requires_confirmation'],
            'message'               => $response_message['response_message'],
            'reference'             => $transaction->merchant_reference,
            'provider'              => $transaction->provider,
        ];

        return $this->ok('Charge Attempted', $client_response);
    }

    protected function enforceUniqueReference()
    {
        Transaction::where([
            ['merchant_reference', request()->reference],
            ['merchant_uuid', request()->merchant_uuid]
        ])->exists() && __error("Reference is not unique", ErrorCode::NON_UNIQUE_REFERENCE, 400);
    }
}
