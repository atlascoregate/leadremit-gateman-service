<?php

namespace App\Http\Controllers;

use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Traits\DcrHelperTrait;
use App\Enums\TransactionStatus;
use App\Utilities\AesEncryption;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\InitiateCardRequest;

class InitiateController extends Controller
{
    use MoneyTrait, DcrHelperTrait;

    /**
     * @var $providerFactory
     */
    private $providerFactory;

    /**
     * @var float $amount
     */
    private $amount;

    public function __construct($providerFactory)
    {
        $this->providerFactory = $providerFactory;
    }

    /**
     * Charge a card
     *
     * @param App\Http\Requests\InitiateCardRequest $request
     *
     * @return Illuminate\Http\JsonResponse
     */
    public function __invoke(InitiateCardRequest $request): JsonResponse
    {
        Log::debug("Processing new transaction");

        $this->enforceUniqueReference();

        $bin = $this->extractCardBin($request->pan);

        $this->amount = $this->toBaseUnit($request->currency, $request->amount);

        $factory = $this->providerFactory->resolve($bin, $this->amount);

        $handlerInstance = $factory->getResolvedClassInstance();

        $cardInformation = $factory->getCardData();

        $handlerName = $handlerInstance->getProviderName();

        $handlerReference = $handlerInstance->makeReference();

        $requireDeviceInformation = $handlerInstance->requireDeviceInformation();

        $transaction = $this->saveTransaction($cardInformation, $handlerName, $handlerReference, $requireDeviceInformation);

        Log::debug(sprintf("[%s]::Initiating transaction for UUID %s ", $handlerName, $transaction->uuid));

        return $handlerInstance->initiate($transaction);
    }


    /**
     * Save the transaction information
     *
     * @param array $cardInfo
     * @param string $providerName
     *
     * @return App\Models\Transaction;
     */
    private function saveTransaction(array $cardInfo, string $providerName, string $ref, bool $requireDeviceInformation): Transaction
    {
        $request = request();

        $aes = new AesEncryption();

        $encryptedData = [
            'pan' => $aes->encrypt(request()->pan),
            'cvv' => $aes->encrypt(request()->cvv)
        ];

        return  Transaction::create([
            'amount'             => $this->amount,
            'reference'          => $ref,
            'merchant_id'        => $request->merchant_id,
            'merchant_reference' => $request->reference,
            'bin'                => $this->extractCardBin($request->pan),
            'last4'              => $this->extractlast4($request->pan),
            'metadata'           => $request->metadata,
            'expiry_month'       => $request->expiry_month,
            'expiry_year'        => $request->expiry_year,
            'provider'           => $providerName,
            'type'               => TransactionType::COLLECTION,
            'status'             => TransactionStatus::INITIATED,
            'narration'          => $request->narration,
            'merchant_customer'  => $request->merchant_customer,
            'card_issuer'        => $cardInfo['card_issuer'],
            'card_brand'         => $cardInfo['card_brand'],
            'card_type'          => $cardInfo['card_type'],
            'card_country_code'  => $cardInfo['card_country_code'],
            'local_metadata'     => json_encode($encryptedData),
            'device_information' => $requireDeviceInformation ? $request->device_information : null, // Interswitch only
            "callback_url"       => $requireDeviceInformation ? $request->callback_url : null, // Interswitch only
            'environment'        => currentEnvironment()
        ]);
    }
}
