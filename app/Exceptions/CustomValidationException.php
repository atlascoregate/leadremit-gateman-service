<?php

namespace App\Exceptions;

use Exception;
use App\Enums\ErrorCode;
use App\Traits\HttpResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class CustomValidationException extends ValidationException
{
    use HttpResponseTrait;

    /**
     * @param $request
     * @return JsonResponse
     */
    public function render($request): JsonResponse
    {
        return $this->error($this->validator->errors()->first(), ErrorCode::INPUT_VALIDATION, 422);
    }
}
