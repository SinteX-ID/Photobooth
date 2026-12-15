<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeleteVouchersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct', 'exists:vouchers,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ids.required' => 'Pilih minimal satu voucher yang ingin dihapus.',
            'ids.min' => 'Pilih minimal satu voucher yang ingin dihapus.',
            'ids.max' => 'Maksimal 200 voucher per sekali hapus.',
            'ids.*.exists' => 'Ada voucher yang sudah dihapus. Muat ulang halaman.',
        ];
    }
}
