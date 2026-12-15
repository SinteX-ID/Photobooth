<?php

namespace App\Http\Requests;

use App\Models\Setting;
use App\Support\SessionToken;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBoothSessionRequest extends FormRequest
{
    /** @var array<string, list<string>> */
    private const ALLOWED_MIME_TYPES = [
        'photo' => ['image/jpeg', 'image/png'],
        'video' => ['video/mp4', 'video/webm', 'video/quicktime'],
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // 8 MB photo, 20 MB video (values are KB). A normal recording is
            // ~4 MB (15 s at ~2 Mbps), so 20 MB is only a safety ceiling.
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png', 'max:8192'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime', 'max:20480'],
            'photo_mode' => ['required', 'integer', 'in:4,8'],
            'frame_id' => ['required', 'integer', 'exists:frames,id'],
            'device_id' => ['nullable', 'string', 'max:50'],
            // Token issued by /vouchers/redeem or /operator/verify. Required by
            // the access check below when vouchers are on.
            'access_token' => ['nullable', 'string', 'max:1024'],
            'voucher_code' => [
                'nullable',
                'string',
                'max:32',
                // Legacy v1 field: only required when vouchers are on and the
                // client did not send a token instead.
                Rule::requiredIf(fn (): bool => (int) Setting::get('require_voucher', 0) === 1
                    && trim((string) $this->input('access_token')) === ''),
            ],
        ];
    }

    /**
     * Real MIME check with finfo on top of the Laravel rules.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->assertRealMimeType($validator, 'photo');
                $this->assertRealMimeType($validator, 'video');
                $this->assertAccessToken($validator);
            },
        ];
    }

    /**
     * Parsed access-token claims. Validated in after(), so the controller and
     * the storage service can trust a non-null result.
     *
     * @return array<string, mixed>|null
     */
    public function accessClaims(): ?array
    {
        $token = trim((string) $this->input('access_token'));

        if ($token === '') {
            return null;
        }

        return SessionToken::parse($token, SessionToken::PURPOSE_VOUCHER)
            ?? SessionToken::parse($token, SessionToken::PURPOSE_OPERATOR);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'Foto wajib diunggah.',
            'photo.image' => 'File foto harus berupa gambar.',
            'photo.mimes' => 'Foto harus berformat JPEG atau PNG.',
            'photo.max' => 'Ukuran foto maksimal 8 MB.',
            'video.mimetypes' => 'Video harus berformat MP4, WebM, atau MOV.',
            'video.max' => 'Ukuran video maksimal 20 MB. Coba rekam lebih pendek.',
            'photo_mode.in' => 'Jumlah foto harus 4 atau 8.',
            'frame_id.exists' => 'Frame yang dipilih tidak tersedia.',
            'voucher_code.required' => 'Kode voucher wajib diisi.',
            'access_token.string' => 'Token akses tidak valid.',
            'access_token.max' => 'Token akses terlalu panjang.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'photo' => 'foto',
            'video' => 'video',
            'photo_mode' => 'jumlah foto',
            'frame_id' => 'frame',
            'device_id' => 'perangkat',
            'voucher_code' => 'kode voucher',
            'access_token' => 'token akses',
        ];
    }

    private function assertAccessToken(Validator $validator): void
    {
        // Without vouchers the kiosk never sends a token; ignore a stale one so
        // the flow stays exactly as before.
        if ((int) Setting::get('require_voucher', 0) !== 1) {
            return;
        }

        $token = trim((string) $this->input('access_token'));

        if ($token === '') {
            return;
        }

        if ($this->accessClaims() === null) {
            $validator->errors()->add(
                'access_token',
                'Sesi tidak valid atau sudah kedaluwarsa. Masukkan ulang kode voucher atau PIN operator.',
            );
        }
    }

    private function assertRealMimeType(Validator $validator, string $field): void
    {
        $file = $this->file($field);

        if ($file === null || ! $file->isValid()) {
            return;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        if (! in_array($mimeType, self::ALLOWED_MIME_TYPES[$field], true)) {
            $validator->errors()->add(
                $field,
                $field === 'photo'
                    ? 'Isi file foto bukan JPEG atau PNG yang valid.'
                    : 'Isi file video bukan MP4, WebM, atau MOV yang valid.',
            );
        }
    }
}
