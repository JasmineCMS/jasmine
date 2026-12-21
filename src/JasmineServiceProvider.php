<?php

namespace Jasmine\Jasmine;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Image\ImageServiceProvider;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\ImageManager;
use Jasmine\Jasmine\Bread\BreadableContext;
use Jasmine\Jasmine\Console\Commands\CreateUser;
use Jasmine\Jasmine\Console\Commands\LinkPublicAssets;
use Jasmine\Jasmine\Console\Commands\ModelMake;
use Jasmine\Jasmine\Console\Commands\PageMake;
use Jasmine\Jasmine\Http\Controllers\AuthController;
use Jasmine\Jasmine\Http\Middleware\ApiMiddleware;
use Jasmine\Jasmine\Http\Middleware\Authenticate;
use Jasmine\Jasmine\Http\Middleware\AuthenticateSession;
use Jasmine\Jasmine\Http\Middleware\FileManagerMiddleware;
use Jasmine\Jasmine\Http\Middleware\MfaConfirmed;
use Jasmine\Jasmine\Models\JasmineUser;

class JasmineServiceProvider extends ServiceProvider
{
    public function register(): void {
        $this->app->singleton('jasmine', fn() => new Jasmine);

        $this->mergeConfigFrom(realpath(__DIR__ . '/../config/jasmine.php'), 'jasmine');
        $this->registerAuthConf();

        $this->overwriteFileManagerConfig();

        Scramble::ignoreDefaultRoutes();
    }

    public function boot(): void {
        if ($this->app->runningInConsole()) {
            $this->commands([
                CreateUser::class,
                LinkPublicAssets::class,
                ModelMake::class,
                PageMake::class,
            ]);

            $this->publishes(
                [realpath(__DIR__ . '/../config/jasmine.php') => config_path('jasmine.php')],
                ['config', 'jasmine-config']
            );

            $this->publishes(
                [realpath(__DIR__ . '/../resources/locales/ui') => lang_path('vendor/jasmine/ui')],
                ['jasmine-locales-ui']
            );

            $this->publishes(
                [realpath(__DIR__ . '/../resources/locales/manifest') => lang_path('vendor/jasmine/manifest')],
                ['jasmine-locales-manifest']
            );
        }

        $this->loadViewsFrom(realpath(__DIR__ . '/../resources/views'), 'jasmine');

        $this->keepInterventionImageBinding();

        $this->loadMigrationsFrom(realpath(__DIR__ . '/../database/migrations'));

        $jasmine = $this->app->make('jasmine');

        // after the host's providers, so we see its enforceMorphMap() call
        $this->app->booted(fn() => $this->registerMorphAlias());

        // after the host's providers, so broadcasting config is final
        $this->app->booted(function () use ($jasmine) {
            if ($jasmine->broadcastsNotifications()) $jasmine->registerNotificationChannel();
        });

        Event::listen(NotificationSent::class, function (NotificationSent $e) use ($jasmine) {
            if ($e->channel === 'database' && $e->notifiable instanceof JasmineUser) {
                $jasmine->notificationsChanged($e->notifiable);
            }
        });

        // routes
        $this->app->booted(function () use ($jasmine) {
            if (config('jasmine.routes.web.register')) {
                Route::middleware(config('jasmine.routes.web.middleware'))
                    ->prefix(config('jasmine.routes.web.prefix'))->group(fn() => $jasmine->routes());
            }

            if (config('jasmine.routes.api.register')) {
                $path = trim(config('jasmine.routes.api.prefix'), '/');

                Route::middleware(config('jasmine.routes.api.middleware'))
                    ->prefix($path)->group(fn() => $jasmine->apiRoutes());

                // OpenAPI
                Scramble::registerApi('jasmine', [
                    'info'    => ['version' => '1.0'],
                    'servers' => ['Jasmine API' => '/'],
                ])->routes(fn(\Illuminate\Routing\Route $r) => $r->named('jasmine.api.*'))
                    ->afterOpenApiGenerated(function (OpenApi $openApi) {
                        $openApi->secure(SecurityScheme::http('bearer'));
                    });

                Gate::define('viewApiDocs', function (?Authenticatable $user = null) {
                    return AuthController::guard()->check();
                });

                Scramble::registerUiRoute($path . '/docs', 'jasmine');
                Scramble::registerJsonSpecificationRoute($path . '/api.json', 'jasmine');

                // MCP with Jasmine's API tokens; its tools run the API routes above, so it is only there with them.
                // Apps with their own authentication mount it themselves, with Jasmine::mcp().
                if (config('jasmine.routes.mcp.register')) Route::middleware(config('jasmine.routes.mcp.middleware'))
                    ->group(fn() => app('jasmine')->mcp(config('jasmine.routes.mcp.path'))
                        ->middleware(ApiMiddleware::class)->name('jasmine.mcp'));
            }
        });

        $this->jasmine();
    }

    private function registerAuthConf(): void {
        $guard = config('jasmine.auth.guard');
        $provider = config('jasmine.auth.broker');

        config([
            "auth.guards.$guard"           => config("auth.guards.$guard", [
                'driver'   => 'session',
                'provider' => $provider,
            ]),
            "auth.providers.$provider"     => config("auth.providers.$provider", [
                'driver' => 'eloquent',
                'model'  => JasmineUser::class,
            ]),
            'auth.passwords.jasmine_users' => config('auth.passwords.jasmine_users', [
                'provider' => 'jasmine_users',
                'table'    => 'jasmine_password_resets',
                'expire'   => 60,
            ]),
        ]);
    }

    /**
     * Hosts that enforce a morph map can't store JasmineUser on a polymorphic
     * relation (e.g. notifications) unless it's mapped. Map it for them when they
     * haven't; hosts without an enforced map keep storing the class name, so
     * their existing rows still resolve.
     */
    private function registerMorphAlias(): void {
        if (!Relation::requiresMorphMap()) return;
        if (Relation::getMorphAlias(JasmineUser::class) !== JasmineUser::class) return;

        Relation::morphMap(['jasmine_user' => JasmineUser::class]);
    }

    /**
     * Laravel 13's deferred ImageServiceProvider binds "image" as well, and takes it over from
     * Intervention's the first time it is resolved. Its gd and imagick drivers need intervention/image v4,
     * but the file manager pins intervention/image-laravel ^1, so v3, and makes its thumbnails and previews
     * through Intervention's Image facade, on that binding. While v3 is installed Laravel's image api cannot
     * work anyway, so the binding is left to Intervention, unless the app chose an images.default driver
     * of its own, one that may not need Intervention.
     *
     * @internal public for the tests
     */
    public function keepInterventionImageBinding(): void {
        if (!class_exists(\Intervention\Image\Laravel\ServiceProvider::class)) return;
        if (method_exists(ImageManager::class, 'usingDriver')) return;
        if (!in_array(config('images.default', 'gd'), ['gd', 'imagick'], true)) return;
        if (!array_key_exists('image', $this->app->getBindings())) return;

        $deferred = $this->app->getDeferredServices();
        if (($deferred['image'] ?? null) !== ImageServiceProvider::class) return;

        unset($deferred['image']);
        $this->app->setDeferredServices($deferred);
    }

    private function overwriteFileManagerConfig(): void {
        config()->set('file-manager.middleware', [
            'web',
            Authenticate::class,
            AuthenticateSession::class,
            MfaConfirmed::class,
            FileManagerMiddleware::class,
        ]);
        config()->set('file-manager.routePrefix', 'jasmine/file-manager');
    }

    private function jasmine(): void {
        /** @var Jasmine $jasmine */
        $jasmine = $this->app->make('jasmine');

        Route::bind('breadable',
            fn(string $v) => new BreadableContext($v, $jasmine->getBreadables()[$v] ?? abort(404))
        );

        $jasmine->registerBreadable(JasmineUser::class, false);

        $jasmine->registerSideBarMenuItem('dashboard', fn() => [
            'title'    => 'Dashboard',
            'is-route' => 'jasmine.dashboard',
            'href'     => route('jasmine.dashboard'),
            'icon'     => 'bi-speedometer2',
        ], 10);

        $jasmine->registerSideBarMenuItem('file_manager', fn() => [
            'title'    => 'File Manager',
            'href'     => route('jasmine.file-manager.show'),
            'is-route' => 'jasmine.file-manager.show',
            'icon'     => 'bi-folder2-open',
        ], 20);

        $jasmine->registerSideBarMenuItem('pages', fn() => [
            'title'    => 'Pages',
            'icon'     => 'bi-file-text',
            'children' => [],
        ], 30);

        $jasmine->registerSideBarMenuItem('jasmine', fn() => [
            'title'    => 'Jasmine',
            'icon'     => 'bi-file-text',
            'children' => [],
        ], 55);

        $jasmine->registerSideBarSubMenuItem('jasmine', 'users', fn() => [
            'title'    => 'Users',
            'href'     => route('jasmine.bread.index', JasmineUser::getBreadableKey()),
            'is-route' => ['r' => 'jasmine.bread.*', 'p' => ['breadable' => JasmineUser::getBreadableKey()]],
            'icon'     => JasmineUser::getMenuIcon(),
            'hidden'   => !AuthController::guard()->user()?->jCan('models.jasmine-users.browse'),
        ]);

        $jasmine->registerSideBarMenuItem('tools', fn() => [
            'title'    => 'Tools',
            'icon'     => 'bi-tools',
            'children' => [],
        ], 60);
    }
}
