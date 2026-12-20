<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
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

        return $res instanceof Response ? $res : $this->json($res);
    }
}
