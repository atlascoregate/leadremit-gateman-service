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
            'status'          => $this->status,
            'reference'       => $this->merchant_reference,
            'amount'          => $this->amount,
            'channel'         => $this->provider,
            'gateway_message' => $this->gateway_message,
            'expecting'       => $this->expecting,
            'merchant'        => [
                "id"   => strval($this->merchant->merchant_id),
                "name" => $this->merchant->name,
            ],
            'card'     => [
                'bin'          => $this->bin,
                'last4'        => $this->last4,
                'expiry_month' => $this->expiry_month,
                'expiry_year'  => $this->expiry_year
            ],
            'refund'   => [],
            'metadata'    => (object) json_decode($this->metadata),
            'environment' => currentEnvironment(),
            'retrieval_reference_number' => $this->retrieval_reference_number,
            'stan' => $this->stan,
            'created'     => $this->created_at,
        ];
    }
}
