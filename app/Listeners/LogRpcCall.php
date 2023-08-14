<?php

namespace App\Listeners;

use App\Models\ApiLog;
use App\Models\RpcLog;
use App\Events\RpcCall;
use App\Utilities\Utility;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;

class LogRpcCall
{

    /**
     * Handle the event.
     */
    public function handle(RpcCall $event): void
    {
        $request = $this->stripSensitiveInfo($event->request);

        ApiLog::create(
            [
                'provider'    => Utility::getClassName($event->provider),
                'endpoint'    => $event->endpoint,
                'method'      => $event->method,
                'request'     => json_encode($request),
                'response'    => json_encode($event->response),
                'status_code' => $event->statusCode
            ]
        );
    }

    public function stripSensitiveInfo($request)
    {
        $possible_words = Utility::POSSIBLE_SECURED_KEY;

        foreach ($possible_words as $sensitive_key) {
            $request = Utility::redactSensitiveDataDeep($request, $sensitive_key);
        }

        return $request;
    }
}
