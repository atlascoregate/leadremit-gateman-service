<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Log;

class RedirectAuthResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $this->token ?? null;
        
        $md = $this->md ?? null;

        return [
            'url'   => $this->url ?? null,
            'token' => $token,
            'md'    => $md,
            'body'  => $this->generateHtmlBody($this->url, $token, $md)
        ];
    }

    protected function generateHtmlBody($url, $token, $md): string
    {
        $method = ($token == null || $md == null) ? "GET" : "POST";

        $html = "<body onload=\"form1.submit()\">";

        $html .= sprintf("<form id=\"form1\" action=\"%s\" method=\"%s\">", $url, $method);

        if ($token) {
            $html .= sprintf("<input name=\"JWT\" value=\"%s\">", $token);
        }

        if ($md) {
            $html .= sprintf("<input name=\"MD\" value=\"%s\">", $md);
        }

        $html .= "</form></body>";

        return $html;
    }
}
