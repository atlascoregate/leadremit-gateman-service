<?php

namespace App\Http\Resources;

use App\Traits\MoneyTrait;
use App\Enums\CurrencyType;
use Illuminate\Http\Request;
use App\Enums\ResponseStatus;
use App\Enums\TransactionType;
use App\Enums\TransactionStatus;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    use MoneyTrait;
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'status' => TransactionStatus::getTextValue($this->status),
            'amount' => $this->toBaseUnit(CurrencyType::NIGERIA, $this->amount),
            'reference' => $this->merchant_reference,
            'requires_confirmation' => boolval($this->requires_confirmation),
            'provider' => $this->provider,
            'provider_cbn_code' => $this->provider_cbn_code,
            'card'     => [
                'bin'   => $this->bin,
                'last4' => $this->last4,
                'expiry_month' => $this->expiry_month,
                'expiry_year' => $this->expiry_year,
                'authorization_token' => $this->authorization_token
            ],
            'metadata' => (object) json_decode($this->metadata),
            'created' => $this->created_at
        ];
    }
}
