<?php

declare(strict_types=1);

namespace App\Auth\Nhost;

use App\Auth\Nhost\Contracts\AdminAuthorizerContract;
use App\Persistence\Contracts\PersistenceAdapterContract;

/**
 * The single place that decides whether a Nhost identity may reach the admin
 * surface.
 *
 * Authority lives in the substrate's project registry, not in this
 * application. `platform.project_memberships` is the source of truth: an
 * identity holding an ACTIVE membership of the configured role on the
 * configured project is an admin.
 *
 * Doctrine: **fails closed**. A registry query that fails denies access — an
 * unreachable database must never be read as "allowed".
 */
final class ProjectMembershipAuthorizer implements AdminAuthorizerContract
{
    public function __construct(
        private readonly PersistenceAdapterContract $persistence,
        private readonly string $projectId,
        private readonly string $adminRole,
    ) {}

    /**
     * Whether the identity currently holds an active admin membership.
     *
     * Read live on every call — never cached — so revoking a membership
     * revokes access on the next request rather than at the next login.
     */
    public function isAdmin(string $nhostUserId): bool
    {
        if ($this->projectId === '' || $nhostUserId === '') {
            return false;
        }

        $result = $this->persistence->query(
            'SELECT 1 AS authorised
               FROM platform.project_memberships
              WHERE project_id      = :project_id
                AND user_id         = :user_id
                AND membership_role = :role
                AND status          = :status
              LIMIT 1',
            [
                'project_id' => $this->projectId,
                'user_id' => $nhostUserId,
                'role' => $this->adminRole,
                'status' => 'active',
            ],
        );

        if ($result->isFailure()) {
            return false;
        }

        return $result->value() !== [];
    }
}
