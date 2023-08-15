<?php

namespace App\ThirdParty\Providers\Paystack;

use App\Utilities\Utility;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;


class PaystackService
{
    use HttpRequestHelperTrait;

    const CHARGE       = '/charge';
  
    const SUBMIT_PIN   = '/charge/submit_pin';
  
    const SUBMIT_OTP   = '/charge/submit_otp';

    const SUBMIT_PHONE = '/charge/submit_phone';

    const QUERY        = '/api/query/:reference';

    const VERIFY       = '/transaction/verify/:reference';
  
    const REFUND       = '/api/refund';

    private $clientInstance;

    public function __construct()
    {

        $config = config('dcr.paystack');

        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "application/json",
            "cache-control" => "no-cache"
        ])->withToken(Utility::throwFalsey($config['api_key']))
            ->baseUrl(Utility::throwFalsey($config['base_url']));
    }

    public function charge($payload)
    {
        return $this->postRequest(self::CHARGE, $payload);
    }

    public function submitPin($payload)
    {

        return $this->postRequest(self::SUBMIT_PIN, $payload);
    }

    public function submitOtp($payload)
    {

        return $this->postRequest(self::SUBMIT_OTP, $payload);
    }

    public function submitPhone($payload)
    {

        return $this->postRequest(self::SUBMIT_PHONE, $payload);
    }


    public function query($reference)
    {
        return $this->getRequest(str_replace(':reference', $reference, self::QUERY));
    }

    public function verify($reference)
    {
        return $this->getRequest(str_replace(':reference', $reference, self::VERIFY), true);
    }

    public function refund($payload)
    {
        return $this->postRequest(self::REFUND, $payload);
    }
}
