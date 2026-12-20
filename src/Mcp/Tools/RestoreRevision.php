<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

class RestoreRevision extends JasmineTool
{
    protected string $name = 'restore_revision';

    protected string $description = <<<'TXT'
Bring a record back to one of its revisions (read lists them). The values it has now are kept as a
new revision, so this can be undone the same way.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'id'        => $schema->string()->required(),
            'rev'       => $schema->string()->description('The revision, as read lists it.')->required(),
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

        $old = $this->api('GET', 'bread.edit', $params, ['rev' => (string)$request->get('rev'), ...$locale]);
        if ($old instanceof Response) return $old;

        $form = $this->form($breadable, $model, (array)($old['ent'] ?? []), []);
        if ($form instanceof Response) return $form;

        $res = $this->api('PUT', 'bread.edit', $params, ['v' => $form, ...$locale]);

        return $res instanceof Response ? $res : $this->json(['restored' => true, 'id' => $id]);
    }
}
