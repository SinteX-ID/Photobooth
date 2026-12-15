<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\SessionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OperatorVerifyTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/operator/verify';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        Setting::put('operator_pin_hash', Hash::make('4321'));
    }

    public function test_the_correct_pin_returns_an_operator_token(): void
    {
        $response = $this->postJson(self::ENDPOINT, ['pin' => '4321']);

        $response->assertOk();
        $response->assertJsonPath('data.purpose', SessionToken::PURPOSE_OPERATOR);
        $response->assertJsonPath('data.expires_in', SessionToken::TTL_OPERATOR);

        $claims = SessionToken::parse($response->json('data.token'), SessionToken::PURPOSE_OPERATOR);
        $this->assertSame(SessionToken::PURPOSE_OPERATOR, $claims['purpose']);
    }

    public function test_a_wrong_pin_is_rejected_without_a_token(): void
    {
        $response = $this->postJson(self::ENDPOINT, ['pin' => '9999']);

        $response->assertStatus(422);
        $response->assertJsonPath('ok', false);
        $response->assertJsonPath('error.code', 'invalid_pin');
        $this->assertArrayHasKey('pin', $response->json('error.fields'));
        $this->assertArrayNotHasKey('data', $response->json());
    }

    public function test_operator_mode_is_unavailable_until_a_pin_is_configured(): void
    {
        Setting::put('operator_pin_hash', null);

        $response = $this->postJson(self::ENDPOINT, ['pin' => '4321']);

        $response->assertStatus(403);
        $response->assertJsonPath('error.code', 'operator_unavailable');
    }

    public function test_the_pin_format_is_validated(): void
    {
        $this->postJson(self::ENDPOINT, ['pin' => '12'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');

        $this->postJson(self::ENDPOINT, ['pin' => 'abcd'])
            ->assertStatus(422);
    }

    public function test_the_stored_hash_never_appears_in_a_response(): void
    {
        $hash = (string) Setting::get('operator_pin_hash', '');

        $response = $this->postJson(self::ENDPOINT, ['pin' => '4321']);

        $response->assertOk();
        $this->assertStringNotContainsString($hash, $response->getContent());
        $this->assertStringNotContainsString('operator_pin_hash', $response->getContent());
    }

    public function test_verifying_is_rate_limited_per_minute(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson(self::ENDPOINT, ['pin' => '9999'])->assertStatus(422);
        }

        $response = $this->postJson(self::ENDPOINT, ['pin' => '4321']);

        $response->assertStatus(429);
        $response->assertJsonPath('error.code', 'too_many_requests');
    }
}
