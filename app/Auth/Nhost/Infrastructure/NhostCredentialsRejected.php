<?php

declare(strict_types=1);

namespace App\Auth\Nhost\Infrastructure;

use RuntimeException;

/**
 * Nhost Auth rejected the credentials.
 *
 * This is NOT an outage: the login attempt must fail. It is deliberately a
 * distinct type from {@see NhostUnavailable} so a caller can never mistake an
 * unreachable Auth service for a wrong password and silently fall back to a
 * different credential path.
 */
final class NhostCredentialsRejected extends RuntimeException {}
