<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected $amount = 500;

    protected $pan =  "5311651000000002";

    protected $deviceInformation = [
        "http_browser_language" => "en-US",
        "http_browser_java_enabled" => false,
        "http_browser_javascript_enabled" => true,
        "http_browser_color_depth" => "24",
        "http_browser_screen_height" => "820",
        "http_browser_screen_width" => "360",
        "http_browser_time_difference" => "",
        "user_agent_browser_value" => "Mozilla/5.0 (Linux; Android 12; Infinix X6819) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/105.0.0.0 Mobile Safari/537.36",
        "device_channel" => "Browser",
        "ip_address" => "0.0.0.0"
    ];


    protected function initiatePayload($merchant_reference)
    {

        return  [
            "reference"     => $merchant_reference,
            "amount"        => $this->amount * 100,
            "pan"           => $this->pan,
            "narration"     => fake()->sentence(),
            "currency"      => "NGN",
            "cvv"           => "000",
            "expiry_month"  => "05",
            "expiry_year"   => "30",
            "metadata"      => [],
            "device_information" => json_encode($this->deviceInformation)
        ];
    }
}
