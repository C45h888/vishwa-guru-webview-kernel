<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Auth\Nhost\Contracts\AdminAuthorizerContract;
use App\Auth\Nhost\NhostUser;
use Illuminate\Support\Facades\Http;

/**
 * Test doubles for the Nhost auth stack.
 *
 * The real system talks to Nhost Auth over HTTP and to the substrate's
 * `platform.project_memberships` table. Neither exists in the SQLite test
 * mirror, so both are replaced here:
 *
 *   - `Http::fake()` intercepts the Auth endpoints, exercising the real
 *     `NhostAuthClient` (URL building, response parsing, status mapping)
 *     rather than stubbing it out.
 *   - `AdminAuthorizerContract` is rebound to an in-memory double, because
 *     the project registry belongs to the data substrate.
 */
trait InteractsWithNhost
{
    /** @var array<int, string> */
    protected array $adminUserIds = [];

    /**
     * Bind an authorizer that treats the given Nhost user ids as admins.
     */
    protected function fakeAuthorizer(array $adminUserIds = []): void
    {
        $this->adminUserIds = $adminUserIds;

        $this->app->bind(AdminAuthorizerContract::class, function () use ($adminUserIds) {
            return new class($adminUserIds) implements AdminAuthorizerContract {
                /** @param array<int, string> $admins */
                public function __construct(private readonly array $admins) {}

                public function isAdmin(string $nhostUserId): bool
                {
                    return in_array($nhostUserId, $this->admins, true);
                }
            };
        });
    }

    /**
     * Fake a successful Nhost sign-in for one identity.
     *
     * @param  array<int, string>  $roles
     */
    protected function fakeNhostSignIn(
        string $email,
        string $password = 'secret-password',
        ?string $userId = null,
        bool $emailVerified = true,
        array $roles = ['user', 'me'],
    ): string {
        $userId ??= '11111111-1111-4111-8111-111111111111';

        Http::fake([
            '*/signin/email-password' => function ($request) use ($email, $password, $userId, $emailVerified, $roles) {
                $body = $request->data();

                if (($body['email'] ?? null) !== $email || ($body['password'] ?? null) !== $password) {
                    return Http::response([
                        'error' => 'invalid-email-password',
                        'message' => 'Incorrect email or password',
                        'status' => 401,
                    ], 401);
                }

                return Http::response([
                    'session' => [
                        'accessToken' => 'fake.access.token',
                        'accessTokenExpiresIn' => 900,
                        'refreshToken' => 'fake.refresh.token',
                        'refreshTokenId' => 'fake-refresh-id',
                        'user' => [
                            'id' => $userId,
                            'email' => $email,
                            'displayName' => 'Temple Trust Admin',
                            'emailVerified' => $emailVerified,
                            'roles' => $roles,
                        ],
                    ],
                ], 200);
            },
            // Auth answers 200 for a valid token, 400 otherwise.
            '*/token/verify' => Http::response('', 200),
            '*/user' => Http::response([
                'id' => $userId,
                'email' => $email,
                'displayName' => 'Temple Trust Admin',
                'emailVerified' => $emailVerified,
                'defaultRole' => 'user',
            ], 200),
        ]);

        return $userId;
    }

    /**
     * Fake an Auth service that cannot be reached.
     */
    protected function fakeNhostUnavailable(): void
    {
        Http::fake(static function () {
            throw new \Illuminate\Http\Client\ConnectionException('connection refused');
        });
    }

    /**
     * Build the identity the guard would put in the session.
     */
    protected function nhostUser(string $userId, string $email = 'admin@vishwaguru.test'): NhostUser
    {
        return new NhostUser(
            nhostUserId: $userId,
            name: 'Temple Trust Admin',
            email: $email,
            role: 'admin',
        );
    }

    /**
     * Sign a Nhost identity in the way Laravel's `actingAs()` does — by
     * setting the user on the guard instance, so no session is required and
     * the container can be reused across requests in one test.
     */
    protected function actingAsNhost(string $userId, string $email = 'admin@vishwaguru.test'): NhostUser
    {
        $user = $this->nhostUser($userId, $email);

        $this->app->make('auth')->guard('web')->setUser($user);
        $this->app->make('auth')->shouldUse('web');

        return $user;
    }
}
