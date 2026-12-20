<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class Reorder extends JasmineTool
{
    protected string $name = 'reorder';

    protected string $description = <<<'TXT'
Reorder records of a reorderable breadable (describe_breadable says which). "ids" are the records in
their new order; they swap the positions they already hold among themselves, so pass every record
whose place changes. When the breadable is grouped, all of them must be in the same group.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'ids'       => $schema->array()->description('Record ids in their new order.')->required(),
        ];
    }

    public function handle(Request $request): Response {
        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $res = $this->api('POST', 'bread.reorder', ['breadable' => $breadable->key], ['ids' => (array)$request->get('ids', [])]);

        return $res instanceof Response ? $res : $this->json(['reordered' => true]);
    }
}
