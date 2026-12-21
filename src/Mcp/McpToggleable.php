<?php

namespace Jasmine\Jasmine\Mcp;

/**
 * Something Jasmine shows agents, a breadable, a page or a dashboard card, that may be kept from them.
 * One that does not implement this is shown; one that does is shown while `mcpEnabled()` says so.
 * {@see DisabledInMcp} keeps it from them always.
 *
 * Agents still act as a user and with their permissions; this only takes what they could reach away.
 */
interface McpToggleable
{
    public function mcpEnabled(): bool;
}
