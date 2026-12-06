<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Jasmine\Jasmine\Http\Middleware\AppMiddleware;
use Jasmine\Jasmine\Models\JasmineUser;

uses(RefreshDatabase::class);

beforeEach(fn() => $this->withoutVite());

function localeGuard(): string {
    return config('jasmine.auth.guard');
}

it('keeps the locale a user chooses on them, so it outlives their session', function () {
    $user = JasmineUser::factory()->create();

    $this->actingAs($user, localeGuard())->get(route('jasmine.dashboard', ['locale' => 'he']))
        ->assertOk()->assertCookie(AppMiddleware::LOCALE_COOKIE, 'he');
    expect($user->fresh()->locale)->toBe('he');

    $this->flushSession();
    $this->actingAs($user->fresh(), localeGuard())->get(route('jasmine.dashboard'));
    expect(app()->getLocale())->toBe('he');
});

it('adopts the locale already in the session of a user who has none kept', function () {
    $user = JasmineUser::factory()->create();

    $this->actingAs($user, localeGuard())->withSession(['jasmine.locale' => 'he'])->get(route('jasmine.dashboard'));

    expect($user->fresh()->locale)->toBe('he')->and(app()->getLocale())->toBe('he');
});

it('speaks the browser\'s locale to a guest, and ignores one it does not offer', function () {
    $this->withCookie(AppMiddleware::LOCALE_COOKIE, 'he')->get(route('jasmine.login'));
    expect(app()->getLocale())->toBe('he');

    $user = JasmineUser::factory()->create();
    $this->actingAs($user, localeGuard())->get(route('jasmine.dashboard', ['locale' => 'xx']));
    expect($user->fresh()->locale)->toBeNull();
});
