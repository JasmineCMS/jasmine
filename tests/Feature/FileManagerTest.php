<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Jasmine\Jasmine\Models\JasmineUser;

uses(RefreshDatabase::class);

it('gives the file manager a base url ending in a slash, so the urls it appends to it reach its routes', function () {
    $user = JasmineUser::factory()->create();

    $response = $this->actingAs($user, config('jasmine.auth.guard'))
        ->get(route('jasmine.file-manager.standalone'))
        ->assertOk();

    $baseUrl = $response->viewData('settings')['baseUrl'];
    expect($baseUrl)->toBe(route('jasmine.file-manager.show') . '/');

    foreach (['preview', 'thumbnails', 'download', 'stream-file'] as $action) {
        $route = app('router')->getRoutes()->match(request()->create($baseUrl . $action));
        expect($route->uri())->toBe(config('file-manager.routePrefix') . '/' . $action);
    }
});
