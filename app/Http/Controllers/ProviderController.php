<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Factory\ProviderFactory;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\GetProviderRequest;
use App\Traits\HttpResponseTrait;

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

        $factory = new ProviderFactory();

        $factory = $factory->resolve($request->bin, $request->amount / 100);

        $handlerInstance = $factory->getResolvedClassInstance();

        $handlerName = $handlerInstance->getProviderName();

        return $this->ok("Provider Query", [
            "provider" => $handlerName
        ]);
    }
}
