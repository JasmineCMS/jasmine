<?php

namespace Jasmine\Jasmine\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Jasmine\Jasmine\Facades\Jasmine;
use Jasmine\Jasmine\Http\Controllers\AuthController;
use Jasmine\Jasmine\Models\JasmineUser;
use Symfony\Component\HttpFoundation\Response;

class AppMiddleware
{
    /** The cookie keeping the ui locale for this browser, so the login page speaks it too. */
    public const string LOCALE_COOKIE = 'jasmine_locale';

    /**  @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response {
        $this->localize($request);

        $response = $next($request);

        return $response;
    }

    /**
     * The ui locale: one chosen now (?locale=) is kept on the user, in the
     * session and in a cookie; otherwise the signed-in user's, the session's,
     * this browser's, then the app's. Kept on the user, it outlives sign-outs
     * and idle timeouts, and follows them to every device.
     */
    private function localize(Request $request): void {
        $allowed = Jasmine::getUiLocales();
        $user = AuthController::guard()->user();
        $user = $user instanceof JasmineUser ? $user : null;

        $chosen = $request->query('locale');
        if (is_string($chosen) && in_array($chosen, $allowed, true)) {
            session(['jasmine.locale' => $chosen]);
            Cookie::queue(self::LOCALE_COOKIE, $chosen, 60 * 24 * 365 * 5);
        } else {
            $chosen = null;
        }

        /** One chosen now, or before they signed in, or before users kept theirs, becomes theirs. */
        $adopt = $chosen ?? ($user?->locale === null ? session('jasmine.locale') : null);
        if ($user !== null && in_array($adopt, $allowed, true) && $user->locale !== $adopt) {
            $user->locale = $adopt;
            $user->saveQuietly();
        }

        $stored = $user->locale ?? session('jasmine.locale') ?? $request->cookie(self::LOCALE_COOKIE);
        app()->setLocale(in_array($stored, $allowed, true) ? $stored : config('app.locale'));
    }
}
