<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Voucher;
use App\Support\SessionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class VoucherRedemptionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/vouchers/redeem';

    protected function setUp(): void
    {
        parent::setUp();

        // Rate limit counters live in the cache; start every test clean.
        Cache::flush();

        Setting::put('require_voucher', 1);
    }

    public function test_a_valid_code_is_reserved_and_returns_a_token(): void
    {
        $voucher = Voucher::factory()->create(['code' => 'ABCD2345']);

        $response = $this->postJson(self::ENDPOINT, ['code' => 'abcd2345']);

        $response->assertOk();
        $response->assertJsonPath('ok', true);
        $response->assertJsonPath('data.purpose', SessionToken::PURPOSE_VOUCHER);
        $response->assertJsonPath('data.expires_in', SessionToken::TTL_VOUCHER);

        $token = $response->json('data.token');
        $this->assertIsString($token);
        $this->assertNotSame('', $token);

        $claims = SessionToken::parse($token, SessionToken::PURPOSE_VOUCHER);
        $this->assertSame($voucher->id, $claims['vid']);

        $voucher->refresh();
        $this->assertNotNull($voucher->used_at);
        $this->assertNull($voucher->session_id);
    }

    public function test_a_code_can_only_be_redeemed_once(): void
    {
        $voucher = Voucher::factory()->create(['code' => 'ABCD2345']);

        $this->postJson(self::ENDPOINT, ['code' => 'ABCD2345'])->assertOk();

        $usedAt = $voucher->refresh()->used_at;
        $this->assertNotNull($usedAt);

        $second = $this->postJson(self::ENDPOINT, ['code' => 'ABCD2345']);

        $second->assertStatus(422);
        $second->assertJsonPath('ok', false);
        $this->assertArrayHasKey('code', $second->json('error.fields'));
        $this->assertArrayNotHasKey('data', $second->json());

        // The first reservation is untouched.
        $this->assertTrue($voucher->refresh()->used_at->equalTo($usedAt));
    }

    public function test_an_unknown_code_is_rejected(): void
    {
        $response = $this->postJson(self::ENDPOINT, ['code' => 'ZZZZ2345']);

        $response->assertStatus(422);
        $this->assertArrayHasKey('code', $response->json('error.fields'));
    }

    public function test_the_code_format_is_validated(): void
    {
        $this->postJson(self::ENDPOINT, ['code' => 'ABC'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');

        // 0 and 1 are not part of the printed alphabet.
        $this->postJson(self::ENDPOINT, ['code' => 'ABCD0001'])
            ->assertStatus(422);
    }

    public function test_redeeming_is_refused_when_vouchers_are_off(): void
    {
        Setting::put('require_voucher', 0);
        Voucher::factory()->create(['code' => 'ABCD2345']);

        $response = $this->postJson(self::ENDPOINT, ['code' => 'ABCD2345']);

        $response->assertStatus(422);
        $this->assertStringContainsString('tidak sedang memakai', (string) $response->json('error.fields.code.0'));
    }

    public function test_redeeming_is_rate_limited_per_minute(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->postJson(self::ENDPOINT, ['code' => 'ZZZZ2345'])->assertStatus(422);
        }

        $response = $this->postJson(self::ENDPOINT, ['code' => 'ZZZZ2345']);

        $response->assertStatus(429);
        $response->assertJsonPath('error.code', 'too_many_requests');
    }
}
