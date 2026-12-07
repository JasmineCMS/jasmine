<?php

use App\Models\Article;
use App\Models\Author;
use App\Pages\Home;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Jasmine\Jasmine\Bread\BreadableInterface;
use Jasmine\Jasmine\Bread\Fields\InputField;
use Jasmine\Jasmine\Bread\Fields\PermissionsField;
use Jasmine\Jasmine\Bread\Manifest\FieldsManifest;
use Jasmine\Jasmine\Bread\Manifest\Section;
use Jasmine\Jasmine\Facades\Jasmine;
use Jasmine\Jasmine\Models\JasmineUser;

class LocaleArticle extends Article
{
    protected $table = 'articles';

    public static function fieldsManifest(Model&BreadableInterface $ent): FieldsManifest {
        return new FieldsManifest([new Section(12, 'main', [InputField::for('title')])]);
    }

    public static function browseableColumns(): array {
        return ['title'];
    }

    public static function browseableTimestamps(): array {
        return [];
    }
}

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config()->set('inertia.testing.ensure_pages_exist', false);

    Jasmine::registerLocales(['en', 'he']);
    Jasmine::registerBreadable(LocaleArticle::class, false);

    // the first user is the superuser; the one under test comes second
    JasmineUser::factory()->create();

    $this->article = new LocaleArticle()->setTranslations('title', ['en' => 'Hello', 'he' => 'שלום']);
    $this->article->save();
});

function actingWith(array $permissions): JasmineUser {
    $user = JasmineUser::factory()->create(['permissions' => $permissions]);
    test()->actingAs($user, config('jasmine.auth.guard'));

    return $user;
}

it('lets the permissions of a translatable breadable be granted per locale, and no other', function () {
    Jasmine::registerBreadable(Author::class, false);

    expect(Jasmine::isLocalizedPermission('models.locale-articles.edit'))->toBeTrue()
        ->and(Jasmine::isLocalizedPermission('pages.home.read'))->toBeTrue()
        ->and(Jasmine::isLocalizedPermission('models.authors.edit'))->toBeFalse()
        ->and(Jasmine::getGrantablePermissions())->toContain('models.locale-articles.edit:he', 'pages.home.edit:en')
        ->not->toContain('models.authors.edit:he');
});

it('reads a permission without a locale as every locale, and one with a locale as only that one', function () {
    $all = JasmineUser::factory()->make(['permissions' => ['models.locale-articles.edit']]);
    $he = JasmineUser::factory()->make(['permissions' => ['models.locale-articles.edit:he']]);
    $wild = JasmineUser::factory()->make(['permissions' => ['models.*']]);

    expect($all->jCanIn('models.locale-articles.edit', 'he'))->toBeTrue()
        ->and($all->jCanIn('models.locale-articles.edit'))->toBeTrue()
        ->and($he->jCanIn('models.locale-articles.edit', 'he'))->toBeTrue()
        ->and($he->jCanIn('models.locale-articles.edit', 'en'))->toBeFalse()
        ->and($he->jCanIn('models.locale-articles.edit'))->toBeTrue()
        ->and($he->jCan('models.locale-articles.edit'))->toBeFalse()
        ->and($wild->jCanIn('models.locale-articles.edit', 'en'))->toBeTrue();
});

it('browses only the locales a user may browse, opening on the first of them', function () {
    actingWith(['models.locale-articles.browse:he', 'models.locale-articles.edit:he']);

    $this->get(route('jasmine.bread.index', 'locale-articles'))->assertOk()
        ->assertInertia(fn(AssertableInertia $p) => $p->where('locale', 'he')->where('locales', ['he'])
            ->where('can', ['b', 'e'])
            ->where('paginator.data.0.title', 'שלום')
            ->where('paginator.data.0.jasmine.actions.0.url', fn(string $url) => str_contains($url, '_locale=he')));

    $this->get(route('jasmine.bread.index', ['breadable' => 'locale-articles', '_locale' => 'en']))->assertForbidden();
});

it('opens a record in a locale the user may read, and lets them save only where they may edit', function () {
    actingWith(['models.locale-articles.read', 'models.locale-articles.edit:he']);
    $edit = fn(string $l) => route('jasmine.bread.edit', [
        'breadable' => 'locale-articles', 'breadableId' => $this->article->getKey(), '_locale' => $l,
    ]);

    $this->get($edit('en'))->assertOk()
        ->assertInertia(fn(AssertableInertia $p) => $p->where('locales', ['en', 'he'])->where('can', ['r']));
    $this->get($edit('he'))->assertOk()
        ->assertInertia(fn(AssertableInertia $p) => $p->where('can', ['r', 'e']));

    $this->put($edit('en'), ['_locale' => 'en', 'v' => ['title' => 'Bye']])->assertForbidden();
    $this->put($edit('he'), ['_locale' => 'he', 'v' => ['title' => 'להתראות']])->assertRedirect();

    $this->article->refresh();
    expect($this->article->getTranslation('title', 'en'))->toBe('Hello')
        ->and($this->article->getTranslation('title', 'he'))->toBe('להתראות');
});

it('refuses a record in a locale the user may not read', function () {
    actingWith(['models.locale-articles.read:he']);

    $this->get(route('jasmine.bread.edit', [
        'breadable' => 'locale-articles', 'breadableId' => $this->article->getKey(), '_locale' => 'en',
    ]))->assertForbidden();
});

it('creates and deletes only in the locales granted', function () {
    actingWith(['models.locale-articles.add:he', 'models.locale-articles.delete:he']);

    $this->post(route('jasmine.bread.create', 'locale-articles'), ['_locale' => 'en', 'v' => ['title' => 'x']])
        ->assertForbidden();

    $delete = fn(string $l) => route('jasmine.bread.delete', [
        'breadable' => 'locale-articles', 'breadableId' => $this->article->getKey(), '_locale' => $l,
    ]);
    $this->delete($delete('en'))->assertForbidden();
    $this->delete($delete('he'))->assertRedirect();
    expect(LocaleArticle::query()->count())->toBe(0);
});

it('opens a page only in the locales the user may read', function () {
    actingWith(['pages.home.read:he', 'pages.home.add:he']);

    $this->get(route('jasmine.page.edit', ['jasminePage' => 'home', '_locale' => 'en']))->assertForbidden();
    $this->get(route('jasmine.page.edit', 'home'))->assertOk()
        ->assertInertia(fn(AssertableInertia $p) => $p->where('locale', 'he')->where('locales', ['he']));
});

it('lays the permissions out as a row per breadable and page, naming the actions that go per locale', function () {
    Jasmine::registerBreadable(Author::class, false);
    Jasmine::registerPage(Home::class, false);

    $options = PermissionsField::for('permissions')->toArray()['options'];
    $rows = collect($options->rows)->keyBy('key');

    expect($options->locales)->toBe(['en', 'he'])
        ->and($rows['models.locale-articles'])->toMatchArray([
            'group'     => 'models',
            'actions'   => ['browse', 'read', 'edit', 'add', 'delete', 'export'],
            'localized' => ['browse', 'read', 'edit', 'add', 'delete', 'export'],
        ])
        ->and($rows['models.authors']['localized'])->toBe([])
        ->and($rows['models.authors']['extra'])->toBe([])
        ->and($rows['pages.home'])->toMatchArray(['group' => 'pages', 'label' => 'Home', 'actions' => ['read', 'edit', 'add']]);
});

it('puts the actions an app adds to a model at the end of its row, and any other permission in a section', function () {
    // the shapes a large app registers
    foreach ([
        'models.locale-articles.renew', 'models.locale-articles.approve',
        'tasks.create', 'tasks.review', 'tasks.queues.view', 'tasks.queues.order', 'tasks.departments.all',
        'system.queue', 'system.scheduler', 'system.scheduler.run', 'system.logs.view',
        'dashboard.overview', 'standalone',
    ] as $p) Jasmine::registerPermission($p);
    Jasmine::registerPermission('assistant.use', localized: true);

    $options = PermissionsField::for('permissions')->toArray()['options'];
    $row = collect($options->rows)->firstWhere('key', 'models.locale-articles');
    $sections = collect($options->sections)->keyBy('key');
    $items = fn(string $s) => collect($sections[$s]['items'])->pluck('label', 'permission')->all();

    expect($row['extra'])->toBe(['renew', 'approve'])
        ->and($row['localized'])->toContain('edit')->not->toContain('renew')
        ->and(collect($options->rows)->pluck('key'))->not->toContain('tasks', 'system', 'system.scheduler')
        ->and($sections->keys()->all())->toBe(['tasks', 'system', 'dashboard', 'assistant', ''])
        ->and($items('tasks'))->toBe([
            'tasks.create'           => 'Create',
            'tasks.review'           => 'Review',
            'tasks.queues.view'      => 'Queues · View',
            'tasks.queues.order'     => 'Queues · Order',
            'tasks.departments.all'  => 'Departments · All',
        ])
        ->and($items('system'))->toBe([
            'system.queue'         => 'Queue',
            'system.scheduler'     => 'Scheduler',
            'system.scheduler.run' => 'Scheduler · Run',
            'system.logs.view'     => 'Logs · View',
        ])
        ->and($items(''))->toBe(['standalone' => 'Standalone'])
        ->and($sections['assistant']['items'][0]['localized'])->toBeTrue();
});

it('keeps the permissions a user is given as a flat list of grants', function () {
    $this->actingAs(JasmineUser::query()->find(1), config('jasmine.auth.guard'));
    $user = JasmineUser::factory()->create(['permissions' => ['models.locale-articles.read']]);

    $this->get(route('jasmine.bread.edit', ['breadable' => 'jasmine-users', 'breadableId' => $user->getKey()]))
        ->assertOk()
        ->assertInertia(fn(AssertableInertia $p) => $p->where('ent.permissions', ['models.locale-articles.read']));

    $this->put(route('jasmine.bread.edit', ['breadable' => 'jasmine-users', 'breadableId' => $user->getKey()]), [
        'v' => [
            'name'        => $user->name,
            'email'       => $user->email,
            'admin'       => false,
            'permissions' => ['models.locale-articles.read', 'models.locale-articles.edit:he', 'models.locale-articles.edit:he', ''],
        ],
    ])->assertRedirect();

    expect($user->refresh()->permissions->toArray())->toBe(['models.locale-articles.read', 'models.locale-articles.edit:he']);
});
