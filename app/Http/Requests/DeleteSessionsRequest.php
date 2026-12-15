<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeleteSessionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'distinct', 'exists:booth_sessions,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ids.required' => 'Pilih minimal satu sesi yang ingin dihapus.',
            'ids.array' => 'Pilihan sesi tidak valid.',
            'ids.min' => 'Pilih minimal satu sesi yang ingin dihapus.',
            'ids.max' => 'Maksimal 100 sesi per sekali hapus.',
            'ids.*.exists' => 'Ada sesi yang sudah dihapus. Muat ulang halaman.',
        ];
    }
}
