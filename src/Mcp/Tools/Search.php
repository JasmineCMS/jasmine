<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Jasmine\Jasmine\Facades\Jasmine;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class Search extends JasmineTool
{
    protected string $name = 'search';

    protected string $description = <<<'TXT'
Search across every breadable and page you may read, as the admin's search box does. Returns groups of
matches with their titles; use browse with "search" for more matches of one breadable.
TXT;

    public function schema(JsonSchema $schema): array {
        return ['q' => $schema->string()->description('At least 2 characters.')->required()];
    }

    public function handle(Request $request): Response {
        $res = $this->api('GET', 'search', [], ['q' => (string)$request->get('q')]);
        if ($res instanceof Response) return $res;

        // the admin's search finds in everything; agents get only what is open to them
        $closedPages = [];
        foreach (Jasmine::getPages() as $slug => $class) {
            if (!self::enabledInMcp($class)) $closedPages[] = route('jasmine.page.edit', $slug);
        }

        $groups = [];
        foreach ($res['groups'] ?? [] as $group) {
            if ($group['key'] === 'pages') {
                $group['items'] = array_values(array_filter($group['items'], fn(array $item) => !in_array($item['url'], $closedPages, true)));
                if ($group['items'] === []) continue;
            } elseif (($class = Jasmine::getBreadables()[$group['key']] ?? null) && !self::enabledInMcp($class)) continue;

            $groups[] = $group;
        }

        return $this->json(['groups' => $groups]);
    }
}
