<?php

declare(strict_types=1);

namespace App\Auth\Nhost;

use App\Auth\Nhost\Contracts\AdminAuthorizerContract;
use App\Auth\Nhost\Infrastructure\NhostAuthClient;
use App\Auth\Nhost\Infrastructure\NhostCredentialsRejected;
use App\Auth\Nhost\Infrastructure\NhostUnavailable;

/**
 * The admin login workflow.
 *
 * Nhost Auth is the sole identity authority. This service:
 *
 *   1. asks Auth to verify the password and issue a session,
 *   2. re-verifies the issued token (the sign-in response alone is not proof
 *      of a live session),
 *   3. refuses an unverified email,
 *   4. resolves admin authorisation from the substrate's project registry,
 *   5. returns the identity the guard will put in the session.
 *
 * Doctrine: it never stores a password, never stores a token, and never
 * grants admin on anything Auth and the registry did not both confirm.
 */
final class NhostIdentityService
{
    public function __construct(
        private readonly NhostAuthClient $client,
        private readonly AdminAuthorizerContract $authorizer,
    ) {}

    /**
     * @throws NhostCredentialsRejected when Auth rejects the credentials, or
     *                                  the account's email is unverified, or
     *                                  the identity holds no admin membership.
     * @throws NhostUnavailable when Auth cannot be reached.
     */
    public function authenticate(string $email, string $password): NhostUser
    {
        $session = $this->client->signIn($email, $password);

        // Defence in depth: confirm Auth still vouches for the token it just
        // issued before we treat the identity as live.
        if (! $this->client->verify($session->accessToken)) {
            throw new NhostCredentialsRejected('Nhost Auth did not verify the issued token.');
        }

        $identity = $session->identity;

        if (! $identity->emailVerified) {
            throw new NhostCredentialsRejected('This account\'s email is not verified.');
        }

        if (! $this->authorizer->isAdmin($identity->userId)) {
            // Deliberately the same exception as a bad password: the login form
            // must not reveal whether the account exists but lacks membership.
            throw new NhostCredentialsRejected('Incorrect email or password.');
        }

        return NhostUser::fromIdentity($identity);
    }
}
