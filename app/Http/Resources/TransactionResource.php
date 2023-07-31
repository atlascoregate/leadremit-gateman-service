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
            'status'          => TransactionStatus::getTextValue($this->status),
            'amount'          => $this->toBaseUnit(CurrencyType::NIGERIA, $this->amount),
            'reference'       => $this->merchant_reference,
            'channel'         => $this->provider,
            'gateway_message' => $this->error_message,
            'card'     => [
                'bin'          => $this->bin,
                'last4'        => $this->last4,
                'expiry_month' => $this->expiry_month,
                'expiry_year'  => $this->expiry_year
            ],
            'auth' => [
                'requires_otp_confirmation' => boolval($this->requires_otp_confirmation),
                'requires_pin'              => boolval($this->requires_pin),
            ],
            'metadata'    => (object) json_decode($this->metadata),
            'environment' => currentEnvironment(),
            'created'     => $this->created_at,
        ];
    }
}
