<?php

namespace App\Http\Controllers\Api\Dcr;

use App\Enums\ErrorCode;
use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\ResponseStatus;
use App\Enums\TransactionChannel;
use App\Enums\TransactionType;
use App\Traits\DcrHelperTrait;
use App\Enums\TransactionStatus;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Exceptions\CustomException;
use App\Http\Controllers\Controller;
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

        $providerClass = ProviderFactory::createProvider($request->cbn_code);

        $transaction = $this->createTransaction($providerClass->getProviderName());

        $responseMessage = $providerClass->charge($transaction);

        !$responseMessage['status']
            && __error($responseMessage['response_message'], ErrorCode::CHARGE_ERROR, 400);

        $client_response = [
            'status'                => ResponseStatus::SUCCESS,
            'requires_confirmation' => $responseMessage['requires_confirmation'],
            'message'               => $responseMessage['response_message'],
            'reference'             => $transaction->merchant_reference,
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
            'channel'            => TransactionChannel::CARD,
            'status'             => TransactionStatus::INITIATED,
            'narration'          => $request->narration
        ]);

    }

    /**
     * Checks if the supplied reference is unique
     * 
     * @return bool
     * @throws CustomException
     */
    private function enforceUniqueReference()
    {
        Transaction::where([
            ['merchant_reference', request()->reference],
            ['merchant_uuid', request()->merchant_uuid]
        ])->exists() && __error("Reference is not unique", ErrorCode::NON_UNIQUE_REFERENCE, 400);
    }
}
