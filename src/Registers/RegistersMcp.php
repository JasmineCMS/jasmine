<?php

namespace Jasmine\Jasmine\Registers;

use Illuminate\Routing\Route;
use InvalidArgumentException;
use Jasmine\Jasmine\Mcp\JasmineServer;
use Jasmine\Jasmine\Mcp\Tools\JasmineTool;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;

trait RegistersMcp
{
    /** @var list<class-string<Tool>> */
    private array $mcpTools = [];

    /**
     * Serve Jasmine's MCP server at `$path`, behind whatever authentication the app chains onto the
     * returned route: the agent acts as the Jasmine user it signs in. That is the user its middleware
     * put on Jasmine's guard, or else the request's user, which must then be a JasmineUser.
     * Jasmine's own API tokens: `->middleware(ApiMiddleware::class)`.
     *
     * The tools work through the Jasmine API, so its routes must be registered too.
     *
     * @param class-string<Server> $server JasmineServer, or a class extending it
     */
    public function mcp(string $path = 'jasmine/mcp', string $server = JasmineServer::class): Route {
        return Mcp::web(trim($path, '/'), $server);
    }

    /**
     * Add a tool to Jasmine's MCP server. Extend {@see JasmineTool} to work
     * as the signed-in user through the Jasmine API, as Jasmine's own tools do.
     *
     * @param class-string<Tool> $tool
     */
    public function registerMcpTool(string $tool): static {
        if (!is_subclass_of($tool, Tool::class)) throw new InvalidArgumentException("$tool is not an MCP tool.");
        if (!in_array($tool, $this->mcpTools, true)) $this->mcpTools[] = $tool;

        return $this;
    }

    /** @return list<class-string<Tool>> */
    public function getMcpTools(): array {
        return $this->mcpTools;
    }
}
