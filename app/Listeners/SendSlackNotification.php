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
     * The time (seconds) before the job should be processed.
     *
     * @var int
     */
    public $delay = 10;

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

        $statusName = TransactionStatus::getTextValue($transaction->status); 

        return [
            "blocks" => [
                [
                    "type" => "section",
                    "text" => [
                        "type" => "mrkdwn",
                        "text" => "*{$statusTitle}* \n" .
                            "> *MERCHANT:* {$this->getCachedMerchantName($transaction->merchant_id)} \n" .
                            "> *AMOUNT:* {$transaction->currency} {$transaction->amount} \n" .
                            "> *REFERENCE:* {$transaction->reference} \n" .
                            "> *STATUS:* {$statusName} \n" .
                            "> *CHANNEL:* {$transaction->provider} \n" .
                            "> *CREATED:* {$transaction->created_at} \n" .
                            "> *UPDATED:* {$transaction->updated_at} \n" .
                            "> *EXPECTING:* {$transaction->expecting} \n" .
                            "> *ENVIRONMENT:* {$transaction->environment} \n" .
                            "> {$statusEmoji} "
                    ]
                ]
            ]
        ];
    }

    private function getStatusEmoji(int $status): string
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

    private function getStatusTitle(int $status): string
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
        if (!app()->environment('testing')) {
            try {
                $slack = new Slack(config('slack.url'), $message);
                $slack->run();
            } catch (\Exception $e) {
                Log::error("Error sending Slack notification: " . $e->getMessage());
            }
        }
    }


    private function getCachedMerchantName(int $merchant_id): string
    {
        return Cache::remember('merchant_' . $merchant_id, 60, function () use ($merchant_id) {
            return Merchant::whereId($merchant_id)->value('name');
        });
    }
}
