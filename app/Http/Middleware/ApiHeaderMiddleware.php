<?php

namespace App\Http\Middleware;

use Closure;
use App\Enums\ErrorCode;
use App\Models\Merchant;
use App\Enums\HeaderType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ApiHeaderMiddleware
{
    protected $merchant_cache_ttl = 1;

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {

        $merchant_uuid = $request->header('x-merchant-uuid');

        $api_key = $request->header('x-api-key');

        !$merchant_uuid && __error("Missing x-merchant-uuid header", ErrorCode::MISSING_HEADER, 400);

        !$api_key && __error("Missing x-api-key header", ErrorCode::MISSING_HEADER, 400);

        $merchant = $this->getMerchant($merchant_uuid);

        $validApiKey = isProductionInstance() ? $merchant->live_key : $merchant->test_key;

        if ($api_key === $validApiKey) {
            return $next($request);
        }

        __error("Invalid Credentials", ErrorCode::INVALID_CREDENTIALS, 400);
    }

    private function getMerchant($merchant_uuid): Merchant
    {
        return Cache::remember($merchant_uuid, $this->merchant_cache_ttl, function () use ($merchant_uuid) {

            return Merchant::getMerchant($merchant_uuid);
        });
    }
}
