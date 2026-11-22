<?php

use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jasmine\Jasmine\Http\TrustedDevice;
use Jasmine\Jasmine\Models\JasmineUser;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

beforeEach(fn() => $this->withoutVite());

function tdGuard(): string {
    return config('jasmine.auth.guard');
}

function tdUser(): JasmineUser {
    return JasmineUser::factory()->create(['otp_secret' => new Google2FA()->generateSecretKey()]);
}

/**
 * Pass the OTP challenge, returning the trust cookie value queued (or null).
 */
function tdPassChallenge(JasmineUser $user, bool $trust): ?string {
    $res = test()->actingAs($user, tdGuard())->post(route('jasmine.2fa.otp'), [
        'code'         => new Google2FA()->getCurrentOtp($user->otp_secret),
        'trust_device' => $trust,
    ]);

    $cookie = collect($res->headers->getCookies())->first(fn($c) => $c->getName() === TrustedDevice::cookieName());

    return $cookie ? CookieValuePrefix::remove(decrypt($cookie->getValue(), false)) : null;
}

it('sets no trust cookie unless asked', function () {
    expect(tdPassChallenge(tdUser(), false))->toBeNull();
});

it('skips the challenge on a trusted device in a fresh session', function () {
    $user = tdUser();
    $cookie = tdPassChallenge($user, true);
    expect($cookie)->not->toBeNull();

    // A new session (expired, idled out, redeployed) on the same device.
    $this->flushSession();
    $this->actingAs($user->fresh(), tdGuard())
        ->withCookie(TrustedDevice::cookieName(), $cookie)
        ->get(route('jasmine.dashboard'))
        ->assertOk();
});

it('creates the shared trust token on first use', function () {
    $user = tdUser();
    expect($user->otp_remember_token)->toBeNull();

    TrustedDevice::remember($user);

    expect($user->fresh()->otp_remember_token)->not->toBeNull();
});

it('still challenges a device without the cookie', function () {
    $user = tdUser();
    tdPassChallenge($user, true);

    $this->flushSession();
    $this->actingAs($user->fresh(), tdGuard())
        ->get(route('jasmine.dashboard'))
        ->assertRedirect(route('jasmine.2fa'));
});

it('ignores a cookie earned by a different user', function () {
    $cookie = tdPassChallenge(tdUser(), true);
    $other = tdUser();
    $other->otp_remember_token = explode('|', $cookie, 2)[1]; // even with the same token
    $other->save();

    $this->flushSession();
    $this->actingAs($other, tdGuard())
        ->withCookie(TrustedDevice::cookieName(), $cookie)
        ->get(route('jasmine.dashboard'))
        ->assertRedirect(route('jasmine.2fa'));
});

it('revokes trust on every device when remembered devices are forgotten', function () {
    $user = tdUser();
    $cookie = tdPassChallenge($user, true);

    $this->actingAs($user->fresh(), tdGuard())
        ->post(route('jasmine.profile.show'), [
            '_sec'                      => 'password',
            'password'                  => 'password',
            'new_password'              => 'a-brand-new-password',
            'new_password_confirmation' => 'a-brand-new-password',
            'forget_remembered_devices' => true,
        ])->assertSessionHasNoErrors();

    expect(TrustedDevice::trusts(
        request()->duplicate(cookies: [TrustedDevice::cookieName() => $cookie]), $user->fresh(),
    ))->toBeFalse();
});

it('hides the option when disabled', function () {
    config(['jasmine.auth.mfa.trust_device_days' => 0]);

    expect(tdPassChallenge(tdUser(), true))->toBeNull();

    $this->flushSession();
    $this->actingAs(tdUser(), tdGuard())
        ->get(route('jasmine.2fa'))
        ->assertInertia(fn($page) => $page->where('trustDeviceDays', 0));
});
