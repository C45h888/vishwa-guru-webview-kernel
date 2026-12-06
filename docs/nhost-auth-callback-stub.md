# Nhost Auth callback stub

Status: implemented as a WebView landing stub; full Nhost Auth integration is
not implemented by this change.

## Boundary

- `GET /auth/callback` is a separate public WebView route. It does not modify
  Laravel's existing admin `POST /login` or `POST /logout` flow.
- The stub accepts only the display labels `email-verification` and
  `password-reset`. These labels are presentation hints, not proof that Auth
  completed either operation.
- It does not validate or exchange tickets/codes, create a session, refresh or
  revoke tokens, change passwords, or grant project membership.
- Any query parameter other than an allowed `flow` is removed with a 303
  redirect before the Inertia page is rendered. The page receives no ticket,
  code, JWT, or refresh token. Responses are `no-store` and `no-referrer`.

## Current live behavior to account for

The deployed Nhost Auth is 0.52.0. It has `AUTH_CLIENT_URL=https://vsrsms.in`,
so a verification/reset return currently lands on the site root. The callback
code must be deployed before changing that setting to
`https://vsrsms.in/auth/callback`. The callback route test proves the WebView
feature locally; it does not prove that the live Auth service redirects there.

Before changing the live Auth setting, verify the exact 0.52 redirect/allowlist
behavior and test from a real email link. Do not put an admin secret, private
broker key, access token, or refresh token in the browser or a redirect URL.

## Next Auth passes

1. Define the end-user enrollment policy (invitation/provisioning or public
   signup) and allowed callback URLs for each app environment.
2. Implement the complete browser session lifecycle against the pinned Auth
   0.52 API/SDK: verification, sign-in, refresh rotation, sign-out/revocation,
   password recovery/change, and disabled-account behavior.
3. Separate identity from API delegation: project-scoped public access for
   curated content/business operations; authenticated project membership for
   user data; and a separate, audited service credential path for sensitive
   records/keys. Do not grant a browser-visible public key access to private
   records or unrestricted table writes.
4. Decide the Hasura CE auth-hook versus licensed multi-verifier approach before
   issuing broker tokens. Keep Auth and broker signing keys separate.
5. Add cross-project, role, callback, session-expiry, revocation, CORS, and
   sensitive-data denial tests before WebView cutover.
