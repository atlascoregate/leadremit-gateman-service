<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\GetProviderRequest;
use App\Traits\HttpResponseTrait;
use Illuminate\Support\Facades\Log;

class ProviderController extends Controller
{
    use HttpResponseTrait;

    /**
     * Fetch provider to handle card processing for bin
     * 
     * @param App\Http\Requests\GetProviderRequest $request
     * 
     * @return Illuminate\Http\JsonResponse
     */
    public function __invoke(GetProviderRequest $request): JsonResponse
    {
        Log::info(sprintf("Querying provider for BIN: %s", $request->bin));

        $factory = new ProviderFactory();

        $factory = $factory->resolve($request->bin, $request->amount / 100);

        $handlerInstance = $factory->getResolvedClassInstance();

        $handlerName = $handlerInstance->getProviderName();

        Log::info(sprintf("Provider resolved as %s", $handlerName));

        return $this->ok("Provider Query", [
            "provider" => $handlerName
        ]);
    }
}
