<?php

declare(strict_types=1);

namespace App\Auth\Nhost;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The session identity for a signed-in Nhost user.
 *
 * This is what `$request->user()` returns. It implements Laravel's
 * `Authenticatable` so every existing consumer keeps working unchanged:
 *
 *   - `RouteServiceProvider` rate limiter — `getAuthIdentifier()`
 *   - `HandleInertiaRequests` / `Exceptions\Handler` — `getKey()`, `name`,
 *     `email`, `role`
 *   - `EnsureUserIsAdmin` — via `getAuthIdentifier()`, checked against
 *     {@see ProjectMembershipAuthorizer}
 *
 * Doctrine: this object carries NO password and NO token. Auth owns the
 * credential; this is only the shape Laravel's guard hands around.
 *
 * `role` is a presentation value derived at login. It is NOT the
 * authorisation decision — `EnsureUserIsAdmin` re-checks membership live on
 * every request, so a revoked membership denies access even while this object
 * still says `admin`.
 */
final class NhostUser implements Authenticatable
{
    public function __construct(
        public readonly string $nhostUserId,
        public readonly string $name,
        public readonly string $email,
        public readonly string $role,
        public readonly bool $isRecovery = false,
    ) {}

    public static function fromIdentity(NhostIdentity $identity): self
    {
        return new self(
            nhostUserId: $identity->userId,
            name: $identity->displayName,
            email: $identity->email,
            role: 'admin',
        );
    }

    /**
     * The synthetic identity a consumed break-glass token grants.
     *
     * It has no Nhost account and therefore no project membership. The admin
     * gate honours it ONLY while break-glass is enabled — the moment the flag
     * goes back off, an existing recovery session loses access too.
     */
    public static function recovery(string $tokenJti, string $email): self
    {
        return new self(
            nhostUserId: $tokenJti,
            name: 'Break-glass operator',
            email: $email,
            role: 'admin',
            isRecovery: true,
        );
    }

    /**
     * Audit columns (`created_by`, `updated_by`, `uploaded_by`) are written
     * from this. With Nhost authoritative it is the Nhost user UUID.
     */
    public function getKey(): string
    {
        return $this->nhostUserId;
    }

    public function getAuthIdentifierName(): string
    {
        return 'nhost_user_id';
    }

    public function getAuthIdentifier(): string
    {
        return $this->nhostUserId;
    }

    /**
     * There is no local password. Returning an empty string makes any
     * accidental `Auth::attempt()` against this object fail closed.
     */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): string
    {
        return '';
    }

    public function setRememberToken($value): void
    {
        // Sessions are not remember-me based; Auth owns token lifetime.
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
