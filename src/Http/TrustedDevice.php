<?php

namespace Jasmine\Jasmine\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Jasmine\Jasmine\Models\JasmineUser;

/**
 * "Don't ask for MFA on this device": a long-lived cookie that stands in for the
 * second factor once a session no longer carries `jasmine.2fa_confirmed`
 * (expired, idled out, wiped by a deploy, or signed back in by remember-me).
 *
 * The cookie holds `userId|token`, where token is the user's `otp_remember_token`.
 * One token per user, shared by all of their trusted devices: cycling it
 * (TrustedDevice::forgetAll) revokes every one of them at once. The cookie is
 * encrypted by the `web` group like any other, and survives logout on purpose.
 */
class TrustedDevice
{
    public static function cookieName(): string {
        return 'jasmine_trusted_device_' . config('jasmine.auth.guard');
    }

    /** Lifetime in days; 0 turns the feature off. */
    public static function days(): int {
        return max(0, (int)config('jasmine.auth.mfa.trust_device_days', 30));
    }

    public static function enabled(): bool {
        return static::days() > 0;
    }

    /** Mark the current device as trusted for this user. */
    public static function remember(JasmineUser $user): void {
        if (!static::enabled()) return;

        if (!$user->otp_remember_token) {
            $user->otp_remember_token = Str::random(60);
            $user->save();
        }

        Cookie::queue(Cookie::make(
            static::cookieName(),
            $user->getKey() . '|' . $user->otp_remember_token,
            static::days() * 24 * 60,
        ));
    }

    /** Whether the request carries a valid trust cookie for this user. */
    public static function trusts(Request $request, JasmineUser $user): bool {
        if (!static::enabled() || !$user->otp_remember_token) return false;

        $value = $request->cookie(static::cookieName());
        if (!is_string($value)) return false;

        [$id, $token] = array_pad(explode('|', $value, 2), 2, '');

        return (string)$user->getKey() === $id && hash_equals($user->otp_remember_token, $token);
    }

    /** Revoke trust on every device. The caller saves the user. */
    public static function forgetAll(JasmineUser $user): void {
        $user->otp_remember_token = null;
    }
}
