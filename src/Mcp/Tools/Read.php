<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class Read extends JasmineTool
{
    protected string $name = 'read';

    protected string $description = <<<'TXT'
A record's edit form: its values (every field of describe_breadable's "form", in the shape update
takes back), its other attributes (shown, not editable here), title, public URL and revisions.
Each revision is named by when a save happened and holds the values from before that save. Pass "rev" to see an old revision's values.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'id'        => $schema->string()->required(),
            'rev'       => $schema->string()->description('A revision, as "revisions" lists it.'),
            'locale'    => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function handle(Request $request): Response {
        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $model = $this->record($breadable, (string)$request->get('id'));
        if ($model instanceof Response) return $model;

        $res = $this->readForm(
            'bread.edit',
            ['breadable' => $breadable->key, 'breadableId' => $request->get('id')],
            array_filter(['rev' => $request->get('rev'), ...$this->localeParam($request)]),
            $breadable,
            $model,
        );

        return $res instanceof Response ? $res : $this->json($res);
    }
}
