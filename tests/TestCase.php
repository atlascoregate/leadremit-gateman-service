<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected $amount = 500;

    protected $pan =  "5311651000000002";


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
            "device_information" => []
        ];
    }
}
