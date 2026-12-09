# Auth Kernel

> One-screen navigation map for the `Auth` kernel.
> Read order: Boundaries → Contracts → Providers → FSMs → Module class → Tests.

## Boundaries

**Owns:** admin identity and authorisation. The Nhost Auth client, the
session guard that carries a Nhost identity, the project-membership
authorizer that decides admin access, and the signed one-time recovery
token used when Auth is unreachable.

**Does NOT own:** identity itself. Nhost Auth owns passwords, email
verification and JWT issuance. This kernel consumes them and never
re-verifies a password locally. It also does not own the project registry
(`platform.projects`, `platform.project_memberships`) — that belongs to
the data substrate.

**Outbound edges:**
- `PersistenceAdapterContract` (`App\Persistence\Contracts\PersistenceAdapterContract`)
  — the membership authorizer reads `platform.project_memberships` through it.
- `config('project.id')` — the project whose membership grants admin.

## Contracts

| Contract | FQCN | Direction |
|---|---|---|
| — | `App\Auth\Nhost\NhostUser` | The session identity. Implements `Illuminate\Contracts\Auth\Authenticatable` so every existing consumer (`RouteServiceProvider` rate limiter, `HandleInertiaRequests`, `Exceptions\Handler`, the admin audit columns) works unchanged. |

This kernel publishes no contract other kernels consume. It is a leaf:
nothing else in the application depends on it except the HTTP middleware
and the login request.

## Providers

`App\Auth\Nhost\Providers\AuthServiceProvider` — pinned **third** in the
provider order, immediately after `PersistenceServiceProvider`, because
`ProjectMembershipAuthorizer` resolves `PersistenceAdapterContract`
during `register()`. See `tests/Unit/Bootstrap/ProviderOrderTest.php`.

Bindings:
- `NhostAuthClient` (singleton, from `config('auth.nhost.base_url')`)
- `ProjectMembershipAuthorizer` (singleton, from `config('project.id')` +
  `config('auth.nhost.admin_membership_role')`)
- `NhostIdentityService` (singleton)
- `RecoveryTokenService` (singleton)

`boot()` registers the `nhost-session` guard driver via `Auth::extend()`,
replacing Laravel's Eloquent session guard. There is no user provider: the
session carries a Nhost identity, not a database row.

## FSMs

**None.** Nhost Auth owns the account lifecycle (verification, lockout,
password change). This kernel has no state machine of its own.

## Module class

**Intentionally absent.** Auth is a leaf — no other kernel declares a
dependency on it, so a `ModuleContract` implementation would have no
consumers.

## Tests

- `tests/Unit/Auth/Nhost/` — `NhostIdentity` payload validation,
  `ProjectMembershipAuthorizer` deny-by-default behaviour.
- `tests/Feature/Auth/` — login against a Nhost double, the admin gate,
  membership revocation taking effect mid-session, and the recovery token.
