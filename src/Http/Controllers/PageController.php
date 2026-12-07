<?php

namespace Jasmine\Jasmine\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Jasmine\Jasmine\Bread\BreadableContext;
use Jasmine\Jasmine\Facades\Jasmine;
use Jasmine\Jasmine\Models\JasminePage;
use Jasmine\Jasmine\Models\JasmineUser;

class PageController extends Controller
{
    public function edit(Request $request) {
        $name = $request->route('jasminePage');
        $page = Jasmine::getPage($name);
        if (!$page) abort(404);

        $breadable = new BreadableContext($name, $page);

        /** @var JasmineUser $user */
        $user = AuthController::guard()->user();

        $request->validate(['_locale' => ['sometimes', 'string', Rule::in(Jasmine::getLocales())]]);

        // a page is a single record, made the first time someone who may add it opens it
        $locale = $breadable->resolveLocale($user, 'read', $request->input('_locale'));
        abort_unless($breadable->allows($user, 'read', $locale), 403);
        if ($breadable->allows($user, 'add', $locale)) $create = [['name' => $name], ['content' => []]];
        else $create = null;

        $breadable->find($name, $create);

        $route = $request->route();
        $route->setParameter('breadable', $breadable);
        $route->setParameter('breadableId', $name);

        return app()->make(BreadController::class)->edit($request);
    }

    public function save(Request $request) {
        $name = $request->route('jasminePage');
        $page = Jasmine::getPage($name);
        if (!$page) abort(404);

        $breadable = new BreadableContext($name, $page);

        /** @var JasmineUser $user */
        $user = AuthController::guard()->user();

        // BreadController::save checks the edit permission in the content locale saved
        abort_unless($breadable->allows($user, 'edit'), 403);

        $route = $request->route();
        $route->setParameter('breadable', $breadable);
        $route->setParameter('breadableId', $name);

        return app()->make(BreadController::class)->save($request);
    }

    public function fake(Request $request) {
        if (app()->environment('production')) abort(404);

        $name = $request->route('jasminePage');
        $page = Jasmine::getPage($name);
        if (!$page) abort(404);

        $breadable = new BreadableContext($name, $page);

        /** @var JasmineUser $user */
        $user = AuthController::guard()->user();

        $request->validate([
            '_locale' => ['sometimes', 'string', Rule::in(Jasmine::getLocales())],
        ]);

        $locale = $breadable->resolveLocale($user, 'edit', $request->input('_locale'));
        abort_unless($breadable->allows($user, 'edit', $locale), 403);

        $orgLocale = app()->getLocale();
        app()->setLocale($locale ?? $orgLocale);
        /** @var class-string<JasminePage> $pageClass */
        $pageClass = $breadable->class;
        $pageClass::jLoad()?->update(['content' => $page::fake(true)]);
        app()->setLocale($orgLocale);

        return redirect()->back()->withSwal([
            'toast'             => true,
            'position'          => 'top-right',
            'timer'             => 2 * 1000,
            'timerProgressBar'  => true,
            'backdrop'          => null,
            'icon'              => 'success',
            'title'             => 'Saved!',
            'showConfirmButton' => false,
        ]);
    }
}
