<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

class Create extends JasmineTool
{
    protected string $name = 'create';

    protected string $description = <<<'TXT'
Add a record. "values" follows describe_breadable's "form"; fields you leave out get their defaults.
Nothing is saved when a value is invalid: the errors say which fields to fix. Returns the new id.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'values'    => $schema->object()->description('Field values, by field name.')->required(),
            'locale'    => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function handle(Request $request): Response {
        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $form = $this->form($breadable, $breadable->newInstance(), [], (array)$request->get('values', []));
        if ($form instanceof Response) return $form;

        $res = $this->api('POST', 'bread.create', ['breadable' => $breadable->key],
            ['v' => $form, ...$this->localeParam($request)]);

        if ($res instanceof Response) return $res;

        $id = $res['id'] ?? null;
        $report = [];
        if ($id !== null && ($model = $this->record($breadable, $id)) instanceof Model) {
            $after = $this->currentForm('bread.edit', ['breadable' => $breadable->key, 'breadableId' => $id],
                $this->localeParam($request), $breadable, $model);
            if (is_array($after)) $report = $this->saveReport([], $after, (array)$request->get('values', []));
            unset($report['changed']);
        }

        return $this->json(['saved' => true, 'id' => $id, ...$report]);
    }
}
