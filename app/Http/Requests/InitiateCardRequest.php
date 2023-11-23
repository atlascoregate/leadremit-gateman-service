<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Exceptions\CustomValidationException;
use Illuminate\Contracts\Validation\Validator;

class InitiateCardRequest extends FormRequest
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
            'metadata'           => json_encode($this->metadata),
            'device_information' => $this->device_information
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
            'reference'          => ['required', 'string', 'min:10', 'max:60'],
            'amount'             => ['required', 'numeric', 'gt:0'],
            'pan'                => ['required', 'numeric'],
            'currency'           => ['required'],
            'cvv'                => ['required', 'numeric'],
            'expiry_month'       => ['required'],
            'expiry_year'        => ['required'],
            'metadata'           => ['nullable', 'json'],
            'narration'          => ['nullable', 'string'],
            'device_information' => ['required', 'json'],
            'merchant_customer'  => ['nullable', 'string'],
            'callback_url'       => ['sometimes','required', 'url']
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
