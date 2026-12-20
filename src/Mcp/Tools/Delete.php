<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[IsDestructive]
class Delete extends JasmineTool
{
    protected string $name = 'delete';

    protected string $description = <<<'TXT'
Delete a record, in every locale. This cannot be undone: there is no revision to restore. Ask the
user first, then pass confirm: true.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'id'        => $schema->string()->required(),
            'confirm'   => $schema->boolean()->description('Must be true: the user agreed to delete it.')->required(),
            'locale'    => $schema->string()->description('For a localized breadable: the locale whose delete permission is checked. The record goes in every locale.'),
        ];
    }

    public function handle(Request $request): Response {
        if ($request->get('confirm') !== true) return Response::error('Not deleted: pass confirm: true once the user agreed.');

        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $res = $this->api('DELETE', 'bread.delete',
            ['breadable' => $breadable->key, 'breadableId' => $request->get('id')], $this->localeParam($request));

        return $res instanceof Response ? $res : $this->json(['deleted' => true]);
    }
}
