<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RpcCall
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     * 
     * @param string $provider
     * @param string $endpoint
     * @param $response
     * @param null $request
     */
    public function __construct(
        public string $provider,
        public string $endpoint,
        public string $method,
        public $response,
        public $statusCode,
        public $request
    ) {
    }

}
