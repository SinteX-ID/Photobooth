<?php

namespace App\Http\Requests;

use App\Rules\FrameOverlay;
use Illuminate\Foundation\Http\FormRequest;

class StoreFrameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'photo_mode' => ['required', 'in:4,8,both'],
            'overlay' => ['required', 'file', 'mimes:png', 'max:4096', new FrameOverlay],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama frame wajib diisi.',
            'name.max' => 'Nama frame maksimal 60 karakter.',
            'photo_mode.required' => 'Pilih mode foto untuk frame ini.',
            'photo_mode.in' => 'Mode foto harus 4, 8, atau keduanya.',
            'overlay.required' => 'Overlay PNG wajib diunggah.',
            'overlay.file' => 'Overlay harus berupa file yang valid.',
            'overlay.mimes' => 'Overlay harus berupa file PNG.',
            'overlay.max' => 'Ukuran overlay maksimal 4 MB.',
        ];
    }
}
