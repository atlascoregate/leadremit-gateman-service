<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AvailabilityController extends Controller
{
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
    public function __invoke(Request $request): JsonResponse
    {
    
        $client_response = [
            
        ];

        return $this->ok('Request successful', $client_response);

    }
}
