<?php

namespace Database\Factories;

use App\Models\Voucher;
use App\Services\VoucherCodeGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    protected $model = Voucher::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            // Real codes are 8 characters from the printable alphabet.
            'code' => VoucherCodeGenerator::makeCode(),
            'used_at' => null,
            'session_id' => null,
        ];
    }

    public function used(): static
    {
        return $this->state(fn () => ['used_at' => now()]);
    }
}
