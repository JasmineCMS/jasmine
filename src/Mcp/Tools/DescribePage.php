<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Jasmine\Jasmine\Models\JasminePage;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class DescribePage extends JasmineTool
{
    protected string $name = 'describe_page';

    protected string $description = <<<'TXT'
What a page's content looks like: the JSON Schema of its edit form (the shape read_page returns and
update_page takes), and what you may do in which content locale. Call this before update_page.
TXT;

    public function schema(JsonSchema $schema): array {
        return ['page' => $schema->string()->description('The page\'s key, from overview.')->required()];
    }

    public function handle(Request $request): Response {
        $page = $this->page((string)$request->get('page'));
        if ($page instanceof Response) return $page;

        $user = $this->user();
        if (!$page->allows($user, 'read')) return Response::error('Not permitted to read this page.');

        $can = [];
        foreach (['read', 'edit'] as $action) $can[$action] = $page->isLocalized()
            ? $page->allowedLocales($user, $action)
            : $page->allows($user, $action);

        /** @var class-string<JasminePage> $class */
        $class = $page->class;

        return $this->json([
            'key'       => $page->key,
            'name'      => $class::getPageName(),
            'localized' => $page->isLocalized(),
            'can'       => $can,
            'form'      => $this->formSchema($page, $this->pageModel($page)),
        ]);
    }
}
