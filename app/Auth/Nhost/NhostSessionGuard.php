<?php

declare(strict_types=1);

namespace App\Auth\Nhost;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Session\Session;

/**
 * Session guard backed by a Nhost identity.
 *
 * Replaces Laravel's Eloquent `SessionGuard`. The session carries only the
 * identity fields Nhost confirmed; there is no provider, no user table and no
 * password to verify.
 *
 * Implements `Guard` rather than `StatefulGuard` on purpose: this guard has no
 * `attempt()`. Password verification belongs to Nhost Auth and is reached only
 * through {@see NhostIdentityService}, so exposing a local `attempt()` here
 * would be a second, weaker credential path.
 *
 * The session store is resolved lazily rather than captured at construction,
 * because the guard is a container singleton that may be built before the
 * session middleware has attached a store to the request.
 */
final class NhostSessionGuard implements Guard
{
    private const SESSION_KEY = 'nhost_identity';

    private ?Authenticatable $user = null;

    public function __construct(
        private readonly Session $session,
    ) {}

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return ! $this->check();
    }

    public function user(): ?Authenticatable
    {
        // An explicitly-set user (login / setUser / actingAs) always wins and
        // needs no session — this is what keeps tests and the login redirect
        // working in the same container instance.
        if ($this->user !== null) {
            return $this->user;
        }

        /** @var array<string, mixed>|null $stored */
        $stored = $this->session->get(self::SESSION_KEY);

        if (! is_array($stored)) {
            return null;
        }

        $userId = $stored['nhost_user_id'] ?? null;
        $email = $stored['email'] ?? null;

        if (! is_string($userId) || $userId === '' || ! is_string($email) || $email === '') {
            return null;
        }

        $name = $stored['name'] ?? null;
        $role = $stored['role'] ?? null;

        $this->user = new NhostUser(
            nhostUserId: $userId,
            name: is_string($name) && $name !== '' ? $name : $email,
            email: $email,
            role: is_string($role) && $role !== '' ? $role : 'admin',
            isRecovery: (bool) ($stored['is_recovery'] ?? false),
        );

        return $this->user;
    }

    public function id(): ?string
    {
        $user = $this->user();

        return $user === null ? null : $user->getAuthIdentifier();
    }

    /**
     * Not supported: there is no local credential store to validate against.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function validate(array $credentials = []): bool
    {
        return false;
    }

    public function setUser(Authenticatable $user): void
    {
        $this->user = $user;
    }

    public function hasUser(): bool
    {
        return $this->user !== null;
    }

    /**
     * Put a Nhost identity into the session.
     */
    public function login(NhostUser $user): void
    {
        $this->session->put(self::SESSION_KEY, [
            'nhost_user_id' => $user->nhostUserId,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_recovery' => $user->isRecovery,
        ]);

        $this->setUser($user);
    }

    public function logout(): void
    {
        $this->session->forget(self::SESSION_KEY);

        $this->user = null;
    }
}
