<?php

namespace App\ThirdParty\Banks\Paystack;

use App\Models\Refund;
use App\Traits\HashTrait;
use App\Enums\DcrProvider;
use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use App\Enums\ErrorMessage;
use App\Models\Transaction;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use Illuminate\Support\Facades\Log;
use App\Interface\DcrGatewayInterface;
use App\ThirdParty\Banks\Uba\UbaConstants;
use App\ThirdParty\Banks\Paystack\PaystackService;

class PaystackGateway implements DcrGatewayInterface
{
    use MoneyTrait, HashTrait;

    protected $service;

    public function __construct()
    {
        $this->service = new PaystackService();
    }

    /**
     * Return the name of the current provider
     * @return string
     */
    public function getProviderName(): string
    {
        return DcrProvider::PAYSTACK;
    }

    public function charge(Transaction $transaction, $callback): array
    {
        Log::debug(sprintf("Attempting charge for transaction UUID %s with %s", $transaction->uuid, $this->getProviderName()));

        $charge = $this->service->charge($this->getChargePayload($transaction));

        $charge = json_decode($charge->body());

        if (!$charge->status) {

            Log::debug(sprintf("Transaction with UUID %s charge attempt failed. Response: \n %s", $transaction->uuid, json_encode($charge)));

            $transaction->status          = TransactionStatus::FAILED;
            $transaction->gateway_message = $charge->data->message;
            $transaction->save();

            return $callback([
                'status'                    => false,
                'message'                   => ErrorMessage::TRANSACTION_FAILED,
                'gateway_message'           => $charge->data->message,
                'requires_otp_confirmation' => false,
                'requires_pin'              => false
            ]);
        }


        dd($charge);


        // if (isset($charge->error->messages) && is_array($charge->error->messages)) {

        //     $transaction->status = TransactionStatus::FAILED;
        //     $transaction->error_message = join(',', $charge->error->messages);
        //     $transaction->save();

        //     Log::error(sprintf("Transaction with UUID %s marked as failed", $transaction->uuid));

        //     return $callback([
        //         'status'                    => false,
        //         'message'                   => "An error occured while attempting charge",
        //         'gateway_message'           => $charge->error->messages[0],
        //         'requires_otp_confirmation' => false,
        //         'requires_pin'              => false
        //     ]);
        // }


        // // Check if the response contains the necessary response code
        // if (isset($charge->response) && isset($charge->response->response_code)) {

        //     // Check if the response code indicates a successful transaction
        //     if (in_array($charge->response->response_code, UbaConstants::charge_success_response_codes())) {

        //         // Handle successful case
        //         switch ($charge->response->response_code) {
        //             case UbaConstants::SUCCESSFUL:

        //                 $transaction->status = TransactionStatus::SUCCESS;
        //                 $transaction->save();

        //                 Log::error(sprintf("Transaction with UUID %s marked as success", $transaction->uuid));

        //                 return $callback([
        //                     'status'                    => true,
        //                     'message'                   => "Charge request successful",
        //                     'gateway_message'           => $charge->response->response_message,
        //                     'requires_otp_confirmation' => false,
        //                     'requires_pin'              => false
        //                 ]);

        //                 break;

        //             case UbaConstants::REQUIRES_OTP_CONFIRMATION:

        //                 $transaction->identifier_ref = $charge->response->transaction_number;
        //                 $transaction->status = TransactionStatus::PROCESSING;
        //                 $transaction->requires_otp_confirmation = true;
        //                 $transaction->save();

        //                 Log::error(sprintf("Transaction with UUID %s marked as processing", $transaction->uuid));

        //                 return $callback([
        //                     'status'                => true,
        //                     'message'               => "Charge request successful",
        //                     'gateway_message'       => $charge->response->response_message,
        //                     'requires_otp_confirmation' => true,
        //                     'requires_pin'          => false
        //                 ]);

        //                 break;
        //         }
        //     } else {

        //         $response_message = $charge->response->response_message;

        //         $transaction->status = TransactionStatus::FAILED;
        //         $transaction->error_message = $response_message;
        //         $transaction->save();

        //         Log::error(sprintf("Transaction with UUID %s marked as failed", $transaction->uuid), ['Gateway message' => $response_message]);

        //         return $callback([
        //             'status'                => false,
        //             'message'               => "Unable to complete charge",
        //             'gateway_message'       => $response_message,
        //             'requires_otp_confirmation' => false,
        //             'requires_pin'          => false
        //         ]);
        //     }
        // }

        // $transaction->status = TransactionStatus::FAILED;
        // $transaction->error_message = "An unknown error occured while attempting charge";
        // $transaction->save();

        return $callback([
            'status'                => false,
            'message'               => "An error occured while attempting charge",
            'gateway_message'       => null,
            'requires_otp_confirmation' => false,
            'requires_pin'          => false
        ]);
    }

    public function confirm(mixed $token, Transaction $transaction, $callback): array
    {

        Log::debug(sprintf("Attempting charge confirmation for transaction UUID %s with %s", $transaction->uuid, $this->getProviderName()));


        $payload = [
            "transaction_number" => (int) $transaction->identifier_ref,
            "OTP" => $token,
        ];

        $confirm = $this->service->validate($payload)->body();

        $confirm = json_decode($confirm);

        Log::debug(sprintf("Transaction with UUID %s charge confirmation response: \n %s", $transaction->uuid, json_encode($confirm)));

        if (isset($confirm->error->messages) && is_array($confirm->error->messages)) {

            $transaction->status = TransactionStatus::FAILED;
            $transaction->gateway_message = join(',', $confirm->error->messages);
            $transaction->save();

            Log::error(sprintf("Transaction with UUID %s marked as failed", $transaction->uuid));

            return $callback([
                'status' => false,
                'message' => "An error occured while attempting confirmation",
                'gateway_message' => $confirm->error->messages[0]
            ]);
        }

        // Check if the response contains the necessary response code
        if (isset($confirm->response->response_code)) {

            // Check if the response code indicates a successful transaction
            if ($confirm->response->response_code === UbaConstants::SUCCESSFUL) {

                $transaction->status = TransactionStatus::SUCCESS;
                $transaction->save();

                Log::error(sprintf("Transaction with UUID %s marked as success", $transaction->uuid));

                return $callback([
                    'status' => true,
                    'message' => "successful",
                    'gateway_message' => $confirm->response->response_message
                ]);
            } else {

                $response_message = $confirm->response->response_message;

                $transaction->status = TransactionStatus::FAILED;
                $transaction->gateway_message = $response_message;
                $transaction->save();

                Log::error(sprintf("Transaction with UUID %s marked as failed", $transaction->uuid), ['Gateway message' => $response_message]);

                return $callback([
                    'status' => false,
                    'message' => "Unable to complete charge",
                    'gateway_message' => $response_message
                ]);
            }
        }

        $transaction->status = TransactionStatus::FAILED;
        $transaction->gateway_message = "An unknown error occured while attempting charge";
        $transaction->save();

        return $callback([
            'status'                => false,
            'message'               => "An error occured while attempting charge",
            'gateway_message'       => null,
            'requires_otp_confirmation' => false,
            'requires_pin'          => false
        ]);
    }

    public function refund(Transaction $transaction, $callback)
    {
        $request = request();

        Log::debug(sprintf("Attempting refund of %s for transaction  %s using %s", $request->amount, $transaction->uuid, $this->getProviderName()));

        $amount   = $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount);
        $metadata = $request->metadata;

        # create refund transaction
        $refund_transaction =  Transaction::create([
            'amount'             => -$amount, // Note negative amount
            'reference'          => $this->genUniqRef(),
            'merchant_uuid'      => $transaction->merchant_uuid,
            'merchant_reference' => "", // Todo
            'bin'                => null,
            'last4'              => null,
            'metadata'           => $metadata,
            'expiry_month'       => null,
            'expiry_year'        => null,
            'provider'           => DcrProvider::UBA,
            'type'               => TransactionType::REFUND,
            'status'             => TransactionStatus::INITIATED,
            'narration'          => null
        ]);

        $payload = [
            "transaction_number" => (int) $transaction->identifier_ref,
            "amount"             => $amount,
            "reference"          => $refund_transaction->reference,
            "metadata"           => json_decode($metadata)
        ];

        $refund =  $this->service->refund($payload);

        $refund = json_decode($refund->body());

        Log::debug(sprintf("Transaction with UUID %s refund response: \n %s", $transaction->uuid, json_encode($refund)));

        return $callback($this->handleRefundResponse($refund, $refund_transaction));
    }

    private function handleRefundResponse($refund, Transaction $transaction): array
    {
        return [];
    }

    private function handleSuccessfulRefund($refundResponse, Transaction $transaction): void
    {
        #create new refund for tracking refund transactions for since multiple refunds is possible.
        Refund::create([
            'merchant_uuid'         => $transaction->merchant_uuid,
            'transaction_reference' => $transaction->merchant_reference,
            'amount'                => abs($transaction->amount) // Positive number only
        ]);

        #update identifier number 
        $transaction->status = TransactionStatus::SUCCESS;
        $transaction->identifier_ref = $refundResponse->transaction_number;
        $transaction->save();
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
        $transaction->requires_otp_confirmation = true;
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
    private function handleSuccessfulChargeCase($gateway_response, Transaction $transaction): void
    {

        if (isset($gateway_response->response->card_token)) {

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
    private function handleTransactionFailure($error_message, Transaction $transaction): void
    {
        $transaction->status = TransactionStatus::FAILED;
        $transaction->gateway_message = $error_message;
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
            "email" => $request->email,
            "amount" =>  $this->toSmallestUnit(CurrencyType::NIGERIA, $request->amount),
            "reference" => $transaction->reference,
            "card" => [
                "cvv"          => $request->cvv,
                "number"       => $request->pan,
                "expiry_month" => $request->expiry_month,
                "expiry_year"  => $request->expiry_month,
            ],

        ];
    }
}
