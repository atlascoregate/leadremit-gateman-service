<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChargeResponseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $redirect_auth = $this->require_auth ?? [];

        return [
            'status'      => $this->status,
            'reference'   => $this->reference,
            // 'message'     => $this->message,
            $this->mergeWhen(!empty($redirect_auth), ["redirect_auth_data" => new RedirectAuthResource((object) $redirect_auth)]),
            'environment' => currentEnvironment(),

        ];
    }
}
