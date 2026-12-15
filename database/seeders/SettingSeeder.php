<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'countdown_seconds' => '3',
            'retention_days' => '7',
            'business_name' => 'Nama Usaha',
            'video_enabled' => '1',
            'video_max_seconds' => '15',
            'video_audio' => '0',
            'require_voucher' => '0',
            'operator_pin_hash' => null,
            'public_base_url' => '',
            'print_copies_default' => '1',
            'print_two_up' => '0',
            'review_before_print' => '0',
            'logo_path' => null,
        ];

        foreach ($settings as $key => $value) {
            Setting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }
    }
}
