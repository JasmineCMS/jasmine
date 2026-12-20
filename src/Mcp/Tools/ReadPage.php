<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ReadPage extends JasmineTool
{
    protected string $name = 'read_page';

    protected string $description = <<<'TXT'
A page's content: its values (the shape describe_page's "form" gives, which update_page takes back)
and revisions. Each revision is named by when a save happened and holds the content from before that
save. Pass "rev" to see an old revision's values.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'page'   => $schema->string()->description('The page\'s key, from overview.')->required(),
            'rev'    => $schema->string()->description('A revision, as "revisions" lists it.'),
            'locale' => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function handle(Request $request): Response {
        $page = $this->page((string)$request->get('page'));
        if ($page instanceof Response) return $page;

        $res = $this->readForm('page.edit', ['jasminePage' => $page->key],
            array_filter(['rev' => $request->get('rev'), ...$this->localeParam($request)]), $page, $this->pageModel($page));
        if ($res instanceof Response) return $res;

        unset($res['id']);

        return $this->json($res);
    }
}
