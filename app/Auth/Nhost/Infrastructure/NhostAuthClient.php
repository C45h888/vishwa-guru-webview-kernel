<?php

declare(strict_types=1);

namespace App\Auth\Nhost\Infrastructure;

use App\Auth\Nhost\NhostIdentity;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The ONLY place in the application that talks to Nhost Auth.
 *
 * Doctrine:
 *   - Nothing else builds an Auth URL or parses an Auth response.
 *   - Credentials and tokens are never logged, never returned in an exception
 *     message, and never persisted by this class.
 *   - A transport failure and a rejected credential are different outcomes:
 *     {@see NhostUnavailable} vs {@see NhostCredentialsRejected}. Callers must
 *     be able to tell them apart, because only an outage is ever an operator
 *     concern — a rejected password is simply a failed login.
 *
 * Contract verified against the deployed Nhost Auth 0.52:
 *   POST {base}/signin/email-password  {email, password}
 *        -> 200 {session:{accessToken, accessTokenExpiresIn, refreshToken,
 *                         refreshTokenId, user:{id,email,displayName,
 *                         emailVerified,roles[]}}}
 *        -> 401 {"error":"invalid-email-password", ...}
 *   POST {base}/token/verify   Authorization: Bearer <token>
 *        -> 200 valid | 400 invalid (Auth answers 400, not 401, for a bad token)
 *   GET  {base}/user           Authorization: Bearer <token> -> user
 */
final class NhostAuthClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeoutSeconds = 5,
    ) {}

    /**
     * Exchange email + password for a session.
     *
     * @throws NhostCredentialsRejected when Auth rejects the credentials.
     * @throws NhostUnavailable when Auth cannot be reached or answers unusably.
     */
    public function signIn(string $email, string $password): NhostSession
    {
        $response = $this->post('/signin/email-password', [
            'email' => $email,
            'password' => $password,
        ]);

        if (in_array($response->status(), [401, 403], true)) {
            throw new NhostCredentialsRejected('Incorrect email or password.');
        }

        if (! $response->successful()) {
            throw new NhostUnavailable(
                'Nhost Auth sign-in returned an unexpected status.'
            );
        }

        /** @var array<string, mixed>|null $body */
        $body = $response->json();
        $session = is_array($body) ? ($body['session'] ?? null) : null;

        if (! is_array($session)) {
            throw new NhostUnavailable('Nhost Auth returned no session.');
        }

        $accessToken = $session['accessToken'] ?? null;
        $refreshToken = $session['refreshToken'] ?? null;
        $user = $session['user'] ?? null;

        if (! is_string($accessToken) || $accessToken === '' || ! is_array($user)) {
            throw new NhostUnavailable('Nhost Auth returned a malformed session.');
        }

        return new NhostSession(
            accessToken: $accessToken,
            refreshToken: is_string($refreshToken) ? $refreshToken : null,
            expiresIn: (int) ($session['accessTokenExpiresIn'] ?? 0),
            identity: NhostIdentity::fromAuthPayload($user),
        );
    }

    /**
     * Whether Auth still vouches for the token.
     *
     * Auth answers 200 for a valid token and 400 for anything else, so every
     * non-200 is treated as "not valid" rather than as an outage.
     *
     * @throws NhostUnavailable when Auth cannot be reached.
     */
    public function verify(string $accessToken): bool
    {
        try {
            // send() with no body: Auth 0.52 schema-validates the request
            // body as an object, so post($url) — which submits an empty
            // form body — is rejected with 400 even for a valid token.
            // The broker's httpx call and curl both send no body at all.
            $response = Http::timeout($this->timeoutSeconds)
                ->withToken($accessToken)
                ->send('POST', $this->url('/token/verify'));
        } catch (ConnectionException $e) {
            throw new NhostUnavailable('Nhost Auth is unreachable.');
        }

        return $response->status() === 200;
    }

    /**
     * Fetch the current user for a token.
     *
     * @return array<string, mixed>
     *
     * @throws NhostUnavailable when Auth cannot be reached or rejects the token.
     */
    public function user(string $accessToken): array
    {
        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->withToken($accessToken)
                ->get($this->url('/user'));
        } catch (ConnectionException $e) {
            throw new NhostUnavailable('Nhost Auth is unreachable.');
        }

        if (! $response->successful()) {
            throw new NhostUnavailable('Nhost Auth rejected the token.');
        }

        /** @var array<string, mixed> $json */
        $json = $response->json();

        return $json;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(string $path, array $payload): Response
    {
        try {
            return Http::timeout($this->timeoutSeconds)
                ->asJson()
                ->post($this->url($path), $payload);
        } catch (ConnectionException) {
            throw new NhostUnavailable('Nhost Auth is unreachable.');
        }
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').$path;
    }
}
