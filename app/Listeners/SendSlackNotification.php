<?php

namespace App\Listeners;

use App\Enums\TransactionStatus;
use App\Events\TransactionUpdateEvent;
use App\Models\Merchant;
use App\Models\Transaction;
use App\ThirdParty\Slack;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SendSlackNotification implements ShouldQueue
{
    /**
     * The name of the connection the job should be sent to.
     *
     * @var string|null
     */
    public $connection = 'redis';

    /**
     * The name of the queue the job should be sent to.
     *
     * @var string|null
     */
    public $queue = 'listeners';

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 1;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 10;

    /**
     * Indicate if the job should be marked as failed on timeout.
     *
     * @var bool
     */
    public $failOnTimeout = true;

    /**
     * Determine whether the listener should be queued.
     */
    public function shouldQueue(TransactionUpdateEvent $event): bool
    {
        return !app()->environment('testing');
    }

    /**
     * Handles event
     * @param App\Events\TransactionUpdateEvent $event
     * @return void
     */
    public function handle(TransactionUpdateEvent $event): void
    {
        $transaction = $event->transaction;

        $message = $this->generateSlackMessage($transaction);

        $this->sendSlackNotification($message);
    }



    private function generateSlackMessage(Transaction $transaction): array
    {
        $statusEmoji = $this->getStatusEmoji($transaction->status);
        $statusTitle = $this->getStatusTitle($transaction->status);

        $amount = number_format($transaction->amount);

        return [
            "blocks" => [
                [
                    "type" => "section",
                    "text" => [
                        "type" => "mrkdwn",
                        "text" => "*{$statusTitle}* \n" .
                            "> *MERCHANT:* {$this->getCachedMerchantName($transaction->merchant_id)} \n" .
                            "> *MERCHANT CUSTOMER:* {$transaction->merchant_customer} \n" .
                            "> *AMOUNT:* {$transaction->currency} {$amount} \n" .
                            "> *REFERENCE:* {$transaction->reference} \n" .
                            "> *STATUS:* {$transaction->status} \n" .
                            "> *CHANNEL:* {$transaction->provider} \n" .
                            "> *CARD INFO:* {$transaction->bin}*******{$transaction->last4} \n" .
                            "> *CARD BRAND:* {$transaction->card_brand} \n" .
                            "> *CREATED:* {$transaction->created_at} \n" .
                            "> *UPDATED:* {$transaction->updated_at} \n" .
                            "> *EXPECTING:* {$transaction->expecting} \n" .
                            "> *GATEWAY_MESSAGE:* {$transaction->gateway_message} \n" .
                            "> *ENVIRONMENT:* {$transaction->environment} \n" .
                            "> {$statusEmoji} "
                    ]
                ]
            ]
        ];
    }

    private function getStatusEmoji(string $status): string
    {
        return match ($status) {
            TransactionStatus::INITIATED  => "☑️",
            TransactionStatus::PROCESSING => "🔄",
            TransactionStatus::SUCCESS    => "✅",
            TransactionStatus::FAILED     => "❌",
            TransactionStatus::PENDING    => "❕",
            default => ""
        };
    }

    private function getStatusTitle(string $status): string
    {
        return match ($status) {
            TransactionStatus::INITIATED  => "New Transaction Initiated",
            TransactionStatus::PROCESSING => "Transaction Processing",
            TransactionStatus::SUCCESS    => "Transaction Successful",
            TransactionStatus::FAILED     => "Transaction Failed",
            TransactionStatus::PENDING    => "Transaction Pending (auto-resolve)",
            default => ""
        };
    }

    private function sendSlackNotification(array $message): void
    {
        try {
            $slack = new Slack(config('slack.url'), $message);
            $slack->run();
        } catch (\Exception $e) {
            Log::error("Error sending Slack notification: " . $e->getMessage());
        }
    }


    private function getCachedMerchantName(int $merchant_id): string
    {
        return Cache::remember('merchant_' . $merchant_id, 60, function () use ($merchant_id) {
            return Merchant::whereId($merchant_id)->value('name');
        });
    }
}
