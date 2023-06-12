<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MerchantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'merchant_id' => $this->uuid,
            'name'        => $this->name,
            'email'       => $this->email,
            'bvn'         => $this->bvn,
            'test_key'    => $this->test_key,
            'live_key'    => $this->live_key,
            'created'     => $this->created_at
        ];
    }
}
