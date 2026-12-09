<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\Nhost\Contracts\AdminAuthorizerContract;
use App\Auth\Nhost\NhostUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * EnsureUserIsAdmin — gates /admin/* behind the substrate's project registry.
 *
 * Doctrine:
 *   - Distinct from Laravel's `auth` middleware. That middleware answers
 *     "are you logged in?" and redirects to /login if not. This middleware
 *     answers "are you allowed into the admin surface?" and returns 403
 *     otherwise. The two concerns are split because /login's "redirect
 *     anonymous to login" behaviour must NOT swallow the 403 case.
 *   - Authorisation is NOT a column this application owns. It is read live
 *     from `platform.project_memberships` on every request, so revoking a
 *     membership revokes access immediately rather than at the next login.
 *   - Fails closed: if the registry cannot be reached, access is denied.
 *   - A break-glass recovery identity is honoured ONLY while break-glass is
 *     enabled — turning the flag off ends an existing recovery session too.
 */
final class EnsureUserIsAdmin
{
    public function __construct(
        private readonly AdminAuthorizerContract $authorizer,
    ) {}

    /**
     * @param  Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            // `auth` runs first in the route group, so this is defensive only.
            return redirect()->route('login');
        }

        if (! $user instanceof NhostUser) {
            abort(403);
        }

        $allowed = $user->isRecovery
            ? (bool) config('auth.break_glass', false)
            : $this->authorizer->isAdmin($user->getAuthIdentifier());

        if (! $allowed) {
            abort(403);
        }

        return $next($request);
    }
}
