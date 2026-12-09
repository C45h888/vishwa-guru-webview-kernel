<?php

declare(strict_types=1);

namespace Tests\Unit\Auth\Recovery;

use App\Auth\Recovery\RecoveryTokenService;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for RecoveryTokenService — single use, bounded TTL, off by
 * default.
 *
 * @covers \App\Auth\Recovery\RecoveryTokenService
 */
final class RecoveryTokenServiceTest extends TestCase
{
    #[Test]
    public function disabled_service_issues_nothing(): void
    {
        $tokens = new RecoveryTokenService(ttlSeconds: 900, enabled: false);

        $this->assertFalse($tokens->enabled());
        $this->assertNull($tokens->consume('anything'));

        $this->expectException(\RuntimeException::class);
        $tokens->issue('test');
    }

    #[Test]
    public function issued_token_consumes_exactly_once(): void
    {
        $tokens = new RecoveryTokenService(ttlSeconds: 900, enabled: true);

        $token = $tokens->issue('operator recovery drill');
        $jti = $tokens->consume($token);

        $this->assertIsString($jti);
        $this->assertNotSame('', $jti);
        $this->assertNull($tokens->consume($token), 'A spent token must not consume twice.');
    }

    #[Test]
    public function malformed_tokens_are_rejected(): void
    {
        $tokens = new RecoveryTokenService(ttlSeconds: 900, enabled: true);

        $this->assertNull($tokens->consume(null));
        $this->assertNull($tokens->consume(''));
        $this->assertNull($tokens->consume('not-a-token'));
    }

    #[Test]
    public function expired_tokens_are_rejected(): void
    {
        $tokens = new RecoveryTokenService(ttlSeconds: -1, enabled: true);

        // A negative TTL means the token is already expired at issue time.
        $token = $tokens->issue('already stale');

        $this->assertNull($tokens->consume($token));
    }

    #[Test]
    public function consumption_is_backed_by_the_cache_store(): void
    {
        Cache::flush();

        $tokens = new RecoveryTokenService(ttlSeconds: 900, enabled: true);
        $token = $tokens->issue('cache drill');
        $jti = $tokens->consume($token);

        $this->assertIsString($jti);
        $this->assertTrue(Cache::has('auth:recovery:jti:'.$jti));
    }
}
