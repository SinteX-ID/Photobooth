<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Setting;
use App\Support\ApiResponse;
use App\Support\PublicAsset;
use Illuminate\Http\JsonResponse;

class SettingController
{
    public function index(): JsonResponse
    {
        $defaults = [
            'countdown_seconds' => 3,
            'retention_days' => 7,
            'business_name' => 'Nama Usaha',
            'video_enabled' => 1,
            'video_max_seconds' => 15,
            'video_audio' => 0,
            'public_base_url' => '',
            'print_copies_default' => 1,
            'print_two_up' => 0,
            'review_before_print' => 0,
            'require_voucher' => 0,
        ];

        $data = [];
        foreach (array_keys($defaults) as $key) {
            $data[$key] = Setting::get($key, $defaults[$key]);
        }

        return ApiResponse::ok([
            'countdown_seconds' => (int) ($data['countdown_seconds'] ?? 3),
            'retention_days' => max(1, (int) ($data['retention_days'] ?? 7)),
            'business_name' => (string) ($data['business_name'] ?? 'Nama Usaha'),
            'video_enabled' => (bool) ((int) ($data['video_enabled'] ?? 1)),
            'video_max_seconds' => min(15, max(1, (int) ($data['video_max_seconds'] ?? 15))),
            'video_audio' => (bool) ((int) ($data['video_audio'] ?? 0)),
            'public_base_url' => (string) ($data['public_base_url'] ?? ''),
            'print_copies_default' => max(1, min(4, (int) ($data['print_copies_default'] ?? 1))),
            'print_two_up' => (bool) ((int) ($data['print_two_up'] ?? 0)),
            'review_before_print' => (bool) ((int) ($data['review_before_print'] ?? 0)),
            'require_voucher' => (bool) ((int) ($data['require_voucher'] ?? 0)),
            'logo_url' => PublicAsset::url(Setting::get('logo_path')),
        ]);
    }
}
