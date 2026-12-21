<?php

namespace Jasmine\Jasmine\Mcp;

/**
 * Keeps a breadable or page from agents: Jasmine's MCP server neither lists it nor lets a tool open it.
 * With {@see McpToggleable}, which it implements:
 *
 *     class Invoice extends Model implements BreadableInterface, McpToggleable
 *     {
 *         use Breadable, DisabledInMcp;
 *     }
 */
trait DisabledInMcp
{
    public function mcpEnabled(): bool {
        return false;
    }
}
