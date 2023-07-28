<?php

namespace App\Http\Middleware;

use Closure;
use App\Enums\ErrorCode;
use App\Enums\ErrorMessage;
use App\Models\Merchant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class ApiHeaderMiddleware
{
    protected $merchant_cache_ttl = 1; 

    /**
     * API key from request
     * @var string
     */
    private $apiKey;

    /**
     * Merchant ID from request
     * @var string
     */
    private $merchantId;

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): \Symfony\Component\HttpFoundation\Response
    {
        $this->setRequiredAuthHeaders($request);

        $merchant = $this->getMerchant();

        $request->merge(['merchant_id' => $merchant->id]);

        $this->checkApiKeysMatch($this->apiKey, $merchant->api_key);

        return $next($request);
    }

    private function setRequiredAuthHeaders(Request $request): void
    {
        $merchantId = $request->header('x-merchant-id');

        !is_numeric($merchantId) && __error(ErrorMessage::INVALID_MERCHANT_ID, ErrorCode::INVALID_CREDENTIALS, 400);

        $this->apiKey = $request->header('x-api-key') ?? __error(ErrorMessage::MISSING_API_KEY, ErrorCode::MISSING_HEADER, 400);

        $this->merchantId = $merchantId ?? __error(ErrorMessage::MISSING_MERCHANT_ID, ErrorCode::MISSING_HEADER, 400);
    }

    private function checkApiKeysMatch($apiKey, $merchantApiKey): bool
    {

        $isValid = Hash::check($apiKey, $merchantApiKey);

        return $isValid ? $isValid : $this->handleInvalidKeyAttempt();
    }

    private function handleInvalidKeyAttempt()
    {

        // TODO: Track invalid key attempts

        __error(ErrorMessage::INVALID_API_KEY, ErrorCode::INVALID_CREDENTIALS, 400);
    }

    private function getMerchant(): Merchant
    {
        return Merchant::getMerchant($this->merchantId);

        // return Cache::remember("merchant_" . $this->merchantId, now()->addMinutes($this->merchant_cache_ttl), function () {
        //     return Merchant::getMerchant($this->merchantId);
        // });
    }
}
