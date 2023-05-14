<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Exceptions\CustomValidationException;
use Illuminate\Contracts\Validation\Validator;

class ChargeCardRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'metadata' => json_encode($this->metadata)
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'merchant_uuid' => ['required', 'uuid'],
            'reference'     => ['required', 'string', 'min:10', 'max:60'],
            'amount'        => ['required', 'numeric', 'gt:0'],
            'cbn_code'      => ['required', 'string'],
            'pan'           => ['required', 'numeric'],
            'narration'     => ['required', 'string'],
            'cvv'           => ['required', 'numeric'],
            'expiry_month'  => ['required'],
            'expiry_year'   => ['required'],
            'metadata'      => ['nullable', 'json']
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
