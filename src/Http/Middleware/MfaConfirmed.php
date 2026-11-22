<?php

namespace Jasmine\Jasmine\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Jasmine\Jasmine\Http\Controllers\AuthController;
use Jasmine\Jasmine\Http\TrustedDevice;
use Jasmine\Jasmine\Models\JasmineUser;
use Symfony\Component\HttpFoundation\Response;

class MfaConfirmed
{
    /**  @param Closure(Request): (Response) $next */
    public function handle(Request $request, Closure $next): Response {
        /** @var JasmineUser|null $user */
        $user = AuthController::guard()->user();

        if ($user === null) return $next($request);

        if ($user->hasTwoFactor()) {
            if (static::confirmed($user)) return $next($request);

            return redirect()->guest(route('jasmine.2fa'));
        }

        // No second factor enrolled: when one is required, the profile page
        // (where enrollment lives) stays reachable and everything else lands there.
        if (static::requiredFor($user) && !$request->routeIs('jasmine.profile.*')) {
            return redirect()->route('jasmine.profile.show');
        }

        return $next($request);
    }

    /**
     * Whether this session is past the MFA gate, for places that can't redirect
     * (e.g. broadcast channel auth, which may arrive through the host's own route).
     */
    public static function satisfiedBy(JasmineUser $user): bool {
        if ($user->hasTwoFactor()) return static::confirmed($user);

        return !static::requiredFor($user);
    }

    /**
     * Whether this session has passed the second factor — either in this session,
     * or earlier on a device the user chose to trust, in which case the session
     * is marked confirmed so later requests skip the cookie check.
     */
    public static function confirmed(JasmineUser $user): bool {
        if (session('jasmine.2fa_confirmed') === $user->getKey()) return true;
        if (!TrustedDevice::trusts(request(), $user)) return false;

        session(['jasmine.2fa_confirmed' => $user->getKey()]);

        return true;
    }

    /**
     * Whether the MFA requirement applies to this user's current session.
     * Keyed to the user like `jasmine.2fa_confirmed` — session data survives
     * login()/regenerate(), so a bare flag could leak across users.
     */
    public static function requiredFor(JasmineUser $user): bool {
        return (bool)config('jasmine.auth.mfa.required')
            && session('jasmine.sso_login') !== $user->getKey();
    }
}
