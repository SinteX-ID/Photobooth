<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOperatorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $pin = $this->input('pin');

        $this->merge([
            'pin' => is_string($pin) ? trim($pin) : $pin,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'digits_between:4,8'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'pin.required' => 'PIN operator wajib diisi.',
            'pin.digits_between' => 'PIN operator harus 4 sampai 8 angka.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'pin' => 'PIN operator',
        ];
    }
}
