<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | Identity is owned by the self-hosted Nhost Auth service. There is no
    | local user table and no local password: the `web` guard is a session
    | guard that carries the Nhost identity Nhost confirmed.
    |
    */

    'defaults' => [
        'guard' => 'web',
    ],

    'guards' => [
        'web' => [
            'driver' => 'nhost-session',
        ],
    ],

    'providers' => [],

    'passwords' => [],

    'password_timeout' => 10800,

    /*
    |--------------------------------------------------------------------------
    | Nhost Auth
    |--------------------------------------------------------------------------
    |
    | The application authenticates against the self-hosted Nhost Auth service.
    | Auth owns identity, password verification, email verification and JWT
    | issuance; this application only consumes them.
    |
    | `base_url` points at Auth over the Docker bridge because the app
    | container is attached to the substrate network. Override with
    | NHOST_AUTH_URL only if the app ever runs outside that network.
    |
    */

    'nhost' => [
        'base_url' => env('NHOST_AUTH_URL', 'http://auth:4000/v1'),
        'timeout' => (int) env('NHOST_AUTH_TIMEOUT', 5),

        /*
        | Admin access is not a column this application owns. An identity
        | holding an ACTIVE membership of this role on the project named by
        | PROJECT_ID (config/project.php) is an admin. Revoking the membership
        | revokes access on the next request.
        */
        'admin_membership_role' => env('NHOST_ADMIN_MEMBERSHIP_ROLE', 'owner'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Break-glass
    |--------------------------------------------------------------------------
    |
    | When Nhost Auth is unreachable an operator can mint a signed, single-use,
    | short-lived recovery token with `temple:auth:recovery-token`. No
    | credential is stored anywhere.
    |
    | OFF by default. Every login that reaches this path bypasses Nhost, so
    | leave it disabled except while recovering.
    |
    */

    'break_glass' => (bool) env('AUTH_BREAKGLASS_ENABLED', false),

];
