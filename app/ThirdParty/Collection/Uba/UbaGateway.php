<?php

namespace App\ThirdParty\Collection\Uba;

use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionProvider;
use App\Interface\CollectionInterface;
use App\Http\Requests\ChargeCardRequest;
use App\Traits\CollectionTrait;

class UbaGateway implements CollectionInterface
{
    use MoneyTrait, HashTrait, CollectionTrait;


    public function __construct(
        protected UbaRepository $repository
    ) {
    }

    /**
     * The MCC code is used by banks and financial institutions to monitor 
     * and analyze the types of transactions that their customers are making, 
     * as well as to track fraud and other suspicious activities.
     * @var String 
     */
    protected $merchant_category_code = "5133";

    public function chargePayload(ChargeCardRequest $request): array
    {
        $validated = $request->validated();

        return [
            "currency"      => CurrencyType::NIGERIA,
            "amount"        => $this->toSmallestUnit(CurrencyType::NIGERIA, $validated['amount']),
            "reference"     => $this->genUniqRef(),
            "narration"     => $validated['narration'] ?? "UBA card Charge attempt",
            "mcc"           => $this->merchant_category_code,
            "metadata"      => $this->formatMetaData($validated['metadata']),
            "card"          => [
                "number"    => $validated['pan'],
                "expiry"    => [
                    "month" => $validated['expiry_month'],
                    "year"  =>  $validated['expiry_year']
                ],
                "cvc"       => $validated['cvv']
            ]
        ];
    }


    public function saveTransaction(ChargeCardRequest $request): Transaction
    {
        $validated = $request->validated();

        return Transaction::create([
            'amount'             => $this->toSmallestUnit(CurrencyType::NIGERIA, $validated['amount']),
            'reference'          => $this->genUniqRef(),
            'merchant_uuid'      => $validated['merchant_uuid'],
            'merchant_reference' => $validated['reference'],
            'bin'                => $this->extractCardBin($validated['pan']),
            'last4'              => $this->extractlast4($validated['pan']),
            'metadata'           => $validated['metadata'],
            'expiry_month'       => $validated['expiry_month'],
            'expiry_year'        => $validated['expiry_year'],
            'provider'           => TransactionProvider::UBA,
            'transaction_type'   => TransactionType::CARD,
            'status'             => TransactionStatus::INITIATED
        ]);
    }

    public function charge(array $payload, Transaction $transaction): array
    {
        // Set default values
        $status = false;
        $response_message = "An error occured while charging card";
        $requires_confirmation = false;

        // Make RPC call to charge card
        $charge = $this->repository->charge($payload);

        // Check if the response contains the necessary response code
        if (isset($charge->response) && isset($charge->response->response_code)) {

            // Check if the response code indicates a successful transaction
            if (in_array($charge->response->response_code, UbaConstants::charge_success_response_codes())) {

                // Handle successful case
                switch ($charge->response->response_code) {
                    case UbaConstants::SUCCESSFUL:
                        $status = true;
                        $response_message = "Charge successful";
                        $this->handleSuccessfulCase($charge, $transaction);
                        break;

                    case UbaConstants::REQUIRES_CONFIRMATION:
                        // Handle confirmation required case
                        $status = true;
                        $response_message = $charge->response->response_message;
                        $requires_confirmation = true;
                        $this->handleConfirmationRequiredCase($charge->response, $transaction);
                        break;
                }
            } else {
                // Handle failure case
                $status = false;
                $response_message = $charge->response->response_message;
                $requires_confirmation = false;
                $this->handleFailureCase($response_message, $transaction);
            }
        } else {

            // Handle error message from UBA
            if (isset($charge->error) && isset($charge->error->messages)) {
                $status = false;
                $response_message = $charge->error->messages[0];
                $this->handleFailureCase($response_message, $transaction);
            }
        }

        // Return response data
        return [
            'status' => $status,
            'response_message' => $response_message,
            'requires_confirmation' => $requires_confirmation
        ];
    }




    public function confirm(mixed $token, Transaction $transaction): array
    {
        // Declare default error when response case is unhandled
        $status = false;
        $response_message = "An error occured while confirming card charge";

        $payload = [
            "transaction_number" => (int) $transaction->identifier_ref,
            "OTP" => $token,
        ];

        $confirm = $this->repository->validate($payload);

        if (isset($confirm->response) && isset($confirm->response->response_code)) {


            switch ($confirm->response->response_code) {
                case UbaConstants::SUCCESSFUL:

                    $status = true;
                    $response_message = "Confirmation successful";

                    $this->handleSuccessfulCase($confirm, $transaction);

                    break;


                default:
                    $status = false;
                    $response_message = $confirm->response->response_message;;
                    break;
            }
        } else {

            // probably encountered an error from UBA, lets check for error key 

            if (isset($confirm->error) && isset($confirm->error->messages)) {

                $status = false;
                $response_message = $confirm->error->messages[0];
            }
        }

        return [
            'status' => $status,
            'response_message' => $response_message,
        ];
    }

    /**
     * When confirmation is required
     * 
     * @param object $charge_response
     * @param Transaction $transaction
     * 
     * @return void
     */
    private function handleConfirmationRequiredCase($charge_response, Transaction $transaction): void
    {
        $transaction->identifier_ref = $charge_response->transaction_number;
        $transaction->status = TransactionStatus::PROCESSING;
        $transaction->save();
    }


    /**
     * 
     * When response is successful
     * 
     * @param $gateway_response
     * @param Transaction $transaction
     * 
     * @return void
     */
    private function handleSuccessfulCase($gateway_response, Transaction $transaction): void
    {

        
        if (isset($gateway_response->response) && isset($gateway_response->response->card_token)) {
            
            $transaction->authorization_token = $gateway_response->response->card_token;
        }

        $transaction->status = TransactionStatus::SUCCESS;
        $transaction->save();
    }

    /**
     * When there is a failure
     * 
     * @param string $error_message
     * @param Transaction $transaction
     * 
     * @return void
     */
    private function handleFailureCase($error_message, Transaction $transaction): void
    {
        $transaction->status = TransactionStatus::FAILED;
        $transaction->error_message = $error_message;
        $transaction->save();
    }

    private function formatMetaData($metadata)
    {
        return strlen($metadata) < 4 ?
            (object) json_decode($metadata) : json_decode($metadata);
    }
}
