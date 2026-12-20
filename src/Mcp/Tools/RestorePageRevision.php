<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

class RestorePageRevision extends JasmineTool
{
    protected string $name = 'restore_page_revision';

    protected string $description = <<<'TXT'
Bring a page's content back to one of its revisions (read_page lists them). The content it has now is
kept as a new revision, so this can be undone the same way.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'page'   => $schema->string()->description('The page\'s key, from overview.')->required(),
            'rev'    => $schema->string()->description('The revision, as read_page lists it.')->required(),
            'locale' => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function handle(Request $request): Response {
        $page = $this->page((string)$request->get('page'));
        if ($page instanceof Response) return $page;

        $params = ['jasminePage' => $page->key];
        $locale = $this->editLocaleParam($request, $page);

        $old = $this->api('GET', 'page.edit', $params, ['rev' => (string)$request->get('rev'), ...$locale]);
        if ($old instanceof Response) return $old;

        $form = $this->form($page, $this->pageModel($page), (array)($old['ent'] ?? []), []);
        if ($form instanceof Response) return $form;

        $res = $this->api('PUT', 'page.edit', $params, ['v' => $form, ...$locale]);

        return $res instanceof Response ? $res : $this->json(['restored' => true]);
    }
}
