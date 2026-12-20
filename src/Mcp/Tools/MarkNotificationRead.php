<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class MarkNotificationRead extends JasmineTool
{
    protected string $name = 'mark_notification_read';

    protected string $description = <<<'TXT'
Mark one of your notifications as read.
TXT;

    public function schema(JsonSchema $schema): array {
        return ['id' => $schema->string()->description('As list_notifications gives it.')->required()];
    }

    public function handle(Request $request): Response {
        $res = $this->api('POST', 'notifications.read', ['notification' => (string)$request->get('id')]);

        return $res instanceof Response ? $res : $this->json(['read' => true]);
    }
}
