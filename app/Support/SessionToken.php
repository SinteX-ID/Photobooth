<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Short-lived, tamper-proof tokens for the kiosk access flows (voucher redeem
 * and operator unlock).
 *
 * Laravel's Crypt (AES-256 + MAC, keyed by APP_KEY) already provides signing and
 * encryption, so no JWT package is needed. Tokens live only in the kiosk page
 * memory and are never written to localStorage.
 */
final class SessionToken
{
    public const PURPOSE_VOUCHER = 'voucher';

    public const PURPOSE_OPERATOR = 'operator';

    /** Redeemed voucher stays valid for 15 minutes, then the code is lost. */
    public const TTL_VOUCHER = 900;

    /** One operator unlock covers several sessions for 30 minutes. */
    public const TTL_OPERATOR = 1800;

    private const VERSION = 1;

    /** Tolerated clock difference between issuing and verifying. */
    private const CLOCK_SKEW = 30;

    /**
     * @param  array<string, mixed>  $claims
     */
    public static function issue(string $purpose, array $claims = [], int $ttl = self::TTL_VOUCHER): string
    {
        $payload = array_merge([
            'v' => self::VERSION,
            'purpose' => $purpose,
            'exp' => now()->getTimestamp() + $ttl,
            'nonce' => Str::random(16),
        ], $claims);

        return Crypt::encryptString((string) json_encode($payload));
    }

    /**
     * Returns the claims when the token decrypts, matches the expected purpose
     * and is still valid; null otherwise. Failures never explain themselves.
     *
     * @return array<string, mixed>|null
     */
    public static function parse(?string $token, string $purpose): ?array
    {
        if (! is_string($token)) {
            return null;
        }

        $token = trim($token);

        if ($token === '') {
            return null;
        }

        try {
            $plain = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        $payload = json_decode($plain, true);

        if (! is_array($payload)) {
            return null;
        }

        if (($payload['v'] ?? null) !== self::VERSION) {
            return null;
        }

        if (($payload['purpose'] ?? null) !== $purpose) {
            return null;
        }

        $expiresAt = $payload['exp'] ?? null;

        if (! is_int($expiresAt) || $expiresAt + self::CLOCK_SKEW < now()->getTimestamp()) {
            return null;
        }

        return $payload;
    }
}
