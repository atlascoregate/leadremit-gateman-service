<?php

namespace App\ThirdParty;

use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;

class Slack
{
    use HttpRequestHelperTrait;

    private $clientInstance;

    public function __construct(public string $channel, public array $message)
    {
        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "application/json",
            "cache-control" => "no-cache"
        ]);
    }


    public function run()
    {
        return $this->postRequest($this->channel, $this->message)->body();
    }
}
