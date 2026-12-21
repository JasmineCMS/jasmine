<?php

namespace Jasmine\Jasmine\Mcp;

use Closure;
use Jasmine\Jasmine\Http\Controllers\AuthController;
use Jasmine\Jasmine\Models\JasmineUser;

/**
 * {@see McpToggleable} for a class an app does not write, such as {@see JasmineUser}: the app decides
 * whether agents reach it with a rule set once, in a service provider's boot():
 *
 *     JasmineUser::mcpEnabledUsing(fn(JasmineUser $agent) => $agent->admin);
 *
 * The rule gets the user the agent acts as. Without one, agents reach it.
 */
trait McpEnabledUsing
{
    /** @var (Closure(JasmineUser): bool)|null */
    protected static ?Closure $mcpEnabledResolver = null;

    /** @param (Closure(JasmineUser): bool)|null $resolver null drops the rule */
    public static function mcpEnabledUsing(?Closure $resolver): void {
        static::$mcpEnabledResolver = $resolver;
    }

    public function mcpEnabled(): bool {
        $resolver = static::$mcpEnabledResolver;
        if ($resolver === null) return true;

        $agent = AuthController::guard()->user();

        return $agent instanceof JasmineUser && $resolver($agent);
    }
}
