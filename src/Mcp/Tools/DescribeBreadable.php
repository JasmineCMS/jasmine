<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class DescribeBreadable extends JasmineTool
{
    protected string $name = 'describe_breadable';

    protected string $description = <<<'TXT'
What a breadable's records look like: the JSON Schema of its edit form (the shape read returns and
create and update take), its browse columns and filters, whether it can be reordered, and what you
may do in which content locale. Call this before create or update. Pass "id" when the form of one
record may differ from a new one's.
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'id'        => $schema->string()->description('A record, when its form may differ from a new one\'s.'),
        ];
    }

    public function handle(Request $request): Response {
        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $user = $this->user();
        $id = $request->get('id');

        if ($id !== null) {
            if (!$breadable->allows($user, 'read')) return Response::error('Not permitted to read these records.');
            $model = $this->record($breadable, $id);
            if ($model instanceof Response) return $model;
        } else {
            if (!$breadable->allows($user, 'browse') && !$breadable->allows($user, 'read') && !$breadable->allows($user, 'add'))
                return Response::error('Not permitted to open these records.');
            $model = $breadable->newInstance();
        }

        $can = [];
        foreach (['browse', 'read', 'add', 'edit', 'delete'] as $action) $can[$action] = $breadable->isLocalized()
            ? $breadable->allowedLocales($user, $action)
            : $breadable->allows($user, $action);

        $res = [
            'key'       => $breadable->key,
            'singular'  => $breadable->class::getSingularName(),
            'plural'    => $breadable->class::getPluralName(),
            'localized' => $breadable->isLocalized(),
            'can'       => $can,
            'form'      => $this->formSchema($breadable, $model),
        ];

        // the browse side, as the index has it: only for those who may browse
        if ($breadable->allows($user, 'browse')) {
            $index = $this->api('GET', 'bread.index', ['breadable' => $breadable->key]);
            if (is_array($index)) $res += [
                'columns'          => $index['breadable']['columns'] ?? [],
                'reorderable'      => $index['breadable']['sortable'] ?? false,
                'per_page_options' => $index['breadable']['perPage'] ?? [],
            ];
        }

        return $this->json($res);
    }
}
