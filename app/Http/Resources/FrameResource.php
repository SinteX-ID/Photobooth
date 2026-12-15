<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FrameResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'overlay_url' => $this->overlay_path ? url($this->overlay_path) : null,
            'thumb_url' => $this->thumb_path ? url($this->thumb_path) : null,
            'layout' => $this->layout_json,
            'photo_mode' => $this->photo_mode,
        ];
    }
}
