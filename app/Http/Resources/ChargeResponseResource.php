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
        $secure = $this->secure_3ds ?? [];

        return [
            'status'      => $this->status,
            'reference'   => $this->reference,
            'message'     => $this->message,
            $this->mergeWhen(!empty($secure), ["secure_3ds" => new Secure3DsResource((object) $secure)]),
            'environment' => currentEnvironment(),

        ];
    }
}
