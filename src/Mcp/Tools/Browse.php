<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class Browse extends JasmineTool
{
    protected string $name = 'browse';

    protected string $description = <<<'TXT'
List a breadable's records, a page at a time, as the admin's table shows them: each row has the
browse columns plus "jasmine.title". Filter with "filters" ({column: [values]}, the values
describe_breadable lists for filterable columns) and "search".
TXT;

    public function schema(JsonSchema $schema): array {
        return [
            'breadable' => $schema->string()->description('The breadable\'s key, from overview.')->required(),
            'search'    => $schema->string()->description('Free text, matched against the searchable columns.'),
            'filters'   => $schema->object()->description('{column: [values]}: rows whose column holds one of the values.'),
            'sort_by'   => $schema->string()->description('A sortable column.'),
            'sort'      => $schema->string()->enum(['asc', 'desc']),
            'page'      => $schema->integer()->description('From 1.'),
            'per_page'  => $schema->integer()->description('One of the breadable\'s per_page_options; the first of them by default.'),
            'locale'    => $schema->string()->description('Content locale (e.g. "en"), for localized breadables and pages. Defaults to the first one you may use.'),
        ];
    }

    public function handle(Request $request): Response {
        $breadable = $this->breadable((string)$request->get('breadable'));
        if ($breadable instanceof Response) return $breadable;

        $res = $this->api('GET', 'bread.index', ['breadable' => $breadable->key], array_filter([
            'q'       => $request->get('search'),
            'filters' => $request->get('filters'),
            'sortBy'  => $request->get('sort_by'),
            'sort'    => $request->get('sort'),
            'page'    => $request->get('page'),
            'perPage' => $request->get('per_page'),
            ...$this->localeParam($request),
        ], fn($v) => $v !== null && $v !== ''));
        if ($res instanceof Response) return $res;

        $paginator = $res['paginator'] ?? [];

        return $this->json([
            'locale'   => $res['locale'] ?? null,
            'page'     => $paginator['current_page'] ?? 1,
            'pages'    => $paginator['last_page'] ?? 1,
            'per_page' => $paginator['per_page'] ?? null,
            'total'    => $paginator['total'] ?? null,
            'rows'     => array_map(function (array $row) {
                unset($row['jasmine']['actions']);

                return $row;
            }, $paginator['data'] ?? []),
        ]);
    }
}
