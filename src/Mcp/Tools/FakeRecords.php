<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

class FakeRecords extends JasmineTool
{
    protected string $name = 'fake_records';

    protected string $description = <<<'TXT'
Add made-up records to a breadable with its factory, for trying things out. Only outside production.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'count'     => $schema->integer()->description('1 to 100.')->required(),
            'locale'    => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function shouldRegister(): bool {
        return !app()->environment('production');
    }

    public function handle(Request $request): Response {
        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $res = $this->api('POST', 'bread.fake', ['breadable' => $breadable->key],
            ['count' => $request->get('count'), ...$this->localeParam($request)]);
        if ($res instanceof Response) return $res;

        // a breadable without a factory answers with a message, not an error
        if (isset($res['swal']['title']) && $res['swal']['title'] === 'Missing factory')
            return Response::error('This breadable has no factory, so it cannot make fake records.');

        return $this->json(['created' => (int)$request->get('count')]);
    }
}
