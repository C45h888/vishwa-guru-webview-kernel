<?php

declare(strict_types=1);

namespace App\Auth\Nhost\Contracts;

/**
 * Decides whether a Nhost identity may reach the admin surface.
 *
 * Extracted as a contract so the HTTP layer and the login workflow depend on
 * an abstraction rather than on a substrate table. The production binding is
 * {@see \App\Auth\Nhost\ProjectMembershipAuthorizer}, which reads
 * `platform.project_memberships`; tests bind a double because that table
 * belongs to the data substrate and does not exist in the SQLite mirror.
 *
 * Doctrine: implementations MUST fail closed. An unreachable backing store
 * denies access — it never allows.
 */
interface AdminAuthorizerContract
{
    /**
     * Whether the identity currently holds an active admin membership.
     *
     * Must be evaluated live, never cached, so revoking a membership revokes
     * access on the next request.
     */
    public function isAdmin(string $nhostUserId): bool;
}
