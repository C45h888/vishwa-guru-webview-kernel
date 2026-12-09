<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Auth\Nhost\Infrastructure\NhostAuthClient;
use App\Auth\Nhost\Infrastructure\NhostCredentialsRejected;
use App\Auth\Nhost\Infrastructure\NhostUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for NhostAuthClient — the only class that talks to Nhost Auth.
 *
 * Http::fake() stands in for the Auth service, so these tests exercise URL
 * building, response parsing and status mapping rather than the network.
 *
 * @covers \App\Auth\Nhost\Infrastructure\NhostAuthClient
 */
final class NhostAuthClientTest extends TestCase
{
    private NhostAuthClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = new NhostAuthClient('http://auth:4000/v1', 5);
    }

    /** @return array<string, mixed> */
    private function sessionPayload(array $overrides = []): array
    {
        return [
            'session' => array_merge([
                'accessToken' => 'fake.access.token',
                'accessTokenExpiresIn' => 900,
                'refreshToken' => 'fake.refresh.token',
                'refreshTokenId' => 'fake-refresh-id',
                'user' => [
                    'id' => 'e48a484b-266b-456d-acc9-a8e8341c4a2c',
                    'email' => 'admin@vishwaguru.local',
                    'displayName' => 'Temple Trust Admin',
                    'emailVerified' => true,
                    'roles' => ['user', 'me'],
                ],
            ], $overrides),
        ];
    }

    #[Test]
    public function sign_in_returns_a_session_on_200(): void
    {
        Http::fake(['*' => Http::response($this->sessionPayload(), 200)]);

        $session = $this->client->signIn('admin@vishwaguru.local', 'secret');

        $this->assertSame('fake.access.token', $session->accessToken);
        $this->assertSame('e48a484b-266b-456d-acc9-a8e8341c4a2c', $session->identity->userId);
        $this->assertTrue($session->identity->emailVerified);
    }

    #[Test]
    public function sign_in_rejects_on_401(): void
    {
        Http::fake(['*' => Http::response(['error' => 'invalid-email-password'], 401)]);

        $this->expectException(NhostCredentialsRejected::class);
        $this->client->signIn('admin@vishwaguru.local', 'wrong');
    }

    #[Test]
    public function sign_in_rejects_on_403(): void
    {
        Http::fake(['*' => Http::response(['error' => 'forbidden'], 403)]);

        $this->expectException(NhostCredentialsRejected::class);
        $this->client->signIn('admin@vishwaguru.local', 'wrong');
    }

    #[Test]
    public function sign_in_is_unavailable_when_auth_cannot_be_reached(): void
    {
        Http::fake(static function (): never {
            throw new ConnectionException('connection refused');
        });

        $this->expectException(NhostUnavailable::class);
        $this->client->signIn('admin@vishwaguru.local', 'secret');
    }

    #[Test]
    public function sign_in_is_unavailable_when_the_session_is_malformed(): void
    {
        Http::fake(['*' => Http::response(['unexpected' => 'shape'], 200)]);

        $this->expectException(NhostUnavailable::class);
        $this->client->signIn('admin@vishwaguru.local', 'secret');
    }

    #[Test]
    public function verify_returns_true_on_200(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $this->assertTrue($this->client->verify('good.token'));
    }

    #[Test]
    public function verify_returns_false_on_400(): void
    {
        Http::fake(['*' => Http::response('', 400)]);
        $this->assertFalse($this->client->verify('bad.token'));
    }

    #[Test]
    public function user_returns_the_auth_user_object(): void
    {
        Http::fake(['*' => Http::response(['id' => 'abc', 'email' => 'a@b.c'], 200)]);

        $user = $this->client->user('good.token');

        $this->assertSame('abc', $user['id']);
    }

    #[Test]
    public function user_is_unavailable_on_a_non_2xx_response(): void
    {
        Http::fake(['*' => Http::response('', 401)]);

        $this->expectException(NhostUnavailable::class);
        $this->client->user('bad.token');
    }
}
