<?php

namespace Jasmine\Jasmine\Mcp\Tools;

use Illuminate\Database\Eloquent\Model;
use Jasmine\Jasmine\Bread\BreadableContext;
use Jasmine\Jasmine\Bread\BreadableInterface;
use Jasmine\Jasmine\Facades\Jasmine;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
class Overview extends JasmineTool
{
    protected string $name = 'overview';

    protected string $description = <<<'TXT'
Start here. Who you are acting as, the content locales, and the breadables (record types, such as
articles or users) and pages you may open, each with what you may do to it. Your permissions are
those of the Jasmine user you were signed in as.
TXT;

    public function handle(Request $request): Response {
        $user = $this->user();

        $breadables = [];
        foreach (Jasmine::getBreadables() as $key => $class) {
            /** @var class-string<Model&BreadableInterface> $class */
            if (!self::enabledInMcp($class)) continue;
            $context = new BreadableContext($key, $class);
            $can = array_values(array_filter(
                ['browse', 'read', 'add', 'edit', 'delete'],
                fn(string $action) => $context->allows($user, $action),
            ));
            if ($can === []) continue;

            $breadables[] = [
                'key'       => $key,
                'singular'  => $class::getSingularName(),
                'plural'    => $class::getPluralName(),
                'localized' => $context->isLocalized(),
                'can'       => $can,
            ];
        }

        $pages = [];
        foreach (Jasmine::getPages() as $key => $class) {
            if (!self::enabledInMcp($class)) continue;
            $context = new BreadableContext($key, $class);
            $can = array_values(array_filter(['read', 'edit'], fn(string $action) => $context->allows($user, $action)));
            if ($can === []) continue;

            $pages[] = ['key' => $key, 'name' => $class::getPageName(), 'localized' => $context->isLocalized(), 'can' => $can];
        }

        return $this->json([
            'user'       => ['id' => $user->getKey(), 'name' => $user->name, 'email' => $user->email, 'admin' => (bool)$user->admin],
            'locales'    => BreadableContext::contentLocales(),
            'breadables' => $breadables,
            'pages'      => $pages,
        ]);
    }
}
