<?php

namespace App\Http\Controllers;

use App\Http\Requests\AvailabilityRequest;
use App\Traits\DcrHelperTrait;
use App\Traits\ProvidersTrait;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
    use DcrHelperTrait, ProvidersTrait;

    public function __construct()
    {
        $this->middleware('api.header');
    }

    /**
     * Checks for service availability
     * 
     * @param ChargeCardRequest $request
     * 
     * @return JsonResponse
     */
    public function __invoke(AvailabilityRequest $request): JsonResponse
    {
        $binData = $this->fetchBinData($request->bin);

        if (is_null($binData) || !$this->isSupportedIssuer($binData)) {
            $clientResponse = [
                'available' => false
            ];
        } else {
            $clientResponse = [
                'available' => true
            ];
        }

        return $this->ok('Request successful', $clientResponse);
    }

    private function isSupportedIssuer($binData): bool
    {
        $issuer = $this->mapToSupportedIssuerFormat($binData['card_issuer'], true);
        return $issuer && $this->resolveFromProvider($issuer, true);
    }
}
