<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Auth\Nhost\Infrastructure\NhostCredentialsRejected;
use App\Auth\Nhost\Infrastructure\NhostUnavailable;
use App\Auth\Nhost\NhostIdentityService;
use App\Auth\Nhost\NhostSessionGuard;
use App\Auth\Nhost\NhostUser;
use App\Auth\Recovery\RecoveryTokenService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * LoginRequest — credentials validation + throttle for admin login.
 *
 * Doctrine (mirrors Breeze 1.x's `inertia-common` Auth/LoginRequest):
 *   - Validation rules are intentionally minimal: email + password.
 *   - `authenticate()` runs ONLY after `ensureIsNotRateLimited()` so the
 *     throttle counter increments ONLY on real credential failures —
 *     not on validation errors (e.g. malformed email syntax). This keeps
 *     the 5-attempts-per-minute window meaningful.
 *   - The throttle key is `email + IP` so two admins on the same IP
 *     don't share a counter, and one admin on the same email can't lock
 *     themselves out across sessions.
 *   - On lockout we fire the `Lockout` event AND throw — Breeze canonical.
 *
 * Identity is owned by Nhost Auth. This request never verifies a password
 * locally; it delegates to {@see NhostIdentityService}, which asks Auth and
 * then resolves admin authorisation from the substrate's project registry.
 */
final class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>|string>
     */
    public function rules(): array
    {
        // A recovery token is an alternative to credentials, so email and
        // password are only required when no token was supplied.
        $credentialsRequired = $this->filled('recovery_token') ? 'nullable' : 'required';

        return [
            'email' => [$credentialsRequired, 'string', 'email'],
            'password' => [$credentialsRequired, 'string'],
            'recovery_token' => ['nullable', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * Throws ValidationException on bad credentials or lockout. Returns
     * void on success — the caller redirects via the controller.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $guard = $this->container->make('auth')->guard('web');

        // Break-glass first, and only when explicitly enabled. A recovery
        // token bypasses Nhost entirely, so it must never be reachable by
        // accident.
        if ($this->filled('recovery_token')) {
            $jti = $this->container->make(RecoveryTokenService::class)->consume(
                (string) $this->input('recovery_token')
            );

            if ($jti === null) {
                RateLimiter::hit($this->throttleKey());

                throw ValidationException::withMessages([
                    'recovery_token' => 'That recovery token is invalid, expired, or already used.',
                ]);
            }

            if (! $guard instanceof NhostSessionGuard) {
                throw ValidationException::withMessages([
                    'recovery_token' => 'Break-glass is not available on this guard.',
                ]);
            }

            $guard->login(NhostUser::recovery(
                $jti,
                (string) ($this->input('email') ?: 'breakglass@localhost'),
            ));

            RateLimiter::clear($this->throttleKey());

            return;
        }

        try {
            $identity = $this->container->make(NhostIdentityService::class)->authenticate(
                (string) $this->input('email'),
                (string) $this->input('password'),
            );
        } catch (NhostCredentialsRejected | NhostUnavailable) {
            // Both fail the login identically. An unreachable Auth service is
            // NOT a reason to fall back to another credential path — recovery
            // is an explicit operator action.
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        if (! $guard instanceof NhostSessionGuard) {
            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $guard->login($identity);

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * The identity a consumed recovery token grants.
     *
     * There is no stored account behind it: it is a synthetic identity whose
     * id is the token's own jti, so audit rows written during a break-glass
     * session are traceable to the token rather than to a person.
     */

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->input('email')).'|'.$this->ip());
    }
}
