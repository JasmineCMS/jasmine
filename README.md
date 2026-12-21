# Jasmine CMS

A Laravel based CMS inspired by [Voyager](https://voyager.devdojo.com/).

## Screenshots

Login
![Login](https://github.com/JasmineCMS/jasmine/blob/master/screenshots/login.png?raw=true)

Bread index
![Bread index](https://github.com/JasmineCMS/jasmine/blob/master/screenshots/bread-index.png?raw=true)

Bread Edit
![Bread edit](https://github.com/JasmineCMS/jasmine/blob/master/screenshots/bread-edit.png?raw=true)

## Requirements

- PHP >= 8.4
- Laravel >= 13

#### Note

Jasmine uses [alexusmai/laravel-file-manager](https://github.com/alexusmai/laravel-file-manager)  
If you are using it already or planning to,  
you might need to tweak some configurations to prevent conflicts.

## Installation

Require JasmineCMS in your new or existing laravel app  
`composer require jasminecms/jasmine`

Publish the config file (optional, to customize routes and other options)  
`php artisan vendor:publish --tag=jasmine-config`

Link jasmine public assets to your public folder  
`php artisan jasmine:link-public-assets`

Migrate the database (be sure to make any changes to the default laravel migration prior)  
`php artisan migrate`

Create a user (1st user is super admin)  
`php artisan jasmine:create-user`

You can now log in to Jasmine,  
Navigate to `/jasmine`  
And login

### Routes

Unlike previous versions, Jasmine now registers its web and api routes automatically.  
No need to add anything to your route files.

You can control registration, prefixes and middleware via the config file:

```php
'routes' => [
    'web' => [
        'register'   => true,
        'prefix'     => 'jasmine',
        'middleware' => ['web'],
    ],
    'api' => [
        'register'   => true,
        'prefix'     => 'jasmine/api',
        'middleware' => ['api'],
    ],
],
```

Set `register` to `false` if you prefer to register the routes yourself using
`Jasmine::routes()` and `Jasmine::apiRoutes()`.

### API documentation

When api routes are registered, Jasmine generates an OpenAPI specification for all
`jasmine.api.*` routes using [Scramble](https://scramble.dedoc.co/):

- Interactive docs UI: `/{api-prefix}/docs`
- OpenAPI JSON spec: `/{api-prefix}/api.json`

The docs are only visible to authenticated Jasmine users.

### MCP server (agents)

Jasmine can serve an [MCP](https://modelcontextprotocol.io/) server, so agents can do what people do in
the admin: browse, read, create, update, delete and reorder records, edit pages, restore revisions,
edit users and their permissions, read the dashboard and handle notifications. It is off by default:

```php
'routes' => [
    // ...
    'mcp' => [
        'register'   => env('JASMINE_MCP', false),
        'path'       => 'jasmine/mcp',
        'middleware' => ['api'],
    ],
],
```

Connect an MCP client to `https://your-site/jasmine/mcp` (streamable HTTP) with a Jasmine API token as
the bearer token. The agent acts as that token's user, with that user's permissions: to limit what an
agent may do, give it a token of a user with only the permissions it needs.

#### Your own authentication

To sign agents in your own way, such as OAuth through Passport, leave `register` off and mount the server
in your routes, behind your own middleware, with `Jasmine::mcp()`:

```php
// routes/ai.php
Jasmine::mcp('/mcp/cms')
    ->middleware(['auth:api', CheckToken::using('mcp:use'), 'throttle:120,1']);
```

The agent acts as the user your middleware signs in, which must be a `JasmineUser` (a class extending
it will do); without one, every request is refused with a 401. If your users are not Jasmine users, put
the right one on Jasmine's guard in your middleware (`AuthController::guard()->setUser($jasmineUser)`).
Discovery and sign-in (`/.well-known/oauth-protected-resource`, the 401's `WWW-Authenticate`) are your
authentication's job, as laravel/mcp's `Mcp::oauthRoutes()` does for Passport. Don't mount it behind a
session (the `web` group): agents send bearer tokens. `Jasmine::mcp()` also takes a server class, to
serve one extending `JasmineServer`.

#### Keeping things from agents

A breadable or page is open to agents unless it implements `McpToggleable`. Keep one from them always
with the `DisabledInMcp` trait:

```php
use Jasmine\Jasmine\Mcp\DisabledInMcp;
use Jasmine\Jasmine\Mcp\McpToggleable;

class Invoice extends Model implements BreadableInterface, McpToggleable
{
    use Breadable, DisabledInMcp;
}
```

or decide for yourself, each time an agent asks, with your own `mcpEnabled(): bool`. A dashboard card is
kept from them with `->mcp(false)`:

```php
Jasmine::registerDashboardCard('revenue', Card::vue($sfc, $props)->mcp(false));
```

Jasmine's own users breadable takes a rule instead, set in your `AppServiceProvider`'s `boot()`. The rule
gets the user the agent acts as:

```php
JasmineUser::mcpEnabledUsing(fn(JasmineUser $agent) => $agent->admin);
```

A class of yours can take a rule the same way: implement `McpToggleable` and use `McpEnabledUsing`.

What is kept from agents is left out of `overview`, `search` and `dashboard`, and every tool refuses to
open it. Only the MCP server is affected: people and API clients still reach it, with their permissions.
Your own tools decide for themselves; `JasmineTool::enabledInMcp($classOrCard)` tells them.

#### Your own tools

Add tools to Jasmine's server in your `AppServiceProvider`:

```php
Jasmine::registerMcpTool(PublishNewsletter::class);
```

A tool extending `Jasmine\Jasmine\Mcp\Tools\JasmineTool` works as the signed-in user (`$this->user()`)
and can run Jasmine's API routes as them (`$this->api('GET', 'bread.index', [...])`); hide it from users
who may not use it with `shouldRegister()`.

Every tool runs the API routes, so the MCP server needs them registered (`routes.api.register`), and
validation, saving hooks, revisions and permission checks apply to agents exactly as they do in the UI.
Agents learn each breadable's and page's form from its fields: every field describes its value with
`toJsonSchema()`. A custom field can override `valueJsonSchema()` to describe its own:

```php
protected function valueJsonSchema(): array {
    return ['type' => 'object', 'properties' => ['from' => ['type' => 'string'], 'to' => ['type' => 'string']]];
}
```

The `fake_records` and `fake_page` tools exist only outside production.

## Registering assets

You can register Jasmine assets in your `AppServiceProvider`.

### Locales (content)

Jasmine supports multilingual content, define your content languages like so

```php
Jasmine::registerLocales(['en', 'he']);
```

### Interface locale

Jasmine's interface language files are simple JSON files.  
To add or override an interface locale, place a `{locale}.json` file in:

```
lang/vendor/jasmine/ui/he.json
```

Jasmine will automatically pick up any locale files in that directory, alongside its
built-in locales. To get started quickly, publish the built-in locale files and edit
or copy them:

```
php artisan vendor:publish --tag=jasmine-locales-ui
```

### Breadables

Breadables can be any model

In your model implement  
`Jasmine\Jasmine\Bread\BreadableInterface`  
use trait `Jasmine\Jasmine\Bread\Breadable`  
if the model has multilingual columns, also use trait  
`Jasmine\Jasmine\Bread\Translatable;`  
implement missing methods

then register your model in `AppServiceProvider`

```php
Jasmine::registerBreadable(\App\Models\MyModel::class);

// optionally control the sidebar menu item
Jasmine::registerBreadable(\App\Models\MyModel::class, addMenuItem: false);
Jasmine::registerBreadable(\App\Models\MyModel::class, menuPriority: 10);
```

Registering a breadable automatically registers its permissions
(`browse`, `read`, `edit`, `add`, `delete`, `export`) and, unless disabled, a sidebar menu item
that is hidden from users lacking the `browse` permission. A breadable that uses the
`Translatable` trait registers them as localized, so each may also be granted for one locale
(see [Permissions](#permissions)).

### Pages

Pages are very similar to models, but function as a single entity instead of a table  

Register your pages in `AppServiceProvider`

```php
Jasmine::registerPage(\App\Pages\Home::class);

// optionally control the sidebar menu item
Jasmine::registerPage(\App\Pages\Home::class, addMenuItem: false);
Jasmine::registerPage(\App\Pages\Home::class, menuPriority: 10);
```

Registering a page automatically registers its permissions (`read`, `edit`, `add`)
and, unless disabled, a submenu item under the "pages" sidebar menu that is hidden
from users lacking the `read` permission. As with breadables, a `Translatable` page's
permissions may also be granted per locale.

### Custom assets

If for some reason you wish to load custom javascript or css you can do it like so

```php
Jasmine::registerCustomStyle('https://example.com/path/to/style.css');
Jasmine::registerCustomScript('https://example.com/path/to/app.js');
```

Paths should be absolute URLs (prefer https).

### Permissions

Permissions are simple dot-notated string keys:

```php
Jasmine::registerPermission('reports.sales.view');
Jasmine::registerPermission('reports.sales.export');
```

Breadables and pages register their own permissions automatically
(`models.{key}.{browse|read|edit|add|delete|export}` and `pages.{slug}.{read|edit|add}`).

Registered permissions are rendered on the user edit screen:

- each breadable and page is a row of a matrix, with a column per standard action
  (`browse`, `read`, `edit`, `add`, `delete`, `export`); any other action registered on it,
  such as `models.contracts.renew`, is a tick at the end of its row
- every other permission is listed in a section named by the first segment of its key:
  `reports.sales.view` reads "Sales · View" under "Reports"
- granted patterns such as `models.*`, and grants no longer registered, are kept, and shown
  as tags you can remove

To translate a section item's label, add `PermissionsField.permissions.{permission}` to your
interface locale files.

You can check permissions on a user with `$user->jCan('models.post.edit')`. A granted
permission may hold `*` as a wildcard: `models.*` covers every model.

#### Permissions per locale

A localized permission may be granted for every content locale, or for one:

| Granted                   | Covers                 |
|---------------------------|------------------------|
| `models.posts.edit`       | editing in any locale  |
| `models.posts.edit:he`    | editing in Hebrew only |

Breadables and pages that use `Translatable` register theirs as localized. On the permissions
screen, a row's "Locales" button opens a box per locale. Their browse and edit screens open on,
and offer only, the locales the user may use, and every route checks the locale it works in.
Deleting a record removes all its locales, so `delete:he` is permission to delete while working
in Hebrew.

Register a permission of your own as localized with:

```php
Jasmine::registerPermission('reports.sales.view', localized: true);
```

Check a localized permission with `jCanIn()`: with a locale, may they do it in that locale; with
none, may they do it in any locale at all. Use the latter for menus and the like, as `jCan()`
alone does not see a grant for one locale.

```php
$user->jCanIn('models.posts.edit', 'he'); // models.posts.edit or models.posts.edit:he
$user->jCanIn('models.posts.edit');       // models.posts.edit, or any models.posts.edit:{locale}
```

### SideBarMenuItems

You can add items to the sidebar menu like so

```php
// internal
\Jasmine::registerSideBarMenuItem('settings', fn() => [
    'title'    => __('Settings'),
    'icon'     => 'bi-gear',
    'href'     => route('jasmine.my.route', 'my-param-value'),
    'is-route' => ['r' => 'jasmine.my.route', 'p' => ['my-param' => 'my-param-value']],
], 70);

// external
\Jasmine::registerSideBarMenuItem('site-triple', fn() => [
    'href'   => 'https://triple.co.il',
    'title'  => 'Triple',
    'icon'   => 'bi-link-45deg text-danger',
    'target' => '_blank',
], 100);
```

Items accept: `title`, `href`, `target`, `icon`, `class`, `hidden`, `is-route`.  
The third argument is the item's priority (lower = higher in the menu, default `50`).  
Items with `hidden => true` (or no `href`) are not rendered — handy for permission checks:

```php
\Jasmine::registerSideBarMenuItem('settings', fn() => [
    'title'  => __('Settings'),
    'href'   => route('jasmine.my.route'),
    'hidden' => !auth()->user()->jCan('settings.edit'),
]);
```

#### Submenu items

You can nest items under a parent menu item:

```php
// the parent — only needs a title and icon
\Jasmine::registerSideBarMenuItem('reports', fn() => [
    'title'  => __('Reports'),
    'icon'   => 'bi-graph-up',
    'opened' => false, // whether the group starts expanded
], 60);

// children
\Jasmine::registerSideBarSubMenuItem('reports', 'sales', fn() => [
    'title'    => __('Sales'),
    'href'     => route('jasmine.my.reports', 'sales'),
    'is-route' => ['r' => 'jasmine.my.reports', 'p' => ['report' => 'sales']],
], 10);

\Jasmine::registerSideBarSubMenuItem('reports', 'traffic', fn() => [
    'title' => __('Traffic'),
    'href'  => route('jasmine.my.reports', 'traffic'),
], 20);
```

Registration order doesn't matter — submenu items are merged into their parent lazily,
so you can register children before the parent (or from different service providers).  
A parent with no visible children is not rendered.

Jasmine ships with a few built-in parent items you can attach submenu items to:
`pages` (priority 30), `jasmine` (55) and `tools` (60).

### Dashboard cards

Dashboard cards let you add widgets to the Jasmine dashboard.  
A card is either a **blade** card (server rendered HTML) or a **vue** card
(a Vue SFC rendered client side).

```php
use Jasmine\Jasmine\Dashboard\DashboardCard;

// blade card
Jasmine::registerDashboardCard('welcome', DashboardCard::blade(
    fn($request) => view('dashboard.welcome', ['user' => $request->user()])
)->width(6)->priority(10));

// vue card, SFC as a string
Jasmine::registerDashboardCard('stats', DashboardCard::vue(
    <<<'VUE'
    <script setup>
    defineProps({ count: Number })
    </script>
    <template>
        <div class="card"><div class="card-body">{{ count }} posts</div></div>
    </template>
    VUE,
    props: fn($request) => ['count' => \App\Models\Post::count()],
)->width(4));

// vue card from a file
Jasmine::registerDashboardCard('orders', DashboardCard::vueFile(
    resource_path('js/jasmine-cards/Orders.vue'),
    props: fn($request) => ['recent' => \App\Models\Order::latest()->limit(5)->get()],
));
```

#### What a vue card can import

Vue cards are compiled in the browser, so they can only import what Jasmine hands them:

- `vue` and `@inertiajs/vue3`
- `vue-i18n`, `@headlessui/vue` and `@vueuse/integrations/useSortable`, fetched the first time a card imports one
- Jasmine's own components, layouts, composables and helpers under `@jasmine/js/...`, e.g.
  `@jasmine/js/layouts/AppLayout.vue` or `@jasmine/js/lib/Swal`

For editor support (types and autocompletion), put a `tsconfig.json` next to your card files that extends the one
Jasmine ships. It maps all of the above to declarations inside the package, so nothing needs to be installed:

```json
{
  "extends": "../../vendor/jasminecms/jasmine/tsconfig.dynamic.json",
  "include": ["**/*.ts", "**/*.d.ts", "**/*.vue"]
}
```

Adjust the `extends` path to where the file sits, and don't set `compilerOptions.paths` in it: that would replace
Jasmine's mappings instead of adding to them.

#### Card options

- `->width(int)` — grid width in columns, 1–12 (cards are always full width on mobile). Default `4`.
- `->priority(int)` — display order, lower comes first. Default `50`.

#### Card actions

Cards can expose server side actions, callable from the card's frontend:

```php
Jasmine::registerDashboardCard('cache', DashboardCard::blade(fn() => view('dashboard.cache'))
    ->get('status', fn($request) => ['size' => Cache::size()])
    ->post('clear', fn($request) => Cache::flush())
);
```

- `->get($name, $handler)` — read-only action (cacheable, no CSRF token)
- `->post($name, $handler)` — mutating action
- `->action($name, $handler, $method)` — any of `GET`, `POST`, `PUT`, `DELETE`

#### Card permissions

`->permission('some.permission')` hides the card from users who lack it, and refuses its actions with a 403.

#### Breadable widgets

The same cards can sit above a breadable's browse table. Declare them on the model with `browseWidgets()`
(use `Jasmine\Jasmine\Cards\Card`). Renderers, props and actions get a `BrowseContext` after the request,
whose `query()` is the breadable's query narrowed down to the filters and search the page currently shows —
so the widgets follow the table as it is filtered:

```php
use Jasmine\Jasmine\Bread\BrowseContext;
use Jasmine\Jasmine\Cards\Card;

public static function browseWidgets(): array {
    return [
        'revenue' => Card::vueFile(resource_path('js/jasmine-cards/Revenue.vue'),
            props: fn($request, BrowseContext $ctx) => ['total' => $ctx->query()->sum('amount')],
        )->width(4)->post('export', fn($request, BrowseContext $ctx) => /* ... */),
    ];
}
```

`BrowseContext` also exposes `filters`, `search`, `locale` and `breadable`. Widgets load deferred, so a slow
one never holds up the table, and they need the breadable's `browse` permission on top of their own.

### Notifications

Jasmine shows Laravel [database notifications](https://laravel.com/docs/notifications#database-notifications)
sent to Jasmine users: a bell in the top bar with the unread count, a dropdown of the latest ones and a full
list at `/jasmine/notifications`. Your app only dispatches them:

```php
use Illuminate\Notifications\Notification;
use Jasmine\Jasmine\Notifications\JasmineNotificationData;

class AlertOpened extends Notification
{
    public function __construct(private Alert $alert) {}

    public function via(object $notifiable): array {
        return ['database'];
    }

    public function toArray(object $notifiable): array {
        return JasmineNotificationData::make('Alert opened')
            ->message($this->alert->summary)
            ->url(route('jasmine.bread.edit', ['alerts', $this->alert->id]))
            ->icon('bi-exclamation-triangle')
            ->warning()
            ->toArray();
    }
}

Notification::send(JasmineUser::all(), new AlertOpened($alert));
```

A plain array of the same shape works too:

| key       | required | notes                                                                    |
|-----------|----------|--------------------------------------------------------------------------|
| `title`   | yes      | falls back to the notification class name, e.g. "Alert Opened"           |
| `message` | no       | plain text                                                               |
| `url`     | no       | opened in the same tab when clicked; the notification is marked read     |
| `icon`    | no       | a Bootstrap Icons class, default `bi-bell`                               |
| `level`   | no       | `info` (default), `success`, `warning` or `danger` — colours the icon    |

The date comes from the notification itself. URLs under the Jasmine prefix open as a normal Jasmine page;
any other URL gets a full page load.

#### Live updates

The unread count refreshes on every page load, and in the background in one of two ways:

- **Polling** (always available): every `jasmine.notifications.poll` seconds (default `300`, `0` turns it
  off) while the tab is visible. Polls don't count as activity: Jasmine signs a user out once they've been
  idle for `session.lifetime` minutes, however long the tab polls.
- **Broadcasting**: when your app has a real broadcaster (`broadcasting.default` is not `null`/`log`),
  Jasmine pushes a `notifications.updated` event on the private channel `jasmine.user.{id}` whenever a
  Jasmine user gets a database notification or marks one read. Your notifications don't need the
  `broadcast` channel. Polling pauses while the socket is connected and resumes if it drops.

Broadcast events go through your queue like any other `ShouldBroadcast` event, so a queue worker must be
running unless the queue is `sync`. A broadcaster failure is reported and never stops the notification
from being stored.

On the browser side, Jasmine connects in this order:

1. `window.Echo`, if your app sets one from a [custom asset](#custom-assets). Use this for any broadcaster
   (Ably, socket.io, ...). Jasmine's channel auth works through your `/broadcasting/auth` as well as its
   own.
2. Its own Echo client for `reverb` and `pusher`, configured from `jasmine.notifications.echo.<driver>`.
   These options default to the `VITE_REVERB_*` / `VITE_PUSHER_*` env values your frontend already uses,
   and are sent to the browser, so put only public keys and hosts there. Channel auth goes through
   `/jasmine/broadcasting/auth`, which requires a completed MFA check.
3. Polling only.

```dotenv
JASMINE_NOTIFICATIONS_POLL=300        # seconds, 0 = off
JASMINE_NOTIFICATIONS_BROADCAST=      # empty = auto, true/false to force
```

#### The `notifications` table

Jasmine ships a migration for Laravel's standard `notifications` table. It only creates the table when it's
missing and never drops it, so an app that already has one (from `php artisan make:notifications-table`) is
left as is.

#### Morph maps

If your app calls `Relation::enforceMorphMap()` without mapping `JasmineUser`, Jasmine registers the
`jasmine_user` alias for it. To use a different alias, map it yourself:

```php
Relation::enforceMorphMap(['admin_user' => \Jasmine\Jasmine\Models\JasmineUser::class, /* ... */]);
```

Apps without an enforced morph map keep storing the class name.

### Flash dialogs

Flash `swal` to the session to show a [SweetAlert2](https://sweetalert2.github.io/) dialog on the next page.
Its value is the dialog's options:

```php
return back()->with('swal', ['icon' => 'success', 'title' => 'Saved', 'toast' => true]);
```

To send the answer back to the server, add `submit`. Confirming the dialog sends it to `url` through Inertia,
so the response can flash its own dialog. Dismissing it sends nothing.

```php
return back()->with('swal', [
    'title'            => 'Terminate early',
    'input'            => 'date',
    'showCancelButton' => true,
    'submit'           => [
        'url'    => route('contracts.terminate', $contract),
        'method' => 'post', // lowercase, defaults to post
    ],
]);
```

The answer arrives as `value`, here `$request->input('value')`. An object answer is sent as is, so its keys become
the request's fields.

### Route groups

You can register your own route groups inside Jasmine's route scope — useful both for
packages extending Jasmine and for app specific admin routes.  
Groups are registered in one of three scopes:

```php
// routes behind Jasmine authentication (admin panel routes)
Jasmine::registerAuthenticatedRouteGroup(function () {
    Route::get('my-reports/{report}', MyReportController::class)->name('jasmine.my.reports');
});

// stateless api routes
Jasmine::registerApiRouteGroup(function () {
    Route::get('my-endpoint', MyApiController::class)->name('jasmine.api.my-endpoint');
});

// guest routes (no authentication)
Jasmine::registerGuestRouteGroup(function () {
    Route::get('public-status', PublicStatusController::class);
});
```

Groups can optionally be named, which allows replacing or removing them
(registering the same id twice throws a `LogicException`):

```php
Jasmine::registerAuthenticatedRouteGroup($closure, 'my-plugin');

// later, e.g. in an app overriding a plugin's routes
Jasmine::unregisterAuthenticatedRouteGroup('my-plugin');
Jasmine::registerAuthenticatedRouteGroup($otherClosure, 'my-plugin');
```

`unregisterApiRouteGroup()`, `unregisterGuestRouteGroup()` and `resetRouteGroups()`
are also available.

### Oauth2 SSO

You can register oauth2 providers to enable sso login to jasmine

Facebook example

```php
Jasmine::registerOauth2Sso(
    'Facebook', //name
    'https://www.facebook.com/images/fb_icon_325x325.png', //icon
    '{client_id}',
    '{client_secret}',
    'https://www.facebook.com/v3.3/dialog/oauth',
    'https://graph.facebook.com/v3.3/oauth/access_token',
    ['email'],
    false, // accepts boolean or callback
    function ($token) {
        $token = json_decode($token, true);

        $res = Http::asJson()->get('https://graph.facebook.com/v3.3/me', [
            'access_token' => $token['access_token'],
            'fields'       => 'name,email',
        ]);

        return [
            'name'  => $res->json('name'),
            'email' => $res->json('email'),
        ];
    },
);
```
