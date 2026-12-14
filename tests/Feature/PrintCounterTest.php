<?php

namespace Tests\Feature;

use App\Models\BoothSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PrintCounterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The container env forces the file cache store, which outlives the
        // per-test application instance; clear it so rate limits never leak.
        Cache::flush();
    }

    private function boothSession(array $attributes = []): BoothSession
    {
        return BoothSession::factory()->create($attributes);
    }

    private function endpoint(BoothSession $session): string
    {
        return '/api/v1/booth-sessions/'.$session->code.'/print';
    }

    public function test_print_endpoint_adds_copies_to_print_count(): void
    {
        $session = $this->boothSession(['print_count' => 2]);

        $this->postJson($this->endpoint($session), ['copies' => 3])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.code', $session->code)
            ->assertJsonPath('data.copies', 3)
            ->assertJsonPath('data.print_count', 5);

        $this->assertSame(5, $session->refresh()->print_count);
    }

    public function test_print_endpoint_defaults_to_one_copy(): void
    {
        $session = $this->boothSession(['print_count' => 0]);

        $this->postJson($this->endpoint($session))
            ->assertOk()
            ->assertJsonPath('data.copies', 1)
            ->assertJsonPath('data.print_count', 1);

        $this->assertSame(1, $session->refresh()->print_count);
    }

    public function test_print_endpoint_rejects_copies_outside_range(): void
    {
        $session = $this->boothSession(['print_count' => 2]);

        foreach ([0, 5, 'dua'] as $copies) {
            $this->postJson($this->endpoint($session), ['copies' => $copies])
                ->assertStatus(422)
                ->assertJsonPath('ok', false)
                ->assertJsonPath('error.code', 'validation_error')
                ->assertJsonStructure(['error' => ['fields' => ['copies']]]);
        }

        $this->assertSame(2, $session->refresh()->print_count);
    }

    public function test_print_endpoint_returns_not_found_for_unknown_code(): void
    {
        $this->postJson('/api/v1/booth-sessions/tidakada1234/print')
            ->assertStatus(404)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_print_endpoint_rejects_expired_session(): void
    {
        $session = BoothSession::factory()->expired()->create(['print_count' => 4]);

        $this->postJson($this->endpoint($session), ['copies' => 2])
            ->assertStatus(410)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'expired');

        $this->assertSame(4, $session->refresh()->print_count);
    }

    public function test_print_endpoint_normalizes_code_case(): void
    {
        $session = $this->boothSession(['print_count' => 0]);

        $this->postJson('/api/v1/booth-sessions/'.strtoupper($session->code).'/print', ['copies' => 1])
            ->assertOk()
            ->assertJsonPath('data.print_count', 1);
    }
}
