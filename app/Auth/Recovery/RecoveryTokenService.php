<?php

declare(strict_types=1);

namespace App\Auth\Recovery;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * Signed one-time recovery token — the break-glass path.
 *
 * There is NO stored credential. When Nhost Auth is unreachable an operator
 * runs `temple:auth:recovery-token` to mint a short-lived signed token, then
 * uses it once at /login. Nothing is persisted in a database and no password
 * exists anywhere.
 *
 * Doctrine:
 *   - Off by default. `AUTH_BREAKGLASS_ENABLED` must be true for the login
 *     path to even look at a token.
 *   - Single use — the jti is burned in the cache on first successful use.
 *   - Bounded TTL (default 15 minutes).
 *   - Signed with the application key, so it cannot be forged without APP_KEY.
 */
final class RecoveryTokenService
{
    private const CACHE_PREFIX = 'auth:recovery:jti:';

    public function __construct(
        private readonly int $ttlSeconds = 900,
        private readonly bool $enabled = false,
    ) {}

    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * How long a minted token stays valid, in seconds.
     */
    public function ttlSeconds(): int
    {
        return $this->ttlSeconds;
    }

    /**
     * Mint a token. Returns the opaque string the operator pastes at /login.
     */
    public function issue(string $reason): string
    {
        if (! $this->enabled()) {
            throw new RuntimeException(
                'Break-glass is disabled. Set AUTH_BREAKGLASS_ENABLED=true to mint a recovery token.'
            );
        }

        $jti = bin2hex(random_bytes(16));
        $issuedAt = time();

        $payload = json_encode([
            'jti' => $jti,
            'iat' => $issuedAt,
            'exp' => $issuedAt + $this->ttlSeconds,
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR);

        return Crypt::encryptString($payload);
    }

    /**
     * Consume a token. Returns its jti once, and only while it is valid.
     *
     * Returns null when break-glass is off, the token is malformed or expired,
     * or the token has already been spent.
     */
    public function consume(?string $token): ?string
    {
        if (! $this->enabled() || ! is_string($token) || $token === '') {
            return null;
        }

        try {
            /** @var array<string, mixed> $payload */
            $payload = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        $jti = $payload['jti'] ?? null;
        $exp = $payload['exp'] ?? null;

        if (! is_string($jti) || $jti === '' || ! is_int($exp)) {
            return null;
        }

        if ($exp < time()) {
            return null;
        }

        // Single use: add() returns false when the key already exists, which
        // means this token was already spent.
        return Cache::add(self::CACHE_PREFIX.$jti, true, $this->ttlSeconds) ? $jti : null;
    }
}
