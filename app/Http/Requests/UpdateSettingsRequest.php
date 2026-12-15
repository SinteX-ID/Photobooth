<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    protected function prepareForValidation(): void
    {
        $businessName = $this->input('business_name');
        $baseUrl = $this->input('public_base_url');
        $pin = $this->input('operator_pin');

        $this->merge([
            'business_name' => is_string($businessName) ? trim($businessName) : $businessName,
            'public_base_url' => is_string($baseUrl) && trim($baseUrl) !== ''
                ? trim($baseUrl)
                : null,
            'operator_pin' => is_string($pin) && trim($pin) !== '' ? trim($pin) : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:80'],
            'countdown_seconds' => ['required', 'integer', 'between:1,10'],
            'retention_days' => ['required', 'integer', 'between:1,90'],
            'video_enabled' => ['required', 'boolean'],
            'video_max_seconds' => ['required', 'integer', 'between:1,15'],
            'video_audio' => ['required', 'boolean'],
            'public_base_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'print_copies_default' => ['required', 'integer', 'between:1,4'],
            'print_two_up' => ['required', 'boolean'],
            'review_before_print' => ['required', 'boolean'],
            'require_voucher' => ['required', 'boolean'],
            'operator_pin' => ['nullable', 'digits_between:4,8', 'confirmed'],
            'operator_pin_remove' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'logo_remove' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'business_name.required' => 'Nama usaha wajib diisi.',
            'business_name.max' => 'Nama usaha maksimal 80 karakter.',
            'countdown_seconds.required' => 'Hitung mundur wajib diisi.',
            'countdown_seconds.between' => 'Hitung mundur harus antara 1 dan 10 detik.',
            'retention_days.required' => 'Masa simpan wajib diisi.',
            'retention_days.between' => 'Masa simpan harus antara 1 dan 90 hari.',
            'video_max_seconds.between' => 'Durasi video harus antara 1 dan 15 detik.',
            'public_base_url.url' => 'Alamat publik harus diawali http:// atau https://.',
            'public_base_url.max' => 'Alamat publik maksimal 255 karakter.',
            'print_copies_default.between' => 'Jumlah salinan cetak harus antara 1 dan 4.',
            'operator_pin.digits_between' => 'PIN operator harus 4 sampai 8 angka.',
            'operator_pin.confirmed' => 'Konfirmasi PIN tidak sama.',
            'logo.image' => 'Logo harus berupa gambar.',
            'logo.mimes' => 'Logo harus berupa PNG, JPG, atau WebP.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
        ];
    }
}
