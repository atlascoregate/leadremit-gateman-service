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
            'amount' => $this->toSmallestUnit(CurrencyType::NIGERIA, $validated['amount']),
            'reference' => $this->genUniqRef(),
            'merchant_uuid' => $validated['merchant_uuid'],
            'merchant_reference' => $validated['reference'],
            'bin' => $this->extractCardBin($validated['pan']),
            'last4' => $this->extractlast4($validated['pan']),
            'metadata' => $validated['metadata'],
            'provider' => TransactionProvider::UBA,
            'transaction_type' => TransactionType::CARD,
            'status' => TransactionStatus::INITIATED
        ]);
    }

    // public function charge(array $payload, Transaction $transaction): array
    // {
    //     $charge = $this->repository->charge($payload);

    //     $default_response_message = "An error occurred while charging card";
    //     $response_message = $default_response_message;

    //     if (($charge->response ?? null)->response_code) {

    //         $response_code = $charge->response->response_code;

    //         if (in_array($response_code, UbaConstants::charge_success_response_codes())) {

    //             if ($response_code === UbaConstants::SUCCESSFUL) {

    //                 $this->handleSuccessfulCase($transaction);

    //                 return $this->chargeResponse(true, "Charge successful", false);
    //             } elseif ($response_code === UbaConstants::REQUIRES_CONFIRMATION) {

    //                 $this->handleConfirmationRequiredCase($charge->response, $transaction);

    //                 return $this->chargeResponse(true, $charge->response->response_message, true);
    //             } else {

    //                 $response_message = $charge->response->response_message;

    //                 $this->handleFailureCase($response_message, $transaction);

    //                 return $this->chargeResponse(false, $response_message, false);
    //             }
    //         }
    //     } elseif (($charge->error ?? null)->message) {

    //         $response_message = $charge->error->message[0];

    //         $this->handleFailureCase($response_message, $transaction);
    //     } else {

    //         $this->handleFailureCase($default_response_message, $transaction);
    //     }

    //     return $this->chargeResponse(false, $response_message, false);
    // }


    // public function charge(array $payload, Transaction $transaction): array
    // {
    //     // Declare default error when response case is unhandled
    //     $status = false;
    //     $response_message = "An error occured while charging card";
    //     $requires_confirmation = false;

    //     // RPC call to charge card 
    //     $charge = $this->repository->charge($payload);

    //     if (isset($charge->response) && isset($charge->response->response_code)) {

    //         if (in_array($charge->response->response_code, UbaConstants::charge_success_response_codes())) {

    //             switch ($charge->response->response_code) {
    //                 case UbaConstants::SUCCESSFUL:

    //                     $status = true;
    //                     $response_message = "Charge successful";

    //                     $this->handleSuccessfulCase($transaction);

    //                     break;
    //                 case UbaConstants::REQUIRES_CONFIRMATION:

    //                     $status = true;
    //                     $response_message = $charge->response->response_message;
    //                     $requires_confirmation = true;

    //                     $this->handleConfirmationRequiredCase($charge->response, $transaction);
    //                     break;
    //             }
    //         } else {

    //             $status = false;
    //             $response_message = $charge->response->response_message;
    //             $requires_confirmation = false;

    //             $this->handleFailureCase($response_message, $transaction);
    //         }
    //     } else {

    //         // probably encountered an error from UBA, lets check for error key 

    //         if (isset($charge->error)) {

    //             $status = false;
    //             $response_message = $charge->error->message[0];

    //             $this->handleFailureCase($response_message, $transaction);
    //         }

    //         // situation critical, send help!

    //     }

    //     return [
    //         'status' => $status,
    //         'response_message' => $response_message,
    //         'requires_confirmation' => $requires_confirmation
    //     ];
    // }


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
                        $this->handleSuccessfulCase($transaction);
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
            if (isset($charge->error) && isset($charge->error->message)) {
                $status = false;
                $response_message = $charge->error->message[0];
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
        $response_message = "An error occured while confirming transaction";

        $payload = [
            "transaction_number" => (int) $transaction->identifier_ref,
            "OTP" => $token,
        ];

        $confiirm = $this->repository->validate($payload);

        if (isset($confiirm->response) && isset($confiirm->response->response_code)) {


            switch ($confiirm->response->response_code) {
                case UbaConstants::SUCCESSFUL:

                    $status = true;
                    $response_message = "Confirmation successful";

                    $this->handleSuccessfulCase($transaction);

                    break;


                default:
                    $status = false;
                    $response_message = $confiirm->response->response_message;;
                    break;
            }
        } else {

            // probably encountered an error from UBA, lets check for error key 

            if (isset($confiirm->error)) {

                $status = false;
                $response_message = $confiirm->error->message[0];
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
     * @param Transaction $transaction
     * 
     * @return void
     */
    private function handleSuccessfulCase(Transaction $transaction): void
    {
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
