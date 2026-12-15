<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Voucher lifecycle. Redeeming reserves a code (used_at) atomically; the upload
 * later attaches the redeemed token to exactly one session (session_id).
 */
class VoucherService
{
    /**
     * Reserve one code for the next session.
     *
     * @throws ValidationException when vouchers are off, the code is unknown or
     *                             the code was already redeemed.
     */
    public function redeem(string $code): Voucher
    {
        if ((int) Setting::get('require_voucher', 0) !== 1) {
            throw ValidationException::withMessages([
                'code' => 'Booth ini tidak sedang memakai kode voucher.',
            ]);
        }

        $normalized = strtoupper(trim($code));

        return DB::transaction(function () use ($normalized): Voucher {
            // Single atomic UPDATE: two concurrent redeems can never both win.
            $affected = Voucher::query()
                ->where('code', $normalized)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            $voucher = Voucher::query()->where('code', $normalized)->first();

            if ($affected !== 1 || $voucher === null) {
                // One message for unknown and already-used codes: no oracle.
                throw ValidationException::withMessages([
                    'code' => 'Kode voucher tidak valid atau sudah dipakai.',
                ]);
            }

            return $voucher;
        });
    }
}
