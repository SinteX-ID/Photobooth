<?php

namespace App\Http\Requests;

use App\Services\VoucherCodeGenerator;
use Illuminate\Foundation\Http\FormRequest;

class RedeemVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        $this->merge([
            'code' => is_string($code) ? strtoupper(trim($code)) : $code,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'size:'.VoucherCodeGenerator::LENGTH,
                'regex:/^['.VoucherCodeGenerator::ALPHABET.']+$/',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.size' => 'Kode voucher harus 8 karakter.',
            'code.regex' => 'Kode voucher hanya berisi huruf dan angka yang tertera di kartu.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'code' => 'kode voucher',
        ];
    }
}
