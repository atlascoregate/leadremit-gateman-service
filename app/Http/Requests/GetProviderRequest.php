<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Exceptions\CustomValidationException;
use Illuminate\Contracts\Validation\Validator;

class GetProviderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            "bin" => ["required", "numeric", "digits:6"],
            "amount" => ["required", "numeric", "gt:0"]
        ];
    }

    /**
     * @param Validator $validator
     * @return void
     * @throws CustomValidationException
     */
    public function failedValidation(Validator $validator)
    {
        throw new CustomValidationException($validator);
    }
}
