<?php

declare(strict_types=1);

namespace App\Auth\Nhost;

use InvalidArgumentException;

/**
 * A verified Nhost identity.
 *
 * Built only from a payload Nhost Auth actually returned — nothing here is
 * caller-supplied. `roles` is informational only: admin access is decided by
 * project membership, never by a role string this application reads.
 */
final class NhostIdentity
{
    /**
     * @param  list<string>  $roles
     */
    private function __construct(
        public readonly string $userId,
        public readonly string $email,
        public readonly string $displayName,
        public readonly bool $emailVerified,
        public readonly array $roles,
    ) {}

    /**
     * @param  array<string, mixed>  $user  The `user` object from Auth.
     */
    public static function fromAuthPayload(array $user): self
    {
        $id = $user['id'] ?? null;
        $email = $user['email'] ?? null;

        if (! is_string($id) || $id === '') {
            throw new InvalidArgumentException('Nhost identity payload has no id.');
        }

        if (! is_string($email) || $email === '') {
            throw new InvalidArgumentException('Nhost identity payload has no email.');
        }

        /** @var list<string> $roles */
        $roles = array_values(array_filter(
            is_array($user['roles'] ?? null) ? $user['roles'] : [],
            static fn (mixed $role): bool => is_string($role),
        ));

        $displayName = $user['displayName'] ?? null;

        return new self(
            userId: $id,
            email: $email,
            displayName: is_string($displayName) && $displayName !== '' ? $displayName : $email,
            emailVerified: (bool) ($user['emailVerified'] ?? false),
            roles: $roles,
        );
    }
}
