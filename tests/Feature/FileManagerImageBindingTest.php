<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Image\ImageManager as LaravelImageManager;
use Illuminate\Image\ImageServiceProvider;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager as InterventionImageManager;
use Jasmine\Jasmine\JasmineServiceProvider;
use Jasmine\Jasmine\Models\JasmineUser;

uses(RefreshDatabase::class);

/**
 * Puts back what Laravel had before Jasmine booted: its image provider deferred, nothing resolved yet.
 */
function deferLaravelImageProvider(): void {
    app()->forgetInstance('image');
    app()->setDeferredServices(app()->getDeferredServices() + ['image' => ImageServiceProvider::class]);
}

function keepInterventionImageBinding(): void {
    app()->getProvider(JasmineServiceProvider::class)->keepInterventionImageBinding();
}

it('leaves the image binding to intervention, so the file manager can make thumbnails', function () {
    expect(app()->getDeferredServices())->not->toHaveKey('image')
        ->and(app('image'))->toBeInstanceOf(InterventionImageManager::class);

    $disk = config('file-manager.diskList.0');
    Storage::fake($disk);
    $jpeg = imagecreatetruecolor(200, 150);
    ob_start();
    imagejpeg($jpeg);
    Storage::disk($disk)->put('photo.jpg', ob_get_clean());

    $response = $this->actingAs(JasmineUser::factory()->create(), config('jasmine.auth.guard'))
        ->get(route('fm.thumbnails', ['disk' => $disk, 'path' => 'photo.jpg']))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    expect(array_slice(getimagesizefromstring($response->getContent()), 0, 2))->toBe([80, 80]);
});

it('leaves the image binding to laravel when the app chose an images driver of its own', function () {
    deferLaravelImageProvider();
    config()->set('images.default', 'remote');

    keepInterventionImageBinding();

    expect(app()->getDeferredServices()['image'])->toBe(ImageServiceProvider::class)
        ->and(app('image'))->toBeInstanceOf(LaravelImageManager::class);
});

it('takes the image binding from laravel for the gd and imagick drivers', function (string $driver) {
    deferLaravelImageProvider();
    config()->set('images.default', $driver);

    keepInterventionImageBinding();

    expect(app('image'))->toBeInstanceOf(InterventionImageManager::class);
})->with(['gd', 'imagick']);

it('leaves the image binding to laravel when intervention has not bound it', function () {
    app()->offsetUnset('image');
    deferLaravelImageProvider();

    keepInterventionImageBinding();

    expect(app('image'))->toBeInstanceOf(LaravelImageManager::class);
});
