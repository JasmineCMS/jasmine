<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class ListNotifications extends JasmineTool
{
    protected string $name = 'list_notifications';

    protected string $description = <<<'TXT'
Your notifications, newest first, 20 a page, read and unread ("read_at" is null when unread).
TXT;

    public function schema(JsonSchema $schema): array {
        return ['page' => $schema->integer()->description('From 1.')];
    }

    public function handle(Request $request): Response {
        $res = $this->api('GET', 'notifications.index', [], array_filter(['page' => $request->get('page')]));
        if ($res instanceof Response) return $res;

        $paginator = $res['notifications'] ?? [];

        return $this->json([
            'page'          => $paginator['current_page'] ?? 1,
            'pages'         => $paginator['last_page'] ?? 1,
            'total'         => $paginator['total'] ?? null,
            'notifications' => $paginator['data'] ?? [],
        ]);
    }
}
