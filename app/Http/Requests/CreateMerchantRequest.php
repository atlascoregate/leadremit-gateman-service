<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Exceptions\CustomValidationException;
use Illuminate\Contracts\Validation\Validator;

class CreateMerchantRequest extends FormRequest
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
            "name"  => ["required"],
            "email" => ["required", "email", "unique:merchants,email"],
            "bvn"   => ["required", "unique:merchants,bvn"]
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
