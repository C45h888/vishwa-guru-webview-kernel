<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Nhost Auth return landing stub.
 *
 * This route deliberately does not validate tickets, exchange codes, create
 * sessions, or change passwords. Nhost Auth owns ticket verification. The
 * full browser session and password-reset flows will be implemented in a
 * separate Auth pass. Only a small non-sensitive flow label reaches Svelte;
 * all other query parameters are removed before rendering.
 */
final class NhostCallbackController extends Controller
{
    private const FLOWS = ['email-verification', 'password-reset'];

    /**
     * Receive a return from Nhost Auth without treating query data as proof
     * of identity or forwarding ticket/token values into the Inertia page.
     */
    public function __invoke(Request $request): SymfonyResponse
    {
        $query = $request->query->all();
        $requestedFlow = $request->query('flow');
        $flow = is_string($requestedFlow) && in_array($requestedFlow, self::FLOWS, true)
            ? $requestedFlow
            : null;

        $hasUnexpectedQuery = array_diff(array_keys($query), ['flow']) !== [];
        $hasInvalidFlow = array_key_exists('flow', $query) && $flow === null;

        if ($hasUnexpectedQuery || $hasInvalidFlow) {
            $parameters = $flow === null ? [] : ['flow' => $flow];
            $response = redirect()->route('auth.nhost.callback', $parameters, 303);

            return $this->addPrivacyHeaders($response);
        }

        $response = Inertia::render('Auth/NhostCallback', [
            'flow' => $flow ?? 'unknown',
        ])->toResponse($request);

        return $this->addPrivacyHeaders($response);
    }

    private function addPrivacyHeaders(SymfonyResponse $response): SymfonyResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
