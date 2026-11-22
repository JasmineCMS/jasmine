<?php

namespace Jasmine\Jasmine\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Jasmine\Jasmine\Http\Controllers\AuthController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a Jasmine user out after `session.lifetime` minutes without real activity.
 *
 * Every request re-saves the session, which pushes back its expiry in every
 * driver, so background requests (notification polls) would keep an open tab
 * signed in forever. Passive routes are let through without counting as activity.
 *
 * An idle session is treated exactly as if it had expired: only this device's
 * session ends. A remember-me cookie signs the user straight back in, and the
 * remember token is never cycled — that would sign out every other remembered
 * device too (which is what SessionGuard::logout() does).
 */
class EnforceIdleTimeout
{
    public const string KEY = 'jasmine.last_activity';

    /** Route names that don't count as activity. */
    public const array PASSIVE = ['jasmine.notifications.unread'];

    /** @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response {
        $guard = AuthController::guard();
        if (!$guard->check()) return $next($request);

        $session = $request->session();
        $last = $session->get(self::KEY);
        $lifetime = (int)config('session.lifetime') * 60;

        if (is_int($last) && $lifetime > 0 && now()->getTimestamp() - $last > $lifetime) {
            $this->expire($request);
            $last = null;
        }

        if (!$request->routeIs(...self::PASSIVE) || !is_int($last)) {
            $session->put(self::KEY, now()->getTimestamp());
        }

        return $next($request);
    }

    /**
     * End this device's session, then let remember-me take over as it would for
     * a session the driver had expired. Throws when nothing signs the user back in.
     */
    private function expire(Request $request): void {
        $guard = AuthController::guard();
        $session = $request->session();
        $recaller = $guard->getRecallerName();

        if (!$request->cookies->has($recaller)) {
            $guard->logoutCurrentDevice();
        }

        $session->invalidate();
        $session->regenerateToken();

        if ($request->cookies->has($recaller)) {
            // Re-resolves from the remember-me cookie into the fresh session.
            $guard->forgetUser();
            if ($guard->check()) return;

            Cookie::queue(Cookie::forget($recaller));
        }

        throw new AuthenticationException(
            'Unauthenticated.', [config('jasmine.auth.guard')], route('jasmine.login')
        );
    }
}
