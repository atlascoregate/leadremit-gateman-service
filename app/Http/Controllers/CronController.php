<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Jobs\NotifySarepayCore;
use App\Models\Transaction;
use Carbon\Carbon;

class CronController extends Controller
{
    /**
     * @return void
     */
    public function markTransactionAsAbandoned(): void
    {
        $dateTimeCheck = Carbon::now()->diffInHours(1);
        $transactions = Transaction::where("status", TransactionStatus::PROCESSING)
                                    ->where("created_at", $dateTimeCheck)
                                    ->take(10)
                                    ->get();

        foreach ($transactions as $transaction) {
            $transaction->status = TransactionStatus::ABANDONED;
            $transaction->save();

            // notify sare-pay core.
            (NotifySarepayCore::dispatchSync($transaction));
        }
    }
}
