<?php

namespace App\ThirdParty\Banks\Gtb;


use App\Traits\HashTrait;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\DcrProvider;
use App\Models\Transaction;
use App\Enums\TransactionStatus;
use App\Interface\DcrGatewayInterface;
use App\Http\Requests\ChargeCardRequest;
use App\ThirdParty\Banks\Gtb\GtbRepository;


class GtbGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    public function __construct(
        protected GtbRepository $repository
    ) {
    }


    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::GTB;
    }

    public function chargePayload(ChargeCardRequest $request): array
    {
        $validated = $request->validated();

        return [
            "currency"      => CurrencyType::NIGERIA,
        ];

        return [
            "currency"      => CurrencyType::NIGERIA,
            "amount"        => $this->toSmallestUnit(CurrencyType::NIGERIA, $validated['amount']),
            "reference"     => $this->genUniqRef(),
            "narration"     => $validated['narration'] ?? "UBA card Charge attempt",
            "mcc"           => "",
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



    public function charge(array $payload, Transaction $transaction): array
    {
        // $encrypted_payload = (new GtbEncryption())->encrypt(json_encode($payload));
        // dd($encrypted_payload);

        $decrypted_payload = (new GtbEncryption())->decrypt("BjVQWZW5xg/1ipVMZW/jk1At7+JTw3nzneHW+S1ETYY=");
        dd($decrypted_payload);

        // $token = 
        // Set default values
        $status = false;
        $response_message = "An error occured while charging card";
        $requires_confirmation = false;

        // Make RPC call to charge card
        // $charge = $this->repository->charge($payload);

        // // Check if the response contains the necessary response code
        // if (isset($charge->response) && isset($charge->response->response_code)) {

        //     // Check if the response code indicates a successful transaction
        //     if (in_array($charge->response->response_code, UbaConstants::charge_success_response_codes())) {

        //         // Handle successful case
        //         switch ($charge->response->response_code) {
        //             case UbaConstants::SUCCESSFUL:
        //                 $status = true;
        //                 $response_message = "Charge successful";
        //                 $this->handleSuccessfulCase($charge, $transaction);
        //                 break;

        //             case UbaConstants::REQUIRES_CONFIRMATION:
        //                 // Handle confirmation required case
        //                 $status = true;
        //                 $response_message = $charge->response->response_message;
        //                 $requires_confirmation = true;
        //                 $this->handleConfirmationRequiredCase($charge->response, $transaction);
        //                 break;
        //         }
        //     } else {
        //         // Handle failure case
        //         $status = false;
        //         $response_message = $charge->response->response_message;
        //         $requires_confirmation = false;
        //         $this->handleFailureCase($response_message, $transaction);
        //     }
        // } else {

        //     // Handle error message from UBA
        //     if (isset($charge->error) && isset($charge->error->messages)) {
        //         $status = false;
        //         $response_message = $charge->error->messages[0];
        //         $this->handleFailureCase($response_message, $transaction);
        //     }
        // }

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

        // $payload = [
        //     "transaction_number" => (int) $transaction->identifier_ref,
        //     "OTP" => $token,
        // ];

        // $confirm = $this->repository->validate($payload);

        // if (isset($confirm->response) && isset($confirm->response->response_code)) {


        //     switch ($confirm->response->response_code) {
        //         case UbaConstants::SUCCESSFUL:

        //             $status = true;
        //             $response_message = "Confirmation successful";

        //             $this->handleSuccessfulCase($confirm, $transaction);

        //             break;


        //         default:
        //             $status = false;
        //             $response_message = $confirm->response->response_message;;
        //             break;
        //     }
        // } else {

        //     // probably encountered an error from UBA, lets check for error key 

        //     if (isset($confirm->error) && isset($confirm->error->messages)) {

        //         $status = false;
        //         $response_message = $confirm->error->messages[0];
        //     }
        // }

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
