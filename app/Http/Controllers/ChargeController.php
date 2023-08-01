<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Traits\DcrHelperTrait;
use App\Enums\TransactionStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\ChargeCardRequest;

class ChargeController extends Controller
{
    use MoneyTrait, HashTrait, DcrHelperTrait;

    private $providerFactory;

    public function __construct($providerFactory)
    {
        $this->providerFactory = $providerFactory;
    }

    /**
     * Charge a card 
     * 
     * @param ChargeCardRequest $request
     * 
     * @return Illuminate\Http\JsonResponse
     */
    public function __invoke(ChargeCardRequest $request): JsonResponse
    {
        $this->enforceUniqueReference();

        $bin = $this->extractCardBin($request->pan);

        [$providerClass, $cardInfo] = isProductionInstance() ?
            $this->providerFactory->resolveFromBin($bin) :
            $this->providerFactory->resolveFromBinMock();

        $providerName = $providerClass->getProviderName();

        $transaction = $this->saveTransaction($cardInfo, $providerName);

        return $providerClass->charge($transaction);
    }


    /**
     * Save the transaction information
     * 
     * @param array $cardInfo | Card Information
     * @param string $providerName | Provider Name
     * 
     * @return App\Models\Transaction;
     */
    private function saveTransaction(array $cardInfo, string $providerName): Transaction
    {
        $request = request();

        return  Transaction::create([
            'amount'             => $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
            'reference'          => $this->genUniqRef(),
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
            'email'              => $request->email,
            'narration'          => $request->narration,
            'card_issuer'        => $cardInfo['card_issuer'],
            'card_brand'         => $cardInfo['card_brand'],
            'card_type'          => $cardInfo['card_type'],
            'card_country_code'  => $cardInfo['card_country_code'],
            'environment'        => currentEnvironment()
        ]);
    }
}
