<?php

namespace App\Jobs;

use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NotifySarepayCore implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected Transaction $transaction;

    /**
     * Create a new job instance.
     */
    public function __construct(Transaction $transaction)
    {
        $this->transaction = $transaction;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $attempts = 1;
        $retries = env('RETRY') ?? 0;
        $retryWait = env('RETRY_WAIT') ?? 50;
        $data = $this->transaction->toArray();
        do {
            $response = Http::withHeaders(
                [
                    "Content-Type" => "application/json"
                ]
            )->post(
                env('SAREPAY_NOTIFICATION_URL'),
                $data
            );

            if ($attempts > 1) {
                usleep($retryWait);
                if ($attempts == ($retries - 1)) {
                    $encodedData = json_encode($data);
                    Log::info("Maximum log attempt reached for : {$encodedData}");
                }
            }
        } while ((!$response->status() || ($response->status() >= 500 && $response->status() < 600)) && ($attempts++ <= $retries));
    }
}
