<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\StoreBoothSessionRequest;
use App\Http\Resources\BoothSessionResource;
use App\Models\BoothSession;
use App\Services\BoothSessionStorage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BoothSessionController
{
    public function store(StoreBoothSessionRequest $request, BoothSessionStorage $storage): JsonResponse
    {
        $data = $request->safe()->only(['photo_mode', 'frame_id', 'device_id', 'voucher_code']);
        $data['access'] = $request->accessClaims();

        $session = $storage->store(
            $request->file('photo'),
            $request->file('video'),
            $data,
        );

        return ApiResponse::ok(
            (new BoothSessionResource($session))->resolve($request),
            201,
        );
    }

    public function recordPrint(Request $request, string $code): JsonResponse
    {
        $validated = $request->validate([
            'copies' => ['nullable', 'integer', 'between:1,4'],
        ], [
            'copies.integer' => 'Jumlah salinan harus berupa angka.',
            'copies.between' => 'Jumlah salinan harus antara 1 dan 4.',
        ]);

        $copies = (int) ($validated['copies'] ?? 1);
        $normalized = strtolower(trim($code));

        $session = $normalized !== '' && strlen($normalized) <= 32
            ? BoothSession::query()->where('code', $normalized)->first()
            : null;

        if ($session === null) {
            return ApiResponse::error('not_found', 'Sesi tidak ditemukan.', 404);
        }

        if ($session->expires_at === null || $session->expires_at->isPast()) {
            return ApiResponse::error('expired', 'Sesi sudah kedaluwarsa.', 410);
        }

        // print_count counts printed sheets, not print jobs.
        $session->increment('print_count', $copies);

        return ApiResponse::ok([
            'code' => $session->code,
            'copies' => $copies,
            'print_count' => $session->print_count,
        ]);
    }
}
