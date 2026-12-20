<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
class MarkAllNotificationsRead extends JasmineTool
{
    protected string $name = 'mark_all_notifications_read';

    protected string $description = <<<'TXT'
Mark all your notifications as read.
TXT;

    public function handle(Request $request): Response {
        $res = $this->api('POST', 'notifications.read-all');

        return $res instanceof Response ? $res : $this->json(['read' => true]);
    }
}
