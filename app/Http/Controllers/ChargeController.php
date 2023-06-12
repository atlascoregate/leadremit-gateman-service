<?php

namespace App\Http\Controllers;

use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Traits\DcrHelperTrait;
use App\Models\Transaction;
use App\Enums\CurrencyType;
use App\Enums\ResponseStatus;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Enums\ErrorCode;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\ChargeCardRequest;

class ChargeController extends Controller
{
    use MoneyTrait, HashTrait, DcrHelperTrait;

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

        $bin = $this->extractCardBin($request->pan);

        $providerClass = ProviderFactory::resolveFromBin($bin);

        $providerName = $providerClass->getProviderName();

        $transaction = $this->createTransaction($providerName);

        $response = $providerClass->charge($transaction, function ($data) use ($providerName) {

            return (isset($data['status']) &&
                isset($data['message']) &&
                isset($data['gateway_message']) &&
                isset($data['requires_confirmation'])) ?
                $data :
                __error("Invalid {$providerName} Gateway charge response", ErrorCode::IMPEMEMTATION_ERROR, 500);
        });


        !$response['status']
            && __error($response['message'], ErrorCode::CHARGE_ERROR, 500);

        $client_response = [
            'status'                => ResponseStatus::SUCCESS,
            'reference'             => $transaction->merchant_reference,
            'message'               => $response['message'],
            'gateway_message'       => $response['gateway_message'],
            'requires_confirmation' => $response['requires_confirmation'],
            'provider'              => $transaction->provider,
        ];

        return $this->ok('Charge Attempted', $client_response);
    }

    /**
     * Save the transaction
     * 
     * @param string $providerName
     * 
     * @return Transaction
     */
    private function createTransaction(string $providerName): Transaction
    {
        $request = request();

        return Transaction::create([
            'amount'             => $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
            'reference'          => $this->genUniqRef(),
            'merchant_uuid'      => $request->merchant_uuid,
            'merchant_reference' => $request->reference,
            'bin'                => $this->extractCardBin($request->pan),
            'last4'              => $this->extractlast4($request->pan),
            'metadata'           => $request->metadata,
            'expiry_month'       => $request->expiry_month,
            'expiry_year'        => $request->expiry_year,
            'provider'           => $providerName,
            'provider_cbn_code'  => $request->cbn_code,
            'type'               => TransactionType::COLLECTION,
            'status'             => TransactionStatus::INITIATED,
            'narration'          => $request->narration
        ]);
    }
}
