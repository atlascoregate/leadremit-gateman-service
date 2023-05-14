<?php

namespace App\ThirdParty\Banks\Uba;

use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\DcrProviderBankMap;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionChannel;
use App\Enums\TransactionProvider;
use App\Interface\DcrGatewayInterface;
use App\Http\Requests\ChargeCardRequest;

class UbaGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    /**
     * The MCC code is used by banks and financial institutions to monitor 
     * and analyze the types of transactions that their customers are making, 
     * as well as to track fraud and other suspicious activities.
     * @var String 
     */
    protected $merchant_category_code = "5133";

    public function __construct(
        protected UbaRepository $repository
    ) {
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::UBA;
    }

    public function charge(Transaction $transaction): array
    {
        // Set default values
        $status = false;
        $response_message = "An error occured while charging card";
        $requires_confirmation = false;

        // Make RPC call to charge card
        $charge = $this->repository->charge($this->getChargePayload($transaction));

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

        // Return response data with specific format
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

    public function refund(Transaction $transaction)
    {
        $request = request();

        $amount   = $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount);
        $metadata = $request->metadata;

        # create refund transaction
        $refund_transaction =  Transaction::create([
            'amount'             => $amount,
            'reference'          => $this->genUniqRef(),
            'merchant_uuid'      => $transaction->merchant_uuid,
            'merchant_reference' => $transaction->reference,
            'bin'                => null,
            'last4'              => null,
            'metadata'           => $metadata,
            'expiry_month'       => null,
            'expiry_year'        => null,
            'provider'           => DcrProvider::UBA,
            'provider_cbn_code'  => DcrProviderBankMap::UBA,
            'type'               => TransactionType::REFUND,
            'channel'            => TransactionChannel::CARD,
            'status'             => TransactionStatus::INITIATED,
            'narration'          => null
        ]);

        $payload = [
            "transaction_number" => (int) $transaction->identifier_ref,
            "amount"             => $amount,
            "reference"          => $refund_transaction->reference,
            "metadata"           => json_decode($metadata)
        ];

        $refund = $this->repository->refund($payload);

        // {#1359 // app/ThirdParty/Banks/Uba/UbaGateway.php:185
        //   +"response": {#1316
        //     +"response_code": "00"
        //     +"response_message": "Approved"
        //     +"reference": "10be9389ae0eddfe664fcb4356a76933"
        //     +"retrieval_reference_number": "UNAVAILABLE."
        //     +"transaction_number": 49758
        //     +"amount": -25000
        //     +"metadata": {#1320
        //       +"reason": "Out of stock"
        //     }
        //     +"card_token": "TK_3pj75v44na0ms1jsdxcg2wv67dw"
        //     +"refunding": {#1347
        //       +"response_code": "00"
        //       +"response_message": "Approved"
        //       +"reference": "4686c965ddb117044f690305381c0468"
        //       +"retrieval_reference_number": "UNAVAILABLE."
        //       +"transaction_number": 49757
        //       +"amount": 40000
        //       +"metadata": {#1372}
        //       +"card_token": "TK_3pj75v44na0ms1jsdxcg2wv67dw"
        //     }
        //   }
        // }

        dd($refund);
        dd($payload);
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
        $transaction->requires_confirmation = true;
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

    private function getChargePayload(Transaction $transaction): array
    {
        $request = request();

        return [
            "currency"      => CurrencyType::NIGERIA,
            "amount"        => $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
            "reference"     => $transaction->reference,
            "narration"     => $request->narration ?? "UBA card Charge attempt",
            "mcc"           => $this->merchant_category_code,
            "metadata"      => $this->formatMetaData($request->metadata),
            "card"          => [
                "number"    => $request->pan,
                "expiry"    => [
                    "month" => $request->expiry_month,
                    "year"  =>  $request->expiry_year
                ],
                "cvc"       => $request->cvv
            ]
        ];
    }
}
