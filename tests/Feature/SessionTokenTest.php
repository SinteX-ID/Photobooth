<?php

namespace Tests\Feature;

use App\Support\SessionToken;
use Tests\TestCase;

class SessionTokenTest extends TestCase
{
    public function test_round_trip_returns_the_claims(): void
    {
        $token = SessionToken::issue(SessionToken::PURPOSE_VOUCHER, ['vid' => 42], SessionToken::TTL_VOUCHER);

        $claims = SessionToken::parse($token, SessionToken::PURPOSE_VOUCHER);

        $this->assertIsArray($claims);
        $this->assertSame(SessionToken::PURPOSE_VOUCHER, $claims['purpose']);
        $this->assertSame(42, $claims['vid']);
        $this->assertGreaterThan(now()->getTimestamp(), $claims['exp']);
    }

    public function test_a_token_cannot_be_used_for_another_purpose(): void
    {
        $token = SessionToken::issue(SessionToken::PURPOSE_VOUCHER, ['vid' => 7]);

        $this->assertNull(SessionToken::parse($token, SessionToken::PURPOSE_OPERATOR));
    }

    public function test_tampered_and_garbage_tokens_are_rejected(): void
    {
        $token = SessionToken::issue(SessionToken::PURPOSE_OPERATOR);

        // Flip a character inside the ciphertext/MAC (trailing junk is ignored
        // by base64 decoding and cannot change the payload).
        $tampered = substr($token, 0, 10).($token[10] === 'A' ? 'B' : 'A').substr($token, 11);

        $this->assertNull(SessionToken::parse($tampered, SessionToken::PURPOSE_OPERATOR));
        $this->assertNull(SessionToken::parse('not-a-token', SessionToken::PURPOSE_OPERATOR));
        $this->assertNull(SessionToken::parse('', SessionToken::PURPOSE_OPERATOR));
        $this->assertNull(SessionToken::parse(null, SessionToken::PURPOSE_OPERATOR));
    }

    public function test_expired_tokens_are_rejected_after_the_clock_skew(): void
    {
        $token = SessionToken::issue(SessionToken::PURPOSE_VOUCHER, ['vid' => 1], SessionToken::TTL_VOUCHER);

        $this->travel(16)->minutes();

        $this->assertNull(SessionToken::parse($token, SessionToken::PURPOSE_VOUCHER));
    }

    public function test_operator_tokens_are_issued_for_thirty_minutes(): void
    {
        $token = SessionToken::issue(SessionToken::PURPOSE_OPERATOR, [], SessionToken::TTL_OPERATOR);

        $claims = SessionToken::parse($token, SessionToken::PURPOSE_OPERATOR);

        $this->assertSame(1800, $claims['exp'] - now()->getTimestamp());
    }
}
