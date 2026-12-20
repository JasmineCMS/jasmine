<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
class FakePage extends JasmineTool
{
    protected string $name = 'fake_page';

    protected string $description = <<<'TXT'
Replace a page's content with made-up content, for trying things out. Only outside production. The
content it replaces is not kept as a revision.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'page'    => $schema->string()->description('The page\'s key, from overview.')->required(),
            'confirm' => $schema->boolean()->description('Must be true: the user agreed to replace the content.')->required(),
            'locale'  => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function shouldRegister(): bool {
        return !app()->environment('production');
    }

    public function handle(Request $request): Response {
        if ($request->get('confirm') !== true) return Response::error('Not replaced: pass confirm: true once the user agreed.');

        $page = $this->page((string)$request->get('page'));
        if ($page instanceof Response) return $page;

        $res = $this->api('POST', 'page.fake', ['jasminePage' => $page->key], $this->localeParam($request));

        return $res instanceof Response ? $res : $this->json(['replaced' => true]);
    }
}
