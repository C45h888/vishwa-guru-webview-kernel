<?php

declare(strict_types=1);

namespace App\Auth\Nhost\Infrastructure;

use RuntimeException;

/**
 * Nhost Auth could not be reached, or answered something unusable.
 *
 * Distinct from {@see NhostCredentialsRejected}: this is an infrastructure
 * fault, not a rejected login. The login must still fail — recovery is an
 * explicit, separately-gated operator action, never an automatic fallback.
 */
final class NhostUnavailable extends RuntimeException {}
