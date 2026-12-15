<?php

namespace App\Http\Resources;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BoothSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $baseUrl = rtrim((string) Setting::get('public_base_url', ''), '/');

        if ($baseUrl === '') {
            $baseUrl = rtrim(url('/'), '/');
        }

        return [
            'code' => $this->code,
            'download_url' => $baseUrl.'/d/'.$this->code,
            'expires_at' => $this->expires_at?->toIso8601String(),
            // Videos are stored exactly as recorded by the browser, so a stored
            // file is immediately downloadable (no server-side conversion).
            'video_status' => $this->video_path !== null ? 'ready' : 'none',
        ];
    }
}
