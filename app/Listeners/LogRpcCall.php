<?php

namespace App\Listeners;

use App\Models\ApiLog;
use App\Events\RpcCall;
use App\Utilities\Utility;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class LogRpcCall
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
     * Handle the event.
     */
    public function handle(RpcCall $event): void
    {
        try {

            $request = is_string($event->request) ?  [ 'data' => $event->request] : $this->stripSensitiveInfo($event->request);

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

        } catch (\Throwable $th) {
            report($th);
           Log::error("API logger has failed to log");
        }

    }

    public function stripSensitiveInfo($request)
    {
        $possible_words = Utility::POSSIBLE_SECURED_KEYS;

        foreach ($possible_words as $sensitive_key) {
            $request = Utility::redactSensitiveDataDeep($request, $sensitive_key);
        }

        return $request;
    }
}
