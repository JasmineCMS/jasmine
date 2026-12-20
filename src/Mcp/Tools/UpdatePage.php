<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

class UpdatePage extends JasmineTool
{
    protected string $name = 'update_page';

    protected string $description = <<<'TXT'
Change a page's content. Send only the fields you change, by name: each replaces that field's whole
value (a repeating or grouped field included), and every other field keeps its current value. Read
the page first and show the user what will change. Nothing is saved when a value is invalid: the
errors say which fields to fix. The old content is kept as a revision, which restore_page_revision
brings back.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'page'   => $schema->string()->description('The page\'s key, from overview.')->required(),
            'values' => $schema->object()->description('The fields to change, by name.')->required(),
            'locale' => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function handle(Request $request): Response {
        $page = $this->page((string)$request->get('page'));
        if ($page instanceof Response) return $page;

        $params = ['jasminePage' => $page->key];
        $locale = $this->editLocaleParam($request, $page);

        $before = $this->currentForm('page.edit', $params, $locale, $page, $this->pageModel($page));
        if ($before instanceof Response) return $before;

        $sent = (array)$request->get('values', []);
        $form = $this->form($page, $this->pageModel($page), $before, $sent);
        if ($form instanceof Response) return $form;

        $res = $this->api('PUT', 'page.edit', $params, ['v' => $form, ...$locale]);
        if ($res instanceof Response) return $res;

        $after = $this->currentForm('page.edit', $params, $locale, $page, $this->pageModel($page));

        return $this->json(['saved' => true, ...(is_array($after) ? $this->saveReport($before, $after, $sent) : [])]);
    }
}
