<?php

use App\Models\Article;
use App\Pages\Home;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Jasmine\Jasmine\Bread\BreadableInterface;
use Jasmine\Jasmine\Bread\Fields\InputField;
use Jasmine\Jasmine\Bread\Fields\TextareaField;
use Jasmine\Jasmine\Bread\Manifest\FieldsManifest;
use Jasmine\Jasmine\Bread\Manifest\Section;
use Jasmine\Jasmine\Cards\Card;
use Jasmine\Jasmine\Facades\Jasmine;
use Jasmine\Jasmine\Mcp\ApiBridge;
use Jasmine\Jasmine\Mcp\DisabledInMcp;
use Jasmine\Jasmine\Mcp\McpToggleable;
use Jasmine\Jasmine\Mcp\Tools\JasmineTool;
use Jasmine\Jasmine\Models\JasmineUser;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response as McpResponse;

class McpArticle extends Article
{
    protected $table = 'articles';

    public static function fieldsManifest(Model&BreadableInterface $ent): FieldsManifest {
        return new FieldsManifest([new Section(12, 'main', [
            InputField::for('title')->setValidation(['required', 'string', 'max:20']),
            TextareaField::for('content'),
            // on the form, but not a column the model keeps
            InputField::for('ghost'),
        ])]);
    }

    public static function browseableColumns(): array {
        return ['title'];
    }

    public static function browseableTimestamps(): array {
        return [];
    }
}

/**
 * The same articles, kept from agents.
 */
class McpClosedArticle extends McpArticle implements McpToggleable
{
    use DisabledInMcp;
}

/**
 * Open to agents while the app says so.
 */
class McpSwitchedArticle extends McpArticle implements McpToggleable
{
    public static bool $open = true;

    public function mcpEnabled(): bool {
        return static::$open;
    }
}

/**
 * A page kept from agents.
 */
class ClosedHome extends Home implements McpToggleable
{
    use DisabledInMcp;
}

/**
 * An app's own sign-in, as `auth:api` would do it: whoever `X-Test-User` names, on the app's guard.
 */
class McpHostAuth
{
    public function handle(HttpRequest $request, Closure $next) {
        $id = $request->header('X-Test-User');
        if ($id === 'stranger') Auth::setUser(new GenericUser(['id' => 99]));
        elseif ($id) Auth::setUser(JasmineUser::findOrFail($id));

        return $next($request);
    }
}

/**
 * An app's own tool, shown to those who may browse the articles.
 */
class McpAppTool extends JasmineTool
{
    protected string $name = 'count_articles';

    protected string $description = 'How many articles there are.';

    public function shouldRegister(): bool {
        return $this->user()->jCan('models.mcp-articles.browse');
    }

    public function handle(McpRequest $request): McpResponse {
        $res = $this->api('GET', 'bread.index', ['breadable' => 'mcp-articles']);
        if ($res instanceof McpResponse) return $res;

        return $this->json(['user' => $this->user()->email, 'count' => $res['paginator']['total'] ?? null]);
    }
}

uses(RefreshDatabase::class);

beforeEach(function () {
    Jasmine::registerLocales(['en', 'he']);
    Jasmine::registerBreadable(McpArticle::class, false);

    // the first user is the superuser; the ones under test come after
    JasmineUser::factory()->create();

    $this->article = new McpArticle()
        ->setTranslations('title', ['en' => 'Hello', 'he' => 'שלום'])
        ->setTranslations('content', ['en' => 'Body', 'he' => 'גוף']);
    $this->article->save();
});

function mcpToken(array $permissions): string {
    $plain = 'jsm_' . Str::random(33);

    JasmineUser::factory()->create(['permissions' => $permissions])->apiTokens()->create([
        'name'  => 'agent',
        'hash'  => hash('sha256', $plain),
        'token' => Str::substr($plain, 0, 8),
    ]);

    return $plain;
}

function mcpPost(?string $token, string $method, array $params = []): TestResponse {
    $req = $token ? test()->withToken($token) : test();

    return $req->postJson('/jasmine/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object)$params]);
}

/**
 * @return array{0: bool, 1: mixed} whether the tool failed, and what it said (decoded when JSON)
 */
function mcpTool(string $token, string $tool, array $args = []): array {
    $result = mcpPost($token, 'tools/call', ['name' => $tool, 'arguments' => (object)$args])->assertOk()->json('result');
    $text = $result['content'][0]['text'] ?? '';

    return [(bool)($result['isError'] ?? false), json_decode($text, true) ?? $text];
}

it('turns away a request without a valid token', function () {
    mcpPost(null, 'tools/list')->assertUnauthorized();
    mcpPost('jsm_nope', 'tools/list')->assertUnauthorized();
});

it('lists its tools', function () {
    $names = collect(mcpPost(mcpToken([]), 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

    expect($names)->toContain('overview', 'describe_breadable', 'browse', 'read', 'create', 'update', 'delete',
        'restore_revision', 'read_page', 'update_page', 'dashboard', 'list_notifications', 'fake_records');
});

it('shows in the overview only what the user may open', function () {
    [$failed, $res] = mcpTool(mcpToken(['models.mcp-articles.browse:he']), 'overview');

    expect($failed)->toBeFalse()
        ->and($res['locales'])->toBe(['en', 'he'])
        ->and(collect($res['breadables'])->pluck('key')->all())->toBe(['mcp-articles'])
        ->and($res['breadables'][0]['can'])->toBe(['browse']);
});

it('describes a breadable\'s form as JSON Schema', function () {
    [, $res] = mcpTool(mcpToken(['models.mcp-articles.*']), 'describe_breadable', ['breadable' => 'mcp-articles']);

    expect($res['form']['required'])->toBe(['title'])
        ->and($res['form']['properties']['title']['type'])->toBe('string')
        ->and($res['form']['properties']['title']['x-validation'])->toBe(['required', 'string', 'max:20'])
        ->and($res['can']['edit'])->toBe(['en', 'he'])
        ->and(collect($res['columns'])->pluck('data'))->toContain('title');
});

it('browses and reads in the locale asked for', function () {
    $token = mcpToken(['models.mcp-articles.*']);

    [, $rows] = mcpTool($token, 'browse', ['breadable' => 'mcp-articles', 'locale' => 'he']);
    expect($rows['total'])->toBe(1)->and($rows['rows'][0]['title'])->toBe('שלום');

    [, $read] = mcpTool($token, 'read', ['breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'locale' => 'en']);
    expect($read['values']['title'])->toBe('Hello')->and($read['values']['content'])->toBe('Body');
});

it('creates a record and returns its id', function () {
    [$failed, $res] = mcpTool(mcpToken(['models.mcp-articles.*']), 'create', [
        'breadable' => 'mcp-articles', 'locale' => 'en', 'values' => ['title' => 'New one'],
    ]);

    expect($failed)->toBeFalse()->and($res['saved'])->toBeTrue()
        ->and(McpArticle::find($res['id'])->getTranslation('title', 'en'))->toBe('New one');
});

it('updates only the fields sent, keeps a revision, and restores it', function () {
    $token = mcpToken(['models.mcp-articles.*']);
    $id = (string)$this->article->id;

    [$failed] = mcpTool($token, 'update', ['breadable' => 'mcp-articles', 'id' => $id, 'locale' => 'en', 'values' => ['title' => 'Changed']]);
    expect($failed)->toBeFalse();

    $this->article->refresh();
    expect($this->article->getTranslation('title', 'en'))->toBe('Changed')
        ->and($this->article->getTranslation('content', 'en'))->toBe('Body')
        ->and($this->article->getTranslation('title', 'he'))->toBe('שלום');

    [, $read] = mcpTool($token, 'read', ['breadable' => 'mcp-articles', 'id' => $id, 'locale' => 'en']);
    expect($read['revisions'])->toHaveCount(1);

    mcpTool($token, 'restore_revision', ['breadable' => 'mcp-articles', 'id' => $id, 'locale' => 'en', 'rev' => $read['revisions'][0]['rev']]);
    expect($this->article->refresh()->getTranslation('title', 'en'))->toBe('Hello');
});

it('reads and saves an update in the same locale, the one the user may edit', function () {
    // reading opens on "en", editing only in "he": an update must not carry en's values into he
    $token = mcpToken(['models.mcp-articles.read', 'models.mcp-articles.edit:he']);

    [$failed] = mcpTool($token, 'update', ['breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'values' => ['title' => 'חדש']]);
    expect($failed)->toBeFalse();

    $this->article->refresh();
    expect($this->article->getTranslation('title', 'he'))->toBe('חדש')
        ->and($this->article->getTranslation('content', 'he'))->toBe('גוף')
        ->and($this->article->getTranslation('title', 'en'))->toBe('Hello');
});

it('says which fields to fix, and saves nothing, when values are invalid', function () {
    [$failed, $res] = mcpTool(mcpToken(['models.mcp-articles.*']), 'update', [
        'breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'locale' => 'en',
        'values'    => ['title' => str_repeat('x', 30)],
    ]);

    expect($failed)->toBeTrue()->and($res)->toContain('- title:')
        ->and($this->article->refresh()->getTranslation('title', 'en'))->toBe('Hello');
});

it('refuses fields the form does not have', function () {
    [$failed, $res] = mcpTool(mcpToken(['models.mcp-articles.*']), 'update', [
        'breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'values' => ['nope' => 1],
    ]);

    expect($failed)->toBeTrue()->and($res)->toContain('No such fields: nope');
});

it('refuses what the user may not do', function () {
    $token = mcpToken(['models.mcp-articles.read']);

    [$failed, $res] = mcpTool($token, 'update', [
        'breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'locale' => 'en', 'values' => ['title' => 'X'],
    ]);
    expect($failed)->toBeTrue()->and($res)->toContain('Not permitted');

    [$failed] = mcpTool($token, 'delete', ['breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'confirm' => true]);
    expect($failed)->toBeTrue()->and(McpArticle::count())->toBe(1);
});

it('deletes only once confirmed', function () {
    $token = mcpToken(['models.mcp-articles.*']);
    $args = ['breadable' => 'mcp-articles', 'id' => (string)$this->article->id];

    [$failed] = mcpTool($token, 'delete', $args);
    expect($failed)->toBeTrue()->and(McpArticle::count())->toBe(1);

    [$failed] = mcpTool($token, 'delete', [...$args, 'confirm' => true]);
    expect($failed)->toBeFalse()->and(McpArticle::count())->toBe(0);
});

it('reads and updates a page', function () {
    $token = mcpToken(['pages.home.*']);

    [, $schema] = mcpTool($token, 'describe_page', ['page' => 'home']);
    expect($schema['form']['properties'])->toHaveKey('hero_title');

    [$failed] = mcpTool($token, 'update_page', ['page' => 'home', 'locale' => 'en', 'values' => ['hero_title' => 'Welcome']]);
    expect($failed)->toBeFalse();

    [, $page] = mcpTool($token, 'read_page', ['page' => 'home', 'locale' => 'en']);
    expect($page['values']['hero_title'])->toBe('Welcome');
});

it('lists notifications and marks them read', function () {
    $token = mcpToken([]);
    $user = JasmineUser::latest('id')->first();
    $user->notifications()->create([
        'id'   => (string)Str::uuid(),
        'type' => 'test',
        'data' => ['title' => 'Hi'],
    ]);

    [, $res] = mcpTool($token, 'list_notifications');
    expect($res['total'])->toBe(1);

    mcpTool($token, 'mark_all_notifications_read');
    expect($user->unreadNotifications()->count())->toBe(0);
});

it('answers the API\'s save with the saved record\'s id', function () {
    $this->withToken(mcpToken(['models.mcp-articles.*']))
        ->postJson('/jasmine/api/bread/mcp-articles/create', ['_locale' => 'en', 'v' => ['title' => 'Via API']])
        ->assertOk()
        ->assertJsonPath('id', fn($id) => McpArticle::find($id)?->getTranslation('title', 'en') === 'Via API');
});

it('edits a user\'s permissions through the users breadable', function () {
    $token = mcpToken(['models.jasmine-users.*']);
    $user = JasmineUser::factory()->create(['permissions' => []]);

    [, $schema] = mcpTool($token, 'describe_breadable', ['breadable' => 'jasmine-users']);
    expect($schema['form']['properties']['permissions']['items']['enum'])->toContain('models.mcp-articles.edit:he');

    [$failed] = mcpTool($token, 'update', [
        'breadable' => 'jasmine-users', 'id' => (string)$user->id,
        'values'    => ['permissions' => ['models.mcp-articles.browse']],
    ]);

    $user->refresh();
    expect($failed)->toBeFalse()
        ->and($user->permissions->toArray())->toBe(['models.mcp-articles.browse'])
        ->and($user->name)->not->toBeEmpty();
});

it('shows the dashboard cards', function () {
    [$failed, $cards] = mcpTool(mcpToken([]), 'dashboard');

    expect($failed)->toBeFalse()->and($cards)->toBeArray();
});

it('leaves the fake data tools out in production', function () {
    app()['env'] = 'production';

    $names = collect(mcpPost(mcpToken([]), 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

    expect($names)->toContain('overview')->not->toContain('fake_records', 'fake_page');
});

it('reads the form\'s fields as values, and the record\'s other attributes apart', function () {
    [, $read] = mcpTool(mcpToken(['models.mcp-articles.*']), 'read', [
        'breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'locale' => 'en',
    ]);

    expect(array_keys($read['values']))->toBe(['title', 'content', 'ghost'])
        ->and($read['values']['ghost'])->toBeNull()
        ->and($read['other_attributes'])->toHaveKey('author_id');
});

it('reads every field of a page nobody saved yet', function () {
    [, $page] = mcpTool(mcpToken(['pages.home.*']), 'read_page', ['page' => 'home', 'locale' => 'en']);

    expect($page['values'])->toHaveKeys(['hero_title', 'hero_slider']);
});

it('says what a save changed, and warns about fields it did not keep', function () {
    [$failed, $res] = mcpTool(mcpToken(['models.mcp-articles.*']), 'update', [
        'breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'locale' => 'en',
        'values'    => ['title' => 'Changed', 'ghost' => 'boo'],
    ]);

    expect($failed)->toBeFalse()
        ->and($res['changed'])->toBe(['title'])
        ->and($res['not_stored'])->toBe(['ghost'])
        ->and($res['warning'])->toContain('ghost');
});

it('names the fields in validation errors as the agent sent them', function () {
    [, $res] = mcpTool(mcpToken(['models.mcp-articles.*']), 'create', [
        'breadable' => 'mcp-articles', 'locale' => 'en', 'values' => ['title' => ''],
    ]);

    expect($res)->toContain('- title:')->not->toContain('v.title');
});

function hostMcp(?string $user, string $method, array $params = []): TestResponse {
    return test()->withHeaders($user ? ['X-Test-User' => $user] : [])->postJson('/host/mcp',
        ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object)$params]);
}

describe('mounted by the app, behind its own authentication', function () {
    beforeEach(function () {
        Jasmine::mcp('/host/mcp')->middleware(McpHostAuth::class);
        app('router')->getRoutes()->refreshNameLookups();
    });

    it('acts as the Jasmine user the app signed in, through the API, without a Jasmine token', function () {
        $user = JasmineUser::factory()->create(['permissions' => ['models.mcp-articles.browse']]);

        $res = hostMcp((string)$user->id, 'tools/call', ['name' => 'browse', 'arguments' => ['breadable' => 'mcp-articles']])
            ->assertOk()->json('result');

        expect($res['isError'] ?? false)->toBeFalse()
            ->and($res['content'][0]['text'])->toContain('Hello');

        $denied = hostMcp((string)$user->id, 'tools/call', ['name' => 'delete', 'arguments' => [
            'breadable' => 'mcp-articles', 'id' => (string)$this->article->id, 'confirm' => true,
        ]])->assertOk()->json('result');

        expect($denied['isError'])->toBeTrue()
            ->and(McpArticle::count())->toBe(1);
    });

    it('turns away a request nobody, or no Jasmine user, signed in', function () {
        hostMcp(null, 'tools/list')->assertUnauthorized();
        hostMcp('stranger', 'tools/list')->assertUnauthorized();
    });

    it('lets no one into the API by naming a user in the request', function () {
        $this->getJson('/jasmine/api/bread', ['X-' . ApiBridge::USER => '1'])->assertUnauthorized();
        $this->getJson('/jasmine/api/bread?' . ApiBridge::USER . '=1')->assertUnauthorized();
    });
});

it('serves the app\'s own tools to those they are for', function () {
    Jasmine::registerMcpTool(McpAppTool::class);

    $names = fn(array $permissions) => collect(mcpPost(mcpToken($permissions), 'tools/list')->json('result.tools'))->pluck('name');

    expect($names(['models.mcp-articles.browse']))->toContain('count_articles')
        ->and($names([]))->not->toContain('count_articles');

    [$failed, $res] = mcpTool(mcpToken(['models.mcp-articles.browse']), 'count_articles');

    expect($failed)->toBeFalse()->and($res['count'])->toBe(1);
});

it('refuses to register what is not a tool', function () {
    Jasmine::registerMcpTool(McpArticle::class);
})->throws(InvalidArgumentException::class);

describe('kept from agents', function () {
    beforeEach(function () {
        Jasmine::registerBreadable(McpClosedArticle::class, false);
        Jasmine::registerBreadable(McpSwitchedArticle::class, false);
        Jasmine::registerPage(ClosedHome::class, false);
        $this->token = mcpToken(['models.mcp-articles.*', 'models.mcp-closed-articles.*', 'models.mcp-switched-articles.*',
            'pages.home.*', 'pages.closed-home.*']);
    });

    it('leaves closed breadables and pages out of the overview', function () {
        [, $overview] = mcpTool($this->token, 'overview');

        expect(array_column($overview['breadables'], 'key'))->toContain('mcp-articles', 'mcp-switched-articles')
            ->not->toContain('mcp-closed-articles')
            ->and(array_column($overview['pages'], 'key'))->toContain('home')->not->toContain('closed-home');
    });

    it('lets no tool open them', function () {
        $id = (string)$this->article->id;

        foreach ([
            ['browse', ['breadable' => 'mcp-closed-articles']],
            ['read', ['breadable' => 'mcp-closed-articles', 'id' => $id]],
            ['describe_breadable', ['breadable' => 'mcp-closed-articles']],
            ['update', ['breadable' => 'mcp-closed-articles', 'id' => $id, 'values' => ['title' => 'x']]],
            ['delete', ['breadable' => 'mcp-closed-articles', 'id' => $id, 'confirm' => true]],
            ['read_page', ['page' => 'closed-home']],
            ['update_page', ['page' => 'closed-home', 'values' => []]],
        ] as [$tool, $args]) {
            [$failed, $res] = mcpTool($this->token, $tool, $args);
            expect($failed)->toBeTrue()->and($res)->toContain('not open to agents');
        }

        expect(McpArticle::find($id)->getTranslation('title', 'en'))->toBe('Hello');
    });

    it('asks the breadable each time', function () {
        expect(mcpTool($this->token, 'browse', ['breadable' => 'mcp-switched-articles'])[0])->toBeFalse();

        McpSwitchedArticle::$open = false;
        try {
            expect(mcpTool($this->token, 'browse', ['breadable' => 'mcp-switched-articles'])[0])->toBeTrue();
        } finally {
            McpSwitchedArticle::$open = true;
        }
    });

    it('leaves them out of search', function () {
        [, $res] = mcpTool($this->token, 'search', ['q' => 'Hello']);
        $keys = array_column($res['groups'], 'key');

        expect($keys)->toContain('mcp-articles')->not->toContain('mcp-closed-articles');

        [, $res] = mcpTool($this->token, 'search', ['q' => 'Home']);
        $pages = collect($res['groups'])->firstWhere('key', 'pages')['items'] ?? [];

        expect(array_column($pages, 'title'))->toContain('Home')->not->toContain('Closed Home');
    });
});

it('leaves closed cards off the dashboard', function () {
    Jasmine::registerDashboardCard('mcp-open', Card::blade(fn() => 'open card'));
    Jasmine::registerDashboardCard('mcp-closed', Card::blade(fn() => 'closed card')->mcp(false));

    [, $cards] = mcpTool(mcpToken([]), 'dashboard');
    $ids = array_column($cards, 'id');

    expect($ids)->toContain('mcp-open')->not->toContain('mcp-closed');
});

describe('the users breadable, by the app\'s rule', function () {
    afterEach(fn() => JasmineUser::mcpEnabledUsing(null));

    it('is open to agents until the app sets a rule', function () {
        [, $overview] = mcpTool(mcpToken(['models.jasmine-users.*']), 'overview');

        expect(array_column($overview['breadables'], 'key'))->toContain('jasmine-users');
    });

    it('follows the rule, given the user the agent acts as', function () {
        $seen = null;
        JasmineUser::mcpEnabledUsing(function (JasmineUser $agent) use (&$seen) {
            $seen = $agent;

            return $agent->email === 'boss@example.com';
        });

        $token = mcpToken(['models.jasmine-users.*']);
        [, $overview] = mcpTool($token, 'overview');
        [$failed, $res] = mcpTool($token, 'browse', ['breadable' => 'jasmine-users']);

        expect(array_column($overview['breadables'], 'key'))->not->toContain('jasmine-users')
            ->and($failed)->toBeTrue()->and($res)->toContain('not open to agents')
            ->and($seen)->toBeInstanceOf(JasmineUser::class)
            ->and($seen->permissions->getArrayCopy())->toBe(['models.jasmine-users.*']);

        JasmineUser::where('id', $seen->id)->update(['email' => 'boss@example.com']);

        expect(mcpTool($token, 'browse', ['breadable' => 'jasmine-users'])[0])->toBeFalse();
    });
});
