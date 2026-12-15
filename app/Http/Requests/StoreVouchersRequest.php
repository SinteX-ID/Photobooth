<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVouchersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_admin === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'count' => ['required', 'integer', 'between:1,100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'count.required' => 'Jumlah voucher wajib diisi.',
            'count.integer' => 'Jumlah voucher harus berupa angka.',
            'count.between' => 'Jumlah voucher harus antara 1 dan 100 per sekali buat.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'count' => 'jumlah voucher',
        ];
    }
}
