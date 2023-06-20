<?php

namespace App\Http\Controllers;

use App\Enums\ErrorCode;
use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\ResponseStatus;
use App\Enums\TransactionType;
use App\Traits\DcrHelperTrait;
use App\Enums\TransactionStatus;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\ChargeCardRequest;
use App\Http\Resources\TransactionResource;

class ChargeController extends Controller
{
    use MoneyTrait, HashTrait, DcrHelperTrait;


    public function __construct()
    {
        $this->middleware('api.header');
    }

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

        $factory = new ProviderFactory;

        [$providerClass, $card] = isProduction() ? $factory->resolveFromBin($bin) : $factory->resolveFromBinMock();

        $providerName = $providerClass->getProviderName();

        $transaction = $this->createTransaction([
            'card'         => $card,
            'providerName' => $providerName,
        ]);

        $response = $providerClass->charge($transaction, function ($data) use ($providerName) {

            return (array_key_exists('status', $data) &&
                array_key_exists('message', $data) &&
                array_key_exists('gateway_message', $data) &&
                array_key_exists('requires_confirmation', $data)) ?
                $data :
                __error("Invalid {$providerName} Gateway charge response", ErrorCode::IMPEMEMTATION_ERROR, 500);
        });

        if (!$response['status']) {

            $client_response = [
                'status'                => ResponseStatus::ERROR,
                'reference'             => $transaction->merchant_reference,
                'message'               => $response['message'],
                'gateway_message'       => $response['gateway_message'],
                'requires_confirmation' => false,
                'transaction'           => new TransactionResource($transaction)
            ];

        } else {

            $client_response = [
                'status'                => ResponseStatus::SUCCESS,
                'reference'             => $transaction->merchant_reference,
                'message'               => $response['message'],
                'gateway_message'       => $response['gateway_message'],
                'requires_confirmation' => $response['requires_confirmation'],
                'transaction'           => new TransactionResource($transaction)
            ];
        }

        return $this->ok('Charge Attempted', $client_response);
    }

    /**
     * Save the transaction
     * 
     * @param string $providerName
     * 
     * @return Transaction
     */
    private function createTransaction(array $opts): Transaction
    {
        $request = request();

        return Transaction::create([
            'amount'             => $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
            'reference'          => $this->genUniqRef(),
            'merchant_uuid'      => $request->header('x-merchant-uuid'),
            'merchant_reference' => $request->reference,
            'bin'                => $this->extractCardBin($request->pan),
            'last4'              => $this->extractlast4($request->pan),
            'metadata'           => $request->metadata,
            'expiry_month'       => $request->expiry_month,
            'expiry_year'        => $request->expiry_year,
            'provider'           => $opts['providerName'],
            'type'               => TransactionType::COLLECTION,
            'status'             => TransactionStatus::INITIATED,
            'narration'          => $request->narration,
            'card_issuer'        => $opts['card']['card_issuer'],
            'card_brand'         => $opts['card']['card_brand'],
            'card_type'          => $opts['card']['card_type'],
            'card_country_code'  => $opts['card']['card_country_code']
        ]);
    }
}