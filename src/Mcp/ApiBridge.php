<?php

namespace Jasmine\Jasmine\Mcp;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Jasmine\Jasmine\Http\Controllers\AuthController;

/**
 * Runs a Jasmine API route inside the current request, as the user signed in to it. The MCP tools go
 * through the API rather than around it, so its middleware, permission checks, validation, hooks and
 * revisions apply to agents exactly as they do to API clients and the UI.
 */
final class ApiBridge
{
    /**
     * The request attribute that carries the signed-in user into the API route, which then takes it
     * instead of a token: however the agent signed in, it was already checked. Attributes come from
     * the server, never from what a client sends.
     */
    public const string USER = 'jasmine_api_user';

    /**
     * @param 'GET'|'POST'|'PUT'|'DELETE' $method
     * @param array<string, mixed>        $params route parameters
     * @param array<string, mixed>        $data   the query string for GET, else the JSON body
     * @return array{status: int, data: mixed}
     */
    public static function call(string $method, string $route, array $params = [], array $data = []): array {
        $app = app();

        /** @var Request $original */
        $original = $app['request'];

        $get = $method === 'GET';
        $sub = Request::create(
            route($route, $params),
            $method,
            $get ? $data : [],
            [],
            [],
            ['REMOTE_ADDR' => $original->ip()],
            $get ? null : json_encode((object)$data, JSON_THROW_ON_ERROR),
        );
        $sub->headers->set('Accept', 'application/json');
        if (!$get) $sub->headers->set('Content-Type', 'application/json');
        $sub->attributes->set(self::USER, AuthController::guard()->user());

        $url = $app['url'];

        $app->instance('request', $sub);
        Facade::clearResolvedInstance('request');
        $url->setRequest($sub);

        try {
            // the router renders whatever the route throws (validation, 403, 404) as its JSON response
            $response = $app['router']->dispatch($sub);
        } finally {
            $app->instance('request', $original);
            Facade::clearResolvedInstance('request');
            $url->setRequest($original);
        }

        return [
            'status' => $response->getStatusCode(),
            'data'   => $response instanceof JsonResponse ? $response->getData(true) : $response->getContent(),
        ];
    }
}
