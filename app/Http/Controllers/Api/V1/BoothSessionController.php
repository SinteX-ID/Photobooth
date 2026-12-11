<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\StoreBoothSessionRequest;
use App\Http\Resources\BoothSessionResource;
use App\Services\BoothSessionStorage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class BoothSessionController
{
    public function store(StoreBoothSessionRequest $request, BoothSessionStorage $storage): JsonResponse
    {
        $session = $storage->store(
            $request->file('photo'),
            $request->file('video'),
            $request->safe()->only(['photo_mode', 'frame_id', 'device_id', 'voucher_code']),
        );

        return ApiResponse::ok(
            (new BoothSessionResource($session))->resolve($request),
            201,
        );
    }
}
