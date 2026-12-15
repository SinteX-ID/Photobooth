<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class HealthController
{
    public function show(): JsonResponse
    {
        return ApiResponse::ok(['status' => 'ok']);
    }
}
