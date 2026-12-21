<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Jasmine\Jasmine\Facades\Jasmine;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class Dashboard extends JasmineTool
{
    protected string $name = 'dashboard';

    protected string $description = <<<'TXT'
The dashboard's cards you may see, with their data: a Vue card's props, or a Blade card's text.
TXT;

    public function handle(Request $request): Response {
        $res = $this->api('GET', 'dashboard');
        if ($res instanceof Response) return $res;

        $cards = array_filter($res['cards'] ?? [], function (array $card) {
            $registered = Jasmine::getDashboardCard((string)($card['id'] ?? ''));

            return !$registered || self::enabledInMcp($registered);
        });

        return $this->json(array_map(fn(array $card) => array_filter([
            'id'    => $card['id'] ?? null,
            'type'  => $card['type'] ?? null,
            'props' => $card['props'] ?? null,
            'text'  => isset($card['html']) ? self::text($card['html']) : null,
        ], fn($v) => $v !== null), array_values($cards)));
    }

    private static function text(string $html): string {
        $text = strip_tags(preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html));

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
    }
}
