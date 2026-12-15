<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\FrameResource;
use App\Models\Frame;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class FrameController
{
    public function index(): JsonResponse
    {
        $frames = Frame::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return ApiResponse::ok(FrameResource::collection($frames)->resolve());
    }
}
