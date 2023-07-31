<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;

trait HttpResponseTrait
{

    /**
     * @param string $message
     * @param array $data
     * @return JsonResponse
     */
    public function ok($message, $data = []): JsonResponse
    {
        $body = [
            'status'  => true,
            'message' => $message
        ];

        if (!empty($data)) {
            $body = array_merge($body, ['data' => $data]);
        };

        return response()->json($body);
    }

    /**
     * @param string $message
     * @param string $error_code
     * @param int $status_code
     * @return JsonResponse
     */
    public function nokTransaction($message, $data, $status_code = 200): JsonResponse
    {
        return response()->json(
            [
                "status"  => false,
                "message" => $message,
                "data"    => $data
            ],
            $status_code
        );
    }


    /**
     * @param string $message
     * @param string $error_code
     * @param int $status_code
     * @return JsonResponse
     */
    public function error($message, $error_code, $status_code = 400): JsonResponse
    {
        return response()->json(
            [
                "status"  => false,
                "message" => $message,
                "code"    => $error_code
            ],
            $status_code
        );
    }
}
