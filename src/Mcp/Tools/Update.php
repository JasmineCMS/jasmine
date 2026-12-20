<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

class Update extends JasmineTool
{
    protected string $name = 'update';

    protected string $description = <<<'TXT'
Change a record. Send only the fields you change, by name: each replaces that field's whole value
(a repeating or grouped field included), and every other field keeps its current value. Read the
record first and show the user what will change. Nothing is saved when a value is invalid: the errors
say which fields to fix. The old values are kept as a revision, which restore_revision brings back.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'id'        => $schema->string()->required(),
            'values'    => $schema->object()->description('The fields to change, by name.')->required(),
            'locale'    => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function handle(Request $request): Response {
        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $id = (string)$request->get('id');
        $model = $this->record($breadable, $id);
        if ($model instanceof Response) return $model;

        $params = ['breadable' => $breadable->key, 'breadableId' => $id];
        $locale = $this->editLocaleParam($request, $breadable);

        $current = $this->api('GET', 'bread.edit', $params, $locale);
        if ($current instanceof Response) return $current;

        $form = $this->form($breadable, $model, (array)($current['ent'] ?? []), (array)$request->get('values', []));
        if ($form instanceof Response) return $form;

        $res = $this->api('PUT', 'bread.edit', $params, ['v' => $form, ...$locale]);

        return $res instanceof Response ? $res : $this->json(['saved' => true, 'id' => $res['id'] ?? $id]);
    }
}
