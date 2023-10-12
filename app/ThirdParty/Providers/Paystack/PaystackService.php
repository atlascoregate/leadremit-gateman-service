<?php

namespace App\ThirdParty\Providers\Paystack;

use App\Utilities\Utility;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use App\Traits\HttpRequestHelperTrait;
use Illuminate\Http\Client\PendingRequest;

class PaystackService
{
    use HttpRequestHelperTrait;

    const CHARGE        = '/charge';
  
    const SUBMIT_PIN    = '/charge/submit_pin';
  
    const SUBMIT_OTP    = '/charge/submit_otp';

    const SUBMIT_PHONE  = '/charge/submit_phone';

    const QUERY         = '/charge/:reference';

    const VERIFY        = '/transaction/verify/:reference';

    private PendingRequest $clientInstance;

    public function __construct()
    {

        $config = config('dcr.paystack');

        $this->clientInstance = Http::withHeaders([
            "Content-Type" => "application/json",
            "cache-control" => "no-cache"
        ])->withToken(Utility::throwFalsey($config['api_key']))
            ->baseUrl(Utility::throwFalsey($config['base_url']));

    }

    /**
     * @param array $payload
     * @return Illuminate\Http\Client\Response
     */
    public function charge($payload): Response
    {
        return $this->postRequest(self::CHARGE, $payload);
    }


    /**
     * @param array $payload
     * @return Illuminate\Http\Client\Response
     */
    public function submitPin($payload): Response
    {

        return $this->postRequest(self::SUBMIT_PIN, $payload);
    }

    /**
     * @param array $payload
     * @return Illuminate\Http\Client\Response
     */
    public function submitOtp($payload): Response
    {

        return $this->postRequest(self::SUBMIT_OTP, $payload);
    }

    /**
     * @param array $payload
     * @return Illuminate\Http\Client\Response
     */
    public function submitPhone($payload): Response
    {
        return $this->postRequest(self::SUBMIT_PHONE, $payload);
    }


    /**
     * @param string $reference
     * @return Illuminate\Http\Client\Response
     */
    public function query($reference): Response
    {
        return $this->getRequest(str_replace(':reference', $reference, self::QUERY));
    }

    /**
     * @param array $payload
     * @return Illuminate\Http\Client\Response
     */
    public function verify($reference): Response
    {
        return $this->getRequest(str_replace(':reference', $reference, self::VERIFY), true);
    }

}
