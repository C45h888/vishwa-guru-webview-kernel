<?php

declare(strict_types=1);

namespace App\Auth\Nhost\Infrastructure;

use App\Auth\Nhost\NhostIdentity;

/**
 * A signed-in Nhost session, as returned by Auth.
 *
 * The access token lives only for the duration of the request that created it.
 * This application uses its own Laravel session rather than Auth's token pair,
 * so nothing here is persisted and there is nothing to refresh.
 */
final class NhostSession
{
    public function __construct(
        public readonly string $accessToken,
        public readonly ?string $refreshToken,
        public readonly int $expiresIn,
        public readonly NhostIdentity $identity,
    ) {}
}
