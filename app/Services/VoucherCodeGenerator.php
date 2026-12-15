<?php

namespace App\Services;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Generates printable voucher codes. The alphabet leaves out 0/O and 1/I so a
 * code can be read from a printout without guessing.
 */
class VoucherCodeGenerator
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const LENGTH = 8;

    /** Retries per code when the random value already exists. */
    private const MAX_ATTEMPTS = 5;

    /**
     * @return Collection<int, Voucher>
     */
    public function generate(int $count): Collection
    {
        return DB::transaction(function () use ($count): Collection {
            $vouchers = new Collection;

            for ($i = 0; $i < $count; $i++) {
                $vouchers->push(Voucher::query()->create([
                    'code' => $this->uniqueCode(),
                ]));
            }

            return $vouchers;
        });
    }

    private function uniqueCode(): string
    {
        // 32^8 possibilities; the existence check only makes a collision a
        // non-issue rather than relying on the unique index to throw.
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $code = self::makeCode();

            if (! Voucher::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Gagal membuat kode voucher unik.');
    }

    /** One random code in the printable alphabet. */
    public static function makeCode(): string
    {
        $alphabet = self::ALPHABET;
        $max = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }
}
